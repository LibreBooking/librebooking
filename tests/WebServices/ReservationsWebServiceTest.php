<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/ReservationsWebService.php');

class ReservationsWebServiceTest extends TestBase
{
    private const OWNER_ID = 999;

    /**
     * @var FakeRestServer
     */
    private $server;

    /**
     * @var ReservationsWebService
     */
    private $service;

    private IReservationViewRepository&\PHPUnit\Framework\MockObject\Stub $reservationViewRepository;

    private IPrivacyFilter&\PHPUnit\Framework\MockObject\Stub $privacyFilter;

    private IAttributeService&\PHPUnit\Framework\MockObject\Stub $attributeService;

    private IResourceRepository&\PHPUnit\Framework\MockObject\Stub $resourceRepository;

    private IReservationAuthorization&\PHPUnit\Framework\MockObject\Stub $reservationAuthorization;

    /**
     * @var WebServiceUserSession
     */
    private $userSession;

    /**
     * @var Date
     */
    private $defaultStartDate;

    /**
     * @var Date
     */
    private $defaultEndDate;

    public function setUp(): void
    {
        parent::setup();

        $this->userSession = new WebServiceUserSession(123);
        $this->userSession->Timezone = 'America/Chicago';

        $this->defaultStartDate = Date::Now()->AddDays(0);
        $this->defaultEndDate = Date::Now()->AddDays(14);

        $this->server = new FakeRestServer();
        $this->server->SetSession($this->userSession);

        $this->reservationViewRepository = $this->createStub('IReservationViewRepository');
        $this->privacyFilter = $this->createStub('IPrivacyFilter');
        $this->attributeService = $this->createStub('IAttributeService');
        $this->resourceRepository = $this->createStub('IResourceRepository');
        $this->reservationAuthorization = $this->createStub('IReservationAuthorization');

        $this->service = $this->createService();
    }

    private function createService(
        ?IReservationViewRepository $reservationViewRepository = null,
        ?IAttributeService $attributeService = null,
        ?IReservationAuthorization $reservationAuthorization = null,
        ?IResourceRepository $resourceRepository = null
    ): ReservationsWebService {
        return new ReservationsWebService(
            server: $this->server,
            reservationViewRepository: $reservationViewRepository ?? $this->reservationViewRepository,
            privacyFilter: $this->privacyFilter,
            attributeService: $attributeService ?? $this->attributeService,
            reservationAuthorization: $reservationAuthorization ?? $this->reservationAuthorization,
            resourceRepository: $resourceRepository ?? $this->resourceRepository,
        );
    }

    public function testDefaultsToNextTwoWeeks()
    {
        $this->server->SetQueryString(WebServiceQueryStringKeys::USER_ID, null);
        $this->server->SetQueryString(WebServiceQueryStringKeys::START_DATE_TIME, null);
        $this->server->SetQueryString(WebServiceQueryStringKeys::END_DATE_TIME, null);

        $reservations = [];

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                ->method('GetReservations')
                ->with($this->equalTo($this->defaultStartDate), $this->equalTo($this->defaultEndDate))
                ->willReturn($reservations);

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $service->GetReservations();

        $expectedResponse = new ReservationsResponse($this->server, $reservations, $this->privacyFilter, $this->defaultStartDate, $this->defaultEndDate);
        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testWhenUserIdIsForAnotherUser()
    {
        $userId = 9999;
        $user = new User();
        $user->WithId($userId);

        $this->server->SetQueryString(WebServiceQueryStringKeys::USER_ID, $userId);

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                ->method('GetReservations')
                ->with($this->anything(), $this->anything(), $this->equalTo($userId))
                ->willReturn([]);

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $service->GetReservations();
    }

    public function testWhenResourceIdIsProvided()
    {
        $resourceId = 12345;

        $this->server->SetQueryString(WebServiceQueryStringKeys::RESOURCE_ID, $resourceId);

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                ->method('GetReservations')
                ->with(
                    $this->equalTo($this->defaultStartDate),
                    $this->equalTo($this->defaultEndDate),
                    $this->isNull(),
                    $this->isNull(),
                    $this->isNull(),
                    $this->equalTo($resourceId)
                )
                ->willReturn([]);

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $service->GetReservations();
    }

    public function testWhenScheduleIdIsProvided()
    {
        $scheduleId = 12346;

        $this->server->SetQueryString(WebServiceQueryStringKeys::SCHEDULE_ID, $scheduleId);

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                ->method('GetReservations')
                ->with(
                    $this->equalTo($this->defaultStartDate),
                    $this->equalTo($this->defaultEndDate),
                    $this->isNull(),
                    $this->isNull(),
                    $this->equalTo($scheduleId),
                    $this->isNull()
                )
                ->willReturn([]);

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $service->GetReservations();
    }

    public function testLoadsASingleReservation()
    {
        $referenceNumber = '12323';
        $reservation = new ReservationView();
        $reservation->StartDate = Date::Now();
        $reservation->EndDate = Date::Now();
        $reservation->ReferenceNumber = $referenceNumber;
        $reservation->ResourceId = 5;
        $this->resourceRepository->method('GetUserResourceIdList')->willReturn([5]);
        $reservation->OwnerId = self::OWNER_ID;
        $attributes = [new LBAttribute(attributeDefinition: new FakeCustomAttribute())];

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                ->method('GetReservationForEditing')
                ->with($this->equalTo($referenceNumber))
                ->willReturn($reservation);

        // the attribute service applies the private and admin only rules,
        // against the stored owner and the stored resources
        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->never())->method('GetByCategory');
        $attributeService->expects($this->once())
                ->method('GetReservationAttributes')
                ->with(
                    $this->identicalTo($this->server->GetSession()),
                    $this->identicalTo($reservation),
                    $this->identicalTo(self::OWNER_ID)
                )
                ->willReturn($attributes);

        $service = $this->createService(
            reservationViewRepository: $reservationViewRepository,
            attributeService: $attributeService
        );
        $service->GetReservation($referenceNumber);

        $expectedResponse = new ReservationResponse(
            server: $this->server,
            reservation: $reservation,
            privacyFilter: $this->privacyFilter,
            reservationAuthorization: $this->reservationAuthorization,
            attributes: $attributes,
        );

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testWhenReservationIsNotFound()
    {
        $reservation = NullReservationView::Instance();

        $referenceNumber = '12323';

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                ->method('GetReservationForEditing')
                ->with($this->equalTo($referenceNumber))
                ->willReturn($reservation);

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $service->GetReservation($referenceNumber);

        $expectedResponse = RestResponse::NotFound();
        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testGetReservationDeniedWhenUserCannotAccessResource()
    {
        $reservation = $this->NewReservation('abc', ownerId: 999, resourceId: 5);
        $this->resourceRepository->method('GetUserResourceIdList')->willReturn([1, 2]);
        $attributeService = $this->createMock(IAttributeService::class);
        $attributeService->expects($this->never())->method('GetByCategory');
        $attributeService->expects($this->never())->method('GetReservationAttributes');

        $this->reservationViewRepository->method('GetReservationForEditing')->willReturn($reservation);
        $service = $this->createService(attributeService: $attributeService);
        $service->GetReservation('abc');

        $this->assertEquals(RestResponse::NotFound(), $this->server->_LastResponse);
    }

    public function testGetReservationAllowedWhenUserCanAccessResource()
    {
        $reservation = $this->NewReservation('abc', ownerId: 999, resourceId: 5);
        $this->resourceRepository->method('GetUserResourceIdList')->willReturn([5]);
        $this->attributeService->method('GetByCategory')->willReturn([]);

        $this->reservationViewRepository->method('GetReservationForEditing')->willReturn($reservation);
        $this->service->GetReservation('abc');

        $this->assertInstanceOf(ReservationResponse::class, $this->server->_LastResponse);
    }

    public function testGetReservationAllowedViaAdditionalResource()
    {
        $reservation = $this->NewReservation('abc', ownerId: 999, resourceId: 5);
        $reservation->AdditionalResourceIds = [6, 7];
        $this->resourceRepository->method('GetUserResourceIdList')->willReturn([7]);
        $this->attributeService->method('GetByCategory')->willReturn([]);

        $this->reservationViewRepository->method('GetReservationForEditing')->willReturn($reservation);
        $this->service->GetReservation('abc');

        $this->assertInstanceOf(ReservationResponse::class, $this->server->_LastResponse);
    }

    public function testGetReservationAllowedForOwnerWithoutResourceAccess()
    {
        $reservation = $this->NewReservation('abc', ownerId: 123, resourceId: 5);
        $this->resourceRepository->method('GetUserResourceIdList')->willReturn([]);
        $this->attributeService->method('GetByCategory')->willReturn([]);

        $this->reservationViewRepository->method('GetReservationForEditing')->willReturn($reservation);
        $this->service->GetReservation('abc');

        $this->assertInstanceOf(ReservationResponse::class, $this->server->_LastResponse);
    }

    public function testGetReservationAllowedForParticipantWithoutResourceAccess()
    {
        $reservation = $this->NewReservation('abc', ownerId: 999, resourceId: 5);
        $participant = new ReservationUserView(123, 'First', 'Last', 'a@example.com', ReservationUserLevel::PARTICIPANT);
        $reservation->Participants = [$participant];
        $this->resourceRepository->method('GetUserResourceIdList')->willReturn([]);
        $this->attributeService->method('GetByCategory')->willReturn([]);

        $this->reservationViewRepository->method('GetReservationForEditing')->willReturn($reservation);
        $this->service->GetReservation('abc');

        $this->assertInstanceOf(ReservationResponse::class, $this->server->_LastResponse);
    }

    public function testGetReservationAllowedForInviteeWithoutResourceAccess()
    {
        $reservation = $this->NewReservation('abc', ownerId: 999, resourceId: 5);
        $invitee = new ReservationUserView(123, 'First', 'Last', 'a@example.com', ReservationUserLevel::INVITEE);
        $reservation->Invitees = [$invitee];
        $this->resourceRepository->method('GetUserResourceIdList')->willReturn([]);
        $this->attributeService->method('GetByCategory')->willReturn([]);

        $this->reservationViewRepository->method('GetReservationForEditing')->willReturn($reservation);
        $this->service->GetReservation('abc');

        $this->assertInstanceOf(ReservationResponse::class, $this->server->_LastResponse);
    }

    public function testGetReservationAllowedForAdmin()
    {
        $this->userSession->IsAdmin = true;
        $reservation = $this->NewReservation('abc', ownerId: 999, resourceId: 5);
        $resourceRepository = $this->createMock(IResourceRepository::class);
        $resourceRepository->expects($this->never())->method('GetUserResourceIdList');
        $this->attributeService->method('GetByCategory')->willReturn([]);

        $this->reservationViewRepository->method('GetReservationForEditing')->willReturn($reservation);
        $service = $this->createService(resourceRepository: $resourceRepository);
        $service->GetReservation('abc');

        $this->assertInstanceOf(ReservationResponse::class, $this->server->_LastResponse);
    }

    public function testGetReservationIncludesAttachmentsWhenUserCanViewAttachments()
    {
        $this->ArrangeReservationWithAttachment();
        $this->reservationAuthorization->method('CanViewAttachments')->willReturn(true);

        $this->service->GetReservation('abc');

        /** @var ReservationResponse $response */
        $response = $this->server->_LastResponse;
        $this->assertInstanceOf(ReservationResponse::class, $response);
        $this->assertCount(1, $response->attachments);
        $this->assertSame('agenda.pdf', $response->attachments[0]->fileName);
    }

    public function testGetReservationOmitsAttachmentsWhenUserCannotViewAttachments()
    {
        $reservation = $this->ArrangeReservationWithAttachment();
        $reservationAuthorization = $this->createMock(IReservationAuthorization::class);
        $reservationAuthorization->expects($this->once())
            ->method('CanViewAttachments')
            ->with($this->identicalTo($reservation), $this->identicalTo($this->userSession))
            ->willReturn(false);

        $service = $this->createService(reservationAuthorization: $reservationAuthorization);
        $service->GetReservation('abc');

        /** @var ReservationResponse $response */
        $response = $this->server->_LastResponse;
        $this->assertInstanceOf(ReservationResponse::class, $response);
        $this->assertSame('reservation title', $response->title);
        $this->assertSame([], $response->attachments);
    }

    private function ArrangeReservationWithAttachment(): ReservationView
    {
        $reservation = $this->NewReservation('abc', ownerId: 999, resourceId: 5);
        $reservation->Title = 'reservation title';
        $reservation->AddAttachment(new ReservationAttachmentView(fileId: 10, seriesId: 1, fileName: 'agenda.pdf'));
        $this->resourceRepository->method('GetUserResourceIdList')->willReturn([5]);
        $this->attributeService->method('GetByCategory')->willReturn([]);
        $this->privacyFilter->method('CanViewDetails')->willReturn(true);
        $this->reservationViewRepository->method('GetReservationForEditing')->willReturn($reservation);

        return $reservation;
    }

    private function NewReservation(string $referenceNumber, int $ownerId, int $resourceId): ReservationView
    {
        $reservation = new ReservationView();
        $reservation->StartDate = Date::Now();
        $reservation->EndDate = Date::Now();
        $reservation->ReferenceNumber = $referenceNumber;
        $reservation->OwnerId = $ownerId;
        $reservation->ResourceId = $resourceId;
        return $reservation;
    }
}
