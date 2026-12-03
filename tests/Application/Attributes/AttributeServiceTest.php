<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

class AttributeServiceTest extends TestBase
{
    private const SELECTED_USER_ID = 9292;
    private const ADMIN_ONLY_ATTRIBUTE_ID = 1;
    private const PUBLIC_ATTRIBUTE_ID = 2;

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
            new AttributeEntityValue(1, 1, 'value1'),
            new AttributeEntityValue(2, 1, 'value2'),
            new AttributeEntityValue(3, 1, 'value3'),
            new AttributeEntityValue(4, 20, 'value20'),
        ];

        $this->attributeRepository->_CustomAttributes = $attributes;
        $this->attributeRepository->_EntityValues = $values;
        $attributeList = $this->attributeService->GetAttributes($category, $entityIds);

        $this->assertEquals([
            new LBAttribute($attributes[0], 'value1'),
            new LBAttribute($attributes[1], 'value2'),
            new LBAttribute($attributes[2], 'value3'),
            new LBAttribute($attributes[5], null),
        ], $attributeList->GetAttributes(1));
        $this->assertEquals([new LBAttribute($attributes[0], null), new LBAttribute($attributes[1], null), new LBAttribute($attributes[3], 'value20')], $attributeList->GetAttributes(20));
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
            new AttributeValue(1, 'value1'),
            new AttributeValue(2, 'value2'),
            new AttributeValue(3, 'value2'),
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

        $result = $this->attributeService->Validate(CustomAttributeCategory::RESERVATION, [new AttributeValue(1, ''), new AttributeValue(2, '')]);

        $this->assertFalse($result->IsValid());
        $this->assertEquals([Resources::GetInstance()->GetString('CustomAttributeRequired', 'required')], $result->Errors());
    }

    public function testWhenUserIsNotAdminButAttributeIsAdminOnly_ThenDoNotValidate()
    {
        $category = CustomAttributeCategory::RESERVATION;
        $isAdmin = false;

        $attributes = [new FakeCustomAttribute(1, true, false, null, true)];
        $values = [new AttributeValue(1, 'value1')];

        $this->attributeRepository->_CustomAttributes = $attributes;
        $this->attributeRepository->_EntityValues = [];

        $result = $this->attributeService->Validate($category, $values, null, false, $isAdmin);

        $this->assertTrue($result->IsValid());
    }

    public function testWhenUserIsAdminAndAttributeIsAdminOnly_ThenValidate()
    {
        $category = CustomAttributeCategory::RESERVATION;
        $isAdmin = true;

        $attributes = [new FakeCustomAttribute(1, true, false, null, true)];
        $values = [new AttributeValue(1, 'value1')];

        $this->attributeRepository->_CustomAttributes = $attributes;
        $this->attributeRepository->_EntityValues = [];

        $result = $this->attributeService->Validate($category, $values, null, false, $isAdmin);

        $this->assertFalse($result->IsValid());
    }

    public function testRemovesValuesOfAdminOnlyAttributes(): void
    {
        $this->attributeRepository->_CustomAttributes = [
            new FakeCustomAttribute(id: 1),
            new FakeCustomAttribute(id: 2, adminOnly: true),
        ];
        $allowed = new AttributeValue(1, 'mine');
        $unknown = new AttributeValue(3, 'unknown');

        $values = $this->attributeService->RemoveAdminOnlyValues(
            category: CustomAttributeCategory::USER,
            attributeValues: [$allowed, new AttributeValue('2', 'admin'), $unknown],
        );

        $this->assertSame([$allowed, $unknown], $values);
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

        $this->resourceService->_AllResources = [$resource1, $resource3];

        $unrestricted = new CustomAttribute(1, 'unrestricted', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);

        $forUser = new CustomAttribute(2, 'forUser', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forUser->WithSecondaryEntities(CustomAttributeCategory::USER, [$requestedUserId]);

        $notForUser = new CustomAttribute(3, 'notForUser', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $notForUser->WithSecondaryEntities(CustomAttributeCategory::USER, [100]);

        $forResource1 = new CustomAttribute(4, 'forResource1', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forResource1->WithSecondaryEntities(CustomAttributeCategory::RESOURCE, [$resourceId1]);

        $resource2IsNotAllowed = new CustomAttribute(5, 'forResource2', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $resource2IsNotAllowed->WithSecondaryEntities(CustomAttributeCategory::RESOURCE, [$resourceId2]);

        $forOtherResource = new CustomAttribute(6, 'forOtherResource', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forOtherResource->WithSecondaryEntities(CustomAttributeCategory::RESOURCE, [300]);

        $forResourceType1 = new CustomAttribute(7, 'forResourceType1', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forResourceType1->WithSecondaryEntities(CustomAttributeCategory::RESOURCE_TYPE, [$resourceTypeId1]);

        $forOtherResourceType = new CustomAttribute(8, 'forResourceType2', CustomAttributeTypes::CHECKBOX, CustomAttributeCategory::RESERVATION, null, false, null, 0);
        $forOtherResourceType->WithSecondaryEntities(CustomAttributeCategory::RESOURCE_TYPE, [$resourceTypeId2]);

        $this->attributeRepository->_CustomAttributes = [$unrestricted, $forUser, $notForUser, $forResource1, $resource2IsNotAllowed, $forOtherResource, $forResourceType1, $forOtherResourceType];

        /** @var LBAttribute[] $attributes */
        $attributes = $this->attributeService->GetReservationAttributes($this->fakeUser, new ReservationView(), $requestedUserId, [$resourceId1, $resourceId2, $resourceId3]);

        $this->assertEquals(4, count($attributes));
        $this->assertEquals($unrestricted->Id(), $attributes[0]->Id());
        $this->assertEquals($forUser->Id(), $attributes[1]->Id());
        $this->assertEquals($forResource1->Id(), $attributes[2]->Id());
        $this->assertEquals($forResourceType1->Id(), $attributes[3]->Id());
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
        $this->assertSame(self::ADMIN_ONLY_ATTRIBUTE_ID, $attributes[0]->Id());
        $this->assertNull($attributes[0]->Value());
        $this->assertSame(self::PUBLIC_ATTRIBUTE_ID, $attributes[1]->Id());
        $this->assertSame('open', $attributes[1]->Value());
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
        $this->assertSame('secret', $attributes[0]->Value());
        $this->assertSame('open', $attributes[1]->Value());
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
