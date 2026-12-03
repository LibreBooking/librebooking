<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Reservation/ReservationVisibility.php');

class FakeReservationVisibility implements IReservationVisibility
{
    public bool $_CanView = true;

    public ?ReservationView $_LastReservation = null;

    public ?UserSession $_LastUser = null;

    public function CanView(ReservationView $reservation, UserSession $user): bool
    {
        $this->_LastReservation = $reservation;
        $this->_LastUser = $user;

        return $this->_CanView;
    }
}
