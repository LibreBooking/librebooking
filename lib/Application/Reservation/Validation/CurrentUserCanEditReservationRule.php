<?php

require_once(ROOT_DIR . 'lib/Application/Authorization/namespace.php');

/**
 * Checks edit rights against the series as loaded from the database, not as changed by the update,
 * so the posted owner or resources cannot grant access to someone else's reservation
 */
class CurrentUserCanEditReservationRule implements IReservationValidationRule
{
    /**
     * @var UserSession
     */
    private $userSession;

    /**
     * @var IAuthorizationService
     */
    private $authorizationService;

    public function __construct(UserSession $userSession, IAuthorizationService $authorizationService)
    {
        $this->userSession = $userSession;
        $this->authorizationService = $authorizationService;
    }

    /**
     * @param ExistingReservationSeries $reservationSeries
     */
    public function Validate($reservationSeries, $retryParameters)
    {
        $originalOwnerId = $reservationSeries->OriginalUserId();

        $isAllowed = $originalOwnerId !== null
            && $this->CanEdit($reservationSeries, $originalOwnerId)
            && $this->CanAssignOwner($reservationSeries, $originalOwnerId);

        return new ReservationRuleResult($isAllowed, Resources::GetInstance()->GetString('NoReservationAccess'));
    }

    /**
     * @param int|string $originalOwnerId
     */
    private function CanEdit(ExistingReservationSeries $reservationSeries, $originalOwnerId): bool
    {
        // the owner, application admins and group admins of the owner
        if ($this->authorizationService->CanReserveFor($this->userSession, $originalOwnerId)) {
            return true;
        }

        // resource and schedule admins must manage every resource the reservation is on and is moved to
        $resources = array_merge($reservationSeries->OriginalResources(), $reservationSeries->AllResources());
        foreach ($resources as $resource) {
            if (!$this->authorizationService->CanEditForResource($this->userSession, $resource)) {
                return false;
            }
        }

        return count($resources) > 0;
    }

    /**
     * @param int|string $originalOwnerId
     */
    private function CanAssignOwner(ExistingReservationSeries $reservationSeries, $originalOwnerId): bool
    {
        $newOwnerId = $reservationSeries->UserId();
        if ($newOwnerId == $originalOwnerId) {
            return true;
        }

        // changing the owner requires authority over both the current and the new owner,
        // so resource and schedule admins can edit reservations on their resources but not reassign them
        return $this->authorizationService->CanReserveFor($this->userSession, $originalOwnerId)
            && $this->authorizationService->CanReserveFor($this->userSession, $newOwnerId);
    }
}
