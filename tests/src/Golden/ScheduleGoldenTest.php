<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use CalendarSubscriptionUrl;
use CustomAttribute;
use CustomAttributeCategory;
use CustomAttributeTypes;
use Date;
use DateRange;
use DisplaySlotFactory;
use IDailyLayout;
use LBAttribute;
use NonSchedulePeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use ResourceType;
use Schedule;
use SchedulePeriod;
use ScheduleStyle;
use SpanablePeriod;
use TestResourceDto;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'Domain/ResourceType.php');
require_once(ROOT_DIR . 'Pages/Ajax/AutoCompletePage.php');
require_once(ROOT_DIR . 'tests/fakes/TestResourceDto.php');

/**
 * The schedule page with the standard grid and with the other views, also as
 * the page for guests.
 */
class ScheduleGoldenTest extends GoldenTemplateTestCase
{
    private const TEMPLATE = 'Schedule/schedule';

    private const TALL = 'Schedule/schedule-flipped';

    private const WIDE = 'Schedule/schedule-days-horizontal';

    private const CONDENSED = 'Schedule/schedule-week-condensed';

    private const MOBILE = 'Schedule/schedule-mobile';

    private const PHONE = ['IsMobile' => true, 'PopupMonths' => 1];

    private const TIMEZONE = 'UTC';

    private const DAY = '2026-03-06';

    private const RESOURCE_NAME = 'Room &amp; <i>Lab</i>';

    private const COLOR = '#336699';

    protected function setUp(): void
    {
        parent::setUp();

        Date::_SetNow(self::date('10:30'));
    }

    protected function tearDown(): void
    {
        Date::_ResetNow();

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('pages')]
    public function testPage(array $vars): void
    {
        $this->assertEnginesMatch(templateName: self::TEMPLATE, vars: $vars + $this->scheduleVariables());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function pages(): array
    {
        $availability = [
            'HideSchedule' => true,
            'ScheduleAvailabilityStart' => self::date('00:00')->AddDays(30),
            'ScheduleAvailabilityEnd' => self::date('00:00')->AddDays(60),
        ];
        $attributes = array_map(callback: self::attribute(...), array: [1, 2, 3]);

        return [
            'standard' => [[]],
            'phone' => [self::PHONE],
            'tablet' => [['IsMobile' => true, 'IsTablet' => true]],
            'another style is active' => [['ScheduleStyle' => ScheduleStyle::Wide->value]],
            'one schedule' => [['Schedules' => [self::schedule(id: 3)]]],
            'week numbers and a link to the full week' => [['ShowWeekNumbers' => true, 'ShowFullWeekLink' => true]],
            'no resources' => [['ShowResourceWarning' => true, 'Resources' => []]],
            'before the schedule is available' => [
                ['ScheduleAvailabilityEarly' => true, 'ScheduleAvailabilityLate' => false] + $availability,
            ],
            'after the schedule was available' => [
                ['ScheduleAvailabilityEarly' => false, 'ScheduleAvailabilityLate' => true] + $availability,
            ],
            'filters' => [[
                'CanViewUsers' => true,
                'AllowParticipation' => true,
                'OwnerId' => 5,
                'OwnerText' => 'Ann O&#039;Neil <b>',
                'ParticipantId' => 6,
                'ParticipantText' => 'Bob "B" & Co',
                'UserIdFilter' => 5,
                'ParticipantIdFilter' => 6,
                'MaxParticipantsFilter' => 10,
                'ResourceTypes' => [
                    new ResourceType(id: 1, name: 'Lab &amp; <i>Office</i>', description: ''),
                    new ResourceType(id: 2, name: 'Car', description: ''),
                ],
                'ResourceTypeIdFilter' => 2,
                'ResourceAttributes' => $attributes,
                'ResourceTypeAttributes' => $attributes,
                'ResourceIds' => [1, 2],
                'SpecificDates' => [self::date('00:00'), self::date('00:00')->AddDays(2)],
            ]],
            'user details are private' => [['CanViewUsers' => false]],
            'guest' => [self::guestVariables(canBook: false)],
            'guest who can reserve' => [self::guestVariables(canBook: true)],
        ];
    }

    /**
     * The presenter sets nothing but IsAccessible when the user has no
     * permission for any schedule.
     */
    public function testNoPermission(): void
    {
        $vars = ['IsAccessible' => false, 'ResourceIds' => [], 'PopupMonths' => 3] + self::pageVariables();

        $this->assertEnginesMatch(templateName: self::TEMPLATE, vars: $vars);
    }

    /**
     * Only signed-in users see the links of a subscription.
     */
    #[DataProvider('users')]
    public function testSubscription(bool $isLoggedIn): void
    {
        $subscription = $this->createStub(CalendarSubscriptionUrl::class);
        $subscription->method('GetAtomUrl')->willReturn("https://example.com/atom.php?sid=it's&uid=1");
        $subscription->method('GetWebcalUrl')->willReturn("https://example.com/ical.php?sid=it's&uid=1");
        $vars = ['SubscriptionUrl' => $subscription, 'LoggedIn' => $isLoggedIn] + $this->scheduleVariables();

        $this->assertEnginesMatch(templateName: self::TEMPLATE, vars: $vars);
        $this->assertSame(
            $isLoggedIn,
            str_contains(
                haystack: $this->twigRenderer()->render(templateName: self::TEMPLATE . '.twig', vars: $vars),
                needle: "copyUrlToClipboard('https://example.com/ical.php?sid=it\\&#039;s&amp;uid=1');"
            )
        );
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function users(): array
    {
        return ['signed in' => [true], 'guest' => [false]];
    }

    #[DataProvider('slotTypes')]
    public function testSlot(string $type, string $expectedClass): void
    {
        $vars = $this->scheduleVariables(type: $type);

        $this->assertEnginesMatch(templateName: self::TEMPLATE, vars: $vars);
        $this->assertStringContainsString(
            'ref="202603060800001" class="' . $expectedClass . ' slot"',
            $this->twigRenderer()->render(templateName: self::TEMPLATE . '.twig', vars: $vars)
        );
    }

    /**
     * Every name that DisplaySlotFactory::GetFunction() returns.
     *
     * @return array<string, array{string, string}>
     */
    public static function slotTypes(): array
    {
        return [
            'past time' => ['displayPastTime', 'pasttime'],
            'reservable' => ['displayReservable', 'reservable clickres'],
            'no access' => ['displayRestricted', 'restricted'],
            'not reservable' => ['displayUnreservable', 'unreservable'],
        ];
    }

    public function testDayWithoutPeriodsIsSkipped(): void
    {
        $vars = $this->scheduleVariables(periods: []);

        $this->assertEnginesMatch(templateName: self::TEMPLATE, vars: $vars);
        $this->assertStringNotContainsString(
            '<table',
            $this->twigRenderer()->render(templateName: self::TEMPLATE . '.twig', vars: $vars)
        );
    }

    /**
     * One header can span the slots of an hour. The table and its cells use
     * the times of the slots.
     */
    public function testHourlyHeaderSpansSlots(): void
    {
        $slots = [
            self::period(begin: '08:00', end: '08:30'),
            self::period(begin: '08:30', end: '09:00'),
        ];
        $vars = ['BoundDates' => [self::date('00:00')]] + $this->scheduleVariables(
            periods: $slots,
            headerPeriods: [new SpanablePeriod(period: $slots[0], span: 2)]
        );

        $this->assertEnginesMatch(templateName: self::TEMPLATE, vars: $vars);

        $output = $this->twigRenderer()->render(templateName: self::TEMPLATE . '.twig', vars: $vars);
        $this->assertSame(1, substr_count(haystack: $output, needle: '<td class="reslabel '));
        $this->assertStringContainsString('<td class="reslabel text-center" colspan="2">', $output);
        foreach ([1, 2] as $resourceId) {
            $this->assertSame(2, substr_count(haystack: $output, needle: 'data-resourceId="' . $resourceId . '"'));
        }
        $this->assertStringContainsString(
            sprintf(
                '<table class="reservations" data-min="%d" data-max="%d">',
                self::date('08:00')->Timestamp(),
                self::date('09:00')->Timestamp()
            ),
            $output
        );
    }

    /**
     * A resource has a link only when the user can book it on that date. Its
     * slots depend on the permission for the resource.
     */
    #[DataProvider('bookings')]
    public function testBookingPermission(
        bool $isDateReservable,
        bool $isGuest,
        bool $guestCanBook,
        int $expectedLinks,
        int $expectedReservable,
        int $expectedRestricted
    ): void {
        $futurePeriods = [
            self::period(begin: '11:00', end: '12:00'),
            self::period(begin: '12:00', end: '13:00'),
        ];
        $vars = ['DisplaySlotFactory' => new DisplaySlotFactory()]
            + ($isGuest ? self::guestVariables(canBook: $guestCanBook) : [])
            + $this->scheduleVariables(periods: $futurePeriods, isDateReservable: $isDateReservable);

        $this->assertEnginesMatch(templateName: self::TEMPLATE, vars: $vars);

        $output = $this->twigRenderer()->render(templateName: self::TEMPLATE . '.twig', vars: $vars);
        $this->assertSame(
            $expectedLinks,
            substr_count(haystack: $output, needle: '<a href="' . $vars['CreateReservationPage'] . '?rid=')
        );
        $this->assertSame(
            $expectedReservable,
            substr_count(haystack: $output, needle: 'class="reservable clickres slot"')
        );
        $this->assertSame($expectedRestricted, substr_count(haystack: $output, needle: 'class="restricted slot"'));
    }

    /**
     * There are two days, three resources and two slots. The user can book the
     * first resource and has no access to the last one.
     *
     * @return array<string, array{bool, bool, bool, int, int, int}>
     */
    public static function bookings(): array
    {
        return [
            'user' => [true, false, false, 2, 4, 8],
            'user, date is not reservable' => [false, false, false, 0, 4, 8],
            'guest' => [true, true, false, 0, 0, 12],
            'guest who can reserve' => [true, true, true, 4, 8, 4],
        ];
    }

    public function testValuesAreEscapedByBothEngines(): void
    {
        $vars = [
            'Path' => "/a'b/",
            'ScriptUrl' => "https://example.com/it's",
            'ResourceAttributes' => [self::attribute(1)],
        ] + $this->scheduleVariables();
        $outputs = [
            $this->smartyRenderer()->render(templateName: self::TEMPLATE . '.tpl', vars: $vars),
            $this->twigRenderer()->render(templateName: self::TEMPLATE . '.twig', vars: $vars),
        ];

        foreach ($outputs as $output) {
            $this->assertStringContainsString('Day &amp; &lt;i&gt;Night&lt;/i&gt;</option>', $output);
            $this->assertStringContainsString('>Room &amp; &lt;i&gt;Lab&lt;/i&gt;</a>', $output);
            $this->assertStringContainsString('>Early &amp; &lt;i&gt;late&lt;/i&gt;</td>', $output);
            $this->assertStringContainsString('<a href="reservation.php?rid=1&amp;sid=3&amp;rd=2026-03-06"', $output);
            $this->assertStringContainsString('data-href="reservation.php?rid=1&amp;sid=3&amp;rd=2026-03-06"', $output);
            $this->assertStringContainsString('name="RESOURCE_ATTRIBUTE_ID[1]" value="&quot;&gt;&lt;b&gt;"', $output);
            $this->assertStringContainsString("summaryPopupUrl: \"/a\\'b/ajax/respopup.php\"", $output);
            $this->assertStringContainsString("scriptUrl: 'https://example.com/it\\'s'", $output);
        }
    }

    /**
     * A resource has links and can be reserved only when the user can book it.
     * Guests can book the resources that they can see, if that is allowed.
     */
    #[DataProvider('viewBookings')]
    public function testViewBookingPermission(
        string $template,
        int $linksPerResource,
        bool $isGuest,
        bool $guestCanBook,
        int $expectedBookable
    ): void {
        $vars = $this->viewVariables(template: $template, canBookFirst: !$isGuest)
            + ($isGuest ? self::guestVariables(canBook: $guestCanBook) : [])
            + $this->scheduleVariables();

        $this->assertEnginesMatch(templateName: $template, vars: $vars);

        $output = $this->twigRenderer()->render(templateName: $template . '.twig', vars: $vars);
        $this->assertSame(
            $expectedBookable * $linksPerResource,
            substr_count(haystack: $output, needle: '<a href="' . $vars['CreateReservationPage'] . '?rid=')
        );
        // One slot or button on each of the two days
        $this->assertSame(
            $expectedBookable * 2,
            substr_count(haystack: $output, needle: 'class="reservable clickres')
        );
        if ($isGuest) {
            $this->assertStringNotContainsString('"reservation.php?rid=', $output);
        }
    }

    /**
     * @return iterable<string, array{string, int, bool, bool, int}>
     */
    public static function viewBookings(): iterable
    {
        // The tall view has the names above and below the slots of each day
        $linksPerResource = [self::TALL => 4, self::WIDE => 1, self::CONDENSED => 1, self::MOBILE => 2];
        foreach ($linksPerResource as $template => $links) {
            yield $template . ', user' => [$template, $links, false, false, 1];
            yield $template . ', guest' => [$template, $links, true, false, 0];
            yield $template . ', guest who can reserve' => [$template, $links, true, true, 2];
        }
    }

    /**
     * On touch screens the details of a resource open with a tap on its icon,
     * also when the user can only see the resource.
     */
    #[DataProvider('viewsWithIcons')]
    public function testViewOnlyResourceHasDetailsIcon(string $template, int $iconsPerResource): void
    {
        $vars = $this->viewVariables(template: $template, canBookFirst: false) + $this->scheduleVariables();

        $output = $this->twigRenderer()->render(templateName: $template . '.twig', vars: $vars);

        $this->assertSame(
            2 * $iconsPerResource,
            substr_count(haystack: $output, needle: 'data-show-event="click"')
        );
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function viewsWithIcons(): array
    {
        return ['tall' => [self::TALL, 4], 'mobile' => [self::MOBILE, 2]];
    }

    /**
     * There are two days, three resources and three slots: a past one, one
     * that can be reserved and one that can not. The user can book the first
     * resource.
     */
    #[DataProvider('viewsWithSlots')]
    public function testViewSlots(string $template): void
    {
        $vars = $this->viewVariables(template: $template) + $this->scheduleVariables();

        $output = $this->twigRenderer()->render(templateName: $template . '.twig', vars: $vars);

        $this->assertSame(2, substr_count(haystack: $output, needle: 'class="pasttime slot"'));
        $this->assertSame(2, substr_count(haystack: $output, needle: 'class="reservable clickres slot"'));
        $this->assertSame(2, substr_count(haystack: $output, needle: 'class="unreservable slot"'));
        $this->assertSame(12, substr_count(haystack: $output, needle: 'class="restricted slot"'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function viewsWithSlots(): array
    {
        return ['tall' => [self::TALL], 'wide' => [self::WIDE]];
    }

    /**
     * There are two past days and three resources. The user can book the
     * first resource.
     */
    #[DataProvider('pastButtons')]
    public function testCreateButtonForPastDates(bool $allowPast, int $expectedButtons): void
    {
        $vars = [
            'AllowCreatePastReservationsButton' => $allowPast,
            'BoundDates' => [self::date('00:00')->AddDays(-2), self::date('00:00')->AddDays(-1)],
        ] + $this->viewVariables(template: self::CONDENSED) + $this->scheduleVariables();

        $this->assertEnginesMatch(templateName: self::CONDENSED, vars: $vars);

        $output = $this->twigRenderer()->render(templateName: self::CONDENSED . '.twig', vars: $vars);
        $this->assertSame($expectedButtons, substr_count(haystack: $output, needle: '<div class="reservable clickres"'));
    }

    /**
     * @return array<string, array{bool, int}>
     */
    public static function pastButtons(): array
    {
        return ['user' => [false, 0], 'admin' => [true, 2]];
    }

    /**
     * The first day has no slots.
     */
    #[DataProvider('allViews')]
    public function testViewSkipsDayWithoutPeriods(string $template): void
    {
        $periods = [self::period(begin: '11:00', end: '12:00')];
        $layout = $this->createStub(IDailyLayout::class);
        $layout->method('GetPeriods')->willReturnCallback(
            static fn (Date $displayDate): array => $displayDate->DateEquals(self::date('00:00')) ? [] : $periods
        );
        $vars = ['DailyLayout' => $layout] + $this->viewVariables(template: $template) + $this->scheduleVariables();

        $this->assertEnginesMatch(templateName: $template, vars: $vars);

        $output = $this->twigRenderer()->render(templateName: $template . '.twig', vars: $vars);
        $this->assertSame(1, preg_match_all(pattern: '/class="(resdate-custom )?resdate/', subject: $output));
        $this->assertStringNotContainsString('rd=' . self::DAY, $output);
        $this->assertStringContainsString('rd=2026-03-07', $output);
    }

    #[DataProvider('allViews')]
    public function testViewWithoutAnyPeriods(string $template): void
    {
        $vars = self::styleVariables(template: $template) + $this->scheduleVariables(periods: []);

        $this->assertEnginesMatch(templateName: $template, vars: $vars);
        $this->assertStringNotContainsString(
            'class="resdate',
            $this->twigRenderer()->render(templateName: $template . '.twig', vars: $vars)
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function allViews(): array
    {
        return [
            'tall' => [self::TALL],
            'wide' => [self::WIDE],
            'condensed' => [self::CONDENSED],
            'mobile' => [self::MOBILE],
        ];
    }

    #[DataProvider('viewTemplates')]
    public function testViewValuesAreEscapedByBothEngines(string $template, bool $hasLabels, string $expectedHref): void
    {
        $vars = $this->viewVariables(template: $template) + $this->scheduleVariables();
        $outputs = [
            $this->smartyRenderer()->render(templateName: $template . '.tpl', vars: $vars),
            $this->twigRenderer()->render(templateName: $template . '.twig', vars: $vars),
        ];

        foreach ($outputs as $output) {
            $this->assertStringContainsString('>Room &amp; &lt;i&gt;Lab&lt;/i&gt;</a>', $output);
            $this->assertStringContainsString('>View &amp; &lt;i&gt;only&lt;/i&gt;</span>', $output);
            $this->assertStringContainsString('<a href="' . $expectedHref . '"', $output);
            $this->assertStringContainsString(
                'data-href="reservation.php?rid=1&amp;sid=3&amp;rd=2026-03-06"',
                $output
            );
            $this->assertStringNotContainsString('&sid=3', $output);
            $this->assertStringNotContainsString('&rd=', $output);
            if ($hasLabels) {
                $this->assertStringContainsString('>Early &amp; &lt;i&gt;late&lt;/i&gt;</td>', $output);
            }
        }
    }

    /**
     * @return array<string, array{string, bool, string}>
     */
    public static function viewTemplates(): array
    {
        $href = 'reservation.php?rid=1&amp;sid=3';

        return [
            'tall' => [self::TALL, true, $href],
            'wide' => [self::WIDE, true, $href],
            'condensed' => [self::CONDENSED, false, $href],
            'mobile' => [self::MOBILE, false, $href . '&amp;rd=2026-03-06'],
        ];
    }

    /**
     * The resources and slots for the views other than the standard grid. The
     * user can see the first two resources.
     *
     * @return array<string, mixed>
     */
    private function viewVariables(string $template, bool $canBookFirst = true): array
    {
        $periods = [
            self::period(begin: '08:00', end: '09:00', label: 'Early &amp; <i>late</i>'),
            self::period(begin: '11:00', end: '12:00'),
            new NonSchedulePeriod(begin: self::date('12:00'), end: self::date('13:00')),
        ];
        $layout = $this->createStub(IDailyLayout::class);
        $layout->method('GetPeriods')->willReturn($periods);

        return [
            'DailyLayout' => $layout,
            'DisplaySlotFactory' => new DisplaySlotFactory(),
            'Resources' => [
                new TestResourceDto(id: 1, name: self::RESOURCE_NAME, canBook: $canBookFirst, color: self::COLOR),
                new TestResourceDto(id: 2, name: 'View &amp; <i>only</i>', canBook: false),
                new TestResourceDto(id: 3, name: 'No access', canAccess: false, canBook: false, color: self::COLOR),
            ],
        ] + self::styleVariables(template: $template);
    }

    /**
     * The style and the device for which a schedule page shows a view. Phones
     * have the mobile view for every style except the tall one.
     *
     * @return array<string, mixed>
     */
    private static function styleVariables(string $template): array
    {
        $style = match ($template) {
            self::TALL => ScheduleStyle::Tall,
            self::WIDE => ScheduleStyle::Wide,
            self::CONDENSED => ScheduleStyle::CondensedWeek,
            default => ScheduleStyle::Standard,
        };

        return ['ScheduleStyle' => $style->value] + ($template === self::MOBILE ? self::PHONE : []);
    }

    /**
     * The variables of SchedulePage.
     *
     * @param list<SchedulePeriod>|null $periods
     * @param list<SchedulePeriod>|null $headerPeriods the same as $periods when null
     * @return array<string, mixed>
     */
    private function scheduleVariables(
        string $type = 'displayReservable',
        ?array $periods = null,
        ?array $headerPeriods = null,
        bool $isDateReservable = true
    ): array {
        $periods ??= [
            self::period(begin: '08:00', end: '09:00', label: 'Early &amp; <i>late</i>'),
            self::period(begin: '09:00', end: '10:00'),
        ];
        $layout = $this->createStub(IDailyLayout::class);
        $layout->method('GetPeriods')->willReturnCallback(
            static fn (Date $displayDate, bool $fitToHours = false): array => $fitToHours
                ? $headerPeriods ?? $periods
                : $periods
        );
        $layout->method('IsDateReservable')->willReturn($isDateReservable);

        $factory = $this->createStub(DisplaySlotFactory::class);
        $factory->method('GetFunction')->willReturn($type);

        // Today and the next day
        $dates = new DateRange(begin: self::date('00:00'), end: self::date('00:00')->AddDays(2));

        return [
            'IsAccessible' => true,
            'IsMobile' => false,
            'IsTablet' => false,
            'CanViewUsers' => true,
            'AllowParticipation' => false,
            'Schedules' => [self::schedule(id: 2), self::schedule(id: 3)],
            'ScheduleId' => 3,
            'ScheduleStyle' => ScheduleStyle::Standard->value,
            'CookieName' => 'schedule-style-3',
            'FirstWeekday' => 0,
            'ShowSubscription' => true,
            'DisplayDates' => $dates,
            'BoundDates' => [self::date('00:00'), self::date('00:00')->AddDays(1)],
            'SpecificDates' => [],
            'PreviousDate' => self::date('00:00')->AddDays(-7),
            'NextDate' => self::date('00:00')->AddDays(7),
            'ShowWeekNumbers' => false,
            'ShowFullWeekLink' => false,
            'Resources' => self::resources(canBookFirst: true),
            'DailyLayout' => $layout,
            'DisplaySlotFactory' => $factory,
            'CreateReservationPage' => 'reservation.php',
            'AllowCreatePastReservationsButton' => false,
            'LoadViewOnly' => false,
            'OwnerId' => null,
            'ParticipantId' => null,
            'UserIdFilter' => null,
            'ParticipantIdFilter' => null,
            'MaxParticipantsFilter' => null,
            'ResourceTypes' => [],
            'ResourceTypeIdFilter' => null,
            'ResourceAttributes' => [],
            'ResourceTypeAttributes' => [],
            'ResourceIds' => [],
            'FastReservationLoad' => false,
            'AutoScrollToday' => true,
            'PopupMonths' => 3,
            // Encoded as SchedulePage::SetResourceGroupTree() does it
            'ResourceGroupsAsJson' => '[{"id":4,"label":"R&D"}]',
        ] + self::pageVariables();
    }

    /**
     * The variables that ViewSchedulePage sets in another way.
     * GuestPermissionService lets guests book no resource: only
     * AllowGuestBooking does.
     *
     * @return array<string, mixed>
     */
    private static function guestVariables(bool $canBook): array
    {
        return [
            'Resources' => self::resources(canBookFirst: false),
            'LoggedIn' => false,
            'CanViewAdmin' => false,
            'LoadViewOnly' => true,
            'AllowGuestBooking' => $canBook,
            'CreateReservationPage' => 'guest-reservation.php',
        ];
    }

    /**
     * @return list<TestResourceDto>
     */
    private static function resources(bool $canBookFirst): array
    {
        return [
            new TestResourceDto(
                id: 1,
                name: self::RESOURCE_NAME,
                canBook: $canBookFirst,
                color: self::COLOR,
                maxConcurrentReservations: 1
            ),
            new TestResourceDto(id: 2, name: 'View only', canBook: false, maxConcurrentReservations: 3),
            new TestResourceDto(id: 3, name: 'No access', canAccess: false, canBook: false),
        ];
    }

    private static function attribute(int $id): LBAttribute
    {
        return new LBAttribute(
            attributeDefinition: new CustomAttribute(
                id: $id,
                label: 'Size &amp; color',
                type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
                category: CustomAttributeCategory::RESOURCE,
                regex: '',
                required: false,
                possibleValues: '',
                sortOrder: 1
            ),
            value: '"><b>'
        );
    }

    private static function schedule(int $id): Schedule
    {
        return new Schedule(
            id: $id,
            name: 'Day &amp; <i>Night</i>',
            isDefault: true,
            weekdayStart: 0,
            daysVisible: 7,
            timezone: self::TIMEZONE
        );
    }

    private static function period(string $begin, string $end, string $label = ''): SchedulePeriod
    {
        return new SchedulePeriod(begin: self::date($begin), end: self::date($end), label: $label);
    }

    private static function date(string $time): Date
    {
        return Date::Parse(dateString: self::DAY . ' ' . $time, timezone: self::TIMEZONE);
    }
}
