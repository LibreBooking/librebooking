<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;

class SlotLabelFactoryTest extends TestBase
{
    private const OWNER_ID = 999;
    private const PRIVATE_ATTRIBUTE_ID = 1;
    private const ADMIN_ONLY_ATTRIBUTE_ID = 2;
    private const PUBLIC_ATTRIBUTE_ID = 3;

    /**
     * @var ReservationItemView
     */
    private $reservation;

    public function setUp(): void
    {
        parent::setup();

        $this->SetConfig(null);

        $this->reservation = new ReservationItemView();
        $this->reservation->Title = 'some title';
        $this->reservation->FirstName = 'first';
        $this->reservation->LastName = 'last';
        $this->reservation->StartDate = Date::Now();
        $this->reservation->EndDate = Date::Now();
        $this->reservation->UserId = 1;
        $this->reservation->UserLevelId = ReservationUserLevel::OWNER;
    }

    public function testGetsNone()
    {
        $this->SetConfig('none');

        $value = SlotLabelFactory::Create(reservation: $this->reservation, viewer: $this->fakeUser);

        $this->assertEquals('', $value);
    }

    public function testWhenUselessValueIsProvided()
    {
        $this->SetConfig('foo');

        $value = SlotLabelFactory::Create(reservation: $this->reservation, viewer: $this->fakeUser);

        $this->assertEquals('foo', $value);
    }

    public function testUsesFormatIfAvailable()
    {
        $this->reservation->Title = 'mytitle';
        $this->reservation->Description = 'mydescription';
        $this->reservation->OwnerEmailAddress = 'myemail';
        $this->reservation->OwnerOrganization = 'myorg';
        $this->reservation->OwnerPhone = 'myphone';
        $this->reservation->OwnerPosition = 'myposition';
        $this->reservation->ParticipantNames = ['p1', 'p2'];
        $this->reservation->InviteeNames = ['i1', 'i2'];
        $this->reservation->StartDate = Date::Now();
        $this->reservation->EndDate = Date::Now();

        $this->SetConfig('{name} + {title} - {description} {email} {phone} {organization} {position} {participants} {invitees}');
        $value = SlotLabelFactory::Create(reservation: $this->reservation, viewer: $this->fakeUser);

        $this->assertEquals(
            'first last + mytitle - mydescription myemail myphone myorg myposition p1, p2 i1, i2',
            $value
        );
    }

    public function testFormatsDates()
    {
        $this->reservation->StartDate = Date::Parse('2014-04-05 08:14:12', 'UTC');
        $this->reservation->EndDate = Date::Parse('2014-04-06 17:18:12', 'UTC');

        $this->SetConfig('{startdate} {enddate}');
        $factory = new SlotLabelFactory($this->fakeUser);
        $value = $factory->Format($this->reservation);

        $this->assertEquals(
            $this->reservation->StartDate->ToTimezone($this->fakeUser->Timezone)->Format($this->fakeResources->GetDateFormat('res_popup')) . ' ' . $this->reservation->EndDate->ToTimezone($this->fakeUser->Timezone)->Format($this->fakeResources->GetDateFormat('res_popup')),
            $value
        );
    }

    public function testParsesAttributes()
    {
        $this->reservation->Attributes = new CustomAttributes();
        $this->reservation->Attributes->Add(2, 'value2');
        $this->reservation->Attributes->Add(1, 'value1');

        $this->SetConfig('{att1} {att2}');

        // the attributes have to be defined: their rules decide who sees the values
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [new FakeCustomAttribute(id: 1), new FakeCustomAttribute(id: 2)];
        $factory = new SlotLabelFactory(user: $this->fakeUser, attributeRepository: $attributeRepository);

        $value = $factory->Format(reservation: $this->reservation);
        $this->assertEquals('value1 value2', $value);
    }

    /**
     * @return array<string, array{0: bool, 1: bool, 2: string, 3: string}>
     *         can book for the owner, is an admin for the owner, then the
     *         label of the three placeholders and the label of the list
     */
    public static function attributePrivacyCases(): array
    {
        return [
            'another user' => [
                false,
                false,
                '||public',
                'fakeCustomAttribute3: public',
            ],
            'can book for the owner' => [
                true,
                false,
                'private||public',
                'fakeCustomAttribute1: private, fakeCustomAttribute3: public',
            ],
            'admin for the owner' => [
                true,
                true,
                'private|admin|public',
                'fakeCustomAttribute1: private, fakeCustomAttribute2: admin, fakeCustomAttribute3: public',
            ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('attributePrivacyCases')]
    public function testAttributePlaceholdersFollowThePrivateAndAdminOnlyRules(
        bool $canReserveFor,
        bool $isAdminFor,
        string $expectedValues,
        string $expectedList
    ): void {
        $private = new FakeCustomAttribute(id: self::PRIVATE_ATTRIBUTE_ID);
        $private->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Owner));
        $adminOnly = new FakeCustomAttribute(id: self::ADMIN_ONLY_ATTRIBUTE_ID, adminOnly: true);
        $public = new FakeCustomAttribute(id: self::PUBLIC_ATTRIBUTE_ID);
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [$private, $adminOnly, $public];

        $this->reservation->Attributes = new CustomAttributes();
        $this->reservation->Attributes->Add(self::PRIVATE_ATTRIBUTE_ID, 'private');
        $this->reservation->Attributes->Add(self::ADMIN_ONLY_ATTRIBUTE_ID, 'admin');
        $this->reservation->Attributes->Add(self::PUBLIC_ATTRIBUTE_ID, 'public');
        $this->reservation->OwnerId = self::OWNER_ID;
        // a participant, so that the label is not blanked for lack of resource permission
        $this->reservation->ParticipantIds = [$this->fakeUser->UserId];

        $authService = new FakeAuthorizationService();
        $authService->_CanReserveFor = $canReserveFor;
        $authService->_IsAdminFor = $isAdminFor;
        $factory = new SlotLabelFactory(
            user: $this->fakeUser,
            authorizationService: $authService,
            attributeRepository: $attributeRepository
        );

        $values = $factory->Format(reservation: $this->reservation, format: '{att1}|{att2}|{att3}');
        $list = $factory->Format(reservation: $this->reservation, format: '{reservationAttributes}');

        $this->assertSame($expectedValues, $values);
        $this->assertSame($expectedList, $list);
    }

    public function testAResourceAdminOfTheReservationsResourceSeesAnAdminOnlyValue(): void
    {
        $authService = new FakeAuthorizationService();
        $authService->_CanEditForResource = true;

        $this->assertSame('admin', $this->AdminOnlyValue(viewer: $this->fakeUser, authService: $authService));
    }

    public function testAnAdminOnlyValueIsHiddenFromAViewerWhoseAdminRightsAreStripped(): void
    {
        $authService = new FakeAuthorizationService();
        $authService->_CanReserveFor = true;
        $authService->_IsAdminFor = true;
        $authService->_CanEditForResource = true;

        $this->assertSame('', $this->AdminOnlyValue(viewer: $this->fakeUser->WithoutAdminPrivileges(), authService: $authService));
    }

    public function testAPrivateValueIsShownToWhoMayBookForTheOwner(): void
    {
        $private = new FakeCustomAttribute(id: self::PRIVATE_ATTRIBUTE_ID);
        $private->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Owner));
        $authService = new FakeAuthorizationService();
        $authService->_CanReserveFor = true;

        $this->assertSame('v', $this->AttributeValue(attribute: $private, viewer: $this->fakeUser, authService: $authService));
    }

    private function AdminOnlyValue(UserSession $viewer, IAuthorizationService $authService): string
    {
        return $this->AttributeValue(
            attribute: new FakeCustomAttribute(id: self::ADMIN_ONLY_ATTRIBUTE_ID, adminOnly: true),
            viewer: $viewer,
            authService: $authService,
            value: 'admin'
        );
    }

    /**
     * The {attN} label of the attribute's value, on a reservation owned by OWNER_ID
     * of resource 1 unless a test sets another.
     */
    private function AttributeValue(CustomAttribute $attribute, UserSession $viewer, IAuthorizationService $authService, string $value = 'v'): string
    {
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [$attribute];
        $this->reservation->Attributes = new CustomAttributes();
        $this->reservation->Attributes->Add($attribute->Id(), $value);
        $this->reservation->OwnerId = self::OWNER_ID;
        $this->reservation->ResourceId ??= 1;
        $this->reservation->ParticipantIds = [$viewer->UserId];
        $factory = new SlotLabelFactory(user: $viewer, authorizationService: $authService, attributeRepository: $attributeRepository);

        return $factory->Format(reservation: $this->reservation, format: '{att' . $attribute->Id() . '}');
    }

    public function testTheConfiguredAuthorizationPluginDecidesWhenNoServiceIsGiven(): void
    {
        // by the built-in rules an application admin sees a private value;
        // the plugin denies it
        $private = new FakeCustomAttribute(id: self::PRIVATE_ATTRIBUTE_ID);
        $private->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Owner));
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [$private];

        $this->reservation->Attributes = new CustomAttributes();
        $this->reservation->Attributes->Add(self::PRIVATE_ATTRIBUTE_ID, 'private');
        $this->reservation->OwnerId = self::OWNER_ID;
        $this->reservation->ParticipantIds = [$this->fakeUser->UserId];
        $this->fakeUser->IsAdmin = true;

        $plugin = new FakeAuthorizationService();
        $plugin->_CanReserveFor = false;
        $this->fakePluginManager->authorizationPlugin = $plugin;

        $factory = new SlotLabelFactory(user: $this->fakeUser, attributeRepository: $attributeRepository);

        $this->assertSame('[]', $factory->Format(reservation: $this->reservation, format: '[{att1}]'));
    }

    public function testAnAttributeThatIsNotDefinedAnyMoreIsNotShown(): void
    {
        $this->reservation->Attributes = new CustomAttributes();
        $this->reservation->Attributes->Add(self::PRIVATE_ATTRIBUTE_ID, 'value1');

        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [];
        $factory = new SlotLabelFactory(user: $this->fakeUser, attributeRepository: $attributeRepository);

        $this->assertSame('[]', $factory->Format(reservation: $this->reservation, format: '[{att1}]'));
    }

    public function testGetsAllAttributes()
    {
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [new FakeCustomAttribute(1), new FakeCustomAttribute(2)];
        $attributes = new CustomAttributes();
        $attributes->Add(1, '1');
        $attributes->Add(2, '2');

        $this->reservation->Attributes = $attributes;

        $this->SetConfig('{reservationAttributes}');
        $factory = new SlotLabelFactory(user: $this->fakeUser, attributeRepository: $attributeRepository);

        $this->assertEquals('fakeCustomAttribute1: 1, fakeCustomAttribute2: 2', $factory->Format($this->reservation));
    }

    public function testAnAttributeLimitedToUsersFollowsTheOwnerNotTheViewer(): void
    {
        $limited = new FakeCustomAttribute(id: 1);
        $limited->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [self::OWNER_ID])]));

        $this->assertSame('fakeCustomAttribute1: v', $this->AttributesLabel(attribute: $limited));

        $this->reservation->OwnerId = $this->fakeUser->UserId;
        $this->assertSame('', $this->AttributesLabel(attribute: $limited));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function attributeFormats(): array
    {
        return [
            'one value' => ['{att1}', 'v'],
            'the list of values' => ['{reservationAttributes}', 'fakeCustomAttribute1: v'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('attributeFormats')]
    public function testAnAttributeLimitedToResourcesFollowsTheBookedResource(string $format, string $shown): void
    {
        $limited = new FakeCustomAttribute(id: 1);
        $limited->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [5])]));
        $this->reservation->ResourceId = 5;

        $this->assertSame($shown, $this->AttributesLabel(attribute: $limited, format: $format));

        $this->reservation->ResourceId = 6;
        $this->assertSame('', $this->AttributesLabel(attribute: $limited, format: $format));
    }

    public function testATwoCaseAttributeAppliesOnlyWhereOneOfItsCasesApplies(): void
    {
        // resource type 3, or an owner in group 4
        $attribute = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: 'two cases',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Reservation,
            scope: new AttributeScope(cases: [
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [3])]),
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [4])]),
            ]),
        ));

        $this->reservation->ResourceTypeId = 3;
        $this->assertSame('two cases: v', $this->AttributesLabel(attribute: $attribute));

        $this->reservation->ResourceTypeId = 2;
        $this->reservation->WithOwnerGroupIds(ownerGroupIds: [4]);
        $this->assertSame('two cases: v', $this->AttributesLabel(attribute: $attribute));

        $this->reservation->WithOwnerGroupIds(ownerGroupIds: [5]);
        $this->assertSame('', $this->AttributesLabel(attribute: $attribute));
    }

    /**
     * The {reservationAttributes} (or another) label of the reservation, owned by OWNER_ID, with the value v.
     */
    private function AttributesLabel(CustomAttribute $attribute, string $format = '{reservationAttributes}'): string
    {
        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [$attribute];
        $this->reservation->Attributes = new CustomAttributes();
        $this->reservation->Attributes->Add($attribute->Id(), 'v');
        $this->reservation->OwnerId ??= self::OWNER_ID;
        $this->reservation->ParticipantIds = [$this->fakeUser->UserId];
        $factory = new SlotLabelFactory(user: $this->fakeUser, authorizationService: new FakeAuthorizationService(), attributeRepository: $attributeRepository);

        return $factory->Format(reservation: $this->reservation, format: $format);
    }

    public function testHidesUserDetails()
    {
        $this->SetConfig('{name}');
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_USER_DETAILS, 'true');
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_RESERVATION_DETAILS, 'false');

        $authService = new FakeAuthorizationService();
        $this->fakeUser->AdminGroups = [];
        $this->fakeUser->IsAdmin = false;
        $authService->_CanEditForResource = false;

        $factory = new SlotLabelFactory($this->fakeUser, $authService, new FakeAttributeRepository());

        $label = $factory->Format($this->reservation);

        $fullName = (string)$this->reservation->GetUserName();

        $this->assertStringNotContainsString($fullName, $label);
    }

    public function testHidesTheOwnersContactDetailsWithTheOwnersName(): void
    {
        $this->SetConfig('{name}|{email}|{phone}|{organization}|{position}|{participants}|{invitees}|{title}');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PRIVACY_HIDE_USER_DETAILS, value: 'true');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PRIVACY_HIDE_RESERVATION_DETAILS, value: 'false');
        $this->WithOwnerContactDetails();

        $label = $this->FactoryForAnotherUser()->Format(reservation: $this->reservation);

        $this->assertSame('Private|||||||some title', $label);
    }

    public function testACallerCanHideTheOwnerWhenThePrivacySettingDoesNot(): void
    {
        $this->SetConfig('{name}|{email}|{phone}|{title}');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PRIVACY_HIDE_USER_DETAILS, value: 'false');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PRIVACY_HIDE_RESERVATION_DETAILS, value: 'false');
        $this->WithOwnerContactDetails();
        $factory = $this->FactoryForAnotherUser();

        $shown = $factory->Format(reservation: $this->reservation);
        $hidden = $factory->Format(reservation: $this->reservation, hideUser: true);

        $this->assertSame('first last|myemail|myphone|some title', $shown);
        $this->assertSame('Private|||some title', $hidden);
    }

    private function WithOwnerContactDetails(): void
    {
        $this->reservation->OwnerEmailAddress = 'myemail';
        $this->reservation->OwnerPhone = 'myphone';
        $this->reservation->OwnerOrganization = 'myorg';
        $this->reservation->OwnerPosition = 'myposition';
        $this->reservation->ParticipantNames = ['p1'];
        $this->reservation->InviteeNames = ['i1'];
    }

    /**
     * A signed-in user who is not the owner, not an admin and has no rights
     * on the resource. The reservation in setUp has them as a participant, so
     * that the label is not blanked for lack of resource permission.
     */
    private function FactoryForAnotherUser(): SlotLabelFactory
    {
        $authService = new FakeAuthorizationService();
        $authService->_CanEditForResource = false;
        $this->fakeUser->AdminGroups = [];
        $this->fakeUser->IsAdmin = false;
        $this->reservation->ParticipantIds = [$this->fakeUser->UserId];

        return new SlotLabelFactory(
            user: $this->fakeUser,
            authorizationService: $authService,
            attributeRepository: new FakeAttributeRepository()
        );
    }

    public function testShowsUserDetailsIfCanEditResource()
    {
        $this->SetConfig('{name}');
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_USER_DETAILS, 'true');
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_RESERVATION_DETAILS, 'true');

        $authService = new FakeAuthorizationService();
        $this->fakeUser->AdminGroups = [];
        $this->fakeUser->IsAdmin = false;
        $authService->_CanEditForResource = true;

        $factory = new SlotLabelFactory($this->fakeUser, $authService, new FakeAttributeRepository());

        $label = $factory->Format($this->reservation);

        $fullName = (string)$this->reservation->GetUserName();

        $this->assertStringContainsString($fullName, $label);
    }

    public function testHidesReservationDetails()
    {
        $this->SetConfig('{name} {title}');
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_USER_DETAILS, 'false');
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_HIDE_RESERVATION_DETAILS, 'true');

        $authService = new FakeAuthorizationService();
        $this->reservation->WithOwnerGroupIds([1]);
        $this->fakeUser->AdminGroups = [$this->reservation->OwnerGroupIds()];
        $this->fakeUser->IsAdmin = false;
        $authService->_CanReserveFor = true;
        $authService->_CanEditForResource = false;

        $factory = new SlotLabelFactory($this->fakeUser, $authService, new FakeAttributeRepository());

        $label = $factory->Format($this->reservation);

        $this->assertEquals('', $label);
    }

    public function testAnonymousUserSeesLabelWhenPublicViewingIsAllowed()
    {
        $this->SetConfig('{name} - {title}');
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_VIEW_RESERVATIONS, 'true');

        $anonymousUser = new NullUserSession();
        $factory = new SlotLabelFactory($anonymousUser);

        $label = $factory->Format($this->reservation);

        $this->assertEquals('first last - some title', $label);
    }

    private function SetConfig($value)
    {
        $this->fakeConfig->SetKey(ConfigKeys::SCHEDULE_RESERVATION_LABEL, $value);
    }
}
