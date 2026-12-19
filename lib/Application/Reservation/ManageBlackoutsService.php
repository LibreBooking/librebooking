<?php

require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/Validation/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/BlackoutFilter.php');

interface IManageBlackoutsService
{
    /**
     * @abstract
     * @param $pageNumber int
     * @param $pageSize int
     * @param $sortField string
     * @param $sortDirection string
     * @param $filter BlackoutFilter
     * @param $user UserSession
     * @return PageableData
     */
    public function LoadFiltered($pageNumber, $pageSize, $sortField, $sortDirection, $filter, $user);

    /**
     * @param DateRange $blackoutDate
     * @param array|int[] $resourceIds
     * @param string $title
     * @param IReservationConflictResolution $reservationConflictResolution
     * @param IRepeatOptions $repeatOptions
     * @return IBlackoutValidationResult
     */
    public function Add(DateRange $blackoutDate, $resourceIds, $title, IReservationConflictResolution $reservationConflictResolution, IRepeatOptions $repeatOptions);

    /**
     * @param int $blackoutInstanceId
     * @param DateRange $blackoutDate
     * @param array|int[] $resourceIds
     * @param string $title
     * @param IReservationConflictResolution $reservationConflictResolution
     * @param IRepeatOptions $repeatOptions
     * @param SeriesUpdateScope|string $scope
     * @return IBlackoutValidationResult
     */
    public function Update($blackoutInstanceId, DateRange $blackoutDate, $resourceIds, $title, IReservationConflictResolution $reservationConflictResolution, IRepeatOptions $repeatOptions, $scope);

    /**
     * @param int $blackoutId
     * @param string $updateScope
     */
    public function Delete($blackoutId, $updateScope);

    /**
     * @param int $blackoutId
     * @param int $userId
     * @return BlackoutSeries|null
     */
    public function LoadBlackout($blackoutId, $userId);
}

class ManageBlackoutsService implements IManageBlackoutsService
{
    /**
     * @var IReservationViewRepository
     */
    private $reservationViewRepository;

    /**
     * @var IBlackoutRepository
     */
    private $blackoutRepository;

    /**
     * @var IUserRepository
     */
    private $userRepository;

    public function __construct(IReservationViewRepository $reservationViewRepository, IBlackoutRepository $blackoutRepository, IUserRepository $userRepository)
    {
        $this->reservationViewRepository = $reservationViewRepository;
        $this->blackoutRepository = $blackoutRepository;
        $this->userRepository = $userRepository;
    }

    public function LoadFiltered($pageNumber, $pageSize, $sortField, $sortDirection, $filter, $user)
    {
        $blackoutFilter = $filter->GetFilter();
        if (!$user->IsAdmin) {
            $groups = $this->userRepository->LoadGroups($user->UserId, [RoleLevel::RESOURCE_ADMIN, RoleLevel::SCHEDULE_ADMIN]);
            $groupIds = [];
            foreach ($groups as $group) {
                $groupIds[] = $group->GroupId;
            }
            $adminFilter = new SqlFilterIn(new SqlFilterColumn('r', ColumnNames::RESOURCE_ADMIN_GROUP_ID), $groupIds);
            $adminFilter->_Or(new SqlFilterIn(new SqlFilterColumn(TableNames::SCHEDULES, ColumnNames::SCHEDULE_ADMIN_GROUP_ID), $groupIds));
            $blackoutFilter->_And($adminFilter);
        }

        return $this->reservationViewRepository->GetBlackoutList($pageNumber, $pageSize, $sortField, $sortDirection, $blackoutFilter);
    }

    public function Add(DateRange $blackoutDate, $resourceIds, $title, IReservationConflictResolution $reservationConflictResolution, IRepeatOptions $repeatOptions)
    {
        $bookAround = $reservationConflictResolution instanceof ReservationConflictBookAround
            && $repeatOptions->RepeatType() === RepeatType::None;
        if ($bookAround) {
            // Keep the actual instants through the repeated hour when clocks go back.
            $blackoutDate = $this->UtcRange(
                start: $blackoutDate->GetBegin()->Timestamp(),
                end: $blackoutDate->GetEnd()->Timestamp()
            );
        }

        if (!$blackoutDate->GetEnd()->GreaterThan($blackoutDate->GetBegin())) {
            return new BlackoutDateTimeValidationResult();
        }

        if ($this->HasMissingRequiredTerminationDate($repeatOptions)) {
            return new BlackoutDateTimeValidationResult('RecurringWithoutTerminationRule');
        }

        $userId = ServiceLocator::GetServer()->GetUserSession()->UserId;

        $blackoutSeries = BlackoutSeries::Create($userId, $title, $blackoutDate);
        $blackoutSeries->Repeats($repeatOptions);

        foreach ($resourceIds as $resourceId) {
            $blackoutSeries->AddResourceId($resourceId);
        }

        $conflictingBlackouts = $this->GetConflictingBlackouts($blackoutSeries);

        $conflictingReservations = [];
        if (empty($conflictingBlackouts)) {
            $conflictingReservations = $bookAround
                ? $this->BookAroundNewBlackout($blackoutSeries)
                : $this->GetConflictingReservations($blackoutSeries, $reservationConflictResolution);
        }

        $blackoutValidationResult = new BlackoutValidationResult($conflictingBlackouts, $conflictingReservations);

        if ($blackoutValidationResult->CanBeSaved()) {
            $this->blackoutRepository->Add($blackoutSeries);
        }

        return $blackoutValidationResult;
    }

    /** @return ReservationItemView[] */
    private function BookAroundNewBlackout(BlackoutSeries $series): array
    {
        $blackout = $series->CurrentBlackout();
        $start = $blackout->StartDate()->Timestamp();
        $end = $blackout->EndDate()->Timestamp();
        $reservations = $this->reservationViewRepository->GetReservations(
            startDate: $blackout->StartDate(),
            endDate: $blackout->EndDate(),
            resourceIds: $series->ResourceIds()
        );
        $conflicts = array_filter(
            array: $reservations,
            callback: static fn (ReservationItemView $reservation): bool =>
                $series->ContainsResource($reservation->ResourceId)
                && $start < $reservation->EndDate->Timestamp()
                && $reservation->StartDate->Timestamp() < $end
        );
        if ($conflicts === []) {
            return [];
        }
        usort(
            array: $conflicts,
            callback: static fn (ReservationItemView $a, ReservationItemView $b): int =>
                $a->StartDate->Timestamp() <=> $b->StartDate->Timestamp()
        );

        // Subtract the bookings once. Each gap is already clear on all selected resources.
        $gaps = [];
        $nextStart = $start;
        foreach ($conflicts as $conflict) {
            $bookingStart = $conflict->StartDate->Timestamp();
            if ($nextStart < $bookingStart) {
                $gaps[] = $this->UtcRange(start: $nextStart, end: $bookingStart);
            }
            $nextStart = max($nextStart, $conflict->EndDate->Timestamp());
        }
        if ($nextStart < $end) {
            $gaps[] = $this->UtcRange(start: $nextStart, end: $end);
        }
        if ($gaps === []) {
            return $conflicts;
        }

        $blackout->SetDate(array_shift($gaps));
        foreach ($gaps as $gap) {
            $series->AddBlackout(new Blackout($gap));
        }
        return [];
    }

    private function UtcRange(int $start, int $end): DateRange
    {
        return new DateRange(
            begin: Date::FromDatabase(gmdate(format: Date::SHORT_FORMAT, timestamp: $start)),
            end: Date::FromDatabase(gmdate(format: Date::SHORT_FORMAT, timestamp: $end))
        );
    }

    /**
     * @param BlackoutSeries $blackoutSeries
     * @param IReservationConflictResolution $reservationConflictResolution
     * @return array|ReservationItemView[]
     */
    private function GetConflictingReservations($blackoutSeries, $reservationConflictResolution)
    {
        $conflictingReservations = [];

        while ($blackout = $blackoutSeries->NextBlackout()) {
            $existingReservations = $this->reservationViewRepository->GetReservations($blackout->StartDate(), $blackout->EndDate());

            foreach ($existingReservations as $existingReservation) {
                if ($blackoutSeries->ContainsResource($existingReservation->ResourceId) && $blackout->Date()->Overlaps($existingReservation->Date)) {
                    if (!$reservationConflictResolution->Handle($existingReservation, $blackout)) {
                        $conflictingReservations[] = $existingReservation;
                    }
                }
            }
        }

        return $conflictingReservations;
    }

    /**
     * @param BlackoutSeries $blackoutSeries
     * @return array|BlackoutItemView[]
     */
    private function GetConflictingBlackouts($blackoutSeries)
    {
        $conflictingBlackouts = [];

        $blackouts = $blackoutSeries->AllBlackouts();
        foreach ($blackouts as $blackout) {
            $existingBlackouts = $this->reservationViewRepository->GetBlackoutsWithin($blackout->Date());

            foreach ($existingBlackouts as $existingBlackout) {
                if ($existingBlackout->SeriesId == $blackoutSeries->Id()) {
                    continue;
                }

                if ($blackoutSeries->ContainsResource($existingBlackout->ResourceId) && $blackout->Date()->Overlaps($existingBlackout->Date)) {
                    $conflictingBlackouts[] = $existingBlackout;
                }
            }
        }

        return $conflictingBlackouts;
    }

    /**
     * Interval-based recurrence patterns need a repeat-until date to bound generated instances.
     * Custom repeats are driven by explicit dates and therefore do not require one.
     */
    private function HasMissingRequiredTerminationDate(IRepeatOptions $repeatOptions): bool
    {
        $requiresTerminationDate = in_array(
            $repeatOptions->RepeatType(),
            [RepeatType::Daily, RepeatType::Weekly, RepeatType::Monthly, RepeatType::Yearly],
            true
        );

        return $requiresTerminationDate && $repeatOptions->TerminationDate() instanceof NullDate;
    }

    public function Delete($blackoutId, $updateScope)
    {
        if ($updateScope == SeriesUpdateScope::FullSeries) {
            $this->blackoutRepository->DeleteSeries($blackoutId);
        } else {
            $this->blackoutRepository->Delete($blackoutId);
        }
    }

    public function LoadBlackout($blackoutId, $userId)
    {
        $series = $this->blackoutRepository->LoadByBlackoutId($blackoutId);
        if ($series === null) {
            return null;
        }

        $user = $this->userRepository->LoadById($userId);

        foreach ($series->Resources() as $resource) {
            if (!$user->IsResourceAdminFor($resource)) {
                return null;
            }
        }

        return $series;
    }

    public function Update($blackoutInstanceId, DateRange $blackoutDate, $resourceIds, $title, IReservationConflictResolution $reservationConflictResolution, IRepeatOptions $repeatOptions, $scope)
    {
        if (!$blackoutDate->GetEnd()->GreaterThan($blackoutDate->GetBegin())) {
            return new BlackoutDateTimeValidationResult();
        }

        if ($this->HasMissingRequiredTerminationDate($repeatOptions)) {
            return new BlackoutDateTimeValidationResult('RecurringWithoutTerminationRule');
        }

        $userId = ServiceLocator::GetServer()->GetUserSession()->UserId;

        $blackoutSeries = $this->LoadBlackout($blackoutInstanceId, $userId);

        if ($blackoutSeries == null) {
            return new BlackoutSecurityValidationResult();
        }

        $blackoutSeries->Update($userId, $scope, $title, $blackoutDate, $repeatOptions, $resourceIds);

        $conflictingBlackouts = $this->GetConflictingBlackouts($blackoutSeries);

        $conflictingReservations = [];
        if (empty($conflictingBlackouts)) {
            $conflictingReservations = $this->GetConflictingReservations($blackoutSeries, $reservationConflictResolution);
        }

        $blackoutValidationResult = new BlackoutValidationResult($conflictingBlackouts, $conflictingReservations);

        if ($blackoutValidationResult->CanBeSaved()) {
            $this->blackoutRepository->Update($blackoutSeries);
        }

        return $blackoutValidationResult;
    }
}
