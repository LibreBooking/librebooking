<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValue;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class AttributeServiceTest extends TestBase
{
    private const SELECTED_USER_ID = 9292;
    private const ADMIN_ONLY_ATTRIBUTE_ID = 1;
    private const PUBLIC_ATTRIBUTE_ID = 2;
    private const REQUIRED_ATTRIBUTE_ID = 60;
    private const REQUIRED_ATTRIBUTE_LABEL = 'Required';
    private const FIRST_SORT_ORDER = 0;
    private const POSITIVE_INTEGER_REGEX = '/^[1-9]\d*$/';

    private ReservationView $reservationView;

    /**
     * @var AttributeService
     */
    public $attributeService;

    /**
     * @var FakeAttributeRepository
     */
    public $attributeRepository;

    /**
     * @var FakeAuthorizationService
     */
    public $authorizationService;

    /**
     * @var FakeResourceService
     */
    public $resourceService;

    public function setUp(): void
    {
        parent::setup();

        //		$this->attributeRepository = $this->createMock('IAttributeRepository');

        $this->attributeRepository = new FakeAttributeRepository();
        $this->authorizationService = new FakeAuthorizationService();
        $this->resourceService = new FakeResourceService();

        $this->attributeService = new AttributeService($this->attributeRepository);
        $this->attributeService->SetAuthorizationService($this->authorizationService);
        $this->attributeService->SetResourceService($this->resourceService);
    }

    public function testGetsAttributeValuesForEntitiesInCategory()
    {
        $category = CustomAttributeCategory::RESERVATION;
        $entityIds = [1, 5, 10, 15, 20];

        $attributes = [
            new TestCustomAttribute(1, 'label1'),
            new TestCustomAttribute(2, 'label2'),
            new TestCustomAttribute(3, 'label3', 1),
            new TestCustomAttribute(4, 'label4', 20),
            new TestCustomAttribute(5, 'label5', 99),
            new TestCustomAttribute(6, 'label6', 1),
        ];

        $values = [
            1 => AttributeValues::fromArray(values: [1 => 'value1', 2 => 'value2', 3 => 'value3']),
            20 => AttributeValues::fromArray(values: [4 => 'value20']),
        ];

        $this->attributeRepository->_CustomAttributes = $attributes;
        $this->attributeRepository->_EntityValues = $values;
        $attributeList = $this->attributeService->GetAttributes($category, $entityIds);

        $this->assertEquals([
            ['definition' => $attributes[0], 'value' => 'value1'],
            ['definition' => $attributes[1], 'value' => 'value2'],
            ['definition' => $attributes[2], 'value' => 'value3'],
            ['definition' => $attributes[5], 'value' => null],
        ], $attributeList->GetAttributes(entityId: 1, viewer: AccessContext::nobody()));
        $this->assertEquals([['definition' => $attributes[0], 'value' => null], ['definition' => $attributes[1], 'value' => null], ['definition' => $attributes[3], 'value' => 'value20']], $attributeList->GetAttributes(entityId: 20, viewer: AccessContext::nobody()));
        $this->assertEquals(['label1', 'label2', 'label3', 'label4', 'label5', 'label6'], $attributeList->GetLabels());
    }

    public function testValidatesValuesAgainstDefinitions()
    {
        $entityId = 4;
        $category = CustomAttributeCategory::RESERVATION;

        $attributes = [
            new FakeCustomAttribute(1, true, false),
            new FakeCustomAttribute(2, false, true),
            new FakeCustomAttribute(3, true, false, $entityId),
            new FakeCustomAttribute(4, false, false, 5)];

        $values = [
            1 => 'value1',
            2 => 'value2',
            3 => 'value2',
        ];

        $this->attributeRepository->_CustomAttributes = $attributes;
        $this->attributeRepository->_EntityValues = [];

        $result = $this->attributeService->Validate($category, $values, $entityId);

        $this->assertFalse($result->IsValid());
        $this->assertEquals(3, count($result->Errors()));
    }

    public function testOptionalAttributeWithRegexCanBeLeftEmpty()
    {
        $optional = new CustomAttribute(1, 'optional', CustomAttributeTypes::SINGLE_LINE_TEXTBOX, CustomAttributeCategory::RESERVATION, '/^\\d+$/', false, null, 0);
        $required = new CustomAttribute(2, 'required', CustomAttributeTypes::SINGLE_LINE_TEXTBOX, CustomAttributeCategory::RESERVATION, '/^\\d+$/', true, null, 0);
        $this->attributeRepository->_CustomAttributes = [$optional, $required];

        $result = $this->attributeService->Validate(CustomAttributeCategory::RESERVATION, [1 => '', 2 => '']);

        $this->assertFalse($result->IsValid());
        $this->assertEquals([Resources::GetInstance()->GetString('CustomAttributeRequired', 'required')], $result->Errors());
    }

    /**
     * Only an administrator may leave a required value empty; '0' is not empty.
     *
     * @return array<string, array{bool}>
     */
    public static function skipEmptyFlags(): array
    {
        return [
            'admin' => [true],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('skipEmptyFlags')]
    public function testZeroIsRejectedWhenItIsNotAPossibleValue(bool $isAdmin): void
    {
        $result = $this->validateRequiredAttribute(
            attribute: self::requiredAttribute(type: CustomAttributeTypes::SELECT_LIST, possibleValues: 'red,green'),
            value: '0',
            isAdmin: $isAdmin
        );

        $this->assertFalse($result->IsValid());
        $this->assertSame([self::invalidMessage()], $result->Errors());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('skipEmptyFlags')]
    public function testZeroIsRejectedWhenItDoesNotMatchTheRegex(bool $isAdmin): void
    {
        $result = $this->validateRequiredAttribute(
            attribute: self::requiredAttribute(
                type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
                regex: self::POSITIVE_INTEGER_REGEX
            ),
            value: '0',
            isAdmin: $isAdmin
        );

        $this->assertFalse($result->IsValid());
        $this->assertSame([self::invalidMessage()], $result->Errors());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('skipEmptyFlags')]
    public function testZeroIsAcceptedWhenItIsAPossibleValue(bool $isAdmin): void
    {
        $result = $this->validateRequiredAttribute(
            attribute: self::requiredAttribute(type: CustomAttributeTypes::SELECT_LIST, possibleValues: '0,1,2'),
            value: '0',
            isAdmin: $isAdmin
        );

        $this->assertTrue($result->IsValid());
        $this->assertSame([], $result->Errors());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('skipEmptyFlags')]
    public function testZeroIsAcceptedForACheckbox(bool $isAdmin): void
    {
        $result = $this->validateRequiredAttribute(
            attribute: self::requiredAttribute(type: CustomAttributeTypes::CHECKBOX),
            value: '0',
            isAdmin: $isAdmin
        );

        $this->assertTrue($result->IsValid());
        $this->assertSame([], $result->Errors());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('skipEmptyFlags')]
    public function testEmptyRequiredValueIsStillSkipped(bool $isAdmin): void
    {
        $result = $this->validateRequiredAttribute(
            attribute: self::requiredAttribute(type: CustomAttributeTypes::SELECT_LIST, possibleValues: 'red,green'),
            value: ' ',
            isAdmin: $isAdmin
        );

        $this->assertTrue($result->IsValid());
        $this->assertSame([], $result->Errors());
    }

    /**
     * @param CustomAttribute $attribute The only attribute defined for users.
     * @param string $value The value submitted for that attribute.
     * @param bool $isAdmin Whether an administrator submits the value.
     */
    private function validateRequiredAttribute(
        CustomAttribute $attribute,
        string $value,
        bool $isAdmin
    ): AttributeServiceValidationResult {
        $this->attributeRepository->_CustomAttributes = [$attribute];

        return $this->attributeService->Validate(
            category: CustomAttributeCategory::USER,
            attributeValues: [self::REQUIRED_ATTRIBUTE_ID => $value],
            entityIds: [],
            isAdmin: $isAdmin
        );
    }

    /**
     * @param int $type One of the CustomAttributeTypes constants.
     * @param string|null $regex The pattern a value must match, or null for none.
     * @param string|null $possibleValues The comma separated choices, or null for none.
     */
    private static function requiredAttribute(
        int $type,
        ?string $regex = null,
        ?string $possibleValues = null
    ): CustomAttribute {
        return new CustomAttribute(
            id: self::REQUIRED_ATTRIBUTE_ID,
            label: self::REQUIRED_ATTRIBUTE_LABEL,
            type: $type,
            category: CustomAttributeCategory::USER,
            regex: $regex,
            required: true,
            possibleValues: $possibleValues,
            sortOrder: self::FIRST_SORT_ORDER
        );
    }

    private static function invalidMessage(): string
    {
        return Resources::GetInstance()->GetString(
            key: 'CustomAttributeInvalid',
            args: self::REQUIRED_ATTRIBUTE_LABEL
        );
    }

    public function testWhenUserIsNotAdminButAttributeIsAdminOnly_ThenDoNotValidate()
    {
        $category = CustomAttributeCategory::RESERVATION;
        $isAdmin = false;

        $attributes = [new FakeCustomAttribute(1, true, false, null, true)];
        $values = [1 => 'value1'];

        $this->attributeRepository->_CustomAttributes = $attributes;
        $this->attributeRepository->_EntityValues = [];

        $result = $this->attributeService->Validate(category: $category, attributeValues: $values, entityIds: null, isAdmin: $isAdmin);

        $this->assertTrue($result->IsValid());
    }

    public function testWhenUserIsAdminAndAttributeIsAdminOnly_ThenValidate()
    {
        $category = CustomAttributeCategory::RESERVATION;
        $isAdmin = true;

        $attributes = [new FakeCustomAttribute(1, true, false, null, true)];
        $values = [1 => 'value1'];

        $this->attributeRepository->_CustomAttributes = $attributes;
        $this->attributeRepository->_EntityValues = [];

        $result = $this->attributeService->Validate(category: $category, attributeValues: $values, entityIds: null, isAdmin: $isAdmin);

        $this->assertFalse($result->IsValid());
    }

    public function testAnOptionalSelectAcceptsOnlyItsOptions(): void
    {
        $this->attributeRepository->_CustomAttributes = [$this->colour()];

        $result = $this->attributeService->Validate(
            category: CustomAttributeCategory::USER,
            attributeValues: [1 => 'green'],
        );

        $this->assertFalse($result->IsValid());
        $this->assertSame([Resources::GetInstance()->GetString(key: 'CustomAttributeInvalid', args: 'Colour')], $result->Errors());
        $this->assertCount(1, $result->InvalidAttributes());
        $this->assertSame('Colour', $result->InvalidAttributes()[0]->Attribute->Label());

        $result = $this->attributeService->Validate(
            category: CustomAttributeCategory::USER,
            attributeValues: [1 => 'red'],
        );

        $this->assertTrue($result->IsValid());
    }

    public function testADateMustParse(): void
    {
        $this->attributeRepository->_CustomAttributes = [
            new CustomAttribute(id: 1, label: 'Due', type: CustomAttributeTypes::DATETIME, category: CustomAttributeCategory::USER, regex: null, required: false, possibleValues: null, sortOrder: 0),
        ];

        $invalid = $this->attributeService->Validate(
            category: CustomAttributeCategory::USER,
            attributeValues: [1 => 'tomorrow'],
        );
        $valid = $this->attributeService->Validate(
            category: CustomAttributeCategory::USER,
            attributeValues: [1 => '2026-12-15 14:30'],
        );

        $this->assertFalse($invalid->IsValid());
        $this->assertSame([Resources::GetInstance()->GetString(key: 'CustomAttributeInvalid', args: 'Due')], $invalid->Errors());
        $this->assertTrue($valid->IsValid());
    }

    public function testAnUnchangedStoredValueOfAUserIsKept(): void
    {
        // an admin removed "purple" from the options after user 5 chose it
        $this->attributeRepository->_CustomAttributes = [$this->colour()];
        $this->attributeRepository->_EntityValues = [5 => AttributeValues::fromArray(values: [1 => 'purple'])];

        $unchanged = $this->attributeService->Validate(category: CustomAttributeCategory::USER, attributeValues: [1 => 'purple'], entityIds: 5);
        $changed = $this->attributeService->Validate(category: CustomAttributeCategory::USER, attributeValues: [1 => 'green'], entityIds: 5);

        $this->assertTrue($unchanged->isValid());
        $this->assertFalse($changed->isValid());
    }

    public function testAnAttributeLimitedToIdsDoesNotApplyToANewEntity(): void
    {
        $this->attributeRepository->_CustomAttributes = [
            new CustomAttribute(id: 1, label: 'Badge', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::USER, regex: null, required: true, possibleValues: null, sortOrder: 0, entityIds: [5]),
        ];

        $forNewEntity = $this->attributeService->Validate(category: CustomAttributeCategory::USER, attributeValues: [], entityIds: []);
        $forEntity5 = $this->attributeService->Validate(category: CustomAttributeCategory::USER, attributeValues: [], entityIds: [5]);

        $this->assertTrue($forNewEntity->IsValid());
        $this->assertFalse($forEntity5->IsValid());
    }

    public function testAResourceIsCheckedAgainstItsTypeAndSchedule(): void
    {
        $this->attributeRepository->_CustomAttributes = [
            FakeAttributeService::ResourceSelectLimitedTo(id: 1, dimension: ScopeDimension::Schedule, entityId: 3),
            FakeAttributeService::ResourceSelectLimitedTo(id: 2, dimension: ScopeDimension::ResourceType, entityId: 2),
        ];
        $resource = BookableResource::CreateNew(resourceName: 'room', scheduleId: 3);
        $resource->SetResourceId(7);
        $resource->SetResourceTypeId(2);
        $resourceRepository = $this->createMock(IResourceRepository::class);
        $resourceRepository->method('LoadById')->with(7)->willReturn($resource);
        $service = new AttributeService(attributeRepository: $this->attributeRepository, resourceRepository: $resourceRepository);

        $result = $service->Validate(
            category: CustomAttributeCategory::RESOURCE,
            attributeValues: [1 => 'c', 2 => 'c'],
            entityIds: 7,
            isAdmin: true,
        );

        $this->assertCount(2, $result->Errors());
    }

    public function testAnAdminMayLeaveARequiredValueEmpty(): void
    {
        $this->attributeRepository->_CustomAttributes = [
            new CustomAttribute(id: 1, label: 'Badge', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::USER, regex: null, required: true, possibleValues: null, sortOrder: 0),
        ];

        $result = $this->attributeService->Validate(
            category: CustomAttributeCategory::USER,
            attributeValues: [],
            entityIds: 5,
            isAdmin: true,
        );

        $this->assertTrue($result->IsValid());
    }

    public function testCheckUsesTheSubjectAndAccess(): void
    {
        $required = new CustomAttribute(id: 1, label: 'Cost centre', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::RESERVATION, regex: null, required: true, possibleValues: null, sortOrder: 0);
        $required->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [4])]));
        $this->attributeRepository->_CustomAttributes = [$required];
        $access = AccessContext::owner();

        $otherResource = $this->attributeService->Check(
            category: CustomAttributeCategory::RESERVATION,
            subject: AttributeSubject::forReservation(ownerId: 1, resourceIds: [3], resourceTypeIds: [], scheduleIds: [1]),
            access: $access,
            submitted: SubmittedAttributeValues::fromArray(values: []),
        );
        $limitedResource = $this->attributeService->Check(
            category: CustomAttributeCategory::RESERVATION,
            subject: AttributeSubject::forReservation(ownerId: 1, resourceIds: [4], resourceTypeIds: [], scheduleIds: [1]),
            access: $access,
            submitted: SubmittedAttributeValues::fromArray(values: []),
        );

        $this->assertTrue($otherResource->IsValid());
        $this->assertFalse($limitedResource->IsValid());
        $this->assertSame([Resources::GetInstance()->GetString(key: 'CustomAttributeRequired', args: 'Cost centre')], $limitedResource->Errors());
    }

    private function colour(): CustomAttribute
    {
        return new CustomAttribute(id: 1, label: 'Colour', type: CustomAttributeTypes::SELECT_LIST, category: CustomAttributeCategory::USER, regex: null, required: false, possibleValues: 'red,blue', sortOrder: 0);
    }

    public function testApplyEditLoadsTheDefinitions(): void
    {
        $repository = $this->createMock(IAttributeRepository::class);
        $repository->expects($this->once())
            ->method('GetByCategory')
            ->with(CustomAttributeCategory::USER)
            ->willReturn([$this->colour()]);
        $service = new AttributeService(attributeRepository: $repository);

        $values = $service->ApplyEdit(
            category: CustomAttributeCategory::USER,
            subject: AttributeSubject::forUser(userId: 5),
            access: AccessContext::owner(),
            stored: AttributeValues::fromArray(values: [1 => 'red', 9 => 'unknown']),
            submitted: SubmittedAttributeValues::fromArray(values: [1 => 'blue', 9 => 'ignored']),
        );

        $this->assertSame([1 => 'blue', 9 => 'unknown'], array_map(callback: static fn (AttributeValue $value): string => $value->value, array: $values->all()));
    }
    public function testGetsAttributesForReservationUserAndResources()
    {
        $this->authorizationService->_CanReserveFor = false;
        $this->fakeUser->IsAdmin = false;
        $requestedUserId = 1;
        $resourceId1 = 10;
        $resourceId2 = 20;
        $resourceId3 = 30;

        $resourceTypeId1 = 100;
        $resourceTypeId2 = 200;

        $resource1 = new TestResourceDto($resourceId1);
        $resource2 = new TestResourceDto($resourceId2);
        $resource3 = new TestResourceDto(id: $resourceId3, resourceTypeId: $resourceTypeId1);

        // the owner may not book resource 2: a new reservation cannot be
        // saved with it, so a requested id does not show its attributes
        $this->resourceService->_AllResources = [$resource1, $resource3];
        $resourceRepository = $this->createStub(IResourceRepository::class);
        $resourceRepository->method('LoadById')->willReturnCallback(static fn ($id): BookableResource => new FakeBookableResource($id));
        $this->attributeService = new AttributeService(attributeRepository: $this->attributeRepository, resourceRepository: $resourceRepository);
        $this->attributeService->SetAuthorizationService($this->authorizationService);
        $this->attributeService->SetResourceService($this->resourceService);

        $unrestricted = new CustomAttribute(1, 'unrestricted', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);

        $forUser = new CustomAttribute(2, 'forUser', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forUser->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [$requestedUserId])]));

        $notForUser = new CustomAttribute(3, 'notForUser', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $notForUser->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [100])]));

        $forResource1 = new CustomAttribute(4, 'forResource1', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forResource1->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [$resourceId1])]));

        $forResource2 = new CustomAttribute(5, 'forResource2', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forResource2->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [$resourceId2])]));

        $forOtherResource = new CustomAttribute(6, 'forOtherResource', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forOtherResource->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [300])]));

        $forResourceType1 = new CustomAttribute(7, 'forResourceType1', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forResourceType1->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [$resourceTypeId1])]));

        $forOtherResourceType = new CustomAttribute(8, 'forResourceType2', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forOtherResourceType->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [$resourceTypeId2])]));

        $this->attributeRepository->_CustomAttributes = [$unrestricted, $forUser, $notForUser, $forResource1, $forResource2, $forOtherResource, $forResourceType1, $forOtherResourceType];

        /** @var list<array{definition: CustomAttribute, value: ?string}> $attributes */
        $attributes = $this->attributeService->GetReservationAttributes($this->fakeUser, new ReservationView(), $requestedUserId, [$resourceId1, $resourceId2, $resourceId3]);

        $this->assertEquals(4, count($attributes));
        $this->assertEquals($unrestricted->Id(), $attributes[0]['definition']->Id());
        $this->assertEquals($forUser->Id(), $attributes[1]['definition']->Id());
        $this->assertEquals($forResource1->Id(), $attributes[2]['definition']->Id());
        $this->assertEquals($forResourceType1->Id(), $attributes[3]['definition']->Id());

        // a stored reservation that has resource 2: the save applies its attributes, so the form shows them
        $stored = new ReservationView();
        $stored->ReferenceNumber = 'ref';
        $stored->OwnerId = $requestedUserId;
        $existing = $this->attributeService->GetReservationAttributes($this->fakeUser, $stored, $requestedUserId, [$resourceId1, $resourceId2, $resourceId3]);
        $this->assertContains($forResource2->Id(), array_map(callback: static fn (array $attribute): int => $attribute['definition']->Id(), array: $existing));
    }

    public function testANewReservationShowsOnlyUnscopedAttributes(): void
    {
        $limited = new FakeCustomAttribute(id: 2);
        $limited->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [10])]));
        $this->attributeRepository->_CustomAttributes = [new FakeCustomAttribute(id: 1), $limited];
        $this->resourceService->_AllResources = [new TestResourceDto(10)];

        $attributes = $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: 0,
            requestedResourceIds: []
        );

        $this->assertCount(1, $attributes);
        $this->assertSame(1, $attributes[0]['definition']->Id());
    }

    public function testAResourceConditionNeedsARequestedResourceTheUserMayBook(): void
    {
        $limited = new FakeCustomAttribute(id: 1);
        $limited->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [1, 2])]));
        $this->attributeRepository->_CustomAttributes = [$limited];
        // resource 1 is requested but not bookable, resource 2 is bookable but not requested
        $this->resourceService->_AllResources = [new TestResourceDto(2)];

        $this->assertCount(0, $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: 0,
            requestedResourceIds: [1]
        ));
        $this->assertCount(1, $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: 0,
            requestedResourceIds: [2]
        ));
    }

    public function testAScheduleConditionMatchesTheBookedResourcesSchedule(): void
    {
        $this->attributeRepository->_CustomAttributes = [CustomAttribute::FromDefinition(
            definition: new AttributeDefinition(
                id: 1,
                label: 'forSchedule',
                type: AttributeType::SingleLineText,
                category: AttributeCategory::Reservation,
                scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Schedule, ids: [9])])
            )
        )];

        $this->resourceService->_AllResources = [new TestResourceDto(id: 10, scheduleId: 9)];
        $this->assertCount(1, $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: 0,
            requestedResourceIds: [10]
        ));

        $this->resourceService->_AllResources = [new TestResourceDto(id: 10, scheduleId: 8)];
        $this->attributeService = new AttributeService($this->attributeRepository);
        $this->attributeService->SetAuthorizationService($this->authorizationService);
        $this->attributeService->SetResourceService($this->resourceService);
        $this->assertCount(0, $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: 0,
            requestedResourceIds: [10]
        ));
    }

    public function testAStoredValueIsOnlyFilledInWhenTheOwnersRulesShowIt(): void
    {
        // The owner edits their own reservation and selects a user they are
        // a group admin of. The form shows the admin only field for that
        // user, but not the value stored for the owner.
        $this->StoredReservationOfTheCurrentUser();
        $this->AdminOnlyFor(userId: self::SELECTED_USER_ID);

        $attributes = $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: $this->reservationView,
            requestedUserId: self::SELECTED_USER_ID
        );

        $this->assertCount(2, $attributes);
        $this->assertSame(self::ADMIN_ONLY_ATTRIBUTE_ID, $attributes[0]['definition']->Id());
        $this->assertNull($attributes[0]['value']);
        $this->assertSame(self::PUBLIC_ATTRIBUTE_ID, $attributes[1]['definition']->Id());
        $this->assertSame('open', $attributes[1]['value']);
    }

    public function testAStoredValueIsFilledInWhenTheOwnersRulesShowItToo(): void
    {
        $this->StoredReservationOfTheCurrentUser();
        $this->authorizationService->_IsAdminFor = true;

        $attributes = $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: $this->reservationView,
            requestedUserId: self::SELECTED_USER_ID
        );

        $this->assertCount(2, $attributes);
        $this->assertSame('secret', $attributes[0]['value']);
        $this->assertSame('open', $attributes[1]['value']);
    }

    public function testAResourceAdminSeesAdminAttributesOfItsResource(): void
    {
        $this->attributeRepository->_CustomAttributes = [$this->AdminLevelReservationAttribute()];
        $this->resourceService->_AllResources = [new TestResourceDto(id: 1), new TestResourceDto(id: 2)];
        $this->ResourceAdminOf(resourceIds: [1]);

        $attributes = $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: 0,
            requestedResourceIds: [1]
        );

        $this->assertCount(1, $attributes);
        $this->assertSame(1, $attributes[0]['definition']->Id());
    }

    public function testAResourceAdminOfAnotherResourceDoesNotSeeThem(): void
    {
        $this->attributeRepository->_CustomAttributes = [$this->AdminLevelReservationAttribute()];
        $this->resourceService->_AllResources = [new TestResourceDto(id: 1), new TestResourceDto(id: 2)];
        $this->ResourceAdminOf(resourceIds: [2]);

        $this->assertCount(0, $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: 0,
            requestedResourceIds: [1]
        ));
    }

    public function testTheFormDecidesAdminFromEveryRequestedResourceAsTheSaveDoes(): void
    {
        // the save checks every booked resource, also one the booker may not book
        $resourceRepository = $this->createStub(IResourceRepository::class);
        $resourceRepository->method('LoadById')->willReturnCallback(static fn ($id): BookableResource => new FakeBookableResource($id));
        $this->attributeService = new AttributeService(attributeRepository: $this->attributeRepository, resourceRepository: $resourceRepository);
        $this->attributeService->SetResourceService($this->resourceService);
        $this->attributeRepository->_CustomAttributes = [$this->AdminLevelReservationAttribute()];
        $this->resourceService->_AllResources = [new TestResourceDto(id: 1)];
        $this->ResourceAdminOf(resourceIds: [2]);

        $this->assertCount(1, $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: 0,
            requestedResourceIds: [1, 2]
        ));
    }

    public function testAnAttributeTheBookerMaySeeButNotChangeIsReadOnly(): void
    {
        $editable = new FakeCustomAttribute(id: 1);
        $adminChanges = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 2,
            label: 'set by admins',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Reservation,
            required: true,
            access: new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: AttributeAccessLevel::Admin),
        ));
        $this->attributeRepository->_CustomAttributes = [$editable, $adminChanges];

        $attributes = $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: $this->fakeUser->UserId
        );

        $this->assertSame([false, true], array_column(array: $attributes, column_key: 'readonly'));
    }

    public function testABookerWithStrippedAdminRightsDoesNotSeeThem(): void
    {
        // the resource display books with a session whose admin rights are
        // stripped; saving treats that booker as no admin, so the form does
        $this->attributeRepository->_CustomAttributes = [$this->AdminLevelReservationAttribute()];
        $this->resourceService->_AllResources = [new TestResourceDto(id: 1)];
        $this->authorizationService->_IsAdminFor = true;
        $this->authorizationService->_CanEditForResource = true;

        $this->assertCount(0, $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser->WithoutAdminPrivileges(),
            reservationView: new ReservationView(),
            requestedUserId: 0,
            requestedResourceIds: [1]
        ));
    }

    public function testAScheduleAdminOfTheResourcesScheduleSeesThem(): void
    {
        $scheduleAdminGroupId = 7;
        $user = new User();
        $user->WithGroups(groups: [new UserGroup(groupId: $scheduleAdminGroupId, groupName: 'schedule admins', roleLevel: RoleLevel::SCHEDULE_ADMIN)]);
        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->method('LoadById')->willReturn($user);
        $this->attributeService->SetAuthorizationService(authorizationService: new AuthorizationService(userRepository: $userRepository));
        $this->fakeUser->IsResourceAdmin = false;
        $this->fakeUser->IsScheduleAdmin = true;

        $this->attributeRepository->_CustomAttributes = [$this->AdminLevelReservationAttribute()];
        $this->resourceService->_AllResources = [new TestResourceDto(id: 1, scheduleAdminGroupId: $scheduleAdminGroupId)];

        $this->assertCount(1, $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: 0,
            requestedResourceIds: [1]
        ));
    }

    public function testTheBookingFormUsesTheRequestedOwnersGroups(): void
    {
        $this->attributeRepository->_CustomAttributes = [$this->GroupAttribute(category: AttributeCategory::Reservation, groupId: 7)];
        $this->WithGroups(groupIds: [1 => [8], 2 => [7]]);
        $reservation = new ReservationView();
        $reservation->OwnerId = 1;

        $forOwner = $this->attributeService->GetReservationAttributes(userSession: $this->fakeUser, reservationView: $reservation, requestedUserId: 0);
        $forRequestedUser = $this->attributeService->GetReservationAttributes(userSession: $this->fakeUser, reservationView: $reservation, requestedUserId: 2);

        $this->assertSame([], $forOwner);
        $this->assertCount(1, $forRequestedUser);
    }

    public function testAnExistingReservationIsShownWithItsOwnersGroupsToWhoMayNotSaveIt(): void
    {
        $this->attributeRepository->_CustomAttributes = [$this->GroupAttribute(category: AttributeCategory::Reservation, groupId: 7)];
        $this->WithGroups(groupIds: [2 => [7]]);
        // a participant: neither the owner nor someone who may book for the owner
        $this->authorizationService->_CanReserveFor = false;
        $reservation = new ReservationView();
        $reservation->ReferenceNumber = 'ref';
        $reservation->OwnerId = 2;

        $attributes = $this->attributeService->GetReservationAttributes(userSession: $this->fakeUser, reservationView: $reservation);

        $this->assertCount(1, $attributes);
        $this->assertSame([], $this->attributeService->GetReservationAttributes(userSession: $this->fakeUser, reservationView: new ReservationView()), 'a new reservation');
    }

    public function testATwoCaseReservationAttributeAppliesOnlyWhereOneOfItsCasesApplies(): void
    {
        // resource 10, or an owner in group 7
        $this->attributeRepository->_CustomAttributes = [CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: 'two cases',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Reservation,
            scope: new AttributeScope(cases: [
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [10])]),
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [7])]),
            ]),
        ))];
        $this->WithGroups(groupIds: [1 => [8], 2 => [7]]);
        $this->resourceService->_AllResources = [new TestResourceDto(10), new TestResourceDto(11)];

        $attributes = fn (int $userId, int $resourceId): array => $this->attributeService->GetReservationAttributes(
            userSession: $this->fakeUser,
            reservationView: new ReservationView(),
            requestedUserId: $userId,
            requestedResourceIds: [$resourceId]
        );

        $this->assertCount(1, $attributes(1, 10));
        $this->assertCount(1, $attributes(2, 11));
        $this->assertSame([], $attributes(1, 11));
    }

    public function testGroupsAreLoadedPerUser(): void
    {
        $required = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: 'members of 7',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            required: true,
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [7])]),
        ));
        $this->attributeRepository->_CustomAttributes = [$required];
        $userRepository = $this->WithGroups(groupIds: [5 => [7], 6 => [8]]);
        // a guard against loading the groups again for every check: once per user
        $userRepository->expects($this->exactly(2))->method('LoadGroups');

        $this->assertFalse($this->attributeService->Validate(category: CustomAttributeCategory::USER, attributeValues: [], entityIds: [5])->IsValid());
        $this->assertTrue($this->attributeService->Validate(category: CustomAttributeCategory::USER, attributeValues: [], entityIds: [6])->IsValid());
        $this->assertFalse($this->attributeService->Validate(category: CustomAttributeCategory::USER, attributeValues: [], entityIds: [5])->IsValid());
        $this->assertTrue($this->attributeService->Validate(category: CustomAttributeCategory::USER, attributeValues: [], entityIds: [])->IsValid());
    }

    public function testANewUserIsCheckedAgainstTheAttributesOfTheDefaultGroups(): void
    {
        $this->attributeRepository->_CustomAttributes = [CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: 'default group',
            type: AttributeType::Select,
            category: AttributeCategory::User,
            options: ['a', 'b'],
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [7])]),
        ))];
        $groupRepository = new FakeGroupViewRepository();
        $groupRepository->_AddGroup(new GroupItemView(groupId: 7, groupName: 'default', adminGroupName: null, isDefault: 1));
        $groupRepository->_AddGroup(new GroupItemView(groupId: 8, groupName: 'other', adminGroupName: null, isDefault: 0));
        $service = new AttributeService(attributeRepository: $this->attributeRepository, groupRepository: $groupRepository);
        $invalid = [1 => 'c'];

        $this->assertFalse($service->Validate(category: CustomAttributeCategory::USER, attributeValues: $invalid, entityIds: null)->IsValid());
        $this->assertFalse($service->Validate(category: CustomAttributeCategory::USER, attributeValues: $invalid)->IsValid());
        $this->assertEquals(AttributeSubject::forUser(userId: null, groupIds: [9, 7]), $service->NewUserSubject(groupIds: [9]));
    }

    /**
     * A new service whose users are in these groups.
     *
     * @param array<int, int[]> $groupIds by user id
     */
    private function WithGroups(array $groupIds): IUserRepository&\PHPUnit\Framework\MockObject\MockObject
    {
        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->method('LoadGroups')->willReturnCallback(
            static fn ($userId): array => array_map(callback: static fn (int $id): UserGroup => new UserGroup(groupId: $id, groupName: "group {$id}"), array: $groupIds[$userId] ?? [])
        );
        $this->attributeService = new AttributeService(attributeRepository: $this->attributeRepository, userRepository: $userRepository);
        $this->authorizationService->_CanReserveFor = true;
        $this->attributeService->SetAuthorizationService($this->authorizationService);
        $this->attributeService->SetResourceService($this->resourceService);

        return $userRepository;
    }

    private function GroupAttribute(AttributeCategory $category, int $groupId): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 1,
            label: "group {$groupId}",
            type: AttributeType::SingleLineText,
            category: $category,
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [$groupId])]),
        ));
    }

    private function AdminLevelReservationAttribute(): CustomAttribute
    {
        return CustomAttribute::FromDefinition(
            definition: new AttributeDefinition(
                id: 1,
                label: 'adminOnly',
                type: AttributeType::SingleLineText,
                category: AttributeCategory::Reservation,
                access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin)
            )
        );
    }

    /**
     * The current user is not an admin for any user, and edits only these resources.
     *
     * @param int[] $resourceIds
     */
    private function ResourceAdminOf(array $resourceIds): void
    {
        $authorizationService = $this->createMock(IAuthorizationService::class);
        $authorizationService->method('CanReserveFor')->willReturn(true);
        $authorizationService->method('IsAdminFor')->willReturn(false);
        $authorizationService->method('CanEditForResource')->willReturnCallback(
            static fn (UserSession $userSession, IResource $resource): bool => in_array(needle: $resource->GetId(), haystack: $resourceIds)
        );
        $this->attributeService->SetAuthorizationService(authorizationService: $authorizationService);
    }

    private function StoredReservationOfTheCurrentUser(): void
    {
        $this->attributeRepository->_CustomAttributes = [
            new FakeCustomAttribute(id: self::ADMIN_ONLY_ATTRIBUTE_ID, adminOnly: true),
            new FakeCustomAttribute(id: self::PUBLIC_ATTRIBUTE_ID),
        ];

        $this->reservationView = new ReservationView();
        $this->reservationView->ReferenceNumber = 'abc';
        $this->reservationView->OwnerId = $this->fakeUser->UserId;
        $this->reservationView->AddAttribute(
            attribute: new AttributeValue(attributeId: self::ADMIN_ONLY_ATTRIBUTE_ID, value: 'secret')
        );
        $this->reservationView->AddAttribute(
            attribute: new AttributeValue(attributeId: self::PUBLIC_ATTRIBUTE_ID, value: 'open')
        );
    }

    /**
     * The current user is an admin for this user and for nobody else.
     */
    private function AdminOnlyFor(int $userId): void
    {
        $authorizationService = $this->createMock(IAuthorizationService::class);
        $authorizationService->method('CanReserveFor')->willReturn(true);
        $authorizationService->method('IsAdminFor')->willReturnCallback(
            fn (UserSession $userSession, $otherUserId): bool => $otherUserId == $userId
        );
        $this->attributeService->SetAuthorizationService(authorizationService: $authorizationService);
    }
}
