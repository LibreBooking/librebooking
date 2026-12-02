<?php

/**
 * Rejects guests whose address is not a valid email address. Only guests added
 * by this request are checked, so a reservation that already holds an invalid
 * address can still be edited.
 */
class GuestEmailRule implements IReservationValidationRule
{
    /**
     * @param ReservationSeries $reservationSeries
     */
    public function Validate($reservationSeries, $retryParameters)
    {
        foreach ($reservationSeries->Instances() as $instance) {
            $addedGuests = array_merge($instance->AddedInvitedGuests(), $instance->AddedParticipatingGuests());

            foreach ($addedGuests as $guest) {
                if (!$this->IsValidEmail(guest: $guest)) {
                    return new ReservationRuleResult(false, Resources::GetInstance()->GetString('ValidEmailRequired'));
                }
            }
        }

        return new ReservationRuleResult();
    }

    private function IsValidEmail(mixed $guest): bool
    {
        if (!is_string($guest)) {
            return false;
        }

        // The web form HTML-encodes submitted values; the API does not.
        $validator = new EmailValidator(htmlspecialchars_decode(string: $guest, flags: ENT_QUOTES));
        $validator->Validate();

        return $validator->IsValid();
    }
}
