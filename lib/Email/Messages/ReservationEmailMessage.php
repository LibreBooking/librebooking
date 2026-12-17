<?php

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Calendar\IcsMethod;
use LibreBooking\Domain\Attribute\AccessContext;

require_once(ROOT_DIR . 'lib/Email/namespace.php');
require_once(ROOT_DIR . 'Pages/Pages.php');
require_once(ROOT_DIR . 'Pages/Export/CalendarExportDisplay.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Email/Messages/ReservationEmailTemplateContext.php');

abstract class ReservationEmailMessage extends EmailMessage
{
    /**
     * @var User
     */
    protected $reservationOwner;

    /**
     * @var ReservationSeries
     */
    protected $reservationSeries;

    /**
     * @var BookableResource
     */
    protected $primaryResource;

    protected ?string $timezone;

    /**
     * @var IAttributeRepository
     */
    protected $attributeRepository;

    /**
     * @var IUserRepository
     */
    protected $userRepository;

    public function __construct(
        User $reservationOwner,
        ReservationSeries $reservationSeries,
        $language,
        IAttributeRepository $attributeRepository,
        IUserRepository $userRepository
    ) {
        if (empty($language)) {
            $language = $reservationOwner->Language();
        }
        parent::__construct($language);

        $this->reservationOwner = $reservationOwner;
        $this->reservationSeries = $reservationSeries;
        $ownerTimezone = $reservationOwner->Timezone();
        $this->timezone = !empty($ownerTimezone) ? $ownerTimezone : Configuration::Instance()->GetDefaultTimezone();
        $this->attributeRepository = $attributeRepository;
        $this->primaryResource = $reservationSeries->Resource();
        $this->userRepository = $userRepository;
    }

    /**
     * @abstract
     * @return string
     */
    abstract protected function GetTemplateName();

    /**
     * Who the email goes to, for the reservation: the attribute values in the
     * email are those this recipient may see. Each message decides for its
     * recipient, since the same reservation is sent to its owner, its
     * participants and guests, and whoever it is shared with.
     */
    abstract protected function RecipientAccess(): AccessContext;


    /**
     * Participants, invitees, guests and share recipients see what everyone
     * may see.
     */
    protected static function OtherRecipient(): AccessContext
    {
        return AccessContext::nobody();
    }

    public function To()
    {
        $address = $this->reservationOwner->EmailAddress();
        $name = $this->reservationOwner->FullName();

        return [new EmailAddress($address, $name)];
    }

    public function Body()
    {
        $this->PopulateTemplate();
        return $this->FetchTemplate($this->GetTemplateName());
    }

    public function From()
    {
        $bookedBy = $this->reservationSeries->BookedBy();
        if ($bookedBy != null) {
            $name = new FullName($bookedBy->FirstName, $bookedBy->LastName);
            return new EmailAddress($bookedBy->Email, $name->__toString());
        }
        return new EmailAddress($this->reservationOwner->EmailAddress(), $this->reservationOwner->FullName());
    }

    protected function PopulateTemplate()
    {
        $currentInstance = $this->reservationSeries->CurrentInstance();
        $context = new ReservationEmailTemplateContext(
            reservationSeries: $this->reservationSeries,
            reservationOwner: $this->reservationOwner,
            attributeRepository: $this->attributeRepository
        );

        $this->Set('UserName', self::EscapeHtml($this->reservationOwner->FullName()));
        $this->Set('StartDate', $currentInstance->StartDate()->ToTimezone($this->timezone));
        $this->Set('EndDate', $currentInstance->EndDate()->ToTimezone($this->timezone));
        $this->Set('ScheduleId', $this->reservationSeries->ScheduleId());
        $this->Set('ResourceName', $this->reservationSeries->Resource()->GetName());
        $resourceImage = ReservationEmailTemplateContext::BuildResourceImageUrl($this->reservationSeries->Resource()->GetImage());
        if ($resourceImage != null) {
            $this->Set('ResourceImage', $resourceImage);
        }

        $this->Set('Title', self::EscapeHtml($this->reservationSeries->Title()));
        $this->Set('Description', self::EscapeHtml($this->reservationSeries->Description()));

        $repeatVariables = $context->GetRecurrenceInstances($this->timezone);
        $this->Set('RepeatDates', $repeatVariables['RepeatDates']);
        $this->Set('RepeatRanges', $repeatVariables['RepeatRanges']);
        $this->Set('RequiresApproval', $this->reservationSeries->RequiresApproval());

        $this->Set('ReservationUrl', sprintf('%s?%s=%s', Pages::RESERVATION, QueryStringKeys::REFERENCE_NUMBER, $currentInstance->ReferenceNumber()));

        $icalUrl = sprintf('export/%s?%s=%s', Pages::CALENDAR_EXPORT, QueryStringKeys::REFERENCE_NUMBER, $currentInstance->ReferenceNumber());
        $this->Set('ICalUrl', $icalUrl);

        $googleDateFormat = Resources::GetInstance()->GetDateFormat('google');
        $googleCalendarUrl = sprintf(
            'https://www.google.com/calendar/event?action=TEMPLATE&text=%s&dates=%s/%s&ctz=%s&details=%s&location=%s&trp=false&sprop=&sprop=name:',
            urlencode((string) $this->reservationSeries->Title()),
            $currentInstance->StartDate()->ToUtc()->Format($googleDateFormat),
            $currentInstance->EndDate()->ToUtc()->Format($googleDateFormat),
            $currentInstance->StartDate()->Timezone(),
            urlencode((string) $this->reservationSeries->Description()),
            urlencode($this->reservationSeries->Resource()->GetName())
        );
        $this->Set('GoogleCalendarUrl', $googleCalendarUrl);

        $this->Set('ResourceNames', $context->ResourceNames());
        $recipient = $this->RecipientAccess();
        $this->Set('Resources', $context->Resources(recipient: $recipient));
        $this->Set('Accessories', $this->reservationSeries->Accessories());

        $attributeValues = $context->ReservationAttributes(recipient: $recipient);
        $this->Set('Attributes', $attributeValues);

        $createdBy = $context->CreatedBy();
        if ($createdBy != null) {
            $this->Set('CreatedBy', self::EscapeHtml($createdBy));
        }

        $minimumAutoRelease = null;
        foreach ($this->reservationSeries->AllResources() as $resource) {
            if ($resource->IsCheckInEnabled()) {
                $this->Set('CheckInEnabled', true);
            }

            if ($resource->IsAutoReleased()) {
                if ($minimumAutoRelease == null || $resource->GetAutoReleaseMinutes() < $minimumAutoRelease) {
                    $minimumAutoRelease = $resource->GetAutoReleaseMinutes();
                }
            }
        }

        $this->PopulateIcsAttachment($currentInstance, $attributeValues);

        $this->Set('AutoReleaseMinutes', $minimumAutoRelease);
        $this->Set('ReferenceNumber', $currentInstance->ReferenceNumber());

        $participants = [];
        foreach ($currentInstance->Participants() as $id) {
            $participants[] = $this->EscapedUser($this->userRepository->GetById($id));
        }
        $this->Set('Participants', $participants);
        $this->Set('ParticipatingGuests', array_map(self::EscapeHtml(...), $currentInstance->ParticipatingGuests()));

        $invitees = [];
        foreach ($currentInstance->Invitees() as $id) {
            $invitees[] = $this->EscapedUser($this->userRepository->GetById($id));
        }
        $this->Set('Invitees', $invitees);
        $this->Set('InvitedGuests', array_map(self::EscapeHtml(...), $currentInstance->InvitedGuests()));

        $this->Set('CreditsCurrent', $currentInstance->GetCreditsRequired());
        $this->Set('CreditsTotal', $this->reservationSeries->GetCreditsRequired());
    }

    /**
     * @param Reservation $currentInstance
     * @param list<array{definition: CustomAttribute, value: ?string}> $attributeValues
     */
    protected function PopulateIcsAttachment($currentInstance, $attributeValues)
    {
        $rv = $this->IcsReservationView(currentInstance: $currentInstance, attributeValues: $attributeValues);

        $icsView = new iCalendarReservationView($rv, $this->reservationSeries->BookedBy(), new NullPrivacyFilter());

        // The site's address organizes, so the organizer stays the same whoever changes the
        // reservation and is never the recipient, which would turn the REQUEST into the
        // recipient's own event.
        $defaultFromAddress = Configuration::Instance()->GetKey(configDef: ConfigKeys::EMAIL_DEFAULT_FROM_ADDRESS);
        if (empty($defaultFromAddress)) {
            Log::Error('%s is not set; reservation email ICS attachments have no ORGANIZER', ConfigKeys::EMAIL_DEFAULT_FROM_ADDRESS['key']);
        }
        $icsView->OrganizerEmail = $defaultFromAddress;
        $icsView->Organizer = Configuration::Instance()->GetKey(configDef: ConfigKeys::EMAIL_DEFAULT_FROM_NAME);
        $icsView->OrganizerSentBy = null;

        // the attendee is whoever the email goes to: the owner, or an invitee, guest or share recipient
        $recipient = $this->To();
        $recipient = is_array($recipient) ? $recipient[0] : $recipient;
        $icsView->AttendeeName = $recipient->Name();
        $icsView->AttendeeEmail = $recipient->Address();
        $icsView->AttendeeParams = $this->GetIcsAttendeeParams();

        $method = $this->GetIcsMethod();
        // removing an invitee, participant or guest also sends a CANCEL, but the reservation goes on
        $icsView->UninvitesAttendee = $method === IcsMethod::CANCEL
            && !$this->reservationSeries->IsMarkedForDelete(reservationId: $currentInstance->ReservationId());

        $display = new CalendarExportDisplay();
        $icsContents = $display->Render(reservations: [$icsView], method: $method);
        $this->AddStringAttachment(
            contents: $icsContents,
            fileName: 'reservation.ics',
            mimeType: "text/calendar; charset=UTF-8; method={$method->value}"
        );
    }

    /**
     * The reservation as the ICS summary labels it, with what the scope of
     * an {attN} label needs: the owner's groups and the resource's type.
     *
     * @param Reservation $currentInstance
     * @param list<array{definition: CustomAttribute, value: ?string}> $attributeValues
     */
    protected function IcsReservationView($currentInstance, array $attributeValues): ReservationItemView
    {
        $rv = new ReservationItemView(
            $currentInstance->ReferenceNumber(),
            $currentInstance->StartDate()->ToUTC(),
            $currentInstance->EndDate()->ToUTC(),
            $this->reservationSeries->Resource()->GetName(),
            $this->reservationSeries->Resource()->GetResourceId(),
            $currentInstance->ReservationId(),
            null,
            $this->reservationSeries->Title(),
            $this->reservationSeries->Description(),
            $this->reservationSeries->ScheduleId(),
            $this->reservationOwner->FirstName(),
            $this->reservationOwner->LastName(),
            $this->reservationOwner->Id(),
            $this->reservationOwner->GetAttribute(UserAttribute::Phone),
            $this->reservationOwner->GetAttribute(UserAttribute::Organization),
            $this->reservationOwner->GetAttribute(UserAttribute::Position)
        );

        $ca = new CustomAttributes();
        foreach ($attributeValues as $attribute) {
            $ca->Add($attribute['definition']->Id(), $attribute['value']);
        }
        $rv->Attributes = $ca;
        $rv->UserPreferences = $this->reservationOwner->GetPreferences();
        $rv->OwnerEmailAddress = $this->reservationOwner->EmailAddress();
        $rv->RequiresApproval = $this->reservationSeries->RequiresApproval();
        $rv->ResourceTypeId = $this->reservationSeries->Resource()->GetResourceTypeId();
        $rv->WithOwnerGroupIds(ownerGroupIds: UserGroup::Ids(groups: $this->reservationOwner->Groups()));

        return $rv;
    }

    /**
     * Wraps a user for the email templates: method calls and property reads are forwarded to the
     * user and string results are escaped for HTML, so templates (including custom ones) keep
     * working with any user member.
     */
    private function EscapedUser(?UserDto $user): ?object
    {
        if ($user === null) {
            return null;
        }

        return new class ($user) {
            public function __construct(private readonly UserDto $user)
            {
            }

            public function __call(string $method, array $arguments): mixed
            {
                return $this->Escape($this->user->$method(...$arguments));
            }

            public function __get(string $property): mixed
            {
                return $this->Escape($this->user->$property);
            }

            public function __isset(string $property): bool
            {
                return isset($this->user->$property);
            }

            private function Escape(mixed $value): mixed
            {
                return is_string($value) ? EmailMessage::EscapeHtml($value) : $value;
            }
        };
    }

    protected function GetIcsMethod(): IcsMethod
    {
        return IcsMethod::REQUEST;
    }

    /**
     * @return array<string, string> ROLE and PARTSTAT of the recipient
     */
    protected function GetIcsAttendeeParams(): array
    {
        return ['ROLE' => 'REQ-PARTICIPANT', 'PARTSTAT' => 'NEEDS-ACTION'];
    }
}
