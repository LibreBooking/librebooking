<?php

declare(strict_types=1);

require_once(__DIR__ . '/../../../lib/Common/namespace.php');
require_once(__DIR__ . '/../../../Domain/namespace.php');

use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Loader\ArrayLoader;

/**
 * The functions of LibreBookingExtension for the scripts and stylesheets of
 * a page, and for its tables and their pages. They read the configuration
 * and the address of the requested page, which LibreBookingExtensionTest
 * does not set up.
 *
 * The translations are the translation keys.
 */
class LibreBookingExtensionAssetTest extends TestBase
{
    private const TEMPLATE = 'template.twig';

    private const ROOT_PATH = '../';

    private const PAGE_URL = '/admin/users.php?page=2&pageSize=10&q=a b';

    private const VERSION = '?v=' . Configuration::VERSION;

    /**
     * The options of a table that is not the table of a report.
     */
    private const PAGING_OPTIONS = '"paging": false, "info": false,';

    private const REPORT_PAGING_OPTIONS = <<<'JS'
"paging": false,
                "lengthChange": false,
                "searching": false,
                "info": false,
                "ordering": false,
JS;

    private const RESPONSIVE_OPTIONS = <<<'JS'
"responsive": { details: { renderer: DataTable.Responsive.renderer.listHiddenNodes() } },
                "columnDefs": [{ targets: "dtr-no-title", className: "dtr-no-title" }],
JS;

    /**
     * Both scripts end with a line break and this indentation.
     */
    private const SCRIPT_END = "\n        ";

    private const DATA_TABLE = <<<'HTML'
<script>
           var table =  new DataTable({selector}, {
                "searching": false,
                "dom": '<"d-flex justify-content-center flex-wrap"B><"d-flex justify-content-between flex-wrap mt-2"fil>rt<"d-flex justify-content-center"i><"d-flex justify-content-center"p><"clear">',
                {paging}
                {responsive}
                "language": {
                    search: "Filter",
                    info: "Info",
                    infoEmpty: "NoResultsFound",
                    infoFiltered: "",
                    lengthMenu: "LengthMenu",
                    zeroRecords: "NoResultsFound",
                },
                "buttons": [
                    {
                        extend: "copyHtml5",
                        text: "<i class=\"bi bi-copy me-1\"></i><div class=\"d-none d-sm-inline-block\">Copy</div>",
                    },
                    {
                        extend: "excelHtml5",
                        text: "<i class=\"bi bi-file-earmark-spreadsheet me-1\"></i><div class=\"d-none d-sm-inline-block\">Export Excel</div>",
                    },
                    {
                        extend: "pdfHtml5",
                        text: "<i class=\"bi bi-filetype-pdf me-1\"></i><div class=\"d-none d-sm-inline-block\">Export PDF</div>",
                    },
                    {
                        extend: "print",
                        text: "<i class=\"bi bi-printer me-1\"></i><div class=\"d-none d-sm-inline-block\">Print</div>",
                    },
                    {
                        extend: "colvis",
                        text: "<i class=\"bi bi-list-check me-1\"></i><div class=\"d-none d-sm-inline-block\">ShowHide</div>",
                    }
                ],
                "initComplete": function(settings, json) {
                    $(".dt-buttons .btn-secondary").removeClass("btn-secondary").addClass("btn-primary");
                    $(".dt-buttons").addClass("btn-group-sm");
                    $(".buttons-collection").addClass("btn-sm");
                },
                "drawCallback": function (settings) {
                    if (typeof setUpEditables !== "undefined") {
                        setUpEditables();
                    }
                }
            });
        </script>
HTML;

    private const DATA_TABLE_FILTER = <<<'HTML'
<script>
           const tableFilter =  new DataTable("#resources", {
                "dom": '<"d-flex justify-content-between my-1"fl><t>t<"d-flex justify-content-center"i><"d-flex justify-content-center"p><"clear">',
                "pageLength": {pageLength},
                "lengthMenu": {lengthMenu},
                language: {
                    search: "Filter",
                    info: "Filter",
                    infoEmpty: "Info",
                    infoFiltered: "",
                    lengthMenu: "LengthMenu",
                    zeroRecords: "NoResultsFound"
                },
                "drawCallback": function (settings) {
                    if (typeof setUpEditables !== "undefined") {
                        setUpEditables();
                    }
                }
            });
        </script>
HTML;

    private TwigRenderer $renderer;

    private SmartyPage $page;

    public function setUp(): void
    {
        parent::setUp();

        $this->fakeServer->Url = self::PAGE_URL;

        $this->renderer = new TwigRenderer(rootPath: self::ROOT_PATH);
        $this->page = new SmartyPage(RootPath: self::ROOT_PATH);
    }

    /**
     * @param array<string, mixed> $smartyParams
     */
    #[DataProvider('assets')]
    public function testAssetHasTheElementOfTheSmartyPlugin(
        string $source,
        string $smartyMethod,
        array $smartyParams,
        string $expected
    ): void {
        $html = $this->render(source: $source);

        $this->assertSame($expected, $html);
        $this->assertSame($this->smartyPluginOutput(method: $smartyMethod, params: $smartyParams), $html);
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>, string}>
     */
    public static function assets(): array
    {
        return [
            'jsfile' => [
                "{{ jsfile('ajax-helpers.js') }}",
                'IncludeJavascriptFile',
                ['src' => 'ajax-helpers.js'],
                '<script type="text/javascript" src="../scripts/ajax-helpers.js' . self::VERSION . '"></script>',
            ],
            'jsfile with a named argument and a directory' => [
                "{{ jsfile(src: 'admin/user.js') }}",
                'IncludeJavascriptFile',
                ['src' => 'admin/user.js'],
                '<script type="text/javascript" src="../scripts/admin/user.js' . self::VERSION . '"></script>',
            ],
            'vendor_js' => [
                "{{ vendor_js(src: 'jquery/3.3.1/jquery-3.3.1.min.js') }}",
                'IncludeVendorJavascriptFile',
                ['src' => 'jquery/3.3.1/jquery-3.3.1.min.js'],
                '<script type="text/javascript" src="../assets/vendor/jquery/3.3.1/jquery-3.3.1.min.js'
                    . self::VERSION . '"></script>',
            ],
            'cssfile with a file name' => [
                "{{ cssfile(src: 'librebooking.css') }}",
                'IncludeCssFile',
                ['src' => 'librebooking.css'],
                "<link rel='stylesheet' type='text/css' href='../css/librebooking.css" . self::VERSION . "'/>",
            ],
            'cssfile with a path' => [
                "{{ cssfile('custom/theme.css') }}",
                'IncludeCssFile',
                ['src' => 'custom/theme.css'],
                "<link rel='stylesheet' type='text/css' href='../custom/theme.css" . self::VERSION . "'/>",
            ],
            'vendor_css' => [
                "{{ vendor_css(src: 'bootstrap/5.3.3/css/bootstrap.css') }}",
                'IncludeVendorCssFile',
                ['src' => 'bootstrap/5.3.3/css/bootstrap.css'],
                "<link rel='stylesheet' type='text/css' href='../assets/vendor/bootstrap/5.3.3/css/bootstrap.css"
                    . self::VERSION . "'/>",
            ],
        ];
    }

    /**
     * The Smarty plugins write the address as it is.
     */
    #[DataProvider('assetsWithAnAddressToEscape')]
    public function testAssetEscapesItsAddressAndKeepsExistingEntities(string $function, string $expected): void
    {
        $html = $this->render(
            source: sprintf('{{ %s(src: src) }}', $function),
            context: ['src' => 'a"b\'<c>&d&amp;e/f.txt']
        );

        $this->assertSame($expected, $html);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function assetsWithAnAddressToEscape(): array
    {
        $escaped = 'a&quot;b&#039;&lt;c&gt;&amp;d&amp;e/f.txt';

        return [
            'jsfile' => [
                'jsfile',
                '<script type="text/javascript" src="../scripts/' . $escaped . self::VERSION . '"></script>',
            ],
            'vendor_js' => [
                'vendor_js',
                '<script type="text/javascript" src="../assets/vendor/' . $escaped . self::VERSION . '"></script>',
            ],
            'cssfile' => [
                'cssfile',
                "<link rel='stylesheet' type='text/css' href='../" . $escaped . self::VERSION . "'/>",
            ],
            'vendor_css' => [
                'vendor_css',
                "<link rel='stylesheet' type='text/css' href='../assets/vendor/" . $escaped . self::VERSION . "'/>",
            ],
        ];
    }

    /**
     * @param array<string, mixed> $smartyParams
     */
    #[DataProvider('dataTables')]
    public function testDataTableHasTheScriptOfTheSmartyPlugin(
        string $source,
        array $smartyParams,
        string $selector,
        string $paging,
        string $responsive
    ): void {
        $html = $this->render(source: $source);

        $this->assertSame(
            self::dataTableScript(selector: $selector, paging: $paging, responsive: $responsive),
            $html
        );
        $this->assertSame($this->smartyPluginOutput(method: 'CreateDataTable', params: $smartyParams), $html);
    }

    /**
     * @return array<string, array{string, array<string, mixed>, string, string, string}>
     */
    public static function dataTables(): array
    {
        return [
            'a table' => [
                "{{ datatable('users') }}",
                ['tableId' => 'users'],
                '"#users"',
                self::PAGING_OPTIONS,
                '',
            ],
            'a table with a named argument' => [
                "{{ datatable(tableId: 'users') }}",
                ['tableId' => 'users'],
                '"#users"',
                self::PAGING_OPTIONS,
                '',
            ],
            'the table of a report' => [
                "{{ datatable(tableId: 'report-results') }}",
                ['tableId' => 'report-results'],
                '"#report-results"',
                self::REPORT_PAGING_OPTIONS,
                '',
            ],
            'a responsive table' => [
                "{{ datatable(tableId: 'users', responsive: true) }}",
                ['tableId' => 'users', 'responsive' => true],
                '"#users"',
                self::PAGING_OPTIONS,
                self::RESPONSIVE_OPTIONS,
            ],
            'a table that is not responsive' => [
                "{{ datatable(tableId: 'users', responsive: false) }}",
                ['tableId' => 'users', 'responsive' => false],
                '"#users"',
                self::PAGING_OPTIONS,
                '',
            ],
            'a table without an id' => [
                "{{ datatable('') }}",
                ['tableId' => ''],
                '"#"',
                self::PAGING_OPTIONS,
                '',
            ],
        ];
    }

    /**
     * The Smarty plugin writes the id as it is.
     */
    public function testDataTableEncodesTheIdOfTheTableForTheScript(): void
    {
        $html = $this->render(
            source: '{{ datatable(tableId: id) }}',
            context: ['id' => 'a"); alert(\'1\'); //</script>&']
        );

        $this->assertSame(
            self::dataTableScript(
                selector: '"#a\\u0022); alert(\\u00271\\u0027); \\/\\/\\u003C\\/script\\u003E\\u0026"',
                paging: self::PAGING_OPTIONS,
                responsive: ''
            ),
            $html
        );
    }

    /**
     * @param list<int> $pageSizes
     */
    #[DataProvider('pageSizes')]
    public function testDataTableFilterHasTheScriptOfTheSmartyPlugin(
        mixed $configured,
        int $pageLength,
        array $pageSizes
    ): void {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::DEFAULT_PAGE_SIZE, value: $configured);

        $html = $this->render(source: "{{ datatablefilter(tableId: 'resources') }}");

        $labels = array_map(callback: strval(...), array: $pageSizes);
        $expected = strtr(string: self::DATA_TABLE_FILTER, from: [
            '{pageLength}' => (string) $pageLength,
            '{lengthMenu}' => sprintf(
                '[[%s,-1], ["%s","All"]]',
                implode(separator: ',', array: $pageSizes),
                implode(separator: '","', array: $labels)
            ),
        ]) . self::SCRIPT_END;

        $this->assertSame($expected, $html);
        $this->assertSame(
            $this->smartyPluginOutput(method: 'CreateDataTableFilter', params: ['tableId' => 'resources']),
            $html
        );
    }

    /**
     * @return array<string, array{mixed, int, list<int>}>
     */
    public static function pageSizes(): array
    {
        return [
            'one of the page sizes of the menu' => [25, 25, [25, 50, 75, 100]],
            'a page size between those of the menu' => [30, 30, [25, 30, 50, 75, 100]],
            'a page size above those of the menu' => ['200', 200, [25, 50, 75, 100, 200]],
            'no page size' => ['', 50, [25, 50, 75, 100]],
            'a page size of zero' => [0, 50, [25, 50, 75, 100]],
            'a negative page size' => [-1, 50, [25, 50, 75, 100]],
        ];
    }

    public function testDataTableFilterEncodesTheIdOfTheTableForTheScript(): void
    {
        $html = $this->render(source: '{{ datatablefilter(tableId: id) }}', context: ['id' => '"</script>']);

        $this->assertStringContainsString(
            'new DataTable("#\\u0022\\u003C\\/script\\u003E", {',
            $html
        );
        $this->assertStringNotContainsString('"</script>', $html);
    }

    public function testPaginationHasTheCountAndTheLinksOfTheSmartyPlugin(): void
    {
        $pageInfo = new PageInfo(totalResults: 35, pageNumber: 2, pageSize: 10);

        $html = $this->render(source: '{{ pagination(PageInfo) }}', context: ['PageInfo' => $pageInfo]);

        $address = '/admin/users.php?page=%d&amp;pageSize=%d&amp;q=a+b';
        $link = '<li class="%s"><a class="page-link" href="' . $address . '" data-page="%d" data-page-size="%d">'
            . '%s</a></li>';
        $expected = '<div class="pagination-rows text-center mt-2">Rows: 11 - 20 (35)<span>&nbsp;</span>'
            . '<a class="link-primary" href="' . sprintf($address, 1, -1) . '" data-page="1" data-page-size="-1">'
            . 'ViewAll</a></div>'
            . '<ul class="pagination justify-content-center flex-wrap">'
            . sprintf($link, 'page-item', 1, 10, 1, 10, '&laquo;')
            . sprintf($link, 'page-item', 1, 10, 1, 10, '1')
            . sprintf($link, 'active page-item', 2, 10, 2, 10, '2')
            . sprintf($link, 'page-item', 3, 10, 3, 10, '3')
            . sprintf($link, 'page-item', 4, 10, 4, 10, '4')
            . sprintf($link, 'page-item', 3, 10, 3, 10, '&raquo;')
            . '</ul>';

        $this->assertSame($expected, $html);
        $this->assertSame(
            $this->smartyPluginOutput(method: 'CreatePagination', params: ['pageInfo' => $pageInfo]),
            $html
        );
    }

    #[DataProvider('pagesOfResults')]
    public function testPaginationHasTheOutputOfTheSmartyPlugin(int $total, int $page, int $pageSize): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::DEFAULT_PAGE_SIZE, value: 50);
        $pageInfo = PageInfo::Create(total: $total, pageNumber: $page, pageSize: $pageSize);

        $html = $this->render(source: '{{ pagination(PageInfo) }}', context: ['PageInfo' => $pageInfo]);

        $this->assertSame(
            $this->smartyPluginOutput(method: 'CreatePagination', params: ['pageInfo' => $pageInfo]),
            $html
        );
    }

    /**
     * @return array<string, array{int, int, int}>
     */
    public static function pagesOfResults(): array
    {
        return [
            'the first page' => [35, 1, 10],
            'the last page' => [35, 4, 10],
            'one page' => [5, 1, 10],
            'all rows on one page' => [35, 1, PageInfo::All],
            'a page after the last one' => [35, 9, 10],
        ];
    }

    public function testPaginationOfOnePageHasNoLinkToViewAll(): void
    {
        $html = $this->render(
            source: '{{ pagination(PageInfo) }}',
            context: ['PageInfo' => new PageInfo(totalResults: 5, pageNumber: 1, pageSize: 10)]
        );

        $this->assertStringStartsWith(
            '<div class="pagination-rows text-center mt-2">Rows: 1 - 5 (5)<span>&nbsp;</span></div><ul ',
            $html
        );
    }

    public function testPaginationWithoutRowsWritesNothing(): void
    {
        $html = $this->render(
            source: '{{ pagination(PageInfo) }}',
            context: ['PageInfo' => new PageInfo(totalResults: 0, pageNumber: 1, pageSize: 10)]
        );

        $this->assertSame('', $html);
    }

    public function testPaginationWithoutPageInfoWritesNothing(): void
    {
        $this->assertSame('', $this->render(source: '{{ pagination(PageInfo) }}'));
    }

    /**
     * The address gets its query string encoded before it is escaped. The
     * apostrophe and the ampersand of the fragment are left for the
     * escaping. The Smarty plugin escapes the address too.
     */
    public function testPaginationEscapesTheAddressOfThePage(): void
    {
        $this->fakeServer->Url = '/admin/users.php?q="<b>\'#it\'s&more';

        $html = $this->render(
            source: '{{ pagination(PageInfo) }}',
            context: ['PageInfo' => new PageInfo(totalResults: 5, pageNumber: 1, pageSize: 10)]
        );

        $this->assertStringContainsString(
            'href="/admin/users.php?q=%22%3Cb%3E%27&amp;page=1&amp;pageSize=10#it&#039;s&amp;more"',
            $html
        );
        $this->assertSame(
            $this->smartyPluginOutput(method: 'CreatePagination', params: ['pageInfo' => new PageInfo(totalResults: 5, pageNumber: 1, pageSize: 10)]),
            $html
        );
    }

    private static function dataTableScript(string $selector, string $paging, string $responsive): string
    {
        return strtr(string: self::DATA_TABLE, from: [
            '{selector}' => $selector,
            '{paging}' => $paging,
            '{responsive}' => $responsive,
        ]) . self::SCRIPT_END;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $source, array $context = []): string
    {
        $this->renderer->environment()->setLoader(
            loader: new ArrayLoader(templates: [self::TEMPLATE => $source])
        );

        return $this->renderer->render(templateName: self::TEMPLATE, vars: $context);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function smartyPluginOutput(string $method, array $params): string
    {
        return $this->page->{$method}(
            params: $params,
            template: $this->page->createTemplate('string:')
        );
    }
}
