<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeValue;

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationAttributesPresenter.php');

use LibreBooking\Domain\Attribute\AttributeCategory;

class ReservationAttributesPresenterTest extends TestBase
{
    private const STORED_OWNER_ID = 999;
    private const REQUESTED_USER_ID = 9292;
    private const REQUESTED_RESOURCE_ID = 7;
    private const PRIVATE_ATTRIBUTE_ID = 1;
    private const PUBLIC_ATTRIBUTE_ID = 2;

    // Intentionally concrete service in setUp(), not a PHPUnit mock.
    private IAttributeService $attributeService;

    /**
     * @var FakeAuthorizationService
     */
    private $authorizationService;

    /**
     * @var FakeReservationAttributesPage
     */
    private $page;

    /**
     * @var FakePrivacyFilter
     */
    private $privacyFilter;

    /**
     * @var FakeReservationViewRepository
     */
    private $reservationRepository;

    /**
     * @var ReservationAttributesPresenter
     */
    private $presenter;

    private IAttributeRepository&\PHPUnit\Framework\MockObject\MockObject $attributeRepository;

    private FakeReservationVisibility $reservationVisibility;

    private IReservationAuthorization&\PHPUnit\Framework\MockObject\MockObject $reservationAuthorization;

    public function setUp(): void
    {
        parent::setup();

        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_VIEW_RESERVATIONS, true);
        $this->page = new FakeReservationAttributesPage();

        $this->attributeRepository = $this->createMock('IAttributeRepository');
        $this->attributeService = new AttributeService($this->attributeRepository);
        $this->authorizationService = new FakeAuthorizationService();
        $this->attributeService->SetAuthorizationService($this->authorizationService);
        $this->privacyFilter = new FakePrivacyFilter();
        $this->reservationRepository = new FakeReservationViewRepository();
        $this->reservationVisibility = new FakeReservationVisibility();
        $this->reservationAuthorization = $this->createMock(IReservationAuthorization::class);

        $this->presenter = new ReservationAttributesPresenter(
            page: $this->page,
            attributeService: $this->attributeService,
            authorizationService: $this->authorizationService,
            privacyFilter: $this->privacyFilter,
            reservationViewRepository: $this->reservationRepository,
            reservationVisibility: $this->reservationVisibility,
            reservationAuthorization: $this->reservationAuthorization,
        );

        $this->privacyFilter->_CanViewDetails = true;
    }

    /**
     * @return array<string, array{0: bool, 1: bool, 2: int, 3: int[]}>
     *         can book for the owner, can edit the reservation, then the user
     *         and the resources the attributes are loaded for
     */
    public static function attributeSelectionCases(): array
    {
        return [
            'can book for the owner' => [true, true, self::REQUESTED_USER_ID, [self::REQUESTED_RESOURCE_ID]],
            'can only edit, as a resource admin' => [false, true, self::STORED_OWNER_ID, [self::REQUESTED_RESOURCE_ID]],
            'can book for the owner but no longer edit' => [true, false, self::STORED_OWNER_ID, []],
            'can only view' => [false, false, self::STORED_OWNER_ID, []],
        ];
    }

    /**
     * @param int[] $expectedResourceIds
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('attributeSelectionCases')]
    public function testTheRequestOnlySelectsAttributesForSomeoneWhoMayChangeTheReservation(
        bool $canReserveForOwner,
        bool $canEdit,
        int $expectedUserId,
        array $expectedResourceIds
    ): void {
        // the edit form asks again when the owner or the resources are changed
        $this->page->_RequestedReferenceNumber = 'something';
        $this->page->_RequestedUserId = self::REQUESTED_USER_ID;
        $this->page->_RequestedResourceIds = [self::REQUESTED_RESOURCE_ID];
        $this->reservationRepository->_ReservationView->OwnerId = self::STORED_OWNER_ID;
        $this->authorizationService->_CanReserveFor = $canReserveForOwner;
        $this->reservationAuthorization->method('CanEdit')->willReturn($canEdit);

        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->once())
            ->method('GetReservationAttributes')
            ->with(
                $this->identicalTo($this->fakeUser),
                $this->identicalTo($this->reservationRepository->_ReservationView),
                $this->identicalTo($expectedUserId),
                $this->identicalTo($expectedResourceIds)
            )
            ->willReturn([]);

        $presenter = new ReservationAttributesPresenter(
            page: $this->page,
            attributeService: $attributeService,
            authorizationService: $this->authorizationService,
            privacyFilter: $this->privacyFilter,
            reservationViewRepository: $this->reservationRepository,
            reservationVisibility: $this->reservationVisibility,
            reservationAuthorization: $this->reservationAuthorization,
        );

        $presenter->PageLoad(userSession: $this->fakeUser);
    }

    public function testForSecondaryUserAttributes_ShowIfTheCurrentUserCanBookForRequestedUser()
    {
        $requestedUserId = 9292;

        $attributeWithoutSecondaryEntity = new FakeCustomAttribute(1);
        $attributeWithSecondaryEntityOfRequestedUser = new FakeCustomAttribute(2);
        $attributeWithSecondaryEntityOfRequestedUser->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [$requestedUserId])]));

        $attributeWithSecondaryEntityOfAnotherUser = new FakeCustomAttribute(3);
        $attributeWithSecondaryEntityOfAnotherUser->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [1212])]));

        $attributes = [
            $attributeWithoutSecondaryEntity,
            $attributeWithSecondaryEntityOfRequestedUser,
            $attributeWithSecondaryEntityOfAnotherUser,
        ];

        $this->authorizationService->_CanReserveFor = true;

        $this->attributeRepository->expects($this->once())
                               ->method('GetByCategory')
                               ->with($this->equalTo(AttributeCategory::Reservation->value))
                               ->willReturn($attributes);

        $this->page->_RequestedUserId = $requestedUserId;

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertCount(2, $this->page->_Attributes);
        $this->assertEquals($attributeWithoutSecondaryEntity->Id(), $this->page->_Attributes[0]['definition']->Id());
        $this->assertEquals($attributeWithSecondaryEntityOfRequestedUser->Id(), $this->page->_Attributes[1]['definition']->Id());
    }

    public function testForSecondaryUserAttributes_DoNotShowIfTheCurrentUserCanBookForRequestedUser()
    {
        $requestedUserId = 9292;

        $attributeWithoutSecondaryEntity = new FakeCustomAttribute(1);
        $attributeWithSecondaryEntityOfRequestedUser = new FakeCustomAttribute(2);
        $attributeWithSecondaryEntityOfRequestedUser->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [$requestedUserId])]));

        $attributes = [
            $attributeWithoutSecondaryEntity,
            $attributeWithSecondaryEntityOfRequestedUser
        ];

        $this->authorizationService->_CanReserveFor = false;

        $this->attributeRepository->expects($this->once())
                               ->method('GetByCategory')
                               ->with($this->equalTo(AttributeCategory::Reservation->value))
                               ->willReturn($attributes);

        $this->page->_RequestedUserId = $requestedUserId;

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertCount(1, $this->page->_Attributes);
        $this->assertEquals($attributeWithoutSecondaryEntity->Id(), $this->page->_Attributes[0]['definition']->Id());
    }

    public function testWhenExistingReservationIsRequested_ThenLoadValuesForAttributes()
    {
        $requestedRefNum = '8882';

        $attributes = [
            new FakeCustomAttribute(1),
            new FakeCustomAttribute(2),
        ];

        $this->attributeRepository->expects($this->once())
                                       ->method('GetByCategory')
                                       ->with($this->equalTo(AttributeCategory::Reservation->value))
                                       ->willReturn($attributes);

        $this->reservationRepository->_ReservationView->AddAttribute(new AttributeValue(1, 'value1'));
        $this->reservationRepository->_ReservationView->AddAttribute(new AttributeValue(2, 'value2'));

        $this->page->_RequestedReferenceNumber = $requestedRefNum;

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertCount(2, $this->page->_Attributes);
        $this->assertEquals(1, $this->page->_Attributes[0]['definition']->Id());
        $this->assertEquals(2, $this->page->_Attributes[1]['definition']->Id());

        $this->assertEquals('value1', $this->page->_Attributes[0]['value']);
        $this->assertEquals('value2', $this->page->_Attributes[1]['value']);
    }

    public function testIfCannotViewDetails_ThenDoNotAddAnyAttributes()
    {
        $this->page->_RequestedReferenceNumber = 'something';

        $this->privacyFilter->_CanViewDetails = false;

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertCount(0, $this->page->_Attributes);
    }

    public function testIfTheUserMayNotViewTheReservation_ThenDoNotAddAnyAttributes(): void
    {
        $this->page->_RequestedReferenceNumber = 'something';
        // the privacy settings alone would show the values
        $this->privacyFilter->_CanViewDetails = true;
        $this->reservationVisibility->_CanView = false;
        $this->attributeRepository->expects($this->never())->method('GetByCategory');

        $this->presenter->PageLoad(userSession: $this->fakeUser);

        $this->assertSame($this->reservationRepository->_ReservationView, $this->reservationVisibility->_LastReservation);
        $this->assertSame($this->fakeUser, $this->reservationVisibility->_LastUser);
        $this->assertCount(0, $this->page->_Attributes);
    }

    public function testAnExistingReservationIsCheckedAgainstItsStoredOwner(): void
    {
        $this->page->_RequestedReferenceNumber = 'something';
        // the request names the viewer as the owner
        $this->page->_RequestedUserId = $this->fakeUser->UserId;
        $this->reservationRepository->_ReservationView->OwnerId = self::STORED_OWNER_ID;
        $this->authorizationService->_CanReserveFor = false;

        $privateAttribute = new FakeCustomAttribute(id: self::PRIVATE_ATTRIBUTE_ID);
        $privateAttribute->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Owner));
        $this->attributeRepository->method('GetByCategory')
            ->willReturn([$privateAttribute, new FakeCustomAttribute(id: self::PUBLIC_ATTRIBUTE_ID)]);

        $this->presenter->PageLoad(userSession: $this->fakeUser);

        $this->assertSame(self::STORED_OWNER_ID, $this->privacyFilter->_LastViewDetailsOwnerId);
        $this->assertCount(1, $this->page->_Attributes);
        $this->assertSame(self::PUBLIC_ATTRIBUTE_ID, $this->page->_Attributes[0]['definition']->Id());
    }

    public function testSomeoneWhoCanBookForTheOwnerMayAskForAnotherUsersAttributes(): void
    {
        // the edit form asks again when the owner is changed
        $this->page->_RequestedReferenceNumber = 'something';
        $this->page->_RequestedUserId = self::REQUESTED_USER_ID;
        $this->reservationRepository->_ReservationView->OwnerId = self::STORED_OWNER_ID;
        $this->authorizationService->_CanReserveFor = true;
        $this->reservationAuthorization->method('CanEdit')->willReturn(true);

        $attributeOfRequestedUser = new FakeCustomAttribute(id: self::PRIVATE_ATTRIBUTE_ID);
        $attributeOfRequestedUser->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [self::REQUESTED_USER_ID])]));
        $this->attributeRepository->method('GetByCategory')->willReturn([$attributeOfRequestedUser]);

        $this->presenter->PageLoad(userSession: $this->fakeUser);

        $this->assertSame(self::STORED_OWNER_ID, $this->privacyFilter->_LastViewDetailsOwnerId);
        $this->assertCount(1, $this->page->_Attributes);
    }

    public function testANewReservationIsNotCheckedForVisibility(): void
    {
        // no reference number: the form for a new reservation
        $this->reservationVisibility->_CanView = false;
        $this->attributeRepository->method('GetByCategory')->willReturn([new FakeCustomAttribute(id: 1)]);

        $this->presenter->PageLoad(userSession: $this->fakeUser);

        $this->assertNull($this->reservationVisibility->_LastReservation);
        $this->assertCount(1, $this->page->_Attributes);
    }

    public function testIfTheAttributeIsPrivate_AndTheCurrentUserIsNotTheOwnerOrAdmin_ThenDoNotAddTheAttributes()
    {
        $this->page->_RequestedReferenceNumber = 'something';

        $privateAttribute = new FakeCustomAttribute(1);
        $privateAttribute->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Owner));

        $attributes = [
            $privateAttribute,
            new FakeCustomAttribute(2),
        ];

        $this->attributeRepository->expects($this->once())
                                       ->method('GetByCategory')
                                       ->with($this->equalTo(AttributeCategory::Reservation->value))
                                       ->willReturn($attributes);

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertCount(1, $this->page->_Attributes);
    }

    public function testIfTheAttributeIsPrivate_AndTheCurrentUserCanReserveForRequestedUser_ThenAddTheAttributes()
    {
        $this->page->_RequestedReferenceNumber = 'something';
        $this->reservationRepository->_ReservationView->OwnerId = self::STORED_OWNER_ID;

        $this->authorizationService->_CanReserveFor = true;

        $privateAttribute = new FakeCustomAttribute(1);
        $privateAttribute->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Owner));

        $attributes = [
            $privateAttribute,
            new FakeCustomAttribute(2),
        ];

        $this->attributeRepository->expects($this->once())
                                       ->method('GetByCategory')
                                       ->with($this->equalTo(AttributeCategory::Reservation->value))
                                       ->willReturn($attributes);

        $this->presenter->PageLoad($this->fakeUser);

        $this->assertCount(2, $this->page->_Attributes);
    }
}

class FakeReservationAttributesPage implements IReservationAttributesPage
{
    /**
     * @var list<array{definition: CustomAttribute, value: ?string}>
     */
    public $_Attributes;

    /**
     * @var int
     */
    public $_RequestedUserId;

    /**
     * @var string
     */
    public $_RequestedReferenceNumber;

    /**
     * @return int
     */
    public function GetRequestedUserId()
    {
        return $this->_RequestedUserId;
    }

    /**
     * @param list<array{definition: CustomAttribute, value: ?string}> $attributes
     */
    public function SetAttributes($attributes)
    {
        $this->_Attributes = $attributes;
    }

    /**
     * @return string
     */
    public function GetRequestedReferenceNumber()
    {
        return $this->_RequestedReferenceNumber;
    }

    /**
     * @var int[]
     */
    public $_RequestedResourceIds = [];

    /**
     * @return int[]
     */
    public function GetRequestedResourceIds()
    {
        return $this->_RequestedResourceIds;
    }
}
