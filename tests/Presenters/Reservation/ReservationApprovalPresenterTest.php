<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Ajax/ReservationApprovalPage.php');
require_once(ROOT_DIR . 'Presenters/Reservation/ReservationApprovalPresenter.php');

class ReservationApprovalPresenterTest extends TestBase
{
    /**
     * @var IReservationApprovalPage|PHPUnit\Framework\MockObject\MockObject
     */
    private $page;

    private IUpdateReservationPersistenceService&\PHPUnit\Framework\MockObject\Stub $persistence;

    /**
     * @var IReservationHandler|PHPUnit\Framework\MockObject\MockObject
     */
    private $handler;

    private IReservationAuthorization&\PHPUnit\Framework\MockObject\Stub $auth;

    /**
     * @var ReservationApprovalPresenter
     */
    private $presenter;

    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createMock('IReservationApprovalPage');
        $this->persistence = $this->createStub(IUpdateReservationPersistenceService::class);
        $this->handler = $this->createMock('IReservationHandler');
        $this->auth = $this->createStub(IReservationAuthorization::class);

        $this->presenter = $this->CreatePresenter();
    }

    private function CreatePresenter(
        ?IUpdateReservationPersistenceService $persistence = null,
        ?IReservationAuthorization $auth = null,
    ): ReservationApprovalPresenter {
        return new ReservationApprovalPresenter(
            page: $this->page,
            persistenceService: $persistence ?? $this->persistence,
            handler: $this->handler,
            authorizationService: $auth ?? $this->auth,
            userSession: $this->fakeUser,
        );
    }

    public function testLoadAndApprovesReservationSendingNotifications()
    {
        $referenceNumber = 'rn';

        $builder = new ExistingReservationSeriesBuilder();
        $reservation = $builder->Build();

        $this->page->expects($this->once())
            ->method('GetReferenceNumber')
            ->willReturn($referenceNumber);

        $persistence = $this->createMock(IUpdateReservationPersistenceService::class);
        $persistence->expects($this->once())
            ->method('LoadByReferenceNumber')
            ->with($this->equalTo($referenceNumber))
            ->willReturn($reservation);

        $this->handler->expects($this->once())
            ->method('Handle')
            ->with($this->equalTo($reservation), $this->equalTo($this->page))
            ->willReturn(true);

        $auth = $this->createMock(IReservationAuthorization::class);
        $auth->expects($this->once())
                    ->method('CanApprove')
                    ->with($this->equalTo(new ReservationViewAdapter($reservation)), $this->equalTo($this->fakeUser))
                    ->willReturn(true);

        $this->CreatePresenter(persistence: $persistence, auth: $auth)->PageLoad();

        $this->assertTrue(in_array(new SeriesApprovedEvent($reservation), $reservation->GetEvents()));
    }

    public function testReportsAnErrorWhenTheUserCannotApprove()
    {
        $builder = new ExistingReservationSeriesBuilder();
        $reservation = $builder->Build();

        $this->persistence->method('LoadByReferenceNumber')->willReturn($reservation);
        $this->auth->method('CanApprove')->willReturn(false);

        $this->handler->expects($this->never())->method('Handle');
        $this->page->expects($this->once())
            ->method('SetErrors')
            ->with($this->identicalTo([Resources::GetInstance()->GetString('NoReservationAccess')]));

        $this->presenter->PageLoad();

        $this->assertFalse(in_array(new SeriesApprovedEvent($reservation), $reservation->GetEvents()));
    }
}
