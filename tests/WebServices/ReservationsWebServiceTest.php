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

    private IReservationViewRepository&\PHPUnit\Framework\MockObject\MockObject $reservationViewRepository;

    private IPrivacyFilter&\PHPUnit\Framework\MockObject\MockObject $privacyFilter;

    private IAttributeService&\PHPUnit\Framework\MockObject\MockObject $attributeService;

    private IResourceRepository&\PHPUnit\Framework\MockObject\MockObject $resourceRepository;

    private IReservationAuthorization&\PHPUnit\Framework\MockObject\MockObject $reservationAuthorization;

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

        $this->reservationViewRepository = $this->createMock('IReservationViewRepository');
        $this->privacyFilter = $this->createMock('IPrivacyFilter');
        $this->attributeService = $this->createMock('IAttributeService');
        $this->resourceRepository = $this->createMock('IResourceRepository');
        $this->reservationAuthorization = $this->createMock('IReservationAuthorization');

        $this->service = new ReservationsWebService(
            server: $this->server,
            reservationViewRepository: $this->reservationViewRepository,
            privacyFilter: $this->privacyFilter,
            attributeService: $this->attributeService,
            reservationAuthorization: $this->reservationAuthorization,
            resourceRepository: $this->resourceRepository,
        );
    }

    public function testDefaultsToNextTwoWeeks()
    {
        $this->server->SetQueryString(WebServiceQueryStringKeys::USER_ID, null);
        $this->server->SetQueryString(WebServiceQueryStringKeys::START_DATE_TIME, null);
        $this->server->SetQueryString(WebServiceQueryStringKeys::END_DATE_TIME, null);

        $reservations = [];

        $this->reservationViewRepository->expects($this->once())
                ->method('GetReservations')
                ->with($this->equalTo($this->defaultStartDate), $this->equalTo($this->defaultEndDate))
                ->willReturn($reservations);

        $this->service->GetReservations();

        $expectedResponse = new ReservationsResponse($this->server, $reservations, $this->privacyFilter, $this->defaultStartDate, $this->defaultEndDate);
        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testWhenUserIdIsForAnotherUser()
    {
        $userId = 9999;
        $user = new User();
        $user->WithId($userId);

        $this->server->SetQueryString(WebServiceQueryStringKeys::USER_ID, $userId);

        $this->reservationViewRepository->expects($this->once())
                ->method('GetReservations')
                ->with($this->anything(), $this->anything(), $this->equalTo($userId))
                ->willReturn([]);

        $this->service->GetReservations();
    }

    public function testWhenResourceIdIsProvided()
    {
        $resourceId = 12345;

        $this->server->SetQueryString(WebServiceQueryStringKeys::RESOURCE_ID, $resourceId);

        $this->reservationViewRepository->expects($this->once())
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

        $this->service->GetReservations();
    }

    public function testWhenScheduleIdIsProvided()
    {
        $scheduleId = 12346;

        $this->server->SetQueryString(WebServiceQueryStringKeys::SCHEDULE_ID, $scheduleId);

        $this->reservationViewRepository->expects($this->once())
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

        $this->service->GetReservations();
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

        $this->reservationViewRepository->expects($this->once())
                ->method('GetReservationForEditing')
                ->with($this->equalTo($referenceNumber))
                ->willReturn($reservation);

        // the attribute service applies the private and admin only rules,
        // against the stored owner and the stored resources
        $this->attributeService->expects($this->never())->method('GetByCategory');
        $this->attributeService->expects($this->once())
                ->method('GetReservationAttributes')
                ->with(
                    $this->identicalTo($this->server->GetSession()),
                    $this->identicalTo($reservation),
                    $this->identicalTo(self::OWNER_ID)
                )
                ->willReturn($attributes);

        $this->service->GetReservation($referenceNumber);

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

        $this->reservationViewRepository->expects($this->once())
                ->method('GetReservationForEditing')
                ->with($this->equalTo($referenceNumber))
                ->willReturn($reservation);

        $this->service->GetReservation($referenceNumber);

        $expectedResponse = RestResponse::NotFound();
        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testGetReservationDeniedWhenUserCannotAccessResource()
    {
        $reservation = $this->NewReservation('abc', ownerId: 999, resourceId: 5);
        $this->resourceRepository->method('GetUserResourceIdList')->willReturn([1, 2]);
        $this->attributeService->expects($this->never())->method('GetByCategory');
        $this->attributeService->expects($this->never())->method('GetReservationAttributes');

        $this->reservationViewRepository->method('GetReservationForEditing')->willReturn($reservation);
        $this->service->GetReservation('abc');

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
        $this->resourceRepository->expects($this->never())->method('GetUserResourceIdList');
        $this->attributeService->method('GetByCategory')->willReturn([]);

        $this->reservationViewRepository->method('GetReservationForEditing')->willReturn($reservation);
        $this->service->GetReservation('abc');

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
        $this->reservationAuthorization->expects($this->once())
            ->method('CanViewAttachments')
            ->with($this->identicalTo($reservation), $this->identicalTo($this->userSession))
            ->willReturn(false);

        $this->service->GetReservation('abc');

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
