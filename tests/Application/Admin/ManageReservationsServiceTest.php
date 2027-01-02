<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Admin/namespace.php');

class ManageReservationsServiceTest extends TestBase
{
    private IReservationViewRepository&\PHPUnit\Framework\MockObject\Stub $reservationViewRepository;

    private IReservationAuthorization&\PHPUnit\Framework\MockObject\Stub $reservationAuthorization;

    private IReservationHandler&\PHPUnit\Framework\MockObject\Stub $reservationHandler;

    private IUpdateReservationPersistenceService&\PHPUnit\Framework\MockObject\Stub $persistenceService;

    /**
     * @var ManageReservationsService
     */
    private $service;

    /**
     * @var FakeReservationRepository
     */
    private $reservationRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->reservationViewRepository = $this->createStub('IReservationViewRepository');
        $this->reservationAuthorization = $this->createStub('IReservationAuthorization');
        $this->reservationHandler = $this->createStub('IReservationHandler');
        $this->persistenceService = $this->createStub('IUpdateReservationPersistenceService');
        $this->reservationRepository = new FakeReservationRepository();

        $this->service = $this->createService();
    }

    private function createService(
        ?IReservationViewRepository $reservationViewRepository = null,
        ?IReservationAuthorization $reservationAuthorization = null,
        ?IReservationHandler $reservationHandler = null,
        ?IUpdateReservationPersistenceService $persistenceService = null
    ): ManageReservationsService {
        return new ManageReservationsService(
            reservationViewRepository: $reservationViewRepository ?? $this->reservationViewRepository,
            authorization: $reservationAuthorization ?? $this->reservationAuthorization,
            reservationHandler: $reservationHandler ?? $this->reservationHandler,
            persistenceService: $persistenceService ?? $this->persistenceService,
            reservationRepository: $this->reservationRepository
        );
    }

    public function testLoadsFilteredResultsAndChecksAuthorizationAgainstPendingReservations()
    {
        $pageNumber = 1;
        $pageSize = 40;

        $filter = new ReservationFilter();

        $data = new PageableData();
        $reservationViewRepository = $this->createMock('IReservationViewRepository');
        $reservationViewRepository->expects($this->once())
                ->method('GetList')
                ->with($pageNumber, $pageSize, null, null, $filter->GetFilter())
                ->willReturn($data);
        $service = $this->createService(reservationViewRepository: $reservationViewRepository);

        $actualData = $service->LoadFiltered($pageNumber, $pageSize, null, null, $filter, $this->fakeUser);

        $this->assertEquals($data, $actualData);
    }

    public function testLoadsReservationIfTheUserCanEdit()
    {
        $reservation = new ReservationView();
        $user = $this->fakeUser;
        $referenceNumber = 'rn';

        $reservationViewRepository = $this->createMock('IReservationViewRepository');
        $reservationViewRepository->expects($this->once())
                    ->method('GetReservationForEditing')
                    ->with($this->equalTo($referenceNumber))
                    ->willReturn($reservation);

        $reservationAuthorization = $this->createMock('IReservationAuthorization');
        $reservationAuthorization->expects($this->once())
                    ->method('CanEdit')
                    ->with($this->equalTo($reservation), $this->equalTo($user))
                    ->willReturn(true);

        $service = $this->createService(
            reservationViewRepository: $reservationViewRepository,
            reservationAuthorization: $reservationAuthorization
        );

        $res = $service->LoadByReferenceNumber($referenceNumber, $user);

        $this->assertEquals($reservation, $res);
    }

    public function testUpdatesReservationAttributeIfTheUserCanEdit()
    {
        $referenceNumber = 'rn';
        $id = 111;
        $value = 'new attribute value';

        $user = $this->fakeUser;

        $resultCollector = new ManageReservationsUpdateAttributeResultCollector();

        $reservation = new ExistingReservationSeries();
        $reservation->UpdateBookedBy($user);
        $reservation->AddAttributeValue(new AttributeValue($id, $value));

        $persistenceService = $this->createMock('IUpdateReservationPersistenceService');
        $persistenceService->expects($this->once())
                    ->method('LoadByReferenceNumber')
                    ->with($this->equalTo($referenceNumber))
                    ->willReturn($reservation);

        $reservationHandler = $this->createMock('IReservationHandler');
        $reservationHandler->expects($this->once())
                    ->method('Handle')
                    ->with($this->equalTo($reservation), $this->equalTo($resultCollector));

        $service = $this->createService(
            reservationHandler: $reservationHandler,
            persistenceService: $persistenceService
        );

        $result = $service->UpdateAttribute($referenceNumber, $id, $value, $user);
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
