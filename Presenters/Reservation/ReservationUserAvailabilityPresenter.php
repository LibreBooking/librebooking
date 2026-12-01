<?php

require_once(ROOT_DIR . 'Presenters/ActionPresenter.php');
require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Authorization/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/ReservationResource.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/ResourceStatusFilter.php');
require_once(ROOT_DIR . 'Pages/Ajax/ReservationUserAvailabilityPage.php');

class ReservationUserAvailabilityPresenter
{
    /**
     * @var IReservationUserAvailabilityPage
     */
    private $page;
    /**
     * @var IReservationViewRepository
     */
    private $reservationViewRepository;
    /**
     * @var IScheduleRepository
     */
    private $scheduleRepository;
    /**
     * @var IUserRepository
     */
    private $userRepository;
    /**
     * @var IResourceRepository
     */
    private $resourceRepository;
    private IPermissionService $permissionService;

    public function __construct(
        IReservationUserAvailabilityPage $page,
        IReservationViewRepository $reservationViewRepository,
        IScheduleRepository $scheduleRepository,
        IUserRepository $userRepository,
        IResourceRepository $resourceRepository,
        IPermissionService $permissionService
    ) {
        $this->page = $page;
        $this->reservationViewRepository = $reservationViewRepository;
        $this->scheduleRepository = $scheduleRepository;
        $this->userRepository = $userRepository;
        $this->resourceRepository = $resourceRepository;
        $this->permissionService = $permissionService;
    }

    public function PageLoad(UserSession $userSession)
    {
        $user = null;
        $invitees = [];
        $participants = [];

        $resources = $this->VisibleResources(userSession: $userSession);
        $resourceIds = array_map(
            callback: static fn (BookableResource $resource): int => (int)$resource->GetId(),
            array: $resources
        );
        $inviteeIds = $this->page->GetInviteeIds();
        $participantIds = $this->page->GetParticipantIds();
        $scheduleId = $this->page->GetScheduleId();

        $dates = $this->GetReservationDuration($userSession);
        $start = $dates->GetBegin()->GetDate();
        $end = $dates->GetEnd()->GetDate()->AddDays(1);
        $scheduleLayout = $this->scheduleRepository->GetLayout($scheduleId, new ScheduleLayoutFactory($userSession->Timezone));

        $reservationListing = new ReservationListing($userSession->Timezone, $dates);

        // The repositories treat an empty resource list as all resources.
        if (!empty($resourceIds)) {
            $resourceReservations = $this->reservationViewRepository->GetReservations($start, $end, null, null, null, $resourceIds);
            $this->AddReservations($reservationListing, $resourceReservations);

            $resourceBlackouts = $this->reservationViewRepository->GetBlackoutsWithin(new DateRange($start, $end), null, $resourceIds);
            $this->AddBlackouts($reservationListing, $resourceBlackouts);
        }

        $userReservations = $this->reservationViewRepository->GetReservations($start, $end, $userSession->UserId, ReservationUserLevel::ALL);
        $this->AddUsers($reservationListing, $userReservations, $userSession->UserId);

        // Drop the ids the current user may not see rather than only hiding
        // their rows, so a crafted request cannot reveal other users' names or
        // busy times.
        $canViewUser = $this->UserVisibilityCheck(userSession: $userSession);
        $participantIds = array_values(array_filter(array: $participantIds, callback: $canViewUser));
        $inviteeIds = array_values(array_filter(array: $inviteeIds, callback: $canViewUser));

        foreach ($participantIds as $participantId) {
            $participantReservations = $this->reservationViewRepository->GetReservations($start, $end, $participantId, ReservationUserLevel::ALL);
            $this->AddUsers($reservationListing, $participantReservations, $participantId);
            $participants[] = $this->userRepository->GetById($participantId);
        }
        foreach ($inviteeIds as $inviteeId) {
            $inviteeReservations = $this->reservationViewRepository->GetReservations($start, $end, $inviteeId, ReservationUserLevel::ALL);
            $this->AddUsers($reservationListing, $inviteeReservations, $inviteeId);
            $invitees[] = $this->userRepository->GetById($inviteeId);
        }

        $user = $this->userRepository->GetById($userSession->UserId);

        $this->page->Bind(
            new DailyLayout($reservationListing, $scheduleLayout),
            $resources,
            $user,
            $participants,
            $invitees,
            $dates
        );
    }

    /**
     * @param ReservationListing $reservationListing
     * @param ReservationItemView[] $reservations
     */
    private function AddReservations($reservationListing, $reservations)
    {
        foreach ($reservations as $r) {
            $reservationListing->Add($r);
        }
    }

    /**
     * @param ReservationListing $reservationListing
     * @param BlackoutItemView[] $reservations
     */
    private function AddBlackouts($reservationListing, $reservations)
    {
        foreach ($reservations as $r) {
            $reservationListing->AddBlackout($r);
        }
    }

    /**
     * @param ReservationListing $reservationListing
     * @param ReservationItemView[] $reservations
     * @param int $userId
     */
    private function AddUsers($reservationListing, $reservations, $userId)
    {
        foreach ($reservations as $r) {
            $r->ResourceId = $userId * -1;
            $name = new FullName($r->FirstName, $r->LastName);
            $r->ResourceName = $name->__toString();
            $reservationListing->Add($r);
        }
    }

    /**
     * The requested resources the current user may see, with the same rules
     * as the resource list of the reservation page: resources they can
     * access, and only available ones unless they administer the resource.
     * Others are dropped before their reservations are loaded, so a crafted
     * request cannot reveal their name or schedule.
     *
     * @return BookableResource[]
     */
    private function VisibleResources(UserSession $userSession): array
    {
        $statusFilter = new ResourceStatusFilter(userRepository: $this->userRepository, user: $userSession);
        $visible = [];
        foreach ($this->page->GetResourceIds() as $resourceId) {
            $resourceId = (int)$resourceId;
            // Positional: permission plugins may name the parameters differently.
            if (!$this->permissionService->CanAccessResource(new ReservationResource(resourceId: $resourceId), $userSession)) {
                continue;
            }

            $resource = $this->resourceRepository->LoadById(resourceId: $resourceId);
            if (!$statusFilter->ShouldInclude(resource: $resource)) {
                continue;
            }

            $visible[] = $resource;
        }

        return $visible;
    }

    /**
     * Returns a check telling whether another user's row may be shown. When
     * user details are hidden, application admins see everyone, group admins
     * see the users they administer, and other users see nobody else.
     *
     * @return callable(int|string): bool
     */
    private function UserVisibilityCheck(UserSession $userSession): callable
    {
        $hideUserDetails = Configuration::Instance()->GetKey(
            configDef: ConfigKeys::PRIVACY_HIDE_USER_DETAILS,
            converter: new BooleanConverter()
        );

        if (!$hideUserDetails || $userSession->IsAdmin) {
            return static fn (int|string $userId): bool => true;
        }

        if (!$userSession->IsGroupAdmin) {
            return static fn (int|string $userId): bool => false;
        }

        $currentUser = $this->userRepository->LoadById(userId: $userSession->UserId);

        return fn (int|string $userId): bool => $currentUser->IsAdminFor(
            user: $this->userRepository->LoadById(userId: (int)$userId)
        );
    }

    /**
     * @param UserSession $userSession
     * @return DateRange
     */
    private function GetReservationDuration(UserSession $userSession)
    {
        $startDate = $this->page->GetStartDate();
        $startTime = $this->page->GetStartTime();
        $endDate = $this->page->GetEndDate();
        $endTime = $this->page->GetEndTime();

        $timezone = $userSession->Timezone;
        return DateRange::Create($startDate . ' ' . $startTime, $endDate . ' ' . $endTime, $timezone);
    }
}
