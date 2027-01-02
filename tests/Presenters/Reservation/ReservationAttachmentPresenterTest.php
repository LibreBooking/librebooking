<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationAttachmentPresenter.php');

class ReservationAttachmentPresenterTest extends TestBase
{
    /**
     * @var ReservationAttachmentPresenter
     */
    private $presenter;

    /**
     * @var IReservationAttachmentPage|PHPUnit\Framework\MockObject\MockObject
     */
    private $page;

    private IReservationRepository&\PHPUnit\Framework\MockObject\Stub $reservationRepository;

    /**
     * @var FakePermissionService
     */
    private $fakePermissionService;

    private IReservationAuthorization&\PHPUnit\Framework\MockObject\Stub $reservationAuthorization;

    public function setUp(): void
    {
        $this->fakePermissionService = new FakePermissionService([true]);
        $this->reservationRepository = $this->createStub(IReservationRepository::class);
        $this->page = $this->createMock('IReservationAttachmentPage');

        $this->reservationAuthorization = $this->createStub(IReservationAuthorization::class);

        $this->presenter = $this->CreatePresenter();

        parent::setup();
    }

    private function CreatePresenter(?IReservationRepository $reservationRepository = null): ReservationAttachmentPresenter
    {
        return new ReservationAttachmentPresenter(
            page: $this->page,
            reservationRepository: $reservationRepository ?? $this->reservationRepository,
            permissionService: $this->fakePermissionService,
            reservationAuthorization: $this->reservationAuthorization,
        );
    }

    public function testLoadsAttachmentIfUserHasPermissionToPrimaryResource()
    {
        $this->reservationAuthorization->method('CanViewSeriesAttachments')->willReturn(true);
        $fileId = 110;
        $resourceId = 1909;
        $referenceNumber = 'rn';
        $seriesId = 1;

        $builder = new ExistingReservationSeriesBuilder();
        $builder->WithPrimaryResource(new FakeBookableResource($resourceId));
        $builder->WithId($seriesId);
        $reservationSeries = $builder->Build();

        $reservationAttachment = new FakeReservationAttachment($fileId);
        $reservationAttachment->SetSeriesId($seriesId);

        $this->page->expects($this->once())
                ->method('GetFileId')
                ->willReturn($fileId);

        $this->page->expects($this->once())
                ->method('GetReferenceNumber')
                ->willReturn($referenceNumber);

        $reservationRepository = $this->createMock(IReservationRepository::class);
        $reservationRepository->expects($this->once())
                ->method('LoadReservationAttachment')
                ->with($this->equalTo($fileId))
                ->willReturn($reservationAttachment);

        $reservationRepository->expects($this->once())
                ->method('LoadByReferenceNumber')
                ->with($this->equalTo($referenceNumber))
                ->willReturn($reservationSeries);

        $this->page->expects($this->once())
                ->method('BindAttachment')
                ->with($this->equalTo($reservationAttachment));

        $this->CreatePresenter(reservationRepository: $reservationRepository)->PageLoad($this->fakeUser);

        $this->assertEquals(1, count($this->fakePermissionService->Resources));
        $this->assertEquals(new ReservationResource($resourceId), $this->fakePermissionService->Resources[0]);
        $this->assertEquals($this->fakeUser, $this->fakePermissionService->User);
    }

    public function testShowsErrorIfUserDoesNotHavePermissionToPrimaryResource()
    {
        $this->fakePermissionService->ReturnValues = [false];
        $fileId = 110;
        $resourceId = 1909;
        $referenceNumber = 'rn';
        $seriesId = 1;

        $builder = new ExistingReservationSeriesBuilder();
        $builder->WithPrimaryResource(new FakeBookableResource($resourceId));
        $builder->WithId($seriesId);
        $reservationSeries = $builder->Build();

        $reservationAttachment = new FakeReservationAttachment($fileId);
        $reservationAttachment->SetSeriesId($seriesId);

        $this->page->expects($this->once())
                ->method('GetFileId')
                ->willReturn($fileId);

        $this->page->expects($this->once())
                ->method('GetReferenceNumber')
                ->willReturn($referenceNumber);

        $reservationRepository = $this->createMock(IReservationRepository::class);
        $reservationRepository->expects($this->once())
                ->method('LoadReservationAttachment')
                ->with($this->equalTo($fileId))
                ->willReturn($reservationAttachment);

        $reservationRepository->expects($this->once())
                ->method('LoadByReferenceNumber')
                ->with($this->equalTo($referenceNumber))
                ->willReturn($reservationSeries);

        $this->page->expects($this->once())
                ->method('ShowError');

        $this->CreatePresenter(reservationRepository: $reservationRepository)->PageLoad($this->fakeUser);

        $this->assertEquals(1, count($this->fakePermissionService->Resources));
        $this->assertEquals(new ReservationResource($resourceId), $this->fakePermissionService->Resources[0]);
        $this->assertEquals($this->fakeUser, $this->fakePermissionService->User);
    }

    public function testShowsErrorIfReservationNotFound()
    {
        $fileId = 110;
        $referenceNumber = 'rn';

        $reservationAttachment = new FakeReservationAttachment($fileId);

        $this->page->expects($this->once())
                ->method('GetFileId')
                ->willReturn($fileId);

        $this->page->expects($this->once())
                ->method('GetReferenceNumber')
                ->willReturn($referenceNumber);

        $reservationRepository = $this->createMock(IReservationRepository::class);
        $reservationRepository->expects($this->once())
                ->method('LoadReservationAttachment')
                ->with($this->equalTo($fileId))
                ->willReturn($reservationAttachment);

        $reservationRepository->expects($this->once())
                ->method('LoadByReferenceNumber')
                ->with($this->equalTo($referenceNumber))
                ->willReturn(null);

        $this->page->expects($this->once())
                ->method('ShowError');

        $this->CreatePresenter(reservationRepository: $reservationRepository)->PageLoad($this->fakeUser);
    }

    public function testShowsErrorIfFileNotFound()
    {
        $fileId = 110;
        $referenceNumber = 'rn';

        $this->page->expects($this->once())
                ->method('GetFileId')
                ->willReturn($fileId);

        $this->page->expects($this->once())
                ->method('GetReferenceNumber')
                ->willReturn($referenceNumber);

        $reservationRepository = $this->createMock(IReservationRepository::class);
        $reservationRepository->expects($this->once())
                ->method('LoadReservationAttachment')
                ->with($this->equalTo($fileId))
                ->willReturn(null);

        $this->page->expects($this->once())
                ->method('ShowError');

        $this->CreatePresenter(reservationRepository: $reservationRepository)->PageLoad($this->fakeUser);
    }

    public function testShowsErrorFileDoesNotBelongToReservation()
    {
        $fileId = 110;
        $resourceId = 1909;
        $referenceNumber = 'rn';
        $seriesId = 1;
        $fileSeriesId = 2;

        $builder = new ExistingReservationSeriesBuilder();
        $builder->WithId($seriesId);
        $builder->WithPrimaryResource(new FakeBookableResource($resourceId));
        $reservationSeries = $builder->Build();

        $reservationAttachment = new FakeReservationAttachment($fileId);
        $reservationAttachment->SetSeriesId($fileSeriesId);

        $this->page->expects($this->once())
                ->method('GetFileId')
                ->willReturn($fileId);

        $this->page->expects($this->once())
                ->method('GetReferenceNumber')
                ->willReturn($referenceNumber);

        $reservationRepository = $this->createMock(IReservationRepository::class);
        $reservationRepository->expects($this->once())
                ->method('LoadReservationAttachment')
                ->with($this->equalTo($fileId))
                ->willReturn($reservationAttachment);

        $reservationRepository->expects($this->once())
                ->method('LoadByReferenceNumber')
                ->with($this->equalTo($referenceNumber))
                ->willReturn($reservationSeries);

        $this->page->expects($this->once())
                ->method('ShowError');

        $this->CreatePresenter(reservationRepository: $reservationRepository)->PageLoad($this->fakeUser);
    }

    public function testShowsErrorIfUserCanBookResourceButIsNotRelatedToReservation()
    {
        $this->ArrangeAttachmentOnReservation();
        $this->reservationAuthorization->method('CanViewSeriesAttachments')->willReturn(false);

        $this->page->expects($this->once())->method('ShowError');
        $this->page->expects($this->never())->method('BindAttachment');

        $this->presenter->PageLoad($this->fakeUser);
    }

    private function ArrangeAttachmentOnReservation(): void
    {
        $seriesId = 1;
        $builder = new ExistingReservationSeriesBuilder();
        $builder->WithPrimaryResource(new FakeBookableResource(1909));
        $builder->WithId($seriesId);

        $attachment = new FakeReservationAttachment(110);
        $attachment->SetSeriesId($seriesId);

        $this->page->method('GetFileId')->willReturn(110);
        $this->page->method('GetReferenceNumber')->willReturn('rn');
        $this->reservationRepository->method('LoadReservationAttachment')->willReturn($attachment);
        $this->reservationRepository->method('LoadByReferenceNumber')->willReturn($builder->Build());
    }
}
