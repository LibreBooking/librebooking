<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationDeletePresenter.php');
require_once(ROOT_DIR . 'Pages/Ajax/ReservationDeletePage.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');

class ReservationDeletePresenterTest extends TestBase
{
    /**
     * @var UserSession
     */
    private $user;

    private IReservationDeletePage&\PHPUnit\Framework\MockObject\Stub $page;

    private IDeleteReservationPersistenceService&\PHPUnit\Framework\MockObject\Stub $persistenceService;

    private IReservationHandler&\PHPUnit\Framework\MockObject\Stub $handler;

    public function setUp(): void
    {
        parent::setup();

        $this->user = $this->fakeServer->UserSession;

        $this->persistenceService = $this->createStub(IDeleteReservationPersistenceService::class);
        $this->handler = $this->createStub(IReservationHandler::class);

        $this->page = $this->createStub(IReservationDeletePage::class);
    }

    private function CreatePresenter(
        ?IReservationDeletePage $page = null,
        ?IDeleteReservationPersistenceService $persistenceService = null,
        ?IReservationHandler $handler = null,
    ): ReservationDeletePresenter {
        return new ReservationDeletePresenter(
            page: $page ?? $this->page,
            persistenceService: $persistenceService ?? $this->persistenceService,
            handler: $handler ?? $this->handler,
            userSession: $this->user,
        );
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    public function testLoadsExistingReservationAndDeletesIt()
    {
        $referenceNumber = '109809';
        $seriesUpdateScope = SeriesUpdateScope::ThisInstance;
        $reason = 'reason';

        $expectedSeries = $this->createMock('ExistingReservationSeries');
        $page = $this->createMock(IReservationDeletePage::class);
        $persistenceService = $this->createMock(IDeleteReservationPersistenceService::class);

        $page->expects($this->once())
            ->method('GetReferenceNumber')
            ->willReturn($referenceNumber);

        $page->expects($this->once())
            ->method('GetSeriesUpdateScope')
            ->willReturn($seriesUpdateScope);

        $page->expects($this->once())
            ->method('GetReason')
            ->willReturn($reason);

        $persistenceService->expects($this->once())
            ->method('LoadByReferenceNumber')
            ->with($this->equalTo($referenceNumber))
            ->willReturn($expectedSeries);

        $expectedSeries->expects($this->once())
            ->method('Delete')
            ->with($this->equalTo($this->user), $this->equalTo($reason));

        $expectedSeries->expects($this->once())
            ->method('ApplyChangesTo')
            ->with($this->equalTo($seriesUpdateScope));

        $presenter = $this->CreatePresenter(page: $page, persistenceService: $persistenceService);
        $existingSeries = $presenter->BuildReservation();
    }

    public function testHandlingReservationCreationDelegatesToServicesForValidationAndPersistenceAndNotification()
    {
        $builder = new ExistingReservationSeriesBuilder();
        $series = $builder->Build();
        $instance = new Reservation($series, NullDateRange::Instance());
        $series->WithCurrentInstance($instance);

        $handler = $this->createMock(IReservationHandler::class);
        $handler->expects($this->once())
            ->method('Handle')
            ->with($this->equalTo($series), $this->equalTo($this->page))
            ->willReturn(true);


        $this->CreatePresenter(handler: $handler)->HandleReservation($series);
    }
}
