<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');

class SchedulePeriodRuleTest extends TestBase
{
    private IScheduleRepository&\PHPUnit\Framework\MockObject\Stub $scheduleRepository;

    /**
     * @var SchedulePeriodRule
     */
    private $rule;

    public function setUp(): void
    {
        parent::setup();

        $this->scheduleRepository = $this->createStub('IScheduleRepository');

        $this->rule = new SchedulePeriodRule($this->scheduleRepository, $this->fakeUser);
    }

    public function testFailsWhenStartTimeDoesNotMatchPeriod()
    {
        $date = Date::Now();
        $dates = new DateRange($date, $date);
        $scheduleId = 1232;
        $resource = new FakeBookableResource(1);
        $resource->SetScheduleId($scheduleId);

        $series = ReservationSeries::Create(
            userId: 1,
            resource: $resource,
            title: '',
            description: '',
            reservationDate: $dates,
            repeatOptions: new RepeatNone(),
            bookedBy: $this->fakeUser
        );

        $layout = $this->createMock(IScheduleLayout::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $scheduleRepository
                ->expects($this->once())
                ->method('GetLayout')
                ->with(
                    $this->equalTo($scheduleId),
                    $this->equalTo(new ScheduleLayoutFactory($this->fakeUser->Timezone))
                )
                ->willReturn($layout);

        $layout
                ->expects($this->atLeastOnce())
                ->method('GetPeriod')
                ->with($this->equalTo($series->CurrentInstance()->StartDate()))
                ->willReturn(new SchedulePeriod($date->AddMinutes(1), $date));

        $rule = new SchedulePeriodRule(repository: $scheduleRepository, session: $this->fakeUser);
        $result = $rule->Validate(reservationSeries: $series, retryParameters: null);

        $this->assertFalse($result->IsValid());
    }

    public function testFailsWhenEndTimeDoesNotMatchPeriod()
    {
        $date = Date::Now();
        $dates = new DateRange($date, $date);
        $scheduleId = 1232;
        $resource = new FakeBookableResource(1);
        $resource->SetScheduleId($scheduleId);

        $series = ReservationSeries::Create(
            userId: 1,
            resource: $resource,
            title: '',
            description: '',
            reservationDate: $dates,
            repeatOptions: new RepeatNone(),
            bookedBy: $this->fakeUser
        );

        $layout = $this->createMock(IScheduleLayout::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $scheduleRepository
                ->expects($this->once())
                ->method('GetLayout')
                ->with(
                    $this->equalTo($scheduleId),
                    $this->equalTo(new ScheduleLayoutFactory($this->fakeUser->Timezone))
                )
                ->willReturn($layout);

        $matcher = $this->exactly(2);
        $layout
                ->expects($matcher)
                ->method('GetPeriod')
                ->willReturnCallback(function (Date $d) use ($matcher, $series, $date) {
                    $invocation = $matcher->numberOfInvocations();
                    match ($invocation) {
                        1 => $this->assertEquals($d, $series->CurrentInstance()->StartDate()),
                        2 => $this->assertEquals($d, $series->CurrentInstance()->EndDate()),
                        default => $this->fail('Unexpected invocation ' . $invocation),
                    };

                    return $invocation === 1
                        ? new SchedulePeriod($date, $date)
                        : new SchedulePeriod($date->AddMinutes(1), $date->AddMinutes(1));
                });

        $rule = new SchedulePeriodRule(repository: $scheduleRepository, session: $this->fakeUser);
        $result = $rule->Validate(reservationSeries: $series, retryParameters: null);

        $this->assertFalse($result->IsValid());
    }

    public function testSucceedsWhenStartAndEndTimeMatchPeriods()
    {
        $date = Date::Now();
        $dates = new DateRange($date, $date);
        $scheduleId = 1232;
        $resource = new FakeBookableResource(1);
        $resource->SetScheduleId($scheduleId);

        $series = ReservationSeries::Create(
            userId: 1,
            resource: $resource,
            title: '',
            description: '',
            reservationDate: $dates,
            repeatOptions: new RepeatNone(),
            bookedBy: $this->fakeUser
        );

        $layout = $this->createMock(IScheduleLayout::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $scheduleRepository
                ->expects($this->once())
                ->method('GetLayout')
                ->with(
                    $this->equalTo($scheduleId),
                    $this->equalTo(new ScheduleLayoutFactory($this->fakeUser->Timezone))
                )
                ->willReturn($layout);

        $period = new SchedulePeriod($date, $date);
        $layout
                ->expects($this->exactly(2))
                ->method('GetPeriod')
                ->willReturn($period);

        $rule = new SchedulePeriodRule(repository: $scheduleRepository, session: $this->fakeUser);
        $result = $rule->Validate(reservationSeries: $series, retryParameters: null);

        $this->assertTrue($result->IsValid());
    }

    public function testDoesNotEvenCheckIfTheDatesHaveNotBeenChanged()
    {
        $dates = new DateRange(Date::Now(), Date::Now());

        $series = new ExistingReservationSeries();
        $current = new Reservation($series, $dates, 123);
        $current->SetReservationDate($dates);
        $series->WithCurrentInstance($current);

        $result = $this->rule->Validate($series, null);
        $this->assertTrue($result->IsValid());
    }
}
