<?php

declare(strict_types=1);

use PHPUnit\Framework\MockObject\Stub;

require_once(ROOT_DIR . 'lib/Application/Reservation/ManageBlackoutsService.php');

class BlackoutsServiceTest extends TestBase
{
    /**
     * @var ManageBlackoutsService
     */
    private $service;

    private IReservationViewRepository&Stub $reservationViewRepository;

    private IUserRepository&Stub $userRepository;

    private IReservationConflictResolution&Stub $conflictHandler;

    /**
     * @var FakeBlackoutRepository
     */
    private $blackoutRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->reservationViewRepository = $this->createStub('IReservationViewRepository');
        $this->conflictHandler = $this->createStub('IReservationConflictResolution');
        $this->blackoutRepository = new FakeBlackoutRepository();
        $this->userRepository = $this->createStub('IUserRepository');

        $this->service = $this->createService();
    }

    private function createService(
        ?IReservationViewRepository $reservationViewRepository = null,
        ?IUserRepository $userRepository = null
    ): ManageBlackoutsService {
        return new ManageBlackoutsService(
            reservationViewRepository: $reservationViewRepository ?? $this->reservationViewRepository,
            blackoutRepository: $this->blackoutRepository,
            userRepository: $userRepository ?? $this->userRepository
        );
    }

    public function testCreatesBlackoutForEachResourceWhenNoConflicts()
    {
        $userId = $this->fakeUser->UserId;
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-02-02 02:02:02');
        $date = new DateRange($start, $end);
        $resourceIds = [1, 2, 3];
        $title = 'title';

        $blackoutBefore = new TestBlackoutItemView(1, Date::Parse('2010-01-01'), $start, 3);
        $blackoutAfter = new TestBlackoutItemView(2, $end, Date::Parse('2012-01-01'), 1);
        $blackoutDuring = new TestBlackoutItemView(3, $start, $end, 4);
        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetBlackoutsWithin')
                                        ->with($this->equalTo($date))
                                        ->willReturn([$blackoutBefore, $blackoutAfter, $blackoutDuring]);

        $reservationBefore = new TestReservationItemView(1, Date::Parse('2010-01-01'), $start, 1);
        $reservationAfter = new TestReservationItemView(2, $end, Date::Parse('2012-01-01'), 2);

        $reservationViewRepository->expects($this->once())
                                        ->method('GetReservations')
                                        ->with($this->equalTo($start), $this->equalTo($end))
                                        ->willReturn([$reservationBefore, $reservationAfter]);

        $series = BlackoutSeries::Create($userId, $title, $date);
        $series->AddResourceId($resourceIds[0]);
        $series->AddResourceId($resourceIds[1]);
        $series->AddResourceId($resourceIds[2]);

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $result = $service->Add(
            blackoutDate: $date,
            resourceIds: $resourceIds,
            title: $title,
            reservationConflictResolution: $this->conflictHandler,
            repeatOptions: new RepeatNone()
        );

        $this->assertTrue($result->WasSuccessful());
        $series->_ResetBlackoutIteration();
        $this->blackoutRepository->_Added->_ResetBlackoutIteration();
        $this->assertEquals($series, $this->blackoutRepository->_Added);
    }

    public function testDoesNotAddAnyBlackoutsIfThereAreConflictingBlackoutTimes()
    {
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-02-02 02:02:02');
        $date = new DateRange($start, $end);
        $resourceIds = [2, 3];
        $title = 'title';

        $blackoutDuring = new TestBlackoutItemView(1, $start, $end, 3);
        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->atLeastOnce())
                                        ->method('GetBlackoutsWithin')
                                        ->with($this->anything())
                                        ->willReturn([$blackoutDuring]);

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $result = $service->Add(
            blackoutDate: $date,
            resourceIds: $resourceIds,
            title: $title,
            reservationConflictResolution: $this->conflictHandler,
            repeatOptions: new RepeatNone()
        );

        $this->assertFalse($result->WasSuccessful());
    }

    public function testConflictHandlerActsOnEachConflictingReservationAndSavesBlackout()
    {
        $userId = $this->fakeUser->UserId;
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-02-02 02:02:02');
        $date = new DateRange($start, $end);
        $resourceId = 2;
        $resourceIds = [$resourceId];
        $title = 'title';

        $series = BlackoutSeries::Create($userId, $title, $date);
        $series->AddResourceId(2);

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetBlackoutsWithin')
                                        ->with($this->equalTo($date))
                                        ->willReturn([]);

        $reservation1 = new TestReservationItemView(1, $start, $end, 2);
        $reservation2 = new TestReservationItemView(2, $start, $end, 2);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetReservations')
                                        ->with($this->equalTo($start), $this->equalTo($end))
                                        ->willReturn([$reservation1, $reservation2]);

        $conflictHandler = $this->createMock(IReservationConflictResolution::class);
        $conflictHandler->expects($this->exactly(2))
                              ->method('Handle')
                              ->willReturn(true);

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $result = $service->Add(
            blackoutDate: $date,
            resourceIds: $resourceIds,
            title: $title,
            reservationConflictResolution: $conflictHandler,
            repeatOptions: new RepeatNone()
        );

        $this->assertTrue($result->WasSuccessful());
        $series->_ResetBlackoutIteration();
        $this->blackoutRepository->_Added->_ResetBlackoutIteration();
        $this->assertEquals($series, $this->blackoutRepository->_Added);
    }

    public function testConflictHandlerReportsConflictingReservationAndDoesNotSaveBlackout()
    {
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-02-02 02:02:02');
        $date = new DateRange($start, $end);
        $resourceId = 2;
        $resourceIds = [$resourceId];
        $title = 'title';

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetBlackoutsWithin')
                                        ->with($this->equalTo($date))
                                        ->willReturn([]);

        $reservation1 = new TestReservationItemView(1, $start, $end, 2);
        $reservation2 = new TestReservationItemView(2, $start, $end, 2);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetReservations')
                                        ->with($this->equalTo($start), $this->equalTo($end))
                                        ->willReturn([$reservation1, $reservation2]);

        $conflictHandler = $this->createMock(IReservationConflictResolution::class);
        $conflictHandler->expects($this->exactly(2))
                              ->method('Handle')
                              ->willReturnCallback(function ($reservation) use ($reservation2) {
                                  return $this->equalTo($reservation2)->evaluate($reservation, '', true);
                              });

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $result = $service->Add(
            blackoutDate: $date,
            resourceIds: $resourceIds,
            title: $title,
            reservationConflictResolution: $conflictHandler,
            repeatOptions: new RepeatNone()
        );

        $this->assertFalse($result->WasSuccessful());
    }

    public function testBookAroundQueriesReservationsOnceForALongBlackout(): void
    {
        $start = Date::Parse(dateString: '2099-01-01', timezone: 'UTC');
        $end = $start->AddDays(365);
        $resourceIds = [1, 2, 3, 4];
        $reservations = [];
        $expectedBlackouts = [];
        $nextStart = $start;
        foreach (range(start: 1, end: 24) as $week) {
            $bookingStart = $start->AddDays(7 * $week);
            $bookingEnd = $bookingStart->AddHours(1);
            $resourceId = $resourceIds[($week - 1) % count($resourceIds)];
            $reservations[] = new TestReservationItemView(id: $week, startDate: $bookingStart, endDate: $bookingEnd, resourceId: $resourceId);
            $expectedBlackouts[] = new DateRange(begin: $nextStart, end: $bookingStart);
            $nextStart = $bookingEnd;
        }
        $expectedBlackouts[] = new DateRange(begin: $nextStart, end: $end);

        $queries = [];
        $this->reservationViewRepository->expects($this->once())->method('GetBlackoutsWithin')->willReturn([]);
        $this->reservationViewRepository->method('GetReservations')->willReturnCallback(
            static function (Date $queryStart, Date $queryEnd, $userIds, $userLevel, $scheduleIds, $resourceIds) use ($reservations, &$queries): array {
                $queries[] = $resourceIds;
                $queryRange = new DateRange(begin: $queryStart, end: $queryEnd);
                return array_filter(
                    array: $reservations,
                    callback: static fn (ReservationItemView $reservation) => $queryRange->Overlaps($reservation->Date)
                );
            }
        );

        $result = $this->service->Add(
            blackoutDate: new DateRange(begin: $start, end: $end),
            resourceIds: $resourceIds,
            title: 'Maintenance',
            reservationConflictResolution: new ReservationConflictBookAround(),
            repeatOptions: new RepeatNone()
        );

        $this->assertTrue($result->WasSuccessful());
        $this->assertCount(1, $queries);
        $this->assertSame($resourceIds, $queries[0]);
        $this->assertSame($resourceIds, $this->blackoutRepository->_Added->ResourceIds());
        $this->assertEquals($expectedBlackouts, array_values(array_map(
            callback: static fn (Blackout $blackout) => $blackout->Date(),
            array: $this->blackoutRepository->_Added->AllBlackouts()
        )));
    }

    public function testBookAroundKeepsTheFreeTimeBetweenOverlappingBookings(): void
    {
        $at = static fn (int $hour): Date => Date::Parse(dateString: "2099-01-01 {$hour}:00", timezone: 'UTC');
        $this->reservationViewRepository->expects($this->once())->method('GetBlackoutsWithin')->willReturn([]);
        $this->reservationViewRepository->method('GetReservations')->willReturn([
            new TestReservationItemView(id: 1, startDate: $at(16), endDate: $at(18), resourceId: 1),
            new TestReservationItemView(id: 2, startDate: $at(12), endDate: $at(14), resourceId: 2),
            new TestReservationItemView(id: 3, startDate: $at(7), endDate: $at(9), resourceId: 1),
            new TestReservationItemView(id: 4, startDate: $at(10), endDate: $at(12), resourceId: 2),
            new TestReservationItemView(id: 5, startDate: $at(13), endDate: $at(15), resourceId: 1),
            new TestReservationItemView(id: 6, startDate: $at(9), endDate: $at(10), resourceId: 3),
        ]);

        $result = $this->service->Add(
            blackoutDate: new DateRange(begin: $at(8), end: $at(17)),
            resourceIds: [1, 2],
            title: 'Maintenance',
            reservationConflictResolution: new ReservationConflictBookAround(),
            repeatOptions: new RepeatNone()
        );

        $this->assertTrue($result->WasSuccessful());
        $this->assertEquals(
            [new DateRange(begin: $at(9), end: $at(10)), new DateRange(begin: $at(15), end: $at(16))],
            array_values(array_map(
                callback: static fn (Blackout $blackout) => $blackout->Date(),
                array: $this->blackoutRepository->_Added->AllBlackouts()
            ))
        );
    }

    public function testBookAroundUsesBothOccurrencesOfTheRepeatedHour(): void
    {
        $range = DateRange::Create(beginString: '2026-10-25 00:00', endString: '2026-10-25 03:00', timezoneString: 'Europe/London');
        $at = static fn (string $time): Date => Date::FromDatabase("2026-10-25 $time:00");
        $this->reservationViewRepository->method('GetBlackoutsWithin')->willReturn([]);
        $this->reservationViewRepository->method('GetReservations')->willReturn([
            new TestReservationItemView(id: 1, startDate: $at('00:15'), endDate: $at('00:45'), resourceId: 1),
            new TestReservationItemView(id: 2, startDate: $at('01:00'), endDate: $at('01:10'), resourceId: 1),
        ]);

        $result = $this->service->Add(
            blackoutDate: $range,
            resourceIds: [1],
            title: 'Clock change blackout',
            reservationConflictResolution: new ReservationConflictBookAround(),
            repeatOptions: new RepeatNone()
        );

        $this->assertTrue($result->WasSuccessful());
        $this->assertEqualsCanonicalizing(
            [
                ['2026-10-24 23:00:00', '2026-10-25 00:15:00'],
                ['2026-10-25 00:45:00', '2026-10-25 01:00:00'],
                ['2026-10-25 01:10:00', '2026-10-25 03:00:00'],
            ],
            array_values(array_map(
                callback: static fn (Blackout $blackout): array => [$blackout->StartDate()->ToDatabase(), $blackout->EndDate()->ToDatabase()],
                array: $this->blackoutRepository->_Added->AllBlackouts()
            ))
        );
    }

    public function testBookAroundRejectsACompletelyBookedNewBlackout(): void
    {
        $start = Date::FromDatabase('2099-01-01 09:00:00');
        $middle = $start->AddHours(1);
        $end = $middle->AddHours(1);
        $this->reservationViewRepository->method('GetBlackoutsWithin')->willReturn([]);
        $this->reservationViewRepository->expects($this->once())->method('GetReservations')->willReturn([
            new TestReservationItemView(id: 1, startDate: $start, endDate: $middle, resourceId: 1),
            new TestReservationItemView(id: 2, startDate: $middle, endDate: $end, resourceId: 2),
        ]);

        $result = $this->service->Add(
            blackoutDate: new DateRange(begin: $start, end: $end),
            resourceIds: [1, 2],
            title: 'Fully booked',
            reservationConflictResolution: new ReservationConflictBookAround(),
            repeatOptions: new RepeatNone()
        );

        $this->assertFalse($result->WasSuccessful());
        $this->assertNull($this->blackoutRepository->_Added);
    }

    public function testChecksAndCreatesForEachRecurringDate()
    {
        $userId = $this->fakeUser->UserId;
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-01-01 02:02:02');
        $range = new DateRange($start, $end);
        $resourceId = 1;
        $resourceIds = [$resourceId];
        $title = 'title';
        $repeatEnd = $start->AddDays(3);

        $repeatDaily = new RepeatDaily(1, $repeatEnd);
        $repeatDates = $repeatDaily->GetDates($range);

        /** @var DateRange[] $allDates */
        $allDates = array_merge([$range], $repeatDates);

        $series = BlackoutSeries::Create($userId, $title, $range);
        $series->Repeats($repeatDaily);
        $series->AddResourceId($resourceId);

        foreach ($repeatDates as $date) {
            $series->AddBlackout(new Blackout($date));
        }

        $this->assertEquals(4, count($allDates), 'should create 4 blackouts');

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository
            ->expects($this->exactly(count($allDates)))
            ->method('GetBlackoutsWithin')
            ->willReturn([]);

        $reservationViewRepository
            ->expects($this->exactly(count($allDates)))
            ->method('GetReservations')
            ->willReturn([]);

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $result = $service->Add(
            blackoutDate: $range,
            resourceIds: $resourceIds,
            title: $title,
            reservationConflictResolution: $this->conflictHandler,
            repeatOptions: $repeatDaily
        );
        $this->assertTrue($result->WasSuccessful());
        $series->_ResetBlackoutIteration();
        $this->blackoutRepository->_Added->_ResetBlackoutIteration();
        $this->assertEquals($series, $this->blackoutRepository->_Added);
    }

    public function testNothingIsCheckedIfTimesAreInvalid()
    {
        $date = DateRange::Create('2011-01-01 00:00:00', '2011-01-01 00:00:00', 'UTC');
        $result = $this->service->Add($date, [1], 'title', $this->conflictHandler, new RepeatNone());

        $this->assertFalse($result->WasSuccessful());
        $this->assertNotEmpty($result->Message());
    }

    public function testAddReturnsErrorWhenRecurringBlackoutHasNoTerminationDate()
    {
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-01-01 02:02:02');
        $date = new DateRange($start, $end);
        $resourceIds = [1];
        $title = 'title';

        $repeatWeekly = new RepeatWeekly(1, NullDate::Instance(), [1, 3, 5]);

        $result = $this->service->Add($date, $resourceIds, $title, $this->conflictHandler, $repeatWeekly);

        $this->assertFalse($result->WasSuccessful());
        $this->assertNotEmpty($result->Message());
        $this->assertNull($this->blackoutRepository->_Added);
    }

    public function testUpdateReturnsErrorWhenRecurringBlackoutHasNoTerminationDate()
    {
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-01-01 02:02:02');
        $date = new DateRange($start, $end);
        $resourceIds = [1];
        $title = 'title';
        $blackoutInstanceId = 10;

        $repeatWeekly = new RepeatWeekly(1, NullDate::Instance(), [1, 3, 5]);

        $result = $this->service->Update(
            $blackoutInstanceId,
            $date,
            $resourceIds,
            $title,
            $this->conflictHandler,
            $repeatWeekly,
            SeriesUpdateScope::FullSeries
        );

        $this->assertFalse($result->WasSuccessful());
        $this->assertNotEmpty($result->Message());
        $this->assertNull($this->blackoutRepository->_Updated);
    }

    public function testAddAllowsCustomRecurringBlackoutWithoutTerminationDate()
    {
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-01-01 02:02:02');
        $date = new DateRange($start, $end);
        $resourceIds = [1];
        $title = 'title';
        $repeatCustom = new RepeatCustom([Date::Parse('2011-01-03'), Date::Parse('2011-01-05')]);

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->exactly(3))
                                        ->method('GetBlackoutsWithin')
                                        ->willReturn([]);

        $reservationViewRepository->expects($this->exactly(3))
                                        ->method('GetReservations')
                                        ->willReturn([]);

        $service = $this->createService(reservationViewRepository: $reservationViewRepository);
        $result = $service->Add(
            blackoutDate: $date,
            resourceIds: $resourceIds,
            title: $title,
            reservationConflictResolution: $this->conflictHandler,
            repeatOptions: $repeatCustom
        );

        $this->assertTrue($result->WasSuccessful());
        $this->assertNotNull($this->blackoutRepository->_Added);
    }

    public function testDeletesBlackoutById()
    {
        $blackoutId = 123;
        $scope = SeriesUpdateScope::ThisInstance;


        $this->service->Delete($blackoutId, $scope);
        $this->assertEquals($blackoutId, $this->blackoutRepository->_DeletedId);
    }

    public function testDeletesBlackoutSeriesByInstanceId()
    {
        $blackoutId = 123;
        $scope = SeriesUpdateScope::FullSeries;

        $this->service->Delete($blackoutId, $scope);
        $this->assertEquals($blackoutId, $this->blackoutRepository->_DeletedSeriesId);
    }

    public function testGetsBlackoutsThatUserCanManageIfNotAdmin()
    {
        $userId = $this->fakeUser->UserId;
        $this->fakeUser->IsAdmin = false;
        $pageNumber = 10;
        $pageSize = 20;
        $filter = new BlackoutFilter();

        $groupIds = [1, 2, 3];
        $groups = [
            new UserGroup(groupId: 1, groupName: 'group1'),
            new UserGroup(groupId: 2, groupName: 'group2'),
            new UserGroup(groupId: 3, groupName: 'group3'),
        ];

        $expectedFilter = $filter->GetFilter();
        $adminFilter = new SqlFilterIn(new SqlFilterColumn('r', ColumnNames::RESOURCE_ADMIN_GROUP_ID), $groupIds);
        $adminFilter->_Or(new SqlFilterIn(new SqlFilterColumn(TableNames::SCHEDULES, ColumnNames::SCHEDULE_ADMIN_GROUP_ID), $groupIds));
        $expectedFilter->_And($adminFilter);

        $date = Date::Now();
        $resourceId1 = 111;
        $resourceId2 = 222;

        $b1 = new TestBlackoutItemView(1, $date, $date, $resourceId1);
        $b2 = new TestBlackoutItemView(2, $date, $date, $resourceId2);
        $blackouts = [$b1, $b2];

        $roles = [RoleLevel::RESOURCE_ADMIN, RoleLevel::SCHEDULE_ADMIN];
        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->once())
                             ->method('LoadGroups')
                             ->with($this->equalTo($userId), $this->equalTo($roles))
                             ->willReturn($groups);

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetBlackoutList')
                                        ->with(
                                            $this->equalTo($pageNumber),
                                            $this->equalTo($pageSize),
                                            $this->isNull(),
                                            $this->isNull(),
                                            $this->equalTo($expectedFilter)
                                        )
                                        ->willReturn(new PageableData($blackouts));

        $service = $this->createService(
            reservationViewRepository: $reservationViewRepository,
            userRepository: $userRepository
        );
        $service->LoadFiltered(
            pageNumber: $pageNumber,
            pageSize: $pageSize,
            sortField: null,
            sortDirection: null,
            filter: $filter,
            user: $this->fakeUser
        );
    }

    public function testLoadsBlackoutByInstanceId()
    {
        $id = 123231;
        $userId = 89191;
        $user = $this->createMock('User');
        $resource = new BlackoutResource(1, 'name', 3);

        $series = BlackoutSeries::Create(1, 'title', new TestDateRange());
        $series->AddResource($resource);

        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->once())
                             ->method('LoadById')
                             ->with($this->equalTo($userId))
                             ->willReturn($user);

        $this->blackoutRepository->_Series = $series;

        $user->expects($this->once())
             ->method('IsResourceAdminFor')
             ->with($this->equalTo($resource))
             ->willReturn(true);

        $service = $this->createService(userRepository: $userRepository);
        $actualSeries = $service->LoadBlackout(blackoutId: $id, userId: $userId);

        $this->assertEquals($series, $actualSeries);
        $this->assertEquals($id, $this->blackoutRepository->_LoadedBlackoutId);
    }

    public function testLoadBlackoutReturnsNullWhenBlackoutDoesNotExist(): void
    {
        $this->blackoutRepository->_Series = null;
        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->never())->method('LoadById');

        $service = $this->createService(userRepository: $userRepository);

        $this->assertNull($service->LoadBlackout(blackoutId: 999, userId: 1));
    }

    public function testUpdatesBlackoutForEachResourceWhenNoConflicts()
    {
        $userId = $this->fakeUser->UserId;
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-02-02 02:02:02');
        $date = new DateRange($start, $end);
        $resourceIds = [1, 2, 3];
        $title = 'title';
        $seriesId = 111;
        $blackoutInstanceId = 10;

        $blackoutBefore = new TestBlackoutItemView(1, Date::Parse('2010-01-01'), $start, 3);
        $blackoutAfter = new TestBlackoutItemView(2, $end, Date::Parse('2012-01-01'), 1);
        $blackoutDuringDiffResource = new TestBlackoutItemView(3, $start, $end, 4);
        $blackoutDuringSameSeries = new TestBlackoutItemView(3, $start, $end, 1, $seriesId);

        $series = BlackoutSeries::Create(1, 'old title', new TestDateRange());
        $series->WithId($seriesId);
        $user = $this->createStub('User');

        $reservationBefore = new TestReservationItemView(1, Date::Parse('2010-01-01'), $start, 1);
        $reservationAfter = new TestReservationItemView(2, $end, Date::Parse('2012-01-01'), 2);

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetBlackoutsWithin')
                                        ->with($this->equalTo($date))
                                        ->willReturn([$blackoutBefore, $blackoutAfter, $blackoutDuringDiffResource, $blackoutDuringSameSeries]);

        $reservationViewRepository->expects($this->once())
                                        ->method('GetReservations')
                                        ->with($this->equalTo($start), $this->equalTo($end))
                                        ->willReturn([$reservationBefore, $reservationAfter]);

        $user->method('IsResourceAdminFor')
             ->willReturn(true);

        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->once())
                             ->method('LoadById')
                             ->with($this->equalTo($userId))
                             ->willReturn($user);

        $this->blackoutRepository->_Series = $series;

        $service = $this->createService(
            reservationViewRepository: $reservationViewRepository,
            userRepository: $userRepository
        );
        $result = $service->Update(
            blackoutInstanceId: $blackoutInstanceId,
            blackoutDate: $date,
            resourceIds: $resourceIds,
            title: $title,
            reservationConflictResolution: $this->conflictHandler,
            repeatOptions: new RepeatNone(),
            scope: SeriesUpdateScope::FullSeries
        );

        $this->assertTrue($result->WasSuccessful());

        $this->assertEquals($title, $series->Title());
        $this->assertEquals($series, $this->blackoutRepository->_Updated);
    }

    public function testDoesNotUpdateAnyBlackoutsIfThereAreConflictingBlackoutTimes()
    {
        $userId = $this->fakeUser->UserId;
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-02-02 02:02:02');
        $date = new DateRange($start, $end);
        $resourceIds = [2, 3];
        $title = 'title';
        $blackoutInstanceId = 199;

        $user = $this->createStub('User');
        $series = BlackoutSeries::Create(1, 'old title', new TestDateRange());
        $series->WithId(1);

        $blackoutDuring = new TestBlackoutItemView(1, $start, $end, 3, 10);
        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->atLeastOnce())
                                        ->method('GetBlackoutsWithin')
                                        ->with($this->anything())
                                        ->willReturn([$blackoutDuring]);

        $user->method('IsResourceAdminFor')
             ->willReturn(true);

        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->once())
                             ->method('LoadById')
                             ->with($this->equalTo($userId))
                             ->willReturn($user);

        $this->blackoutRepository->_Series = $series;

        $service = $this->createService(
            reservationViewRepository: $reservationViewRepository,
            userRepository: $userRepository
        );
        $result = $service->Update(
            blackoutInstanceId: $blackoutInstanceId,
            blackoutDate: $date,
            resourceIds: $resourceIds,
            title: $title,
            reservationConflictResolution: $this->conflictHandler,
            repeatOptions: new RepeatNone(),
            scope: SeriesUpdateScope::FullSeries
        );

        $this->assertFalse($result->WasSuccessful());
    }

    public function testConflictHandlerActsOnEachConflictingReservationAndUpdatesBlackout()
    {
        $userId = $this->fakeUser->UserId;
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-02-02 02:02:02');
        $date = new DateRange($start, $end);
        $resourceId = 2;
        $resourceIds = [$resourceId];
        $title = 'title';

        $seriesId = 111;
        $blackoutInstanceId = 10;

        $series = BlackoutSeries::Create(1, 'old title', new TestDateRange());
        $series->WithId($seriesId);
        $user = $this->createStub('User');

        $user->method('IsResourceAdminFor')
             ->willReturn(true);

        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->once())
                             ->method('LoadById')
                             ->with($this->equalTo($userId))
                             ->willReturn($user);

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetBlackoutsWithin')
                                        ->with($this->equalTo($date))
                                        ->willReturn([]);

        $reservation1 = new TestReservationItemView(1, $start, $end, 2);
        $reservation2 = new TestReservationItemView(2, $start, $end, 2);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetReservations')
                                        ->with($this->equalTo($start), $this->equalTo($end))
                                        ->willReturn([$reservation1, $reservation2]);

        $conflictHandler = $this->createMock(IReservationConflictResolution::class);
        $conflictHandler->expects($this->exactly(2))
                              ->method('Handle')
                              ->willReturn(true);

        $this->blackoutRepository->_Series = $series;

        $service = $this->createService(
            reservationViewRepository: $reservationViewRepository,
            userRepository: $userRepository
        );
        $result = $service->Update(
            blackoutInstanceId: $blackoutInstanceId,
            blackoutDate: $date,
            resourceIds: $resourceIds,
            title: $title,
            reservationConflictResolution: $conflictHandler,
            repeatOptions: new RepeatNone(),
            scope: SeriesUpdateScope::FullSeries
        );

        $this->assertTrue($result->WasSuccessful());
        $this->assertEquals($series, $this->blackoutRepository->_Updated);
    }

    public function testConflictHandlerReportsConflictingReservationAndDoesNotUpdateBlackout()
    {
        $userId = $this->fakeUser->UserId;
        $start = Date::Parse('2011-01-01 01:01:01');
        $end = Date::Parse('2011-02-02 02:02:02');
        $date = new DateRange($start, $end);
        $resourceId = 2;
        $resourceIds = [$resourceId];
        $title = 'title';

        $seriesId = 111;
        $blackoutInstanceId = 10;

        $series = BlackoutSeries::Create(1, 'old title', new TestDateRange());
        $series->WithId($seriesId);
        $user = $this->createStub('User');

        $user->method('IsResourceAdminFor')
             ->willReturn(true);

        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->once())
                             ->method('LoadById')
                             ->with($this->equalTo($userId))
                             ->willReturn($user);

        $reservationViewRepository = $this->createMock(IReservationViewRepository::class);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetBlackoutsWithin')
                                        ->with($this->equalTo($date))
                                        ->willReturn([]);

        $reservation1 = new TestReservationItemView(1, $start, $end, 2);
        $reservation2 = new TestReservationItemView(2, $start, $end, 2);
        $reservationViewRepository->expects($this->once())
                                        ->method('GetReservations')
                                        ->with($this->equalTo($start), $this->equalTo($end))
                                        ->willReturn([$reservation1, $reservation2]);

        $conflictHandler = $this->createMock(IReservationConflictResolution::class);
        $conflictHandler->expects($this->exactly(2))
                              ->method('Handle')
                              ->willReturn(false);

        $this->blackoutRepository->_Series = $series;

        $service = $this->createService(
            reservationViewRepository: $reservationViewRepository,
            userRepository: $userRepository
        );
        $result = $service->Update(
            blackoutInstanceId: $blackoutInstanceId,
            blackoutDate: $date,
            resourceIds: $resourceIds,
            title: $title,
            reservationConflictResolution: $conflictHandler,
            repeatOptions: new RepeatNone(),
            scope: SeriesUpdateScope::FullSeries
        );

        $this->assertFalse($result->WasSuccessful());
    }
}
