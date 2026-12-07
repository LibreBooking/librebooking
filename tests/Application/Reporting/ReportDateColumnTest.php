<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Reporting/namespace.php');

class ReportDateColumnTest extends TestBase
{
    public function testChartDataIsTheDateWithoutItsTime(): void
    {
        $column = new ReportDateColumn(titleKey: 'Created', timezone: 'UTC', format: 'Y-m-d');

        $chartData = $column->GetChartData(row: ['created' => '2026-12-07 14:30:00'], columnKey: 'created');

        $this->assertSame(Date::Parse(dateString: '2026-12-07', timezone: 'UTC')->ToIso(), $chartData);
    }

    public function testChartDataOfAnEmptyDateIsEmpty(): void
    {
        $column = new ReportDateColumn(titleKey: 'CheckInTime', timezone: 'UTC', format: 'Y-m-d');

        $this->assertSame('', $column->GetChartData(row: ['checkin_date' => null], columnKey: 'checkin_date'));
    }
}
