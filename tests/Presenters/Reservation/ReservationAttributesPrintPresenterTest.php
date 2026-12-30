<?php

declare(strict_types=1);

use PHPUnit\Framework\MockObject\MockObject;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeValue;

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationAttributesPrintPresenter.php');

class ReservationAttributesPrintPresenterTest extends TestBase
{
    private const REFERENCE_NUMBER = 'abc123';
    private const ATTRIBUTE_ID = 1;
    private const STORED_OWNER_ID = 999;

    private IReservationAttributesPrintPage&MockObject $page;

    private IAttributeRepository&MockObject $attributeRepository;

    private FakePrivacyFilter $privacyFilter;

    private FakeReservationViewRepository $reservationRepository;

    private FakeReservationVisibility $reservationVisibility;

    private ReservationAttributesPrintPresenter $presenter;

    public function setUp(): void
    {
        parent::setUp();

        $this->fakeConfig->SetKey(configDef: ConfigKeys::PRIVACY_VIEW_RESERVATIONS, value: true);

        $this->page = $this->createMock(IReservationAttributesPrintPage::class);
        $this->page->method('GetRequestedReferenceNumber')->willReturn(self::REFERENCE_NUMBER);
        $this->page->method('GetRequestedResourceIds')->willReturn([]);

        $this->attributeRepository = $this->createMock(IAttributeRepository::class);
        $authorizationService = new FakeAuthorizationService();
        $attributeService = new AttributeService(attributeRepository: $this->attributeRepository);
        $attributeService->SetAuthorizationService(authorizationService: $authorizationService);

        $this->privacyFilter = new FakePrivacyFilter();
        $this->privacyFilter->_CanViewDetails = true;
        $this->reservationRepository = new FakeReservationViewRepository();
        $this->reservationVisibility = new FakeReservationVisibility();

        $this->presenter = new ReservationAttributesPrintPresenter(
            page: $this->page,
            attributeService: $attributeService,
            authorizationService: $authorizationService,
            privacyFilter: $this->privacyFilter,
            reservationViewRepository: $this->reservationRepository,
            reservationVisibility: $this->reservationVisibility,
            reservationAuthorization: $this->createMock(IReservationAuthorization::class),
        );
    }

    public function testLoadsAttributeValuesForAUserWhoMayViewTheReservation(): void
    {
        $this->attributeRepository->method('GetByCategory')
            ->willReturn([new FakeCustomAttribute(id: self::ATTRIBUTE_ID)]);
        $this->reservationRepository->_ReservationView->AddAttribute(
            attribute: new AttributeValue(attributeId: self::ATTRIBUTE_ID, value: 'secret value')
        );

        $this->page->expects($this->once())
            ->method('SetAttributes')
            ->with($this->callback(
                fn (array $attributes): bool => count(value: $attributes) === 1 && $attributes[0]['value'] === 'secret value'
            ));

        $this->presenter->PageLoad(userSession: $this->fakeUser);
    }

    public function testAnExistingReservationIsCheckedAgainstItsStoredOwner(): void
    {
        // the request names the viewer as the owner
        $this->page->method('GetRequestedUserId')->willReturn($this->fakeUser->UserId);
        $this->reservationRepository->_ReservationView->OwnerId = self::STORED_OWNER_ID;

        $privateAttribute = new FakeCustomAttribute(id: self::ATTRIBUTE_ID);
        $privateAttribute->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Owner));
        $this->attributeRepository->method('GetByCategory')->willReturn([$privateAttribute]);

        $this->page->expects($this->once())->method('SetAttributes')->with($this->identicalTo([]));

        $this->presenter->PageLoad(userSession: $this->fakeUser);

        $this->assertSame(self::STORED_OWNER_ID, $this->privacyFilter->_LastViewDetailsOwnerId);
    }

    public function testLoadsNothingForAUserWhoMayNotViewTheReservation(): void
    {
        // the privacy settings alone would show the values
        $this->reservationVisibility->_CanView = false;
        $this->attributeRepository->expects($this->never())->method('GetByCategory');

        $this->page->expects($this->once())->method('SetAttributes')->with($this->identicalTo([]));

        $this->presenter->PageLoad(userSession: $this->fakeUser);

        $this->assertSame($this->reservationRepository->_ReservationView, $this->reservationVisibility->_LastReservation);
        $this->assertSame($this->fakeUser, $this->reservationVisibility->_LastUser);
    }
}
