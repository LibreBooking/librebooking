<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use Date;
use DateRange;
use EmbeddedCalendarTitleFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use ReservationItemView;
use ReservationListing;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Presenters/EmbeddedCalendarPresenter.php');

/**
 * The calendar that other websites embed.
 */
class ExportGoldenTest extends GoldenTemplateTestCase
{
    private const TIMEZONE = 'America/New_York';

    protected function setUp(): void
    {
        parent::setUp();

        Date::_SetNow(self::date('2026-03-06 12:00'));
    }

    protected function tearDown(): void
    {
        Date::_ResetNow();

        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function views(): array
    {
        return [
            'agenda' => ['agenda'],
            'week' => ['week'],
            'month' => ['month'],
        ];
    }

    #[DataProvider('views')]
    public function testCalendarWithReservations(string $view): void
    {
        $vars = self::calendar(view: $view, reservations: [
            self::reservation(start: '2026-03-06 09:00', end: '2026-03-06 10:00', color: '#3399ff"'),
            self::reservation(start: '2026-03-06 14:00', end: '2026-03-07 15:30', color: ''),
            self::reservation(start: '2026-03-07 09:00', end: '2026-03-07 10:00', color: '#3399ff'),
        ]);

        $this->assertEnginesMatch(templateName: "Export/embedded-calendar-$view", vars: $vars);

        $output = $this->twigRenderer()->render(templateName: "Export/embedded-calendar-$view.twig", vars: $vars);
        $this->assertStringContainsString('href="https://example.com/?a=1&amp;rn=ref&quot;1"', $output);
        $this->assertStringContainsString('style="background-color:#3399ff&quot; !important;', $output);
        $this->assertStringContainsString('<br/>Room &amp; &lt;i&gt;Lab&lt;/i&gt;', $output);
    }

    #[DataProvider('views')]
    public function testCalendarWithoutReservations(string $view): void
    {
        $this->assertEnginesMatch(
            templateName: "Export/embedded-calendar-$view",
            vars: self::calendar(view: $view, reservations: [])
        );
    }

    #[TestWith(['week'])]
    #[TestWith(['month'])]
    public function testWeekdayNamesStartWithTheFirstDayShown(string $view): void
    {
        $monday = self::date('2026-03-02 00:00');
        $vars = ['Range' => new DateRange(begin: $monday, end: $monday->AddDays(7))]
            + self::calendar(view: $view, reservations: []);

        $this->assertEnginesMatch(templateName: "Export/embedded-calendar-$view", vars: $vars);

        $output = $this->twigRenderer()->render(templateName: "Export/embedded-calendar-$view.twig", vars: $vars);
        preg_match_all(pattern: '/"booked-weekday-name"[^>]*>\s*(\w+)/', subject: $output, matches: $names);
        $this->assertSame(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], $names[1]);
    }

    /**
     * The range of a month ends at the start of its last day. August 2026
     * ends on a Monday, so with weeks that start on Monday the last day has
     * a row of its own.
     */
    public function testMonthShowsItsLastDayWhenThatStartsAWeek(): void
    {
        $range = new DateRange(begin: self::date('2026-07-27 00:00'), end: self::date('2026-08-31 00:00'));
        $listing = new ReservationListing(targetTimezone: self::TIMEZONE, acceptableDateRange: $range);
        $listing->Add(self::reservation(start: '2026-08-31 09:00', end: '2026-08-31 10:00', color: ''));
        $vars = ['Range' => $range, 'Reservations' => $listing] + self::calendar(view: 'month', reservations: []);

        $this->assertEnginesMatch(templateName: 'Export/embedded-calendar-month', vars: $vars);

        $output = $this->twigRenderer()->render(templateName: 'Export/embedded-calendar-month.twig', vars: $vars);
        $this->assertStringContainsString('sd=2026-08-31"', $output);
        $this->assertSame(1, substr_count(haystack: $output, needle: 'class="booked-calendar-event"'));
    }

    /**
     * @param list<ReservationItemView> $reservations
     * @return array<string, mixed>
     */
    private static function calendar(string $view, array $reservations): array
    {
        $range = new DateRange(begin: self::date('2026-03-01 00:00'), end: self::date('2026-03-08 00:00'));
        $listing = new ReservationListing(targetTimezone: self::TIMEZONE, acceptableDateRange: $range);
        foreach ($reservations as $reservation) {
            $listing->Add($reservation);
        }

        return [
            'Reservations' => $listing,
            'Timezone' => self::TIMEZONE,
            'Range' => $range,
            'Width' => '14.285714285714%',
            'ReservationUrl' => 'https://example.com/?a=1&rn=',
            'ScheduleUrl' => 'https://example.com/?a=1&sd=',
            'ScriptUrl' => 'https://example.com/a"b',
            'TitleFormatter' => new EmbeddedCalendarTitleFormatter(
                timezone: self::TIMEZONE,
                displayType: $view,
                requestedFormat: 'date,resource'
            ),
        ];
    }

    private static function date(string $date): Date
    {
        return Date::Parse(dateString: $date, timezone: self::TIMEZONE);
    }

    private static function reservation(string $start, string $end, string $color): ReservationItemView
    {
        $reservation = new ReservationItemView(
            referenceNumber: 'ref"1',
            startDate: self::date($start),
            endDate: self::date($end),
            resourceName: 'Room &amp; <i>Lab</i>',
            resourceId: 1
        );
        $reservation->ResourceColor = $color;

        return $reservation;
    }
}
