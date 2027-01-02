<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'WebServices/Controllers/ReservationSaveController.php');

class ReservationSaveControllerTest extends TestBase
{
    public function testUsesPresenterToCreateReservation()
    {
        $series = new TestReservationSeries();
        $presenter = $this->createMock('IReservationSavePresenter');
        $presenterFactory = $this->createMock(IReservationPresenterFactory::class);

        $request = new ReservationRequest();
        $request->resourceId = 1;
        $request->startDateTime = '2012-04-05 01:01:01';
        $request->endDateTime = '2012-04-05 01:01:01';
        $session = new FakeWebServiceUserSession(123);
        $facade = new ReservationRequestResponseFacade($request, $session);

        $presenterFactory->expects($this->once())
                               ->method('Create')
                               ->with($this->equalTo($facade), $this->equalTo($session))
                               ->willReturn($presenter);

        $presenter->expects($this->once())
                  ->method('BuildReservation')
                  ->willReturn($series);

        $presenter->expects($this->once())
                  ->method('HandleReservation')
                  ->with($this->equalTo($series));

        $controller = new ReservationSaveController($presenterFactory);
        $result = $controller->Create(request: $request, session: $session);

        $expectedResult = new ReservationControllerResult($facade->ReferenceNumber(), $facade->Errors(), $facade->RequiresApproval());
        $this->assertEquals($expectedResult, $result);
    }

    public function testUpdatesExistingReservation()
    {
        $series = new TestReservationSeries();
        $presenter = $this->createMock('IReservationSavePresenter');
        $presenterFactory = $this->createMock(IReservationPresenterFactory::class);
        $referenceNumber = '123';
        $updateScope = SeriesUpdateScope::FullSeries;

        $request = new ReservationRequest();
        $request->resourceId = 1;
        $request->startDateTime = '2012-04-05 01:01:01';
        $request->endDateTime = '2012-04-05 01:01:01';
        $session = new FakeWebServiceUserSession(123);
        $facade = new ReservationUpdateRequestResponseFacade($request, $session, $referenceNumber, $updateScope);

        $presenterFactory->expects($this->once())
                               ->method('Update')
                               ->with($this->equalTo($facade), $this->equalTo($session))
                               ->willReturn($presenter);
        $presenter->expects($this->once())
                  ->method('BuildReservation')
                  ->willReturn($series);

        $presenter->expects($this->once())
                  ->method('HandleReservation')
                  ->with($this->equalTo($series));


        $controller = new ReservationSaveController($presenterFactory);
        $result = $controller->Update(
            request: $request,
            session: $session,
            referenceNumber: $referenceNumber,
            updateScope: $updateScope
        );

        $expectedResult = new ReservationControllerResult($facade->ReferenceNumber(), $facade->Errors(), $facade->RequiresApproval());
        $this->assertEquals($expectedResult, $result);
    }

    public function testApprovesExistingReservation()
    {
        $presenter = $this->createMock('IReservationApprovalPresenter');
        $presenterFactory = $this->createMock(IReservationPresenterFactory::class);
        $referenceNumber = '123';
        $session = new FakeWebServiceUserSession(123);

        $facade = new ReservationApprovalRequestResponseFacade($referenceNumber);

        $presenterFactory->expects($this->once())
                               ->method('Approve')
                               ->with($this->equalTo($facade), $this->equalTo($session))
                               ->willReturn($presenter);

        $presenter->expects($this->once())
                  ->method('PageLoad');

        $controller = new ReservationSaveController($presenterFactory);
        $result = $controller->Approve(session: $session, referenceNumber: $referenceNumber);

        $expectedResult = new ReservationControllerResult($facade->GetReferenceNumber(), $facade->Errors());
        $this->assertEquals($expectedResult, $result);
    }

    public function testDeletesReservation()
    {
        $referenceNumber = '123';
        $updateScope = SeriesUpdateScope::FullSeries;
        $session = new FakeWebServiceUserSession(123);

        $facade = new ReservationDeleteRequestResponseFacade($referenceNumber, $updateScope);

        $presenter = $this->createMock('IReservationDeletePresenter');
        $presenterFactory = $this->createMock(IReservationPresenterFactory::class);

        $reservation = new TestReservation();

        $presenterFactory->expects($this->once())
                               ->method('Delete')
                               ->with($this->equalTo($facade), $this->equalTo($session))
                               ->willReturn($presenter);

        $presenter->expects($this->once())
                  ->method('BuildReservation')
                  ->willReturn($reservation);

        $presenter->expects($this->once())
                  ->method('HandleReservation')
                  ->with($this->equalTo($reservation));

        $controller = new ReservationSaveController($presenterFactory);
        $result = $controller->Delete(
            session: $session,
            referenceNumber: $referenceNumber,
            updateScope: $updateScope
        );

        $expectedResult = new ReservationControllerResult($facade->ReferenceNumber(), $facade->Errors());
        $this->assertEquals($expectedResult, $result);
    }

    public function testFacadeProvidesDataFromRequestAndCollectsResponses()
    {
        $session = new FakeWebServiceUserSession(123);
        $timezone = 'America/Chicago';
        $session->Timezone = $timezone;

        $request = new ReservationRequest();

        $endDate = Date::Parse('2012-11-20 05:30', 'UTC');
        $endDateUserTz = $endDate->ToTimezone($timezone);
        $startDate = Date::Parse('2012-11-18 02:30', 'UTC');
        $startDateUserTz = $startDate->ToTimezone($timezone);
        $repeatTerminationDate = Date::Parse('2012-12-13', 'UTC');
        $repeatTerminationUserTz = $repeatTerminationDate->ToTimezone($timezone);

        $accessoryId = 8912;
        $quantity = 1232;
        $attributeId = 3393;
        $attributeValue = '23232';
        $description = 'reservation description';
        $invitees = [9, 8];
        $participants = [99, 88];
        $guests = ['u1@guest.com', 'u2@guest.com'];
        $repeatInterval = 1;
        $repeatMonthlyType = null;
        $repeatType = RepeatType::Weekly;
        $repeatWeekdays = [0, 4, 5];
        $resourceId = 122;
        $resources = [22, 23, 33];
        $title = 'reservation title';
        $userId = 1;
        $startReminderValue = 15;
        $startReminderInterval = ReservationReminderInterval::Minutes;
        $endReminderValue = 2;
        $endReminderInterval = ReservationReminderInterval::Hours;

        $request->accessories = [new ReservationAccessoryRequest($accessoryId, $quantity)];
        $request->customAttributes = [new AttributeValueRequest($attributeId, $attributeValue)];
        $request->description = $description;
        $request->endDateTime = $endDate->ToIso();
        $request->invitees = $invitees;
        $request->participants = $participants;
        $request->invitedGuests = $guests;
        $recurrence = new RecurrenceRequestResponse($repeatType, $repeatInterval, $repeatMonthlyType, $repeatWeekdays, $repeatTerminationDate->ToIso());
        $request->recurrenceRule = $recurrence;
        $request->resourceId = $resourceId;
        $request->resources = $resources;
        $request->startDateTime = $startDate->ToIso();
        $request->title = $title;
        $request->userId = $userId;
        $request->startReminder = new ReminderRequestResponse($startReminderValue, $startReminderInterval);
        $request->endReminder = new ReminderRequestResponse($endReminderValue, $endReminderInterval);

        $facade = new ReservationRequestResponseFacade($request, $session);

        $referenceNumber = uniqid();
        $errors = ['error', 'error2'];

        $facade->SetReferenceNumber($referenceNumber);
        $facade->SetErrors($errors);
        $facade->SetRequiresApproval(true);

        $accessories = [AccessoryFormElement::Create($accessoryId, $quantity)];
        $attributes = [new AttributeFormElement($attributeId, $attributeValue)];

        $this->assertEquals($accessories, $facade->GetAccessories());
        $this->assertEquals([], $facade->GetAttachments());
        $this->assertEquals($attributes, $facade->GetAttributes());
        $this->assertEquals($description, $facade->GetDescription());
        $this->assertEquals($endDateUserTz->Format('Y-m-d'), $facade->GetEndDate());
        $this->assertEquals($endDateUserTz->Format('H:i'), $facade->GetEndTime());
        $this->assertEquals($invitees, $facade->GetInvitees());
        $this->assertEquals($participants, $facade->GetParticipants());
        $this->assertEquals($guests, $facade->GetInvitedGuests());
        $this->assertEquals($repeatInterval, $facade->GetRepeatInterval());
        $this->assertEquals($repeatMonthlyType, $facade->GetRepeatMonthlyType());
        $this->assertEquals($repeatType, $facade->GetRepeatType());
        $this->assertEquals($repeatWeekdays, $facade->GetRepeatWeekdays());
        $this->assertEquals($repeatTerminationUserTz->Format('Y-m-d'), $facade->GetRepeatTerminationDate());
        $this->assertEquals($resourceId, $facade->GetResourceId());
        $this->assertEquals($resources, $facade->GetResources());
        $this->assertEquals($startDateUserTz->Format('Y-m-d'), $facade->GetStartDate());
        $this->assertEquals($startDateUserTz->Format('H:i'), $facade->GetStartTime());
        $this->assertEquals($title, $facade->GetTitle());
        $this->assertEquals($userId, $facade->GetUserId());
        $this->assertTrue($facade->HasStartReminder());
        $this->assertTrue($facade->HasEndReminder());
        $this->assertEquals($startReminderValue, $facade->GetStartReminderValue());
        $this->assertEquals($startReminderInterval, $facade->GetStartReminderInterval());
        $this->assertEquals($endReminderValue, $facade->GetEndReminderValue());
        $this->assertEquals($endReminderInterval, $facade->GetEndReminderInterval());

        $this->assertEquals($referenceNumber, $facade->ReferenceNumber());
        $this->assertEquals($errors, $facade->Errors());
        $this->assertEquals(true, $facade->RequiresApproval());
    }

    public function testFacadeReturnsRetryParametersFromRequest()
    {
        $session = new FakeWebServiceUserSession(123);

        $request = new ReservationRequest();
        $request->resourceId = 1;
        $request->startDateTime = '2012-04-05 01:01:01';
        $request->endDateTime = '2012-04-05 01:01:01';
        $request->retryParameters = [
            new ReservationRetryParameterRequestResponse('skipconflicts', 'true'),
        ];

        $facade = new ReservationRequestResponseFacade($request, $session);

        $retryParams = $facade->GetRetryParameters();

        $this->assertCount(1, $retryParams);
        $this->assertInstanceOf(ReservationRetryParameter::class, $retryParams[0]);
        $this->assertEquals('skipconflicts', $retryParams[0]->Name());
        $this->assertEquals('true', $retryParams[0]->Value());
    }

    public function testFacadeReturnsEmptyRetryParametersWhenNoneProvided()
    {
        $session = new FakeWebServiceUserSession(123);

        $request = new ReservationRequest();
        $request->resourceId = 1;
        $request->startDateTime = '2012-04-05 01:01:01';
        $request->endDateTime = '2012-04-05 01:01:01';

        $facade = new ReservationRequestResponseFacade($request, $session);

        $retryParams = $facade->GetRetryParameters();

        $this->assertIsArray($retryParams);
        $this->assertEmpty($retryParams);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidRepeatIntervals(): array
    {
        return [
            'non-numeric' => ['abc'],
            'trailing text' => ['2abc'],
            'decimal string' => ['2.5'],
            'float' => [2.5],
            'zero' => [0],
            'negative' => [-1],
            'missing' => [null],
        ];
    }

    #[DataProvider('invalidRepeatIntervals')]
    public function testCreateRejectsInvalidRepeatInterval(mixed $interval): void
    {
        $request = new ReservationRequest();
        $request->resourceId = 1;
        $request->startDateTime = '2030-04-05T01:00:00+0000';
        $request->endDateTime = '2030-04-05T02:00:00+0000';
        $request->recurrenceRule = new RecurrenceRequestResponse(RepeatType::Daily, $interval, null, [], '2030-05-01T00:00:00+0000');

        $presenterFactory = $this->createMock(IReservationPresenterFactory::class);
        $presenterFactory->expects($this->never())->method('Create');

        $controller = new ReservationSaveController($presenterFactory);
        $result = $controller->Create(request: $request, session: new FakeWebServiceUserSession(123));

        $this->assertFalse($result->WasSuccessful());
        $this->assertContains('Missing or invalid repeatInterval', $result->Errors());
    }

    public function testFacadeDoesNotTruncateRepeatInterval(): void
    {
        $request = new ReservationRequest();
        $request->recurrenceRule = new RecurrenceRequestResponse(RepeatType::Daily, '2abc', null, [], null);
        $facade = new ReservationRequestResponseFacade($request, new FakeWebServiceUserSession(123));

        $this->assertSame('2abc', $facade->GetRepeatInterval());

        $request->recurrenceRule = new RecurrenceRequestResponse(RepeatType::Daily, 3, null, [], null);
        $facade = new ReservationRequestResponseFacade($request, new FakeWebServiceUserSession(123));

        $this->assertSame('3', $facade->GetRepeatInterval());
    }
}
