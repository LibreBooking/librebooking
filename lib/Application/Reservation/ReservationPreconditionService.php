<?php

require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'Pages/Reservation/NewReservationPage.php');

class NewReservationPreconditionService implements INewReservationPreconditionService
{
    public function CheckAll(INewReservationPage $page, UserSession $user)
    {
    }
}

class EditReservationPreconditionService
{
    public function CheckAll(IExistingReservationPage $page, UserSession $user, ReservationView $reservationView)
    {
        if (!$reservationView->IsDisplayable()) {
            $page->RedirectToError(ErrorMessages::RESERVATION_NOT_FOUND);
            return;
        }
    }
}

/**
 * A reservation is duplicated into the form for a new one, which shows its
 * title, description and people. Only a user who may see all of that on the
 * reservation itself may duplicate it.
 */
class DuplicateReservationPreconditionService extends EditReservationPreconditionService
{
    public function __construct(
        private IReservationVisibility $reservationVisibility,
        private IPrivacyFilter $privacyFilter
    ) {
    }

    public function CheckAll(IExistingReservationPage $page, UserSession $user, ReservationView $reservationView)
    {
        parent::CheckAll($page, $user, $reservationView);

        $canDuplicate = $this->reservationVisibility->CanView(reservation: $reservationView, user: $user)
            && $this->privacyFilter->CanViewDetails(currentUser: $user, reservationView: $reservationView)
            && $this->privacyFilter->CanViewUser(currentUser: $user, reservationView: $reservationView);

        if (!$canDuplicate) {
            // the same answer as for a reservation that does not exist
            $page->RedirectToError(ErrorMessages::RESERVATION_NOT_FOUND);
        }
    }
}

abstract class ReservationPreconditionService implements IReservationPreconditionService
{
}
