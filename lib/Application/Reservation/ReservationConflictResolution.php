<?php

require_once(ROOT_DIR . 'Domain/Access/namespace.php');

interface IReservationConflictResolution
{
    /**
     * @param ReservationItemView $existingReservation
     * @param Blackout $blackout
     * @return bool
     */
    public function Handle(ReservationItemView $existingReservation, Blackout $blackout);
}

abstract class ReservationConflictResolution implements IReservationConflictResolution
{
    public const BookAround = 'bookAround';
    public const Delete = 'delete';
    public const Notify = 'notify';

    protected function __construct()
    {
    }

    /**
     * @param string|ReservationConflictResolution $resolutionType
     * @return ReservationConflictResolution
     */
    public static function Create($resolutionType)
    {
        if ($resolutionType == self::Delete) {
            return new ReservationConflictDelete(new ReservationRepository(), new DeleteReservationNotificationService(new UserRepository(), new AttributeRepository()));
        }
        if ($resolutionType == self::BookAround) {
            return new ReservationConflictBookAround();
        }
        return new ReservationConflictNotify();
    }
}

class ReservationConflictNotify extends ReservationConflictResolution
{
    public function Handle(ReservationItemView $existingReservation, Blackout $blackout)
    {
        return false;
    }
}

class ReservationConflictDelete extends ReservationConflictResolution
{
    /**
     * @var IReservationRepository
     */
    private $repository;
    /**
     * @var IReservationNotificationService
     */
    private $notificationService;

    public function __construct(IReservationRepository $repository, IReservationNotificationService $notificationService)
    {
        $this->repository = $repository;
        $this->notificationService = $notificationService;
    }

    public function Handle(ReservationItemView $existingReservation, Blackout $blackout)
    {
        $reservation = $this->repository->LoadById($existingReservation->GetId());
        $reservation->ApplyChangesTo(SeriesUpdateScope::ThisInstance);
        $reservation->Delete(ServiceLocator::GetServer()->GetUserSession(), 'Deleting conflicting reservation');
        $this->repository->Delete($reservation);
        $this->notificationService->Notify($reservation);

        return true;
    }
}

class ReservationConflictBookAround extends ReservationConflictResolution
{
    public function __construct()
    {
        parent::__construct();
    }

    public function Handle(ReservationItemView $existingReservation, Blackout $blackout)
    {
        return $blackout->Date()->Overlaps($existingReservation->Date)
            && $this->HandleAll(reservations: [$existingReservation], blackout: $blackout);
    }

    /** @param ReservationItemView[] $reservations Reservations overlapping the original interval. */
    public function HandleAll(array $reservations, Blackout $blackout): bool
    {
        if ($reservations === []) {
            return true;
        }

        usort(
            array: $reservations,
            callback: static fn (ReservationItemView $a, ReservationItemView $b): int => $a->StartDate->Compare($b->StartDate)
        );
        $freeStart = $blackout->StartDate();
        $blackoutEnd = $blackout->EndDate();
        $timezone = $freeStart->Timezone();
        $freeIntervals = [];

        foreach ($reservations as $reservation) {
            if ($freeStart->LessThan($reservation->StartDate)) {
                $freeIntervals[] = new DateRange(begin: $freeStart, end: $reservation->StartDate->ToTimezone($timezone));
            }
            if ($freeStart->LessThan($reservation->EndDate)) {
                $freeStart = $reservation->EndDate->ToTimezone($timezone);
            }
        }
        if ($freeStart->LessThan($blackoutEnd)) {
            $freeIntervals[] = new DateRange(begin: $freeStart, end: $blackoutEnd);
        }

        $series = $blackout->GetSeries();
        if ($freeIntervals === []) {
            return $series->Delete($blackout);
        }

        $blackout->SetDate(array_shift($freeIntervals));
        foreach ($freeIntervals as $interval) {
            $series->AddBlackout(new Blackout($interval));
        }
        return true;
    }
}
