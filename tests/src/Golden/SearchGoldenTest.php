<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use AvailableOpeningView;
use CustomAttribute;
use Date;
use LibreBooking\Application\SearchAvailability\AvailableOpeningsGrouper;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeType;
use ReservationItemView;
use ResourceType;
use Schedule;
use TestResourceDto;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'Pages/Ajax/AutoCompletePage.php');
require_once(ROOT_DIR . 'Presenters/SearchAvailabilityPresenter.php');
require_once(ROOT_DIR . 'tests/fakes/TestResourceDto.php');

/**
 * The pages "Search Reservations" and "Find A Time", with their results.
 */
class SearchGoldenTest extends GoldenTemplateTestCase
{
    private const TIMEZONE = 'America/New_York';

    private const USER_ID = 42;

    protected function setUp(): void
    {
        parent::setUp();

        $_SERVER['SCRIPT_NAME'] = '/Web/a"b&c.php';
        Date::_SetNow(self::date('2026-03-06 23:59'));
    }

    protected function tearDown(): void
    {
        Date::_ResetNow();

        parent::tearDown();
    }

    public function testReservationSearch(): void
    {
        $vars = [
            'UserNameFilter' => 'Ann O&#039;Neil (ann@example.com)',
            'UserIdFilter' => self::USER_ID,
            'Resources' => [new TestResourceDto(id: 1, name: 'Room &amp; <i>Lab</i>')],
            'Schedules' => [new Schedule(
                id: 3,
                name: 'Day &amp; <i>Night</i>',
                isDefault: true,
                weekdayStart: 0,
                daysVisible: 7,
                timezone: self::TIMEZONE
            )],
            'Today' => self::date('2026-03-06 09:00'),
            'Tomorrow' => self::date('2026-03-07 09:00'),
            'BeginDate' => self::date('2026-03-06 09:00'),
            'EndDate' => self::date('2026-03-13 09:00'),
        ] + self::pageVariables();

        $this->assertEnginesMatch(templateName: 'Search/search-reservations', vars: $vars);

        $output = $this->twigRenderer()->render(templateName: 'Search/search-reservations.twig', vars: $vars);
        $this->assertStringContainsString('action="/Web/a&quot;b&amp;c.php?action=search"', $output);
        $this->assertStringContainsString('<option value="1">Room &amp; &lt;i&gt;Lab&lt;/i&gt;</option>', $output);
        $this->assertStringContainsString('<option value="3">Day &amp; &lt;i&gt;Night&lt;/i&gt;</option>', $output);
    }

    public function testFoundReservations(): void
    {
        $pending = self::reservation(title: 'Tom &amp; <b>Jerry</b>');
        $pending->RequiresApproval = true;
        $vars = [
            'Reservations' => [$pending, self::reservation(title: ''), self::reservation(title: '0')],
            'Timezone' => self::TIMEZONE,
            'UserId' => self::USER_ID,
        ];

        $this->assertEnginesMatch(templateName: 'Search/search-reservations-results', vars: $vars);

        $output = $this->twigRenderer()->render(templateName: 'Search/search-reservations-results.twig', vars: $vars);
        $this->assertSame(1, substr_count(haystack: $output, needle: 'pending table-warning'));
        $this->assertStringContainsString('data-refnum="ref&quot;1"', $output);
        $this->assertStringContainsString('<td class="resource">Room &amp; &lt;i&gt;Lab&lt;/i&gt;</td>', $output);
    }

    public function testAvailabilitySearch(): void
    {
        $vars = [
            'Resources' => [new TestResourceDto(id: 1, name: 'R&amp;D <i>1</i>')],
            'ResourceTypes' => [new ResourceType(id: 5, name: 'Car', description: '')],
            'ResourceAttributes' => [self::attribute(id: 1, category: AttributeCategory::Resource->value)],
            'ResourceTypeAttributes' => [self::attribute(id: 2, category: AttributeCategory::ResourceType->value)],
            'TimeFormat' => 'g:i A',
            'Today' => self::date('2026-03-06 09:00'),
            'Tomorrow' => self::date('2026-03-07 09:00'),
        ] + self::pageVariables();

        $this->assertEnginesMatch(templateName: 'SearchAvailability/search-availability', vars: $vars);

        $output = $this->twigRenderer()->render(templateName: 'SearchAvailability/search-availability.twig', vars: $vars);
        $this->assertStringContainsString('<option value="1">R&amp;D &lt;i&gt;1&lt;/i&gt;</option>', $output);
        $this->assertMatchesRegularExpression('/id="startTime"[^>]*data-default="23:00"/', $output);
        $this->assertMatchesRegularExpression('/id="endTime"[^>]*data-default="00:00"/', $output);
        $this->assertMatchesRegularExpression('/<select id="resourceType" name=\'RESOURCE_TYPE_ID\'\s+class=/', $output);
    }

    public function testNoOpenings(): void
    {
        $this->assertEnginesMatch(
            templateName: 'SearchAvailability/search-availability-results',
            vars: ['OpeningsByResource' => [], 'OpeningCount' => 0]
        );
    }

    public function testFoundOpenings(): void
    {
        $room = new TestResourceDto(id: 1, name: 'R&amp;D <i>1</i>');
        $car = new TestResourceDto(id: 2, name: 'Car', color: '#ff0000');
        $openings = [
            self::opening(resource: $room, start: '2026-03-06 09:00', end: '2026-03-06 10:00'),
            self::opening(resource: $room, start: '2026-03-07 22:00', end: '2026-03-08 06:00'),
            self::opening(resource: $car, start: '2026-03-06 09:00', end: '2026-03-06 10:00'),
        ];

        $vars = [
            'OpeningsByResource' => AvailableOpeningsGrouper::byResourceAndDay(
                openings: $openings,
                timezone: self::TIMEZONE
            ),
            'OpeningCount' => count($openings),
        ];

        $this->assertEnginesMatch(templateName: 'SearchAvailability/search-availability-results', vars: $vars);
        $this->assertStringContainsString(
            '</i>R&amp;D &lt;i&gt;1&lt;/i&gt;',
            $this->twigRenderer()->render(templateName: 'SearchAvailability/search-availability-results.twig', vars: $vars)
        );
    }

    private static function date(string $date): Date
    {
        return Date::Parse(dateString: $date, timezone: self::TIMEZONE);
    }

    private static function opening(TestResourceDto $resource, string $start, string $end): AvailableOpeningView
    {
        return new AvailableOpeningView(resource: $resource, start: self::date($start), end: self::date($end));
    }

    private static function attribute(int $id, int $category): CustomAttribute
    {
        return new CustomAttribute(
            id: $id,
            label: 'Size &amp; color',
            type: AttributeType::SingleLineText->value,
            category: $category,
            regex: '',
            required: false,
            possibleValues: '',
            sortOrder: 1
        );
    }

    private static function reservation(string $title): ReservationItemView
    {
        $reservation = new ReservationItemView(
            referenceNumber: 'ref"1',
            startDate: self::date('2026-03-06 14:00'),
            endDate: self::date('2026-03-07 15:30'),
            resourceName: 'Room &amp; <i>Lab</i>',
            title: $title,
            description: 'Salt &amp; <b>pepper</b>',
            userFirstName: 'Ann',
            userLastName: 'O&#039;Neil',
            userId: self::USER_ID
        );
        $reservation->SeriesId = 201;
        $reservation->CreatedDate = self::date('2026-03-01 08:00');
        $reservation->ModifiedDate = self::date('2026-03-02 09:00');

        return $reservation;
    }
}
