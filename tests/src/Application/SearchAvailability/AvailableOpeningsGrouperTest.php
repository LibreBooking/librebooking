<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Application\SearchAvailability;

use AvailableOpeningView;
use Date;
use LibreBooking\Application\SearchAvailability\AvailableOpeningsGrouper;
use LibreBooking\Application\SearchAvailability\ResourceOpenings;
use TestBase;
use TestResourceDto;

require_once(ROOT_DIR . 'Presenters/SearchAvailabilityPresenter.php');

class AvailableOpeningsGrouperTest extends TestBase
{
    public function testNoOpeningsGiveNoGroups(): void
    {
        $this->assertSame([], AvailableOpeningsGrouper::byResourceAndDay(openings: [], timezone: 'UTC'));
    }

    public function testGroupsByResourceThenDayKeepingSearchOrder(): void
    {
        $room = new TestResourceDto(id: 1, name: 'Room');
        $lab = new TestResourceDto(id: 2, name: 'Lab');
        $openings = [
            $this->opening(resource: $lab, start: '2025-01-15 09:00', end: '2025-01-15 10:00'),
            $this->opening(resource: $room, start: '2025-01-15 08:00', end: '2025-01-15 09:00'),
            $this->opening(resource: $lab, start: '2025-01-16 09:00', end: '2025-01-16 10:00'),
            $this->opening(resource: $lab, start: '2025-01-15 11:00', end: '2025-01-15 12:00'),
            $this->opening(resource: $room, start: '2025-01-15 13:00', end: '2025-01-15 14:00'),
        ];

        $grouped = AvailableOpeningsGrouper::byResourceAndDay(openings: $openings, timezone: 'UTC');

        // Resources in the order their first opening was found, days in the
        // order they first appear, openings in search order within each day
        $this->assertSame([
            ['Lab', [
                ['2025-01-15 09:00', '2025-01-15 11:00'],
                ['2025-01-16 09:00'],
            ]],
            ['Room', [
                ['2025-01-15 08:00', '2025-01-15 13:00'],
            ]],
        ], $this->summarize(grouped: $grouped, timezone: 'UTC'));

        $this->assertSame($lab, $grouped[0]->resource());
        $this->assertSame($openings[0], $grouped[0]->days()[0]->openings()[0]);
    }

    public function testGroupsByResourceIdNotByInstance(): void
    {
        $first = new TestResourceDto(id: 7, name: 'Room');
        $sameResourceAgain = new TestResourceDto(id: 7, name: 'Room');
        $openings = [
            $this->opening(resource: $first, start: '2025-01-15 08:00', end: '2025-01-15 09:00'),
            $this->opening(resource: $sameResourceAgain, start: '2025-01-15 10:00', end: '2025-01-15 11:00'),
        ];

        $grouped = AvailableOpeningsGrouper::byResourceAndDay(openings: $openings, timezone: 'UTC');

        $this->assertCount(1, $grouped);
        $this->assertSame($first, $grouped[0]->resource());
        $this->assertCount(2, $grouped[0]->days()[0]->openings());
    }

    public function testAnOpeningBelongsToTheDayItStartsOnInTheUsersTimezone(): void
    {
        $room = new TestResourceDto(id: 1, name: 'Room');
        // 02:00 UTC on the 16th is still 21:00 on the 15th in Bogota (UTC-5)
        $openings = [
            $this->opening(resource: $room, start: '2025-01-15 14:00', end: '2025-01-15 15:00'),
            $this->opening(resource: $room, start: '2025-01-16 02:00', end: '2025-01-16 03:00'),
        ];

        $inBogota = AvailableOpeningsGrouper::byResourceAndDay(openings: $openings, timezone: 'America/Bogota');
        $this->assertSame([
            ['Room', [['2025-01-15 09:00', '2025-01-15 21:00']]],
        ], $this->summarize(grouped: $inBogota, timezone: 'America/Bogota'));

        $inUtc = AvailableOpeningsGrouper::byResourceAndDay(openings: $openings, timezone: 'UTC');
        $this->assertSame([
            ['Room', [['2025-01-15 14:00'], ['2025-01-16 02:00']]],
        ], $this->summarize(grouped: $inUtc, timezone: 'UTC'));
    }

    public function testADaysDateIsTheStartOfItsFirstOpeningInTheUsersTimezone(): void
    {
        $room = new TestResourceDto(id: 1, name: 'Room');
        // 02:00 UTC on the 16th is still 21:00 on the 15th in Bogota (UTC-5), the day it is grouped under
        $first = $this->opening(resource: $room, start: '2025-01-16 02:00', end: '2025-01-16 03:00');
        $second = $this->opening(resource: $room, start: '2025-01-16 03:00', end: '2025-01-16 04:00');

        $grouped = AvailableOpeningsGrouper::byResourceAndDay(openings: [$first, $second], timezone: 'America/Bogota');

        $date = $grouped[0]->days()[0]->date();
        $this->assertSame('2025-01-15 21:00', $date->Format(format: 'Y-m-d H:i'));
        $this->assertTrue($date->Equals(date: $first->Start()));
    }

    private function opening(TestResourceDto $resource, string $start, string $end): AvailableOpeningView
    {
        return new AvailableOpeningView(
            resource: $resource,
            start: Date::Parse(dateString: $start, timezone: 'UTC'),
            end: Date::Parse(dateString: $end, timezone: 'UTC')
        );
    }

    /**
     * Resource names with the start of each opening per day, in the given timezone.
     *
     * @param ResourceOpenings[] $grouped
     * @return array<int, array{0: string, 1: list<list<string>>}>
     */
    private function summarize(array $grouped, string $timezone): array
    {
        $summary = [];
        foreach ($grouped as $resourceOpenings) {
            $days = [];
            foreach ($resourceOpenings->days() as $day) {
                $days[] = array_map(
                    callback: fn (AvailableOpeningView $opening) => $opening->Start()
                        ->ToTimezone(timezone: $timezone)
                        ->Format(format: 'Y-m-d H:i'),
                    array: $day->openings()
                );
            }
            $summary[] = [$resourceOpenings->resource()->GetName(), $days];
        }

        return $summary;
    }
}
