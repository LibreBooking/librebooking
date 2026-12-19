<?php

require_once(ROOT_DIR . 'Domain/Access/UserRepository.php');

class CreditsRule implements IReservationValidationRule
{
    /**
     * @var IUserRepository
     */
    private $userRepository;
    /**
     * @var UserSession
     */
    private $user;

    public function __construct(IUserRepository $userRepository, UserSession $user)
    {
        $this->userRepository = $userRepository;
        $this->user = $user;
    }

    public function Validate($reservationSeries, $retryParameters)
    {
        if (!Configuration::Instance()->GetKey(ConfigKeys::CREDITS_ENABLED, new BooleanConverter())) {
            return new ReservationRuleResult();
        }

        $ownerChanged = $reservationSeries instanceof ExistingReservationSeries
            && (int)$reservationSeries->OriginalUserId() !== (int)$reservationSeries->UserId();
        $creditOwnerId = $ownerChanged ? $reservationSeries->UserId() : $this->user->UserId;
        $user = $this->userRepository->LoadById($creditOwnerId);
        $userCredits = $user->GetCurrentCredits();

        $creditsConsumedByThisReservation = $ownerChanged ? 0 : $reservationSeries->GetCreditsConsumed();
        $creditsRequired = $reservationSeries->GetCreditsRequired();

        Log::Debug(
            'Credits allocated to reservation=%s, Credits required=%s, Credits available=%s, ReservationSeriesId=%s, UserId=%s',
            $creditsConsumedByThisReservation,
            $creditsRequired,
            $userCredits,
            $reservationSeries->SeriesId(),
            $user->Id()
        );

        $valid = round(num: $creditsRequired - $creditsConsumedByThisReservation, precision: Reservation::CREDIT_PRECISION) <= $userCredits;
        if ($valid && $reservationSeries instanceof ExistingReservationSeries) {
            $reservationSeries->RequireSufficientCredits();
        }
        return new ReservationRuleResult(
            isValid: $valid,
            errorMessage: Resources::GetInstance()->GetString('CreditsRule', [$creditsRequired, $userCredits])
        );
    }
}
