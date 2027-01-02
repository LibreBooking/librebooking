<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/CalendarPage.php');
require_once(ROOT_DIR . 'Presenters/Calendar/CalendarPresenter.php');

class CalendarPresenterTest extends TestBase
{
    private ICommonCalendarPage&\PHPUnit\Framework\MockObject\Stub $page;

    private IReservationViewRepository&\PHPUnit\Framework\MockObject\Stub $repository;

    private IScheduleRepository&\PHPUnit\Framework\MockObject\Stub $scheduleRepository;

    /**
     * @var FakeUserRepository
     */
    private $userRepository;

    private IResourceService&\PHPUnit\Framework\MockObject\Stub $resourceService;

    private ICalendarSubscriptionService&\PHPUnit\Framework\MockObject\Stub $subscriptionService;

    /**
     * @var FakePrivacyFilter
     */
    private $privacyFilter;

    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createStub(ICommonCalendarPage::class);
        $this->repository = $this->createStub(IReservationViewRepository::class);
        $this->scheduleRepository = $this->createStub(IScheduleRepository::class);
        $this->userRepository = new FakeUserRepository();
        $this->resourceService = $this->createStub(IResourceService::class);
        $this->subscriptionService = $this->createStub(ICalendarSubscriptionService::class);
        $this->privacyFilter = new FakePrivacyFilter();
    }

    private function CreatePresenter(
        ?ICommonCalendarPage $page = null,
        ?IReservationViewRepository $repository = null,
        ?IScheduleRepository $scheduleRepository = null,
        ?IResourceService $resourceService = null,
        ?ICalendarSubscriptionService $subscriptionService = null,
        string $reservationPage = Pages::RESERVATION,
    ): CalendarPresenter {
        return new CalendarPresenter(
            page: $page ?? $this->page,
            reservationRepository: $repository ?? $this->repository,
            scheduleRepository: $scheduleRepository ?? $this->scheduleRepository,
            userRepository: $this->userRepository,
            resourceService: $resourceService ?? $this->resourceService,
            subscriptionService: $subscriptionService ?? $this->subscriptionService,
            privacyFilter: $this->privacyFilter,
            factory: new SlotLabelFactory(),
            reservationPage: $reservationPage,
        );
    }

    public function testBindsDefaultScheduleByMonthWhenNothingSelected()
    {
        $showInaccessible = true;
        $this->fakeConfig->SetKey(ConfigKeys::SCHEDULE_SHOW_INACCESSIBLE_RESOURCES, 'true');

        $userId = $this->fakeUser->UserId;
        $defaultScheduleId = 10;
        $userTimezone = 'America/New_York';

        $calendarType = CalendarTypes::Month;

        $startDate = Date::Parse('2011-01-01', 'UTC');
        $endDate = Date::Parse('2011-01-02', 'UTC');
        $summary = 'foo summary';
        $resourceId = 3;
        $fname = 'fname';
        $lname = 'lname';
        $referenceNumber = 'refnum';
        $resourceName = 'resource name';

        //$res = new ScheduleReservation(1, $startDate, $endDate, null, $summary, $resourceId, $userId, $fname, $lname, $referenceNumber, ReservationStatus::Created);
        $res = new ReservationItemView($referenceNumber, $startDate, $endDate, 'resource name', $resourceId, 1, null, null, $summary, null, $fname, $lname, $userId);

        $r1 = new TestResourceDto(id: 1, name: 'dude1');
        $r2 = new TestResourceDto(id: $resourceId, name: $resourceName);

        $resources = [$r1, $r2];
        /** @var Schedule[] $schedules */
        $schedules = [new Schedule(1, null, false, 2, null), new Schedule($defaultScheduleId, null, true, 3, null),];

        $page = $this->createMock(ICommonCalendarPage::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $resourceService = $this->createMock(IResourceService::class);
        $subscriptionService = $this->createMock(ICalendarSubscriptionService::class);

        $scheduleRepository
            ->expects($this->atLeastOnce())
            ->method('GetAll')
            ->willReturn($schedules);

        $resourceService
            ->expects($this->atLeastOnce())
            ->method('GetAllResources')
            ->with($this->equalTo($showInaccessible), $this->equalTo($this->fakeUser))
            ->willReturn($resources);

        $resourceService
            ->expects($this->atLeastOnce())
            ->method('GetResourceGroups')
            ->with($this->isNull(), $this->equalTo($this->fakeUser))
            ->willReturn(new ResourceGroupTree());

        $page
            ->expects($this->atLeastOnce())
            ->method('GetScheduleId')
            ->willReturn($defaultScheduleId);

        $page
            ->expects($this->atLeastOnce())
            ->method('GetResourceId')
            ->willReturn(null);


        $page
            ->expects($this->atLeastOnce())
            ->method('GetCalendarType')
            ->willReturn($calendarType);

        $page
            ->expects($this->atLeastOnce())
            ->method('SetFirstDay')
            ->with($this->equalTo($schedules[1]->GetWeekdayStart()));

        $details = new CalendarSubscriptionDetails(true);
        $subscriptionService->expects($this->once())->method('ForSchedule')->with($this->equalTo($defaultScheduleId))->willReturn($details);

        $page->expects($this->atLeastOnce())->method('BindSubscription')->with($this->equalTo($details));

        $calendarFilters = new CalendarFilters($schedules, $resources, $defaultScheduleId, null, new ResourceGroupTree());
        $page->expects($this->atLeastOnce())->method('BindFilters')->with($this->equalTo($calendarFilters));

        $presenter = $this->CreatePresenter(
            page: $page,
            scheduleRepository: $scheduleRepository,
            resourceService: $resourceService,
            subscriptionService: $subscriptionService,
        );
        $presenter->PageLoad($this->fakeUser);
    }

    public function testSkipsReservationsForUnknownResources()
    {
        $res1 = new TestReservationItemView(1, Date::Now(), Date::Now(), 1);
        $res2 = new TestReservationItemView(2, Date::Now(), Date::Now(), 2);
        $b1 = new TestBlackoutItemView(1, Date::Now(), Date::Now(), 1);
        $b2 = new TestBlackoutItemView(2, Date::Now(), Date::Now(), 2);

        $r1 = new FakeBookableResource(1, 'dude1');

        $reservations = [$res1, $res2];
        $blackouts = [$b1, $b2];
        $resources = [$r1];
        $availableSlots = [];

        $actualReservations = CalendarReservation::FromScheduleReservationList($reservations, $blackouts, $availableSlots, $resources, $this->fakeUser);

        $this->assertEquals(2, count($actualReservations));
    }

    public function testGroupsReservationsByResource()
    {
        $start = Date::Now();
        $end = Date::Now()->AddDays(1);

        $r1 = new TestReservationItemView(1, $start, $end, 1);
        $r1->SeriesId = 1;
        $r1->ReferenceNumber = '1';

        $r2 = new TestReservationItemView(2, $start, $end, 2);
        $r2->SeriesId = 1;
        $r2->ReferenceNumber = '2';

        $r3 = new TestReservationItemView(3, $start, $end, 1);
        $r3->SeriesId = 2;
        $r3->ReferenceNumber = '2';

        $reservations = [$r1, $r2, $r3];
        $blackouts = [];
        $resources = [new FakeBookableResource(1, '1'), new FakeBookableResource(2, '2')];

        $calendarReservations = CalendarReservation::FromScheduleReservationList($reservations, $blackouts, [], $resources, $this->fakeUser, true);

        $this->assertEquals(2, count($calendarReservations));
    }

    public function testBindsReservationsAndBlackoutsAndAvailableSlots()
    {
        $resourceId = 1;
        $scheduleId = 2;
        $resources = [];
        $reservations = [];
        $blackouts = [];
        $layout = new FakeScheduleLayout();
        $layout->_Layout[] = [new SchedulePeriod(Date::Now(), Date::Now()->AddHours(1))];

        $page = $this->createMock(ICommonCalendarPage::class);
        $repository = $this->createMock(IReservationViewRepository::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $resourceService = $this->createMock(IResourceService::class);

        $page
            ->expects($this->atLeastOnce())
            ->method('GetResourceId')
            ->willReturn($resourceId);
        $page
            ->expects($this->atLeastOnce())
            ->method('GetScheduleId')
            ->willReturn($scheduleId);
        $resourceService
            ->expects($this->atLeastOnce())
            ->method('GetAllResources')
            ->willReturn($resources);
        $resourceService
            ->expects($this->atLeastOnce())
            ->method('GetResource')
            ->willReturn(new FakeBookableResource(1));
        $repository
            ->expects($this->atLeastOnce())
            ->method('GetReservations')
            ->willReturn($reservations);
        $repository
            ->expects($this->atLeastOnce())
            ->method('GetBlackoutsWithin')
            ->willReturn($blackouts);
        $scheduleRepository
            ->expects($this->atLeastOnce())
            ->method('GetLayout')
            ->willReturn($layout);

        $presenter = $this->CreatePresenter(
            page: $page,
            repository: $repository,
            scheduleRepository: $scheduleRepository,
            resourceService: $resourceService,
        );
        $presenter->ProcessDataRequest('events');
    }

    public function testSelectedGroupLoadsGroupResourcesButSavesGroupFilter(): void
    {
        $scheduleId = 2;
        $groupId = 7;
        $groupResourceIds = [10, 11];

        $this->page->method('GetResourceId')->willReturn(null);
        $this->page->method('GetScheduleId')->willReturn($scheduleId);
        $this->page->method('GetGroupId')->willReturn($groupId);
        $this->page->method('GetUserId')->willReturn(null);
        $this->page->method('GetParticipantId')->willReturn(null);

        $resourceGroups = $this->createMock(ResourceGroupTree::class);
        $resourceGroups
            ->expects($this->once())
            ->method('GetResourceIds')
            ->with($groupId)
            ->willReturn($groupResourceIds);
        $this->resourceService
            ->method('GetResourceGroups')
            ->willReturn($resourceGroups);
        $this->resourceService
            ->method('GetAllResources')
            ->willReturn([]);
        $this->resourceService
            ->method('GetResource')
            ->willReturnCallback(fn (int $id) => new FakeBookableResource($id));
        $this->scheduleRepository
            ->method('GetLayout')
            ->willReturn(new FakeScheduleLayout());

        $repository = $this->createMock(IReservationViewRepository::class);
        $repository
            ->expects($this->once())
            ->method('GetReservations')
            ->with(
                $this->anything(),
                $this->anything(),
                null,
                null,
                $scheduleId,
                $groupResourceIds,
            )
            ->willReturn([]);
        $repository
            ->method('GetBlackoutsWithin')
            ->willReturn([]);

        $this->CreatePresenter(repository: $repository)->ProcessDataRequest('events');

        $savedFilter = $this->userRepository->_UpdatedUser->GetPreference(UserPreferences::CALENDAR_FILTER);
        $this->assertSame('|2|7', $savedFilter);

        $restored = UserCalendarFilter::Deserialize($savedFilter);
        $this->assertNull($restored->ResourceId);
        $this->assertSame($scheduleId, $restored->ScheduleId);
        $this->assertSame($groupId, $restored->GroupId);
    }

    public function testGuestCalendarEventsUseViewReservationPage(): void
    {
        $referenceNumber = 'guest-ref-123';
        $resourceId = 1;
        $res = new TestReservationItemView(
            id: 1,
            startDate: Date::Now(),
            endDate: Date::Now()->AddHours(1),
            resourceId: $resourceId,
            referenceNumber: $referenceNumber,
        );

        $resource = new FakeBookableResource($resourceId, 'Room A');

        $page = $this->createMock(ICommonCalendarPage::class);
        $repository = $this->createMock(IReservationViewRepository::class);
        $scheduleRepository = $this->createMock(IScheduleRepository::class);
        $resourceService = $this->createMock(IResourceService::class);

        $guestPresenter = $this->CreatePresenter(
            page: $page,
            repository: $repository,
            scheduleRepository: $scheduleRepository,
            resourceService: $resourceService,
            reservationPage: Pages::VIEW_RESERVATION,
        );

        $page
            ->expects($this->atLeastOnce())
            ->method('GetResourceId')
            ->willReturn($resourceId);
        $page
            ->expects($this->atLeastOnce())
            ->method('GetScheduleId')
            ->willReturn(null);
        $page
            ->expects($this->atLeastOnce())
            ->method('GetGroupId')
            ->willReturn(null);
        $page
            ->expects($this->atLeastOnce())
            ->method('GetUserId')
            ->willReturn(null);
        $page
            ->expects($this->atLeastOnce())
            ->method('GetParticipantId')
            ->willReturn(null);

        $resourceService
            ->expects($this->atLeastOnce())
            ->method('GetAllResources')
            ->willReturn([$resource]);
        $resourceService
            ->expects($this->atLeastOnce())
            ->method('GetResource')
            ->willReturn($resource);
        $repository
            ->expects($this->atLeastOnce())
            ->method('GetReservations')
            ->willReturn([$res]);
        $repository
            ->expects($this->atLeastOnce())
            ->method('GetBlackoutsWithin')
            ->willReturn([]);
        $scheduleRepository
            ->expects($this->atLeastOnce())
            ->method('GetLayout')
            ->willReturn(new FakeScheduleLayout());

        $boundEvents = null;
        $page
            ->expects($this->once())
            ->method('BindEvents')
            ->willReturnCallback(function ($events) use (&$boundEvents) {
                $boundEvents = $events;
            });

        $guestPresenter->ProcessDataRequest('events');

        $this->assertNotNull($boundEvents);
        $this->assertCount(1, $boundEvents);
        $event = $boundEvents[0]->AsFullCalendarEvent();
        $this->assertStringStartsWith('view-reservation.php?rn=' . $referenceNumber, $event['url']);
    }
}
