<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Admin/namespace.php');

use LibreBooking\Application\Attribute\ReservationAttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\AttributeValue;
use LibreBooking\Domain\Attribute\AttributeCategory;

class ManageReservationsServiceTest extends TestBase
{
    /**
     * @var IReservationViewRepository|PHPUnit\Framework\MockObject\MockObject
     */
    private $reservationViewRepository;

    /**
     * @var IReservationAuthorization|PHPUnit\Framework\MockObject\MockObject
     */
    private $reservationAuthorization;

    /**
     * @var IReservationHandler|PHPUnit\Framework\MockObject\MockObject
     */
    private $reservationHandler;

    /**
     * @var IUpdateReservationPersistenceService|PHPUnit\Framework\MockObject\MockObject
     */
    private $persistenceService;

    /**
     * @var ManageReservationsService
     */
    private $service;

    /**
     * @var FakeReservationRepository
     */
    private $reservationRepository;

    private FakeAttributeService $attributeService;

    public function setUp(): void
    {
        parent::setup();

        $this->reservationViewRepository = $this->createMock('IReservationViewRepository');
        $this->reservationAuthorization = $this->createMock('IReservationAuthorization');
        $this->reservationHandler = $this->createMock('IReservationHandler');
        $this->persistenceService = $this->createMock('IUpdateReservationPersistenceService');
        $this->reservationRepository = new FakeReservationRepository();

        $this->attributeService = new FakeAttributeService();

        $this->service = new ManageReservationsService(
            reservationViewRepository: $this->reservationViewRepository,
            authorization: $this->reservationAuthorization,
            reservationHandler: $this->reservationHandler,
            persistenceService: $this->persistenceService,
            reservationRepository: $this->reservationRepository,
            attributeService: $this->attributeService,
            attributeAccess: new ReservationAttributeAccess(userRepository: new FakeUserRepository()),
        );
    }

    public function testLoadsFilteredResultsAndChecksAuthorizationAgainstPendingReservations()
    {
        $pageNumber = 1;
        $pageSize = 40;

        $filter = new ReservationFilter();

        $data = new PageableData();
        $this->reservationViewRepository->expects($this->once())
                ->method('GetList')
                ->with($pageNumber, $pageSize, null, null, $filter->GetFilter())
                ->willReturn($data);

        $actualData = $this->service->LoadFiltered($pageNumber, $pageSize, null, null, $filter, $this->fakeUser);

        $this->assertEquals($data, $actualData);
    }

    public function testLoadsReservationIfTheUserCanEdit()
    {
        $reservation = new ReservationView();
        $user = $this->fakeUser;
        $referenceNumber = 'rn';

        $this->reservationViewRepository->expects($this->once())
                    ->method('GetReservationForEditing')
                    ->with($this->equalTo($referenceNumber))
                    ->willReturn($reservation);

        $this->reservationAuthorization->expects($this->once())
                    ->method('CanEdit')
                    ->with($this->equalTo($reservation), $this->equalTo($user))
                    ->willReturn(true);

        $res = $this->service->LoadByReferenceNumber($referenceNumber, $user);

        $this->assertEquals($reservation, $res);
    }

    public function testUpdatesReservationAttributeIfTheUserCanEdit()
    {
        $referenceNumber = 'rn';
        $id = 111;
        $value = 'new attribute value';

        $user = $this->fakeUser;

        $resultCollector = new ManageReservationsUpdateAttributeResultCollector();

        $reservation = (new ExistingReservationSeriesBuilder())->Build();
        $reservation->UpdateBookedBy($user);
        $reservation->WithAttributeValues(values: AttributeValues::fromArray(values: [$id => $value]));

        $this->persistenceService->expects($this->once())
                    ->method('LoadByReferenceNumber')
                    ->with($this->equalTo($referenceNumber))
                    ->willReturn($reservation);

        $this->reservationHandler->expects($this->once())
                    ->method('Handle')
                    ->with($this->equalTo($reservation), $this->equalTo($resultCollector));

        $result = $this->service->UpdateAttribute($referenceNumber, $id, $value, $user);
    }

    public function testTheInlineEditChangesOnlyThatAttribute(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Reservation->value] = [
            FakeAttributeService::ReservationAttribute(id: 1),
            FakeAttributeService::ReservationAttribute(id: 2),
        ];
        $reservation = (new ExistingReservationSeriesBuilder())->Build();
        $reservation->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'old', 2 => 'kept']));
        $this->persistenceService->method('LoadByReferenceNumber')->willReturn($reservation);

        $this->service->UpdateAttribute('rn', 1, 'new', $this->fakeUser);

        $this->assertEquals(AttributeValues::fromArray(values: [1 => 'new', 2 => 'kept']), $reservation->AttributeValues());
        $this->assertEquals([
            new AttributeRemovedEvent(attribute: new AttributeValue(attributeId: 1, value: 'old'), series: $reservation),
            new AttributeAddedEvent(attribute: new AttributeValue(attributeId: 1, value: 'new'), series: $reservation),
        ], array_values(array_filter(
            array: $reservation->GetEvents(),
            callback: static fn (SeriesEvent $event): bool => $event instanceof AttributeAddedEvent || $event instanceof AttributeRemovedEvent,
        )));
    }

    public function testTheInlineEditReportsAValueItCannotApply(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Reservation->value] = [
            FakeAttributeService::ReservationAttribute(id: 1, editLevel: AttributeAccessLevel::Admin),
        ];
        $booker = new FakeUser(1);
        $booker->_IsResourceAdmin = false;
        $userRepository = new FakeUserRepository();
        $userRepository->_User = $booker;
        $service = new ManageReservationsService(
            reservationViewRepository: $this->reservationViewRepository,
            authorization: $this->reservationAuthorization,
            reservationHandler: $this->reservationHandler,
            persistenceService: $this->persistenceService,
            reservationRepository: $this->reservationRepository,
            attributeService: $this->attributeService,
            attributeAccess: new ReservationAttributeAccess(userRepository: $userRepository),
        );
        $reservation = (new ExistingReservationSeriesBuilder())->Build();
        $reservation->WithAttributeValues(values: AttributeValues::fromArray(values: [1 => 'set by an admin']));
        $this->persistenceService->method('LoadByReferenceNumber')->willReturn($reservation);
        $this->reservationHandler->expects($this->never())->method('Handle');

        $errors = $service->UpdateAttribute('rn', 1, 'changed', $this->fakeUser);

        $this->assertSame([Resources::GetInstance()->GetString(key: 'CustomAttributeInvalid', args: 'attribute 1')], $errors);
        $this->assertSame('set by an admin', $reservation->GetAttributeValue(1));
    }

    public function testUnsafeDeleteDeletesInstance()
    {
        $id = 123;
        $series = new TestHelperExistingReservationSeries();
        $this->reservationRepository->_Series = $series;

        $this->service->UnsafeDelete($id, $this->fakeUser);

        $this->assertTrue($series->_WasDeleted);
        $this->assertEquals($series, $this->reservationRepository->_LastDeleted);
    }
}
