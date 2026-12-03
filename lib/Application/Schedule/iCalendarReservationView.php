<?php

class iCalendarReservationView
{
    public $Classification;
    public $DateCreated;
    public $DateEnd;
    public $DateStart;
    public $Description;
    public $Organizer;
    public $OrganizerEmail;
    public ?string $OrganizerSentBy = null;
    /** Set only for emails: the recipient, as the only attendee */
    public ?string $AttendeeName = null;
    public ?string $AttendeeEmail = null;
    /** @var array<string, string> ROLE and PARTSTAT of the attendee */
    public array $AttendeeParams = [];
    /** Set only for emails: a CANCEL that removes the attendee while the reservation goes on */
    public bool $UninvitesAttendee = false;
    public $ReferenceNumber;
    public $Summary;
    public $ReservationUrl;
    public $Location;
    public $StartReminder;
    public $EndReminder;
    public $LastModified;
    public $IsPending;
    public $ExtraIcalLines;

    private IExportFactory $ExportFactory;

    /**
     * @var ReservationItemView
     */
    public $ReservationItemView;

    /**
     * @param ReservationItemView $res
     * @param UserSession $currentUser
     * @param IPrivacyFilter $privacyFilter
     * @param string|null $summaryFormat
     */
    public function __construct($res, UserSession $currentUser, IPrivacyFilter $privacyFilter, $summaryFormat = null)
    {
        if ($summaryFormat == null) {
            $summaryFormat = Configuration::Instance()->GetKey(ConfigKeys::RESERVATION_LABELS_ICS_SUMMARY);
        }
        $factory = new SlotLabelFactory($currentUser);
        $this->ReservationItemView = $res;
        $canViewUser = $privacyFilter->CanViewUser($currentUser, $res, $res->OwnerId);
        $canViewDetails = $privacyFilter->CanViewDetails($currentUser, $res, $res->OwnerId);

        // PrivacyFilter only gates on privacy.hide.reservation.details and privacy.hide.user.details.
        // For anonymous (not logged-in) callers, also enforce privacy.view.reservations, which is the
        // site-wide switch that controls whether unauthenticated visitors may see reservation details at all.
        if (!$currentUser->IsLoggedIn()) {
            $publicViewAllowed = Configuration::Instance()->GetKey(ConfigKeys::PRIVACY_VIEW_RESERVATIONS, new BooleanConverter());
            if (!$publicViewAllowed) {
                $canViewUser = false;
                $canViewDetails = false;
            }
        }

        $this->ExportFactory = PluginManager::Instance()->LoadExport();

        $privateNotice = 'Private';

        $this->Classification = method_exists($this->ExportFactory, 'GetIcalendarClassification') ? $this->ExportFactory->GetIcalendarClassification($res) : 'PUBLIC';
        if ($res->DateCreated) {
            $this->DateCreated = $res->DateCreated;
        } else {
            $this->DateCreated = Date::Now();
        }

        $this->DateEnd = $res->EndDate;
        $this->DateStart = $res->StartDate;
        // The summary format can name the owner and the owner's contact
        // details, which the organizer line below hides from this user.
        $this->Summary = $canViewDetails
            ? $factory->Format(reservation: $res, format: $summaryFormat, hideUser: !$canViewUser)
            : $privateNotice;
        $this->Description = $canViewDetails ? ($res->Description ?? '') : $privateNotice;

        $defaultFromAddress = Configuration::Instance()->GetKey(configDef: ConfigKeys::EMAIL_DEFAULT_FROM_ADDRESS);
        if ($canViewUser) {
            $ownerName = new FullName(firstName: $res->OwnerFirstName, lastName: $res->OwnerLastName);
            $this->Organizer = $ownerName->__toString();
            $this->OrganizerEmail = $res->OwnerEmailAddress;
            $this->OrganizerSentBy = $defaultFromAddress;
        } else {
            $this->Organizer = $privateNotice;
            $this->OrganizerEmail = $defaultFromAddress;
            static $missingPrivateOrganizerEmailLogged = false;
            if ($defaultFromAddress === '' && !$missingPrivateOrganizerEmailLogged) {
                Log::Error('ICS private organizer email is not configured. Set the email.default.from.address setting.');
                $missingPrivateOrganizerEmailLogged = true;
            }
        }
        $this->ReferenceNumber = $res->ReferenceNumber;
        $this->ReservationUrl = sprintf(
            '%s/%s?%s=%s',
            Configuration::Instance()->GetScriptUrl(),
            Pages::RESERVATION,
            QueryStringKeys::REFERENCE_NUMBER,
            $res->ReferenceNumber
        );
        $this->Location = $res->ResourceName;

        $this->StartReminder = $res->StartReminder;
        $this->EndReminder = $res->EndReminder;
        $this->LastModified = empty($res->ModifiedDate) || $res->ModifiedDate->ToString() == '' ? $this->DateCreated : $res->ModifiedDate;
        $this->IsPending = $res->RequiresApproval;

        $this->ExtraIcalLines = method_exists($this->ExportFactory, 'GetIcalendarExtraLines') ? $this->ExportFactory->GetIcalendarExtraLines($res) : null;
    }
}
