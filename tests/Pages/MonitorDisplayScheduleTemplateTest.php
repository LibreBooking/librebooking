<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');

/**
 * Tests for the monitor display schedule. Slot labels are built from reservation
 * and profile data, which is stored either raw or HTML-encoded.
 */
class MonitorDisplayScheduleTemplateTest extends TestBase
{
    private const TIMEZONE = 'UTC';
    private const DAY = '2026-03-06';
    private const FORMAT_GRID = 1;
    private const FORMAT_LIST = 2;
    private const LABEL = '<img src=x onerror=alert(1)> Smith &amp; Sons';
    private const ESCAPED_LABEL = '&lt;img src=x onerror=alert(1)&gt; Smith &amp; Sons';

    public function setUp(): void
    {
        parent::setUp();

        // FakeResources falls back to the key as the format, which FormatDate cannot translate
        foreach (['general_date', 'period_time', 'short_reservation_date', 'schedule_daily', 'url'] as $key) {
            $this->fakeResources->SetDateFormat($key, 'Y-m-d H:i');
        }
    }

    public function testListFormatEscapesSlotLabelWithoutDoubleEncoding(): void
    {
        $output = $this->render(self::FORMAT_LIST);

        $this->assertStringContainsString(self::ESCAPED_LABEL, $output);
        $this->assertStringNotContainsString('<img src=x', $output);
        $this->assertStringNotContainsString('&amp;amp;', $output);
    }

    public static function gridSlotFunctions(): array
    {
        return [
            'reserved' => ['displayReserved'],
            'past time' => ['displayPastTime'],
            'unreservable' => ['displayUnreservable'],
        ];
    }

    #[DataProvider('gridSlotFunctions')]
    public function testGridFormatEscapesSlotLabelWithoutDoubleEncoding(string $slotFunction): void
    {
        $output = $this->render(self::FORMAT_GRID, $slotFunction);

        $this->assertStringContainsString(self::ESCAPED_LABEL, $output);
        $this->assertStringNotContainsString('<img src=x', $output);
        $this->assertStringNotContainsString('&amp;amp;', $output);
    }

    private function render(int $format, string $slotFunction = 'displayReserved'): string
    {
        $start = Date::Parse(self::DAY . ' 08:00', self::TIMEZONE);
        $end = Date::Parse(self::DAY . ' 12:00', self::TIMEZONE);

        $slot = $this->createStub(ReservationSlot::class);
        $slot->method('IsReserved')->willReturn(true);
        $slot->method('BeginDate')->willReturn($start);
        $slot->method('EndDate')->willReturn($end);
        $slot->method('Date')->willReturn($start);
        $slot->method('Label')->willReturn(self::LABEL);

        $dailyLayout = $this->createStub(IDailyLayout::class);
        $dailyLayout->method('GetLayout')->willReturn([$slot]);
        $dailyLayout->method('GetPeriods')->willReturn([new SchedulePeriod($start, $end)]);

        $slotFactory = $this->createStub(StaticDisplaySlotFactory::class);
        $slotFactory->method('GetFunction')->willReturn($slotFunction);

        $page = new SmartyPage();
        $page->assign('Format', $format);
        $page->assign('BoundDates', [Date::Parse(self::DAY, self::TIMEZONE)]);
        $page->assign('DailyLayout', $dailyLayout);
        $page->assign('DisplaySlotFactory', $slotFactory);
        $page->assign('SlotLabelFactory', new NullSlotLabelFactory());
        $page->assign('Resources', [new TestResourceDto()]);
        $page->assign('ScheduleId', 1);

        return $page->fetch('MonitorDisplay/monitor-display-schedule.tpl');
    }
}
