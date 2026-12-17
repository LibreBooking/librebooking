<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use BookableResource;
use ChartColumnType;
use ChartGroup;
use ChartType;
use Date;
use IReport;
use IReportData;
use IReportDefinition;
use PHPUnit\Framework\Attributes\DataProvider;
use ReportAttributeColumn;
use ReportCell;
use ReportStringColumn;
use ResourceType;
use SavedReport;
use Schedule;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reporting/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'Pages/Pages.php');
require_once(ROOT_DIR . 'Pages/Ajax/AutoCompletePage.php');
require_once(ROOT_DIR . 'Presenters/Reports/ReportActions.php');

/**
 * The three report pages, and the results that they load and email.
 */
class ReportsGoldenTest extends GoldenTemplateTestCase
{
    /**
     * A name as the web forms store it, with one character that they would
     * have escaped.
     */
    private const NAME = 'R&amp;D <b>';

    private const ESCAPED_NAME = 'R&amp;D &lt;b&gt;';

    protected function setUp(): void
    {
        parent::setUp();

        $_SERVER['SCRIPT_NAME'] = "/Web/a'b&c.php";
    }

    public function testError(): void
    {
        $this->assertEnginesMatch(templateName: 'Reports/error', vars: []);
    }

    public function testCommonReports(): void
    {
        $vars = self::reportPageVariables();

        $this->assertEnginesMatch(templateName: 'Reports/common-reports', vars: $vars);
        $this->assertStringContainsString(
            'generateUrl: "/Web/a\\\'b&c.php?action=generate&rid="',
            $this->twigRenderer()->render(templateName: 'Reports/common-reports.twig', vars: $vars)
        );
    }

    public function testGenerateReport(): void
    {
        $resource = $this->createStub(BookableResource::class);
        $resource->method('GetId')->willReturn(1);
        $resource->method('GetName')->willReturn(self::NAME);
        $resourceType = $this->createStub(ResourceType::class);
        $resourceType->method('Id')->willReturn(2);
        $resourceType->method('Name')->willReturn(self::NAME);
        $schedule = $this->createStub(Schedule::class);
        $schedule->method('GetId')->willReturn(3);
        $schedule->method('GetName')->willReturn(self::NAME);
        $vars = [
            'Resources' => [$resource],
            'ResourceTypes' => [$resourceType],
            'Schedules' => [$schedule],
            'Accessories' => [(object) ['Id' => 4, 'Name' => self::NAME]],
            'Groups' => [(object) ['Id' => 5, 'Name' => self::NAME]],
        ] + self::reportPageVariables();

        $this->assertEnginesMatch(templateName: 'Reports/generate-report', vars: $vars);

        $output = $this->twigRenderer()->render(templateName: 'Reports/generate-report.twig', vars: $vars);
        foreach ([1, 2, 3, 4, 5] as $id) {
            $this->assertStringContainsString("<option value=\"$id\">" . self::ESCAPED_NAME . '</option>', $output);
        }
    }

    public function testSavedReports(): void
    {
        $vars = [
            'ReportList' => [$this->savedReport(self::NAME), $this->savedReport('')],
            'untitled' => '(no title)',
            'UserEmail' => 'o&#039;neil"@example.com',
        ] + self::reportPageVariables();

        $this->assertEnginesMatch(templateName: 'Reports/saved-reports', vars: $vars);

        $output = $this->twigRenderer()->render(templateName: 'Reports/saved-reports.twig', vars: $vars);
        $this->assertStringContainsString('<span class="fw-bold">' . self::ESCAPED_NAME . '</span>', $output);
        $this->assertStringContainsString('<span class="fw-bold">(no title)</span>', $output);
        $this->assertStringContainsString('value="o&#039;neil&quot;@example.com"', $output);
    }

    /**
     * There is no table then, and a DataTable without one is an error in
     * the browser.
     */
    public function testNoSavedReports(): void
    {
        $vars = ['ReportList' => [], 'UserEmail' => 'ann@example.com'] + self::reportPageVariables();

        $this->assertEnginesMatch(templateName: 'Reports/saved-reports', vars: $vars);
        $this->assertStringNotContainsString(
            'new DataTable(',
            $this->twigRenderer()->render(templateName: 'Reports/saved-reports.twig', vars: $vars)
        );
    }

    /**
     * @param array<string, bool> $vars
     */
    #[DataProvider('resultVariables')]
    public function testResults(int $rowCount, string $total, array $vars): void
    {
        $vars += $this->resultsWith(rowCount: $rowCount, total: $total);

        $this->assertEnginesMatch(templateName: 'Reports/results-custom', vars: $vars);
    }

    /**
     * Only GenerateReportPage leaves HideSave out.
     *
     * @return array<string, array{int, string, array<string, bool>}>
     */
    public static function resultVariables(): array
    {
        return [
            'a new report' => [2, '', []],
            'a saved report with a total' => [1, '3 hours (3h)', ['HideSave' => true]],
            'no results' => [0, '', []],
        ];
    }

    public function testResultsEscapeTheirValues(): void
    {
        $output = $this->twigRenderer()->render(
            templateName: 'Reports/results-custom.twig',
            vars: $this->resultsWith(rowCount: 1, total: '')
        );

        $this->assertStringContainsString('<th data-columnTitle="' . self::ESCAPED_NAME . '">', $output);
        $this->assertStringContainsString('chart-value="' . self::ESCAPED_NAME . '"', $output);
        $this->assertStringContainsString('>' . self::ESCAPED_NAME . '</td>', $output);
        $this->assertStringNotContainsString('<b>', $output);
    }

    /**
     * Compared as it is: the line breaks and the spaces are data.
     */
    public function testCsv(): void
    {
        $vars = $this->resultsWith(rowCount: 2, total: '');
        $name = self::NAME;

        $smarty = $this->smartyRenderer()->render(templateName: 'Reports/custom-csv.tpl', vars: $vars);
        $twig = $this->twigRenderer()->render(templateName: 'Reports/custom-csv.twig', vars: $vars);

        $this->assertSame(
            "\"Title\",\"$name\"\n\"say \"\"hi\"\"\",\"$name\"\n\"say \"\"hi\"\"\",\"$name\"\n",
            $twig
        );
        $this->assertSame($smarty, $twig);
    }

    /**
     * The variables of every report page, for its header, footer and script.
     *
     * @return array<string, mixed>
     */
    private static function reportPageVariables(): array
    {
        return ['DateAxisFormat' => '%m/%d'] + self::pageVariables();
    }

    /**
     * A report with a translated column and a custom attribute.
     *
     * @return array<string, mixed>
     */
    private function resultsWith(int $rowCount, string $total): array
    {
        $definition = $this->createStub(IReportDefinition::class);
        $definition->method('GetColumnHeaders')->willReturn([
            'title' => new ReportStringColumn('Title'),
            '1attribute2' => new ReportAttributeColumn(self::NAME),
        ]);
        $definition->method('GetRow')->willReturn([
            new ReportCell('say "hi"'),
            new ReportCell(
                value: self::NAME,
                chartValue: self::NAME,
                chartColumnType: ChartColumnType::Label,
                chartGroup: ChartGroup::Resource
            ),
        ]);
        $definition->method('GetChartType')->willReturn(ChartType::Total);
        $definition->method('GetTotal')->willReturn($total);

        $data = $this->createStub(IReportData::class);
        $data->method('Rows')->willReturn(array_fill(start_index: 0, count: $rowCount, value: ['title' => 'row']));

        $report = $this->createStub(IReport::class);
        $report->method('GetData')->willReturn($data);
        $report->method('ResultCount')->willReturn($rowCount);

        return ['Definition' => $definition, 'Report' => $report];
    }

    private function savedReport(string $name): SavedReport
    {
        $report = $this->createStub(SavedReport::class);
        $report->method('Id')->willReturn(42);
        $report->method('ReportName')->willReturn($name);
        $report->method('DateCreated')->willReturn(self::date());

        return $report;
    }

    private static function date(): Date
    {
        return Date::Parse(dateString: '2026-03-06 14:00', timezone: 'UTC');
    }
}
