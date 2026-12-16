<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use CalendarFilters;
use Date;
use PHPUnit\Framework\Attributes\DataProvider;
use ResourceGroupTree;
use Schedule;
use TestResourceDto;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Pages/Ajax/AutoCompletePage.php');
require_once(ROOT_DIR . 'Presenters/Calendar/CalendarCommon.php');
require_once(ROOT_DIR . 'tests/fakes/TestResourceDto.php');

/**
 * The calendar of the resources, also as the page for guests, and the
 * personal calendar.
 */
class CalendarGoldenTest extends GoldenTemplateTestCase
{
    private const SUBSCRIPTION_URL = "https://example.com/ical.php?uid=1&name=it's";

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('pages')]
    public function testPage(string $templateName, array $vars = []): void
    {
        $this->assertEnginesMatch(templateName: $templateName, vars: $vars + self::calendarVariables());
    }

    /**
     * @return array<string, array{0: string, 1?: array<string, mixed>}>
     */
    public static function pages(): array
    {
        $subscription = [
            'IsSubscriptionAllowed' => true,
            'IsSubscriptionEnabled' => true,
            'SubscriptionUrl' => self::SUBSCRIPTION_URL,
        ];

        return [
            'resources' => ['Calendar/calendar'],
            'resources, with a subscription' => ['Calendar/calendar', $subscription],
            'resources, nothing selected' => ['Calendar/calendar', ['ScheduleId' => null, 'ResourceId' => '']],
            'one group' => ['Calendar/calendar', [
                'GroupName' => 'R&D &amp; <b>Lab</b>',
                'GroupId' => 4,
                'SelectedGroupNode' => 4,
                'ShowWeekNumbers' => true,
            ]],
            'guest' => ['Calendar/calendar', ['pageUrl' => 'view-calendar.php', 'HideCreate' => true]],
            'guest who can reserve' => ['Calendar/calendar', ['pageUrl' => 'view-calendar.php', 'HideCreate' => false]],
            'personal' => ['Calendar/mycalendar'],
            'personal, with a subscription' => ['Calendar/mycalendar', $subscription],
            'personal, subscription turned off' => [
                'Calendar/mycalendar',
                ['IsSubscriptionAllowed' => false] + $subscription,
            ],
        ];
    }

    /**
     * The script loads this part again when the filter changes.
     */
    #[DataProvider('subscriptions')]
    public function testSubscription(string $templateName): void
    {
        $vars = [
            'IsSubscriptionAllowed' => true,
            'IsSubscriptionEnabled' => true,
            'SubscriptionUrl' => self::SUBSCRIPTION_URL,
        ];

        $this->assertEnginesMatch(templateName: $templateName, vars: $vars);
        $this->assertStringContainsString(
            "copyUrlToClipboard('https://example.com/ical.php?uid=1&amp;name=it\\&#039;s');",
            $this->twigRenderer()->render(templateName: $templateName . '.twig', vars: $vars)
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function subscriptions(): array
    {
        return [
            'resources' => ['Calendar/calendar.subscription'],
            'personal' => ['Calendar/mycalendar.subscription'],
        ];
    }

    /**
     * The personal calendar has a link to turn the subscription on or off.
     */
    #[DataProvider('subscriptionLinks')]
    public function testSubscriptionLinkIsVisible(bool $isAllowed, string $expectedLink): void
    {
        $vars = [
            'IsSubscriptionAllowed' => $isAllowed,
            'IsSubscriptionEnabled' => true,
            'SubscriptionUrl' => self::SUBSCRIPTION_URL,
        ];
        $name = 'Calendar/mycalendar.subscription';

        $this->assertStringContainsString(
            $expectedLink,
            $this->smartyRenderer()->render(templateName: $name . '.tpl', vars: $vars)
        );
        $this->assertStringContainsString(
            $expectedLink,
            $this->twigRenderer()->render(templateName: $name . '.twig', vars: $vars)
        );
    }

    /**
     * @return array<string, array{bool, string}>
     */
    public static function subscriptionLinks(): array
    {
        return [
            'turn off' => [true, '<a href="#" id="turnOffSubscription" class="link-primary">'],
            'turn on' => [false, '<a href="#" id="turnOnSubscription" class="link-primary">'],
        ];
    }

    public function testNamesAndScriptValuesAreEscaped(): void
    {
        $vars = ['CalendarType' => "day'", 'TimeFormat' => "H 'h'"] + self::calendarVariables();
        $outputs = [
            $this->smartyRenderer()->render(templateName: 'Calendar/calendar.tpl', vars: $vars),
            $this->twigRenderer()->render(templateName: 'Calendar/calendar.twig', vars: $vars),
        ];

        foreach ($outputs as $output) {
            $this->assertStringContainsString('Day &amp; &lt;i&gt;Night&lt;/i&gt;</option>', $output);
            $this->assertStringContainsString('>Room &amp; &lt;i&gt;Lab&lt;/i&gt;</option>', $output);
            $this->assertStringContainsString("view: 'day\\''", $output);
            $this->assertStringContainsString("timeFormat: 'H \\'h\\''", $output);
        }
    }

    /**
     * The variables of CommonCalendarPage and of the pages that extend it.
     *
     * @return array<string, mixed>
     */
    private static function calendarVariables(): array
    {
        $schedule = new Schedule(
            id: 3,
            name: 'Day &amp; <i>Night</i>',
            isDefault: true,
            weekdayStart: 0,
            daysVisible: 7
        );

        return [
            'filters' => new CalendarFilters(
                schedules: [$schedule],
                resources: [
                    new TestResourceDto(id: 1, name: 'Room &amp; <i>Lab</i>', scheduleId: 3),
                    new TestResourceDto(id: 2, name: 'Garage', scheduleId: 3),
                ],
                selectedScheduleId: 3,
                selectedResourceId: 1,
                resourceGroupTree: new ResourceGroupTree()
            ),
            // Encoded as CommonCalendarPage::BindFilters() does it
            'ResourceGroupsAsJson' => '[{"id":4,"label":"R&D"}]',
            'DisplayDate' => Date::Parse(dateString: '2026-03-06', timezone: 'UTC'),
            'DayNames' => ['Sunday', "Mon'day"],
            'DayNamesShort' => ['Sun', 'Mon'],
            'MonthNames' => ['January', 'février'],
            'MonthNamesShort' => ['Jan', 'Feb'],
            'ShowWeekNumbers' => false,
            'ScheduleId' => 3,
            'ResourceId' => 1,
            'FirstDay' => 1,
            'CalendarType' => 'month',
            'TimeFormat' => 'h:mmt',
            'DateFormat' => 'M d',
            'CreateReservationPage' => 'reservation.php',
            'IsSubscriptionAllowed' => false,
            'IsSubscriptionEnabled' => false,
            'SubscriptionUrl' => null,
        ] + self::pageVariables();
    }
}
