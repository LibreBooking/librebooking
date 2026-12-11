<?php

declare(strict_types=1);

require_once(__DIR__ . '/DatabaseTestCase.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/ManageBlackoutsService.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/ReservationConflictResolution.php');

final class BlackoutDatabaseTest extends DatabaseTestCase
{
    public function testEditingOneOccurrenceAroundABookingPersistsBothFreeIntervals(): void
    {
        $this->requireLoadedSchema();
        $db = $this->realDatabase();
        ServiceLocator::SetDatabase($db);
        $ownerId = $db->ExecuteInsert(new AdHocCommand(
            "INSERT INTO users (email, password, salt, timezone, language, date_created, status_id)
             VALUES ('blackout-update@example.invalid', '', '', 'UTC', 'en_us', NOW(), 1)"
        ));
        $resource = BookableResource::CreateNew(resourceName: 'Blackout update resource', scheduleId: 1);
        try {
            (new ResourceRepository())->Add($resource);
            $this->fakeUser->UserId = $ownerId;
            $users = $this->createStub(IUserRepository::class);
            $admin = $this->createStub(User::class);
            $admin->method('IsResourceAdminFor')->willReturn(true);
            $users->method('LoadById')->willReturn($admin);

            $start = Date::Parse(dateString: '2099-01-01 09:00:00', timezone: 'UTC');
            $bookingStart = $start->AddHours(1);
            $bookingEnd = $start->AddHours(2);
            $end = $start->AddHours(3);
            $range = new DateRange(begin: $start, end: $end);

            $reservations = new ReservationRepository();
            $booking = ReservationSeries::Create(
                userId: $ownerId,
                resource: $resource,
                title: 'Synthetic booking',
                description: '',
                reservationDate: new DateRange(begin: $bookingStart, end: $bookingEnd),
                repeatOptions: new RepeatNone(),
                bookedBy: $this->fakeUser
            );
            $reservations->Add($booking);

            $blackouts = new BlackoutRepository();
            $series = BlackoutSeries::Create(
                userId: $ownerId,
                title: 'Original blackout',
                blackoutDate: new DateRange(begin: $bookingEnd, end: $end)
            );
            $series->AddResourceId($resource->GetId());
            $series->Repeats(new RepeatDaily(interval: 1, terminationDate: $start->AddDays(2)->GetDate()));
            $blackouts->Add($series);

            $view = new ReservationViewRepository();
            $original = $view->GetBlackoutsWithin($range);
            $this->assertCount(1, $original);
            $instanceId = $original[0]->InstanceId;
            $service = new ManageBlackoutsService(
                reservationViewRepository: $view,
                blackoutRepository: $blackouts,
                userRepository: $users
            );
            $result = $service->Update(
                blackoutInstanceId: $instanceId,
                blackoutDate: $range,
                resourceIds: [$resource->GetId()],
                title: 'Edited blackout',
                reservationConflictResolution: new ReservationConflictBookAround(),
                repeatOptions: new RepeatNone(),
                scope: SeriesUpdateScope::ThisInstance
            );

            $this->assertTrue($result->WasSuccessful());
            $edited = $blackouts->LoadByBlackoutId($instanceId);
            $this->assertNotNull($edited);
            $this->assertNotEquals($original[0]->SeriesId, $edited->Id());
            $this->assertSame('Edited blackout', $edited->Title());
            $this->assertEquals([$resource->GetId()], $edited->ResourceIds());
            $this->assertEqualsCanonicalizing(
                [
                    [$start->ToDatabase(), $bookingStart->ToDatabase()],
                    [$bookingEnd->ToDatabase(), $end->ToDatabase()],
                ],
                array_map(
                    callback: static fn (Blackout $blackout) => [$blackout->StartDate()->ToDatabase(), $blackout->EndDate()->ToDatabase()],
                    array: array_values($edited->AllBlackouts())
                )
            );
            $this->assertSame($start->ToDatabase(), $edited->CurrentBlackout()->StartDate()->ToDatabase());

            $nextDay = $view->GetBlackoutsWithin(new DateRange(begin: $start->AddDays(1), end: $end->AddDays(1)));
            $this->assertCount(1, $nextDay);
            $this->assertSame($original[0]->SeriesId, $nextDay[0]->SeriesId);
            $this->assertSame($bookingEnd->AddDays(1)->ToDatabase(), $nextDay[0]->StartDate->ToDatabase());
            $this->assertSame($end->AddDays(1)->ToDatabase(), $nextDay[0]->EndDate->ToDatabase());
            $this->assertNotNull($reservations->LoadByReferenceNumber($booking->CurrentInstance()->ReferenceNumber()));
        } finally {
            $db->Execute(new AdHocCommand('DELETE FROM blackout_series WHERE owner_id = ' . $ownerId));
            $db->Execute(new AdHocCommand('DELETE FROM users WHERE user_id = ' . $ownerId));
            if ($resource->GetId() !== null) {
                $db->Execute(new AdHocCommand('DELETE FROM resources WHERE resource_id = ' . (int)$resource->GetId()));
            }
        }
    }
}
