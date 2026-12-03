<?php

require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/Notification/namespace.php');

class GuestParticipationPresenter
{
    /**
     * @var IReservationRepository
     */
    private $reservationRepository;
    /**
     * @var IGuestParticipationPage
     */
    private $page;
    /**
     * @var IUserRepository
     */
    private $userRepository;
    /**
     * @var IParticipationNotification
     */
    private $participationNotification;

    public function __construct(
        IGuestParticipationPage $page,
        IReservationRepository $reservationRepository,
        IUserRepository $userRepository,
        IParticipationNotification $participationNotification
    ) {
        $this->page = $page;
        $this->reservationRepository = $reservationRepository;
        $this->userRepository = $userRepository;
        $this->participationNotification = $participationNotification;
    }

    public function PageLoad()
    {
        if ($this->MissingRequired() || !$this->GuestParticipationEnabled()) {
            $this->page->SetMissingInformation();
        } else {
            $result = $this->HandleInvitationAction($this->page->GetInvitationAction());
            $result->Populate($this->page);
        }

        $this->page->DisplayParticipation();
    }

    /**
     * @param $invitationAction
     * @return InvitationResult
     */
    private function HandleInvitationAction($invitationAction)
    {
        $email = $this->page->GetEmail();
        $referenceNumber = $this->page->GetInvitationReferenceNumber();

        Log::Debug('Invitation action %s for user %s and reference number %s', $invitationAction, $email, $referenceNumber);

        $series = $this->reservationRepository->LoadByReferenceNumber($referenceNumber);
        if ($series === null) {
            return InvitationResult::None();
        }

        // This page needs no login, so the reservation is only changed for
        // an address that was invited to it as a guest.
        if ($invitationAction == InvitationAction::Accept) {
            // Look the account up by e-mail address only: an account whose
            // username equals the invited address belongs to someone else.
            $user = $this->userRepository->FindByEmail(emailAddress: $email);
            if ($user !== null && $user->IsRegistered()) {
                // if email is already registered, then add user as participant and delete guest
                $wasInvited = $series->AcceptGuestAsUserInvitation(email: $email, user: $user);
                $result = InvitationResult::AcceptedAsUser();
            } else {
                // if not registered
                $wasInvited = $series->AcceptGuestInvitation(email: $email);
                $result = InvitationResult::AcceptedAsGuest();
            }

            if (!$wasInvited) {
                return InvitationResult::None();
            }

            foreach ($series->AllResources() as $resource) {
                if (!$resource->HasMaxParticipants()) {
                    continue;
                }

                /** @var Reservation $instance */
                foreach ($series->Instances() as $instance) {
                    $numberOfParticipants = count($instance->Participants()) + count($instance->ParticipatingGuests());

                    if ($numberOfParticipants > $resource->GetMaxParticipants()) {
                        $result = InvitationResult::MaxCapacity($resource->GetName(), $resource->GetMaxParticipants());
                        return $result;
                    }
                }
            }
        } elseif ($invitationAction == InvitationAction::Decline) {
            if (!$series->DeclineGuestInvitation(email: $email)) {
                return InvitationResult::None();
            }
            $result = InvitationResult::Declined();
        } else {
            return InvitationResult::None();
        }

        $this->reservationRepository->Update($series);
        $this->participationNotification->NotifyGuest($series, $email, $invitationAction);

        return $result;
    }

    private function MissingRequired()
    {
        $referenceNumber = $this->page->GetInvitationReferenceNumber();
        $email = $this->page->GetEmail();
        $invitationAction = $this->page->GetInvitationAction();

        return empty($referenceNumber) || empty($email) || empty($invitationAction);
    }

    /**
     * Guests can only answer an invitation while the administrator allows
     * both participation and guest participation.
     */
    private function GuestParticipationEnabled(): bool
    {
        $config = Configuration::Instance();
        $participationPrevented = $config->GetKey(
            configDef: ConfigKeys::RESERVATION_PREVENT_PARTICIPATION,
            converter: new BooleanConverter()
        );
        $guestsAllowed = $config->GetKey(
            configDef: ConfigKeys::RESERVATION_ALLOW_GUEST_PARTICIPATION,
            converter: new BooleanConverter()
        );

        return !$participationPrevented && $guestsAllowed;
    }
}

class InvitationResult
{
    private $acceptedAsGuest = false;
    private $acceptedAsUser = false;
    private $declined = false;
    private $reachedMaxCapacity = false;
    private $error = false;

    /**
     * @var string|null
     */
    private $maxCapacityMessage;

    public function Populate(IGuestParticipationPage $page)
    {
        if ($this->acceptedAsUser) {
            $page->SetAccepted();
        }
        if ($this->acceptedAsGuest) {
            $page->SetAccepted();
            $page->SetIsGuest();
        }

        if ($this->reachedMaxCapacity) {
            $page->SetMaxCapacityReached(true, $this->maxCapacityMessage);
        }

        if ($this->declined) {
            $page->SetDeclined();
        }

        if ($this->error) {
            $page->SetMissingInformation();
        }
    }

    /**
     * @return InvitationResult
     */
    public static function AcceptedAsUser()
    {
        $result = new InvitationResult();
        $result->acceptedAsUser = true;

        return $result;
    }

    /**
     * @return InvitationResult
     */
    public static function AcceptedAsGuest()
    {
        $result = new InvitationResult();
        $result->acceptedAsGuest = true;

        return $result;
    }


    /**
     * @param string $resourceName
     * @param int $maxParticipants
     * @return InvitationResult
     */
    public static function MaxCapacity($resourceName, $maxParticipants)
    {
        $result = new InvitationResult();
        $result->reachedMaxCapacity = true;
        $result->maxCapacityMessage = Resources::GetInstance()->GetString('MaxParticipantsError', [$resourceName, $maxParticipants]);

        return $result;
    }

    /**
     * @return InvitationResult
     */
    public static function Declined()
    {
        $result = new InvitationResult();
        $result->declined = true;

        return $result;
    }

    /**
     * @return InvitationResult
     */
    public static function None()
    {
        $result = new InvitationResult();
        $result->error = true;

        return $result;
    }
}
