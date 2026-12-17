<?php


use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeSubject;

class SlotLabelFactory
{
    /**
     * @var UserSession
     */
    private $user;

    /**
     * @var IAuthorizationService
     */
    private $authorizationService;

    /**
     * @var IAttributeRepository
     */
    private $attributeRepository;

    /**
     * @var CustomAttribute[]|null indexed by attribute id; loaded when a label needs them
     */
    private ?array $reservationAttributes = null;

    private AttributeViewerAccess $viewerAccess;


    /**
     * @param UserSession $user who sees the labels; a NullUserSession for anonymous viewers
     */
    public function __construct(UserSession $user, $authorizationService = null, $attributeRepository = null)
    {
        $this->user = $user;

        $this->authorizationService = $authorizationService;
        if ($this->authorizationService == null) {
            // the configured plugin, so that a label follows the same rules
            // as the reservation pages
            $this->authorizationService = PluginManager::Instance()->LoadAuthorization();
        }
        $this->viewerAccess = new AttributeViewerAccess(authorizationService: $this->authorizationService);

        $this->attributeRepository = $attributeRepository;
        if ($this->attributeRepository == null) {
            $this->attributeRepository = new AttributeRepository();
        }
    }

    /**
     * @param UserSession $viewer who sees the label
     * @return string
     */
    public static function Create(ReservationItemView $reservation, UserSession $viewer)
    {
        $f = new SlotLabelFactory(user: $viewer);
        return $f->Format($reservation);
    }

    /**
     * @param ReservationItemView $reservation
     * @param string $format
     * @param bool $hideUser true when the caller already knows that the owner's
     *        details are private for this user, whatever this class would decide
     * @return string
     */
    public function Format(ReservationItemView $reservation, $format = null, bool $hideUser = false)
    {
        $shouldHideUser = Configuration::Instance()->GetKey(ConfigKeys::PRIVACY_HIDE_USER_DETAILS, new BooleanConverter());
        $shouldHideDetails = ReservationDetailsFilter::HideReservationDetails($reservation->StartDate, $reservation->EndDate);
        $shouldHideReservations = Configuration::Instance()->GetKey(ConfigKeys::PRIVACY_VIEW_RESERVATIONS, new BooleanConverter());

        if ($shouldHideUser || $shouldHideDetails) {
            $canSeeUserDetails = $reservation->OwnerId == $this->user->UserId || $this->user->IsAdmin || $this->user->IsAdminForGroup($reservation->OwnerGroupIds());
            $canEditResource = $this->authorizationService->CanEditForResource($this->user, new SlotLabelResource($reservation));
            $shouldHideUser = $shouldHideUser && !$canSeeUserDetails && !$canEditResource;
            $shouldHideDetails = $shouldHideDetails && !$canEditResource && !$canSeeUserDetails;
        }
        $shouldHideUser = $shouldHideUser || $hideUser;

        if ($shouldHideDetails) {
            return '';
        }

        if (!$shouldHideReservations && !$this->user->IsLoggedIn()) {
            return '';
        }

        if (
            $this->user->IsLoggedIn() &&
            !in_array($reservation->ResourceId, $this->UserResourcePermissions($this->user->UserId)) &&
            !$reservation->IsUserOwner($this->user->UserId) &&
            !$reservation->IsUserInvited($this->user->UserId) &&
            !$reservation->IsUserParticipating($this->user->UserId)
        ) {
            return '';
        }

        if (empty($format)) {
            $format = Configuration::Instance()->GetKey(ConfigKeys::SCHEDULE_RESERVATION_LABEL);
        }

        if ($format == 'none' || empty($format)) {
            return '';
        }

        $name = $shouldHideUser ? Resources::GetInstance()->GetString('Private') : $this->GetFullName($reservation);

        $timezone = 'UTC';
        $dateFormat = Resources::GetInstance()->GetDateFormat('res_popup');
        if (!is_null($this->user)) {
            $timezone = $this->user->Timezone;
        }
        $label = $format;
        $label = str_replace('{name}', $name ?? '', $label);
        $label = str_replace('{title}', $reservation->Title ?? '', $label);
        $label = str_replace('{description}', $reservation->Description ?? '', $label);
        // the owner's contact details are as private as the owner's name
        $ownerDetails = [
            '{email}' => $reservation->OwnerEmailAddress,
            '{organization}' => $reservation->OwnerOrganization,
            '{phone}' => $reservation->OwnerPhone,
            '{position}' => $reservation->OwnerPosition,
        ];
        foreach ($ownerDetails as $placeholder => $value) {
            $label = str_replace(search: $placeholder, replace: $shouldHideUser ? '' : ($value ?? ''), subject: $label);
        }
        $label = str_replace('{startdate}', $reservation->StartDate->ToTimezone($timezone)->Format($dateFormat), $label);
        $label = str_replace('{enddate}', $reservation->EndDate->ToTimezone($timezone)->Format($dateFormat), $label);
        $label = str_replace('{resourcename}', implode(', ', $reservation->ResourceNames), $label);
        $people = [
            '{participants}' => $reservation->ParticipantNames,
            '{invitees}' => $reservation->InviteeNames,
        ];
        foreach ($people as $placeholder => $names) {
            $label = str_replace(
                search: $placeholder,
                replace: $shouldHideUser ? '' : trim(string: implode(separator: ', ', array: $names)),
                subject: $label
            );
        }

        $matches = [];
        preg_match_all('/\{(att\d+?)\}/', $format, $matches);

        $matches = $matches[0];
        if (count($matches) > 0) {
            for ($m = 0; $m < count($matches); $m++) {
                $id = intval(value: filter_var($matches[$m], FILTER_SANITIZE_NUMBER_INT));
                $value = $this->VisibleAttributeValue(reservation: $reservation, attributeId: $id);

                $label = str_replace($matches[$m], $value, $label);
            }
        }

        if (BookedStringHelper::Contains($label, '{reservationAttributes}')) {
            $attributesLabel = new StringBuilder();
            foreach ($this->ReservationAttributes() as $attribute) {
                if ($this->CanViewAttribute(attribute: $attribute, reservation: $reservation)) {
                    $attributesLabel->Append($attribute->Label() . ': ' . $reservation->GetAttributeValue($attribute->Id()) . ', ');
                }
            }
            $label = str_replace('{reservationAttributes}', rtrim($attributesLabel->ToString(), ', '), $label);
        }

        return $label;
    }

    /**
     * The value of a custom attribute, when the attribute applies to the
     * reservation and its view level shows it to this user. The value of an
     * attribute that is not defined any more is not shown, because its rules
     * are not known.
     */
    private function VisibleAttributeValue(ReservationItemView $reservation, int $attributeId): string
    {
        $value = (string)($reservation->GetAttributeValue(attributeId: $attributeId) ?? '');
        if ($value === '') {
            return '';
        }

        $attribute = $this->ReservationAttributes()[$attributeId] ?? null;
        if ($attribute === null || !$this->CanViewAttribute(attribute: $attribute, reservation: $reservation)) {
            return '';
        }

        return $value;
    }

    /**
     * The reservation as an attribute scope sees it: its owner with their groups and the slot's resource.
     */
    private static function ReservationSubject(ReservationItemView $reservation): AttributeSubject
    {
        return AttributeSubject::forReservation(
            ownerId: empty($reservation->OwnerId) ? null : (int) $reservation->OwnerId,
            resourceIds: empty($reservation->ResourceId) ? [] : [(int) $reservation->ResourceId],
            resourceTypeIds: empty($reservation->ResourceTypeId) ? [] : [(int) $reservation->ResourceTypeId],
            scheduleIds: empty($reservation->ScheduleId) ? [] : [(int) $reservation->ScheduleId],
            ownerGroupIds: $reservation->OwnerGroupIds(),
        );
    }

    /**
     * @return CustomAttribute[] indexed by attribute id
     */
    private function ReservationAttributes(): array
    {
        if ($this->reservationAttributes === null) {
            $this->reservationAttributes = [];
            $attributes = $this->attributeRepository->GetByCategory(category: CustomAttributeCategory::RESERVATION);
            foreach ($attributes as $attribute) {
                $this->reservationAttributes[$attribute->Id()] = $attribute;
            }
        }

        return $this->reservationAttributes;
    }

    /**
     * Whether the attribute applies to the reservation and this user may see
     * its value (see AttributeViewerAccess::forReservation, with the slot's
     * resource as the booked resource).
     */
    private function CanViewAttribute(CustomAttribute $attribute, ReservationItemView $reservation): bool
    {
        $definition = $attribute->Definition();
        if (!$definition->scope->appliesTo(subject: self::ReservationSubject(reservation: $reservation))) {
            return false;
        }

        return $definition->access->canView(context: $this->viewerAccess->forReservationItem(viewer: $this->user, reservation: $reservation));
    }

    protected function GetFullName(ReservationItemView $reservation)
    {
        $name = new FullName($reservation->FirstName, $reservation->LastName);
        return $name->__toString();
    }

    /**
    * Gets the resources the user has permissions (full access and view only permissions)
    * This is used to block a user from seeing reservation details if he has no permissions to it's resources
    */
    private function UserResourcePermissions($userId)
    {
        $resourceRepo = new ResourceRepository();
        $resourceIds = [];

        $resourceIds = $resourceRepo->GetUserResourcePermissions($userId);

        $resourceIds = $resourceRepo->GetUserGroupResourcePermissions($userId, $resourceIds);

        if (ServiceLocator::GetServer()->GetUserSession()->IsResourceAdmin) {
            $resourceIds = $resourceRepo->GetResourceAdminResourceIds($userId, $resourceIds);
        }

        if (ServiceLocator::GetServer()->GetUserSession()->IsScheduleAdmin) {
            $resourceIds = $resourceRepo->GetScheduleAdminResourceIds($userId, $resourceIds);
        }

        return $resourceIds;
    }
}

class NullSlotLabelFactory extends SlotLabelFactory
{
    public function __construct()
    {
    }

    public function Format(ReservationItemView $reservation, $format = null, bool $hideUser = false)
    {
        return '';
    }
}

class AdminSlotLabelFactory extends SlotLabelFactory
{
    protected function GetFullName(ReservationItemView $reservation)
    {
        $name = new FullName($reservation->FirstName, $reservation->LastName);
        return $name->__toString();
    }
}

class SlotLabelResource implements IResource
{
    /**
     * @var int|null
     */
    private $id;
    /**
     * @var string|null
     */
    private $name;
    /**
     * @var int|null
     */
    private $adminGroupId;
    /**
     * @var int|null
     */
    private $scheduleId;
    /**
     * @var int|null $scheduleAdminGroupId
     */
    private $scheduleAdminGroupId;
    /**
     * @var int
     */
    private $statusId;

    public function __construct(ReservationItemView $reservation)
    {
        $this->id = $reservation->ResourceId;
        $this->name = $reservation->ResourceName;
        $this->adminGroupId = $reservation->ResourceAdminGroupId;
        $this->scheduleId = $reservation->ScheduleId;
        $this->scheduleAdminGroupId = $reservation->ScheduleAdminGroupId;
        $this->statusId = $reservation->ResourceStatusId;
    }

    public function GetId()
    {
        return $this->id;
    }

    public function GetName()
    {
        return $this->name;
    }

    public function GetAdminGroupId()
    {
        return $this->adminGroupId;
    }

    public function GetScheduleId()
    {
        return $this->scheduleId;
    }

    public function GetScheduleAdminGroupId()
    {
        return $this->scheduleAdminGroupId;
    }

    public function GetStatusId()
    {
        return $this->statusId;
    }

    public function GetResourceId()
    {
        return $this->id;
    }
}
