<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');
require_once(ROOT_DIR . 'Pages/Reservation/ReservationPage.php');
require_once(ROOT_DIR . 'Pages/Reservation/NewReservationPage.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/NewReservationInitializer.php');

class ReservationInitializationTest extends TestBase
{
    private IReservationComponentBinder&\PHPUnit\Framework\MockObject\Stub $userBinder;

    private IReservationComponentBinder&\PHPUnit\Framework\MockObject\Stub $dateBinder;

    private IReservationComponentBinder&\PHPUnit\Framework\MockObject\Stub $resourceBinder;

    private INewReservationPage&\PHPUnit\Framework\MockObject\Stub $page;

    /**
     * @var FakeScheduleRepository
     */
    private $scheduleRepository;

    private IResourceRepository&\PHPUnit\Framework\MockObject\Stub $resourceRepository;

    private ITermsOfServiceRepository&\PHPUnit\Framework\MockObject\Stub $termsRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->userBinder = $this->createStub(IReservationComponentBinder::class);
        $this->dateBinder = $this->createStub(IReservationComponentBinder::class);
        $this->resourceBinder = $this->createStub(IReservationComponentBinder::class);
        $this->page = $this->createStub(INewReservationPage::class);
        $this->scheduleRepository = new FakeScheduleRepository();
        $this->resourceRepository = $this->createStub('IResourceRepository');
        $this->termsRepository = $this->createStub('ITermsOfServiceRepository');
    }

    private function CreateInitializer(
        ?INewReservationPage $page = null,
        ?IReservationComponentBinder $userBinder = null,
        ?IReservationComponentBinder $dateBinder = null,
        ?IReservationComponentBinder $resourceBinder = null,
    ): NewReservationInitializer {
        return new NewReservationInitializer(
            page: $page ?? $this->page,
            userBinder: $userBinder ?? $this->userBinder,
            dateBinder: $dateBinder ?? $this->dateBinder,
            resourceBinder: $resourceBinder ?? $this->resourceBinder,
            userSession: $this->fakeUser,
            scheduleRepository: $this->scheduleRepository,
            resourceRepository: $this->resourceRepository,
            termsOfServiceRepository: $this->termsRepository,
        );
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    public function testInitializesReservationData()
    {
        $scheduleId = 1;

        $page = $this->createMock(INewReservationPage::class);
        $userBinder = $this->createMock(IReservationComponentBinder::class);
        $dateBinder = $this->createMock(IReservationComponentBinder::class);
        $resourceBinder = $this->createMock(IReservationComponentBinder::class);
        $initializer = $this->CreateInitializer(
            page: $page,
            userBinder: $userBinder,
            dateBinder: $dateBinder,
            resourceBinder: $resourceBinder,
        );

        $page->expects($this->once())
            ->method('GetRequestedScheduleId')
            ->willReturn($scheduleId);

        $page->expects($this->once())
            ->method('SetScheduleId')
            ->with($this->equalTo($scheduleId));

        $userBinder->expects($this->once())
            ->method('Bind')
            ->with($this->equalTo($initializer));

        $dateBinder->expects($this->once())
            ->method('Bind')
            ->with($this->equalTo($initializer));

        $resourceBinder->expects($this->once())
            ->method('Bind')
            ->with($this->equalTo($initializer));

        $initializer->Initialize();
    }

    public function testBindsToClosestPeriod()
    {
        Date::_SetNow(Date::Create(2026, 1, 15, 12, 0, 0, 'America/New_York'));

        $page = $this->createMock('INewReservationPage');
        $binder = $this->createStub('IReservationComponentBinder');

        $timezone = $this->fakeUser->Timezone;

        $dateString = Date::Now()->AddDays(1)->SetTimeString('02:55:22')->Format('Y-m-d H:i:s');
        $endDateString = Date::Now()->AddDays(1)->SetTimeString('4:55:22')->Format('Y-m-d H:i:s');
        $dateInUserTimezone = Date::Parse($dateString, $timezone);

        $startDate = Date::Parse($dateString, $timezone);
        $endDate = Date::Parse($endDateString, $timezone);

        $expectedStartPeriod = new SchedulePeriod($dateInUserTimezone->SetTime(new Time(3, 30, 0)), $dateInUserTimezone->SetTime(new Time(4, 30, 0)));
        $expectedEndPeriod = new SchedulePeriod($dateInUserTimezone->SetTime(new Time(4, 30, 0)), $dateInUserTimezone->SetTime(new Time(7, 30, 0)));
        $periods = [
            new SchedulePeriod($dateInUserTimezone->SetTime(new Time(1, 0, 0)), $dateInUserTimezone->SetTime(new Time(2, 0, 0))),
            new SchedulePeriod($dateInUserTimezone->SetTime(new Time(2, 0, 0)), $dateInUserTimezone->SetTime(new Time(3, 0, 0))),
            new NonSchedulePeriod($dateInUserTimezone->SetTime(new Time(3, 0, 0)), $dateInUserTimezone->SetTime(new Time(3, 30, 0))),
            $expectedStartPeriod,
            $expectedEndPeriod,
            new SchedulePeriod($dateInUserTimezone->SetTime(new Time(7, 30, 0)), $dateInUserTimezone->SetTime(new Time(17, 30, 0))),
            new SchedulePeriod($dateInUserTimezone->SetTime(new Time(17, 30, 0)), $dateInUserTimezone->SetTime(new Time(0, 0, 0))),
        ];

        $page->expects($this->once())
            ->method('SetSelectedStart')
            ->with($this->equalTo($expectedStartPeriod), $this->equalTo($startDate));

        $page->expects($this->once())
            ->method('SetSelectedEnd')
            ->with($this->equalTo($expectedEndPeriod), $this->equalTo($endDate));

        $page->expects($this->once())
            ->method('SetRepeatTerminationDate')
            ->with($this->equalTo($endDate));

        $page->expects($this->once())
            ->method('SetFirstWeekday')
            ->with($this->equalTo(0));

        $initializer = new NewReservationInitializer(
            $page,
            $binder,
            $binder,
            $binder,
            $this->fakeUser,
            $this->scheduleRepository,
            $this->resourceRepository,
            $this->termsRepository
        );
        $initializer->SetDates($startDate, $endDate, $periods, $periods, 0);
    }

    public function testWhenNoScheduleIsPassed_UseDefaultScheduleId()
    {
        $id = $this->scheduleRepository->_DefaultScheduleId;

        $page = $this->createMock(INewReservationPage::class);
        $page->expects($this->once())
            ->method('GetRequestedScheduleId')
            ->willReturn(null);

        $page->expects($this->once())
            ->method('SetScheduleId')
            ->with($this->equalTo($id));

        $this->CreateInitializer(page: $page)->Initialize();
    }

    public function testBindsDefaultReminders()
    {
        $page = $this->createMock(INewReservationPage::class);
        $page->expects($this->once())
            ->method('SetStartReminder')
            ->with($this->equalTo('10'), $this->equalTo('minutes'));

        $page->expects($this->once())
            ->method('SetEndReminder')
            ->with($this->equalTo('2'), $this->equalTo('days'));

        $this->fakeConfig->SetKey(ConfigKeys::RESERVATION_REMINDER_DEFAULT_START, '10 minutes');
        $this->fakeConfig->SetKey(ConfigKeys::RESERVATION_REMINDER_DEFAULT_END, '2 days');
        $this->CreateInitializer(page: $page)->Initialize();
    }
}
