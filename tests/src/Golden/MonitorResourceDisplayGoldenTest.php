<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use CustomAttribute;
use Date;
use EmptyReservationSlot;
use IDailyLayout;
use IReservationSlot;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeType;
use NullUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use ReservationItemView;
use ReservationListItem;
use ReservationSlot;
use Schedule;
use SchedulePeriod;
use SlotLabelFactory;
use StaticDisplaySlotFactory;
use TermsOfService;
use TestResourceDto;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'Domain/TermsOfService.php');
require_once(ROOT_DIR . 'Pages/Ajax/AutoCompletePage.php');
require_once(ROOT_DIR . 'tests/fakes/TestResourceDto.php');

/**
 * The monitor display, with its grid and its list, and the display of one
 * resource.
 */
class MonitorResourceDisplayGoldenTest extends GoldenTemplateTestCase
{
    private const TIMEZONE = 'UTC';

    private const DAY = '2026-03-06';

    private const FORMAT_GRID = 1;

    private const FORMAT_LIST = 2;

    private const SCRIPT_NAME = "/Web/a'b&c.php";

    private const RESOURCE_NAME = 'Room &amp; <i>Lab</i>';

    private const ESCAPED_RESOURCE_NAME = 'Room &amp; &lt;i&gt;Lab&lt;/i&gt;';

    private const COLOR = '#336699';

    protected function setUp(): void
    {
        parent::setUp();

        $_SERVER['SCRIPT_NAME'] = self::SCRIPT_NAME;
        Date::_SetNow(self::date('10:30'));
    }

    protected function tearDown(): void
    {
        Date::_ResetNow();

        parent::tearDown();
    }

    #[DataProvider('switches')]
    public function testMonitorDisplay(bool $isEnabled): void
    {
        $vars = [
            'Enabled' => $isEnabled,
            'Schedules' => [
                self::schedule(id: 1, isDefault: false),
                self::schedule(id: 2, isDefault: true),
            ],
            'Resources' => [new TestResourceDto(id: 1, name: self::RESOURCE_NAME)],
        ] + self::pageVariables();

        $this->assertEnginesMatch(templateName: 'MonitorDisplay/monitor-display', vars: $vars);

        $output = $this->twigRenderer()->render(templateName: 'MonitorDisplay/monitor-display.twig', vars: $vars);
        $this->assertStringContainsString("resourcesUrl: '/Web/a\\'b&c.php?dr=resources&sid='", $output);
        $this->assertSame(
            $isEnabled,
            str_contains(haystack: $output, needle: '<option value="1">' . self::ESCAPED_RESOURCE_NAME . '</option>')
        );
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function switches(): array
    {
        return ['on' => [true], 'off' => [false]];
    }

    public function testMonitorList(): void
    {
        $vars = $this->monitorVariables(
            format: self::FORMAT_LIST,
            slots: [
                self::reservedSlot(title: 'Tom &amp; <b>Jerry</b>'),
                self::reservedSlot(title: 'Overnight', end: '2026-03-07 09:00'),
                self::emptySlot(),
            ]
        );

        $this->assertEnginesMatch(templateName: 'MonitorDisplay/monitor-display-schedule', vars: $vars);
    }

    /**
     * Only the reservations of the resource that has a color are colored.
     */
    public function testMonitorListColorsOneResource(): void
    {
        $vars = $this->monitorVariables(format: self::FORMAT_LIST, slots: [self::reservedSlot(title: 'Title')]);

        $smarty = $this->smartyRenderer()->render(templateName: 'MonitorDisplay/monitor-display-schedule.tpl', vars: $vars);
        $twig = $this->twigRenderer()->render(templateName: 'MonitorDisplay/monitor-display-schedule.twig', vars: $vars);

        foreach ([$smarty, $twig] as $output) {
            // One reservation for each of two days and two resources
            $this->assertSame(4, substr_count(haystack: $output, needle: 'class="reserved '));
            $this->assertSame(2, substr_count(haystack: $output, needle: 'background-color:' . self::COLOR));
        }
    }

    #[DataProvider('slotTypes')]
    public function testMonitorGrid(string $type, bool $isReserved, bool $canViewAdmin): void
    {
        $slots = $isReserved ? [
            self::reservedSlot(title: 'Tom &amp; <b>Jerry</b>', color: self::COLOR),
            self::reservedSlot(title: 'Pending', isPending: true),
        ] : [self::emptySlot()];
        $vars = $this->monitorVariables(
            format: self::FORMAT_GRID,
            slots: $slots,
            type: $type,
            canViewAdmin: $canViewAdmin
        );

        $this->assertEnginesMatch(templateName: 'MonitorDisplay/monitor-display-schedule', vars: $vars);
    }

    /**
     * Every name that StaticDisplaySlotFactory::GetFunction() returns.
     *
     * @return array<string, array{string, bool, bool}>
     */
    public static function slotTypes(): array
    {
        return [
            'my reservation' => ['displayMyReserved', true, false],
            'participating' => ['displayMyParticipating', true, false],
            'reservation of a group' => ['displayAdminReserved', true, false],
            'reservation' => ['displayReserved', true, false],
            'reservation, for an administrator' => ['displayReserved', true, true],
            'no access' => ['displayRestricted', false, false],
            'past time' => ['displayPastTime', false, false],
            'past time, for an administrator' => ['displayPastTime', false, true],
            'reservable' => ['displayReservable', false, false],
            'not reservable' => ['displayUnreservable', false, false],
        ];
    }

    public function testMonitorGridSkipsADayWithoutPeriods(): void
    {
        $vars = $this->monitorVariables(format: self::FORMAT_GRID, slots: [], periods: []);

        $this->assertEnginesMatch(templateName: 'MonitorDisplay/monitor-display-schedule', vars: $vars);
        $this->assertStringNotContainsString(
            '<table',
            $this->twigRenderer()->render(templateName: 'MonitorDisplay/monitor-display-schedule.twig', vars: $vars)
        );
    }

    public function testMonitorGridEscapesItsValues(): void
    {
        $output = $this->twigRenderer()->render(
            templateName: 'MonitorDisplay/monitor-display-schedule.twig',
            vars: $this->monitorVariables(format: self::FORMAT_GRID, slots: [self::reservedSlot(title: '<b>')])
        );

        $this->assertStringContainsString('&lt;b&gt;', $output);
        $this->assertStringContainsString('>' . self::ESCAPED_RESOURCE_NAME . '</span>', $output);
        $this->assertStringContainsString('>Early &amp; &lt;i&gt;late&lt;/i&gt;</td>', $output);
        $this->assertStringContainsString('resid="ref&quot;1"', $output);
    }

    /**
     * Nobody makes a reservation from the monitor.
     */
    public function testMonitorGridHasNoLinks(): void
    {
        $vars = $this->monitorVariables(
            format: self::FORMAT_GRID,
            slots: [self::emptySlot()],
            type: 'displayReservable'
        );

        $smarty = $this->smartyRenderer()->render(templateName: 'MonitorDisplay/monitor-display-schedule.tpl', vars: $vars);
        $twig = $this->twigRenderer()->render(templateName: 'MonitorDisplay/monitor-display-schedule.twig', vars: $vars);

        foreach ([$smarty, $twig] as $output) {
            $this->assertStringContainsString('class="reservable ', $output);
            $this->assertStringNotContainsString('href=', $output);
        }
    }

    #[DataProvider('simplePages')]
    public function testSimplePages(string $templateName): void
    {
        $this->assertEnginesMatch(templateName: $templateName, vars: self::pageVariables());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function simplePages(): array
    {
        return [
            'instructions' => ['ResourceDisplay/resource-display-instructions'],
            'login' => ['ResourceDisplay/resource-display-login'],
            'display is disabled' => ['ResourceDisplay/resource-display-not-enabled'],
        ];
    }

    #[DataProvider('switches')]
    public function testResourceShell(bool $allowAutocomplete): void
    {
        $vars = [
            'AllowAutocomplete' => $allowAutocomplete,
            // The server escapes the values of the query string
            'PublicResourceId' => 'a&#039;b&amp;c',
            'MinDate' => self::date('00:00'),
            'MaxFutureDate' => self::date('00:00')->AddDays(30),
        ] + self::pageVariables();

        $this->assertEnginesMatch(templateName: 'ResourceDisplay/resource-display-shell', vars: $vars);
        $this->assertStringContainsString(
            "url: '/Web/a\\'b&c.php?dr=resource&rid=a%27b%26c&dr=display'",
            $this->twigRenderer()->render(templateName: 'ResourceDisplay/resource-display-shell.twig', vars: $vars)
        );
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('resourcePages')]
    public function testResource(array $vars): void
    {
        $this->assertEnginesMatch(
            templateName: 'ResourceDisplay/resource-display-resource',
            vars: $vars + $this->resourceVariables()
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function resourcePages(): array
    {
        return [
            'available' => [[]],
            'reservations' => [[
                'AvailableNow' => false,
                'CurrentReservation' => self::listItem(title: 'Tom &amp; <b>Jerry</b>'),
                'NextReservation' => self::listItem(title: ''),
                'UpcomingReservations' => [self::listItem(title: '0'), self::listItem(title: 'Last')],
                'RequiresCheckin' => true,
                'CheckinReferenceNumber' => 'ref"1',
            ]],
            'reservation form' => [['AllowReservations' => true]],
            'reservation form with terms and an attribute' => [[
                'AllowReservations' => true,
                'Terms' => self::terms(),
                'Attributes' => [new CustomAttribute(
                    id: 1,
                    label: 'Size &amp; color',
                    type: AttributeType::SingleLineText->value,
                    category: AttributeCategory::Reservation->value,
                    regex: '',
                    required: true,
                    possibleValues: '',
                    sortOrder: 1
                )],
            ]],
        ];
    }

    public function testResourceIsEscapedByBothEngines(): void
    {
        $vars = ['AllowReservations' => true, 'Terms' => self::terms()] + $this->resourceVariables();

        $smarty = $this->smartyRenderer()->render(templateName: 'ResourceDisplay/resource-display-resource.tpl', vars: $vars);
        $twig = $this->twigRenderer()->render(templateName: 'ResourceDisplay/resource-display-resource.twig', vars: $vars);

        foreach ([$smarty, $twig] as $output) {
            $this->assertStringContainsString(self::ESCAPED_RESOURCE_NAME . ':', $output);
            $this->assertStringContainsString('action="/Web/a&#039;b&amp;c.php?action=reserve"', $output);
            $this->assertStringContainsString('data-refnum="ref&quot;1"', $output);
            $this->assertStringContainsString(
                'href="https://example.com/?a=&quot;b&quot;&amp;c=1&amp;d=2" class="link-primary"',
                $output
            );
            $this->assertStringContainsString('target="_blank" rel="noopener noreferrer"', $output);
            // The slots after the colored one have no color
            $this->assertSame(1, substr_count(haystack: $output, needle: 'background-color:' . self::COLOR));
        }
    }

    /**
     * @param list<IReservationSlot> $slots
     * @param list<SchedulePeriod>|null $periods
     * @return array<string, mixed>
     */
    private function monitorVariables(
        int $format,
        array $slots,
        string $type = 'displayReserved',
        bool $canViewAdmin = false,
        ?array $periods = null
    ): array {
        $factory = $this->createStub(StaticDisplaySlotFactory::class);
        $factory->method('GetFunction')->willReturn($type);

        return [
            'Format' => $format,
            // Today and another day
            'BoundDates' => [self::date('00:00'), self::date('00:00')->AddDays(1)],
            'DailyLayout' => $this->dailyLayout(slots: $slots, periods: $periods ?? [self::period()]),
            'DisplaySlotFactory' => $factory,
            'Resources' => [
                new TestResourceDto(id: 1, name: self::RESOURCE_NAME, color: self::COLOR),
                new TestResourceDto(id: 2, name: 'No access', canAccess: false),
            ],
            'CanViewAdmin' => $canViewAdmin,
            'SlotLabelFactory' => self::labelFactory(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resourceVariables(): array
    {
        return [
            'AvailableNow' => true,
            'ResourceName' => self::RESOURCE_NAME,
            'ResourceId' => 1,
            'PublicResourceId' => 'public1',
            'ScheduleId' => 3,
            'ReservationDate' => self::date('00:00'),
            'Timezone' => self::TIMEZONE,
            'TimeFormat' => 'g:i A',
            'CurrentReservation' => null,
            'NextReservation' => null,
            'UpcomingReservations' => [],
            'RequiresCheckin' => false,
            'CheckinReferenceNumber' => '',
            'AllowReservations' => false,
            'NoTitle' => '(no title)',
            'Terms' => null,
            'Attributes' => [],
            'SlotLabelFactory' => self::labelFactory(),
            'DailyLayout' => $this->dailyLayout(
                slots: [
                    self::reservedSlot(title: '<b>', color: self::COLOR),
                    self::reservedSlot(title: ''),
                    self::emptySlot(),
                    self::emptySlot(begin: '11:00', end: '12:00'),
                    self::emptySlot(begin: '12:00', end: '13:00', isReservable: false),
                ],
                periods: [self::period()]
            ),
        ];
    }

    /**
     * @param list<IReservationSlot> $slots
     * @param list<SchedulePeriod> $periods
     */
    private function dailyLayout(array $slots, array $periods): IDailyLayout
    {
        $layout = $this->createStub(IDailyLayout::class);
        $layout->method('GetLayout')->willReturn($slots);
        $layout->method('GetPeriods')->willReturn($periods);
        // The monitor must show plain text even on a reservable date
        $layout->method('IsDateReservable')->willReturn(true);

        return $layout;
    }

    /**
     * Shows the title of a reservation, whatever the configured label is.
     */
    private static function labelFactory(): SlotLabelFactory
    {
        return new class (user: new NullUserSession()) extends SlotLabelFactory {
            public function Format(ReservationItemView $reservation, $format = null, bool $hideUser = false)
            {
                return $reservation->Title;
            }
        };
    }

    private static function reservedSlot(
        string $title,
        string $end = self::DAY . ' 09:00',
        string $color = '',
        bool $isPending = false
    ): ReservationSlot {
        $reservation = self::reservation(title: $title);
        $reservation->ResourceColor = $color;
        $reservation->RequiresApproval = $isPending;
        $period = new SchedulePeriod(
            begin: self::date('08:00'),
            end: Date::Parse(dateString: $end, timezone: self::TIMEZONE)
        );

        return new ReservationSlot(
            begin: $period,
            end: $period,
            displayDate: self::date('00:00'),
            periodSpan: 2,
            reservation: $reservation
        );
    }

    private static function emptySlot(
        string $begin = '09:00',
        string $end = '10:00',
        bool $isReservable = true
    ): EmptyReservationSlot {
        $period = new SchedulePeriod(begin: self::date($begin), end: self::date($end));

        return new EmptyReservationSlot(
            begin: $period,
            end: $period,
            displayDate: self::date('00:00'),
            isReservable: $isReservable
        );
    }

    private static function period(): SchedulePeriod
    {
        return new SchedulePeriod(
            begin: self::date('08:00'),
            end: self::date('09:00'),
            label: 'Early &amp; <i>late</i>'
        );
    }

    private static function listItem(string $title): ReservationListItem
    {
        return new ReservationListItem(self::reservation(title: $title));
    }

    private static function reservation(string $title): ReservationItemView
    {
        $reservation = new ReservationItemView(
            referenceNumber: 'ref"1',
            startDate: self::date('08:00'),
            endDate: self::date('09:00'),
            title: $title
        );
        $reservation->FirstName = 'Ann';
        $reservation->LastName = 'O&#039;Neil <b>';

        return $reservation;
    }

    private static function schedule(int $id, bool $isDefault): Schedule
    {
        return new Schedule(
            id: $id,
            name: 'Day &amp; <i>Night</i>',
            isDefault: $isDefault,
            weekdayStart: 0,
            daysVisible: 7,
            timezone: self::TIMEZONE
        );
    }

    private static function terms(): TermsOfService
    {
        return TermsOfService::Create(
            termsText: '',
            termsUrl: 'https://example.com/?a="b"&c=1&amp;d=2',
            filename: '',
            applicability: TermsOfService::RESERVATION
        );
    }

    private static function date(string $time): Date
    {
        return Date::Parse(dateString: self::DAY . ' ' . $time, timezone: self::TIMEZONE);
    }
}
