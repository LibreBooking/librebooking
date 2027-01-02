<?php

declare(strict_types=1);

use function PHPUnit\Framework\matches;

require_once(ROOT_DIR . 'WebServices/SchedulesWebService.php');

class SchedulesWebServiceTest extends TestBase
{
    /**
     * @var SchedulesWebService
     */
    private $service;

    /**
     * @var FakeRestServer
     */
    private $server;

    private IScheduleRepository&\PHPUnit\Framework\MockObject\Stub $scheduleRepository;

    private IPrivacyFilter&\PHPUnit\Framework\MockObject\Stub $privacyFilter;

    public function setUp(): void
    {
        parent::setup();

        $this->server = new FakeRestServer();
        $this->scheduleRepository = $this->createStub('IScheduleRepository');
        $this->privacyFilter = $this->createStub('IPrivacyFilter');

        $this->service = $this->createService();
    }

    private function createService(?IScheduleRepository $scheduleRepository = null): SchedulesWebService
    {
        return new SchedulesWebService(
            server: $this->server,
            scheduleRepository: $scheduleRepository ?? $this->scheduleRepository,
            privacyFilter: $this->privacyFilter
        );
    }

    public function testGetsAllSchedules()
    {
        $schedules = [new FakeSchedule()];

        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $scheduleRepository->expects($this->once())
                ->method('GetAll')
                ->willReturn($schedules);

        $this->createService(scheduleRepository: $scheduleRepository)->GetSchedules();

        $expectedResponse = new SchedulesResponse($this->server, $schedules);
        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testGetsScheduleById()
    {
        $scheduleId = 89181;

        $schedule = new FakeSchedule($scheduleId);
        $layout = $this->createStub('IScheduleLayout');

        $layout->method('GetLayout')
                ->willReturn([]);

        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $scheduleRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($scheduleId))
                ->willReturn($schedule);

        $scheduleRepository->expects($this->once())
                ->method('GetLayout')
                ->with(
                    $this->equalTo($scheduleId),
                    $this->equalTo(new ScheduleLayoutFactory($this->server->GetSession()->Timezone))
                )
                ->willReturn($layout);

        $this->createService(scheduleRepository: $scheduleRepository)->GetSchedule($scheduleId);

        $expectedResponse = new ScheduleResponse($this->server, $schedule, $layout);
        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testWhenScheduleNotFound()
    {
        $scheduleId = 89181;
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $scheduleRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($scheduleId))
                ->willReturn(null);

        $this->createService(scheduleRepository: $scheduleRepository)->GetSchedule($scheduleId);

        $this->assertEquals(RestResponse::NotFound(), $this->server->_LastResponse);
    }

    public function testGetSlotsWithoutDatesWritesAResponse(): void
    {
        // startDateTime and endDateTime are optional; omitting them used to
        // call ToTimezone() on null. The fake database has no schedules, so
        // the presenter reports a permission error, which proves the request
        // got past the date handling.
        $this->service->GetSlots(1);

        $this->assertEquals(RestResponse::Unauthorized(), $this->server->_LastResponse);
        $this->assertSame(RestResponse::UNAUTHORIZED_CODE, $this->server->_LastResponseCode);
    }

    public function testScheduleResponseReturnsLayoutForEachDayOfWeek()
    {
        $schedule = new FakeSchedule();
        $layout = $this->createMock('IScheduleLayout');
        $timezone = $this->server->GetSession()->Timezone;

        $date1 = Date::Now()->ToTimezone($timezone);
        $date2 = $date1->AddDays(1);
        $date3 = $date1->AddDays(2);
        $date4 = $date1->AddDays(3);
        $date5 = $date1->AddDays(4);
        $date6 = $date1->AddDays(5);
        $date7 = $date1->AddDays(6);

        $periods1 = [new SchedulePeriod($date1, $date1)];
        $periods2 = [new SchedulePeriod($date2, $date2)];
        $periods3 = [new SchedulePeriod($date3, $date3)];
        $periods4 = [new SchedulePeriod($date4, $date4)];
        $periods5 = [new SchedulePeriod($date5, $date5)];
        $periods6 = [new SchedulePeriod($date6, $date6)];
        $periods7 = [new SchedulePeriod($date7, $date7)];

        $matcher = $this->exactly(7);
        $layout->expects($matcher)
                ->method('GetLayout')
                ->willReturnCallback(function ($date) use (
                    $periods1,
                    $periods2,
                    $periods3,
                    $periods4,
                    $periods5,
                    $periods6,
                    $periods7,
                    $date1,
                    $date2,
                    $date3,
                    $date4,
                    $date5,
                    $date6,
                    $date7
                ) {
                    return match (true) {
                        $this->equalTo($date1)->evaluate($date, '', true) => $periods1,
                        $this->equalTo($date2)->evaluate($date, '', true) => $periods2,
                        $this->equalTo($date3)->evaluate($date, '', true) => $periods3,
                        $this->equalTo($date4)->evaluate($date, '', true) => $periods4,
                        $this->equalTo($date5)->evaluate($date, '', true) => $periods5,
                        $this->equalTo($date6)->evaluate($date, '', true) => $periods6,
                        $this->equalTo($date7)->evaluate($date, '', true) => $periods7,
                        default => throw new Exception('Unexpected date')
                    };
                });

        $response = new ScheduleResponse($this->server, $schedule, $layout);

        $this->assertEquals([new SchedulePeriodResponse($periods1[0])], $response->periods[$date1->Weekday()]);
        $this->assertEquals([new SchedulePeriodResponse($periods2[0])], $response->periods[$date2->Weekday()]);
        $this->assertEquals([new SchedulePeriodResponse($periods3[0])], $response->periods[$date3->Weekday()]);
        $this->assertEquals([new SchedulePeriodResponse($periods4[0])], $response->periods[$date4->Weekday()]);
        $this->assertEquals([new SchedulePeriodResponse($periods5[0])], $response->periods[$date5->Weekday()]);
        $this->assertEquals([new SchedulePeriodResponse($periods6[0])], $response->periods[$date6->Weekday()]);
        $this->assertEquals([new SchedulePeriodResponse($periods7[0])], $response->periods[$date7->Weekday()]);
    }
}
