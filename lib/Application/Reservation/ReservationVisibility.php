<?php

require_once(ROOT_DIR . 'lib/Application/Reservation/ReservationAuthorization.php');

interface IReservationVisibility
{
    /**
     * Whether the user may see anything of the reservation beyond what the
     * schedule shows to everyone. This is about resource permissions, not
     * about the privacy settings: IPrivacyFilter applies those.
     */
    public function CanView(ReservationView $reservation, UserSession $user): bool;
}

/**
 * The one rule for who may read a reservation by its reference number.
 *
 * A reference number is not a secret: the schedule lists the reference
 * numbers of reservations on resources the user has no permission for.
 * Every page that loads a reservation by reference number has to apply this
 * rule before it returns titles, descriptions, people or attribute values.
 */
class ReservationVisibility implements IReservationVisibility
{
    public function __construct(
        private IReservationAuthorization $reservationAuthorization,
        private ?IResourceRepository $resourceRepository = null
    ) {
    }

    public function CanView(ReservationView $reservation, UserSession $user): bool
    {
        if (empty($reservation->ReferenceNumber) || !$user->IsLoggedIn()) {
            return false;
        }

        if ($user->IsAdmin || $reservation->OwnerId == $user->UserId) {
            return true;
        }

        foreach ([$reservation->Participants, $reservation->Invitees] as $users) {
            foreach ($users as $reservationUser) {
                if ($reservationUser->UserId == $user->UserId) {
                    return true;
                }
            }
        }

        // administrators of the owner's group and of the reservation's resources
        if ($this->reservationAuthorization->CanViewDetails(reservationView: $reservation, currentUser: $user)) {
            return true;
        }

        $reservationResourceIds = array_merge([$reservation->ResourceId], $reservation->AdditionalResourceIds);
        // for the user being checked, who is not always the user of the
        // browser session: the API signs in with a token
        $allowedResourceIds = $this->GetResourceRepository()->GetUserResourceIdList(userSession: $user);

        return array_intersect($reservationResourceIds, $allowedResourceIds) !== [];
    }

    private function GetResourceRepository(): IResourceRepository
    {
        if ($this->resourceRepository === null) {
            $this->resourceRepository = new ResourceRepository();
        }

        return $this->resourceRepository;
    }
}
