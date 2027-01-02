<?php

declare(strict_types=1);

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationAttributesPrintPresenter.php');

class ReservationAttributesPrintPresenterTest extends TestBase
{
    private const REFERENCE_NUMBER = 'abc123';
    private const ATTRIBUTE_ID = 1;
    private const STORED_OWNER_ID = 999;

    private IReservationAttributesPrintPage&MockObject $page;

    private IAttributeRepository&Stub $attributeRepository;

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

        $this->attributeRepository = $this->createStub(IAttributeRepository::class);

        $this->privacyFilter = new FakePrivacyFilter();
        $this->privacyFilter->_CanViewDetails = true;
        $this->reservationRepository = new FakeReservationViewRepository();
        $this->reservationVisibility = new FakeReservationVisibility();

        $this->presenter = $this->createPresenter();
    }

    private function createPresenter(?IAttributeRepository $attributeRepository = null): ReservationAttributesPrintPresenter
    {
        $authorizationService = new FakeAuthorizationService();
        $attributeService = new AttributeService(
            attributeRepository: $attributeRepository ?? $this->attributeRepository
        );
        $attributeService->SetAuthorizationService(authorizationService: $authorizationService);

        return new ReservationAttributesPrintPresenter(
            page: $this->page,
            attributeService: $attributeService,
            authorizationService: $authorizationService,
            privacyFilter: $this->privacyFilter,
            reservationViewRepository: $this->reservationRepository,
            reservationVisibility: $this->reservationVisibility,
            reservationAuthorization: $this->createStub(IReservationAuthorization::class),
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
                fn (array $attributes): bool => count(value: $attributes) === 1 && $attributes[0]->Value() === 'secret value'
            ));

        $this->presenter->PageLoad(userSession: $this->fakeUser);
    }

    public function testAnExistingReservationIsCheckedAgainstItsStoredOwner(): void
    {
        // the request names the viewer as the owner
        $this->page->method('GetRequestedUserId')->willReturn($this->fakeUser->UserId);
        $this->reservationRepository->_ReservationView->OwnerId = self::STORED_OWNER_ID;

        $privateAttribute = new FakeCustomAttribute(id: self::ATTRIBUTE_ID);
        $privateAttribute->WithIsPrivate(isPrivate: true);
        $this->attributeRepository->method('GetByCategory')->willReturn([$privateAttribute]);

        $this->page->expects($this->once())->method('SetAttributes')->with($this->identicalTo([]));

        $this->presenter->PageLoad(userSession: $this->fakeUser);

        $this->assertSame(self::STORED_OWNER_ID, $this->privacyFilter->_LastViewDetailsOwnerId);
    }

    public function testLoadsNothingForAUserWhoMayNotViewTheReservation(): void
    {
        // the privacy settings alone would show the values
        $this->reservationVisibility->_CanView = false;
        $attributeRepository = $this->createMock(IAttributeRepository::class);
        $attributeRepository->expects($this->never())->method('GetByCategory');

        $this->page->expects($this->once())->method('SetAttributes')->with($this->identicalTo([]));

        $this->createPresenter(attributeRepository: $attributeRepository)->PageLoad(userSession: $this->fakeUser);

        $this->assertSame($this->reservationRepository->_ReservationView, $this->reservationVisibility->_LastReservation);
        $this->assertSame($this->fakeUser, $this->reservationVisibility->_LastUser);
    }
}
