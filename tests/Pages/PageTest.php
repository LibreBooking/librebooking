<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Page.php');

use LibreBooking\Application\Admin\AdminCheck;
use LibreBooking\Common\Templating\TemplateEngine;
use LibreBooking\Common\Templating\TemplateRenderer;
use LibreBooking\Database\SchemaVersion;
use PHPUnit\Framework\Attributes\DataProvider;

class PageTest extends TestBase
{
    private const ENGLISH = 'en_us';

    private const FRENCH = 'fr_fr';

    /**
     * The depth of a page in a directory of a directory of Web/.
     */
    private const NESTED_PAGE_DEPTH = 2;

    /**
     * Random bytes in the name of a fixture file, enough to keep the names
     * of concurrent test runs apart.
     */
    private const UNIQUE_NAME_BYTES = 8;

    private string $tempDir = '';

    /**
     * @var string[]
     */
    private array $localizedTemplates = [];

    public function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/librebooking_test_' . uniqid();
        mkdir($this->tempDir . '/new_upload', recursive: true);
        mkdir($this->tempDir . '/old_img', recursive: true);
        mkdir($this->tempDir . '/old_web', recursive: true);
    }

    public function tearDown(): void
    {
        // Clean up temp files
        $this->removeDirectory($this->tempDir);
        array_map(callback: unlink(...), array: $this->localizedTemplates);
        $this->localizedTemplates = [];
        parent::tearDown();
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }

    public function testFindCustomFileReturnsNullWhenNoFilesExist(): void
    {
        $locations = [
            ['dir' => $this->tempDir . '/new_upload', 'url' => 'uploads/images'],
            ['dir' => $this->tempDir . '/old_img', 'url' => 'img'],
        ];

        $result = Page::findCustomFile(
            baseName: 'custom-logo',
            extensions: ['png', 'gif', 'jpg'],
            locations: $locations,
        );

        $this->assertNull($result);
    }

    public function testFindCustomFileFindsFileInFirstLocation(): void
    {
        touch($this->tempDir . '/new_upload/custom-logo.png');

        $locations = [
            ['dir' => $this->tempDir . '/new_upload', 'url' => 'uploads/images'],
            ['dir' => $this->tempDir . '/old_img', 'url' => 'img'],
        ];

        $result = Page::findCustomFile(
            baseName: 'custom-logo',
            extensions: ['png', 'gif', 'jpg'],
            locations: $locations,
        );

        $this->assertSame('uploads/images/custom-logo.png', $result);
    }

    public function testFindCustomFileFallsBackToSecondLocation(): void
    {
        touch($this->tempDir . '/old_img/custom-logo.gif');

        $locations = [
            ['dir' => $this->tempDir . '/new_upload', 'url' => 'uploads/images'],
            ['dir' => $this->tempDir . '/old_img', 'url' => 'img'],
        ];

        $result = Page::findCustomFile(
            baseName: 'custom-logo',
            extensions: ['png', 'gif', 'jpg'],
            locations: $locations,
        );

        $this->assertSame('img/custom-logo.gif', $result);
    }

    public function testFindCustomFileFirstLocationWinsWhenBothHaveFiles(): void
    {
        touch($this->tempDir . '/new_upload/custom-logo.png');
        touch($this->tempDir . '/old_img/custom-logo.jpg');

        $locations = [
            ['dir' => $this->tempDir . '/new_upload', 'url' => 'uploads/images'],
            ['dir' => $this->tempDir . '/old_img', 'url' => 'img'],
        ];

        $result = Page::findCustomFile(
            baseName: 'custom-logo',
            extensions: ['png', 'gif', 'jpg'],
            locations: $locations,
        );

        $this->assertSame('uploads/images/custom-logo.png', $result);
    }

    public function testFindCustomFileLaterExtensionWinsWithinSameLocation(): void
    {
        touch($this->tempDir . '/new_upload/custom-logo.png');
        touch($this->tempDir . '/new_upload/custom-logo.jpg');

        $locations = [
            ['dir' => $this->tempDir . '/new_upload', 'url' => 'uploads/images'],
        ];

        $result = Page::findCustomFile(
            baseName: 'custom-logo',
            extensions: ['png', 'gif', 'jpg'],
            locations: $locations,
        );

        $this->assertSame('uploads/images/custom-logo.jpg', $result);
    }

    public function testFindCustomFileHandlesEmptyUrlPrefix(): void
    {
        touch($this->tempDir . '/old_web/custom-favicon.ico');

        $locations = [
            ['dir' => $this->tempDir . '/new_upload', 'url' => 'uploads/images'],
            ['dir' => $this->tempDir . '/old_web', 'url' => ''],
        ];

        $result = Page::findCustomFile(
            baseName: 'custom-favicon',
            extensions: ['png', 'gif', 'jpg', 'ico'],
            locations: $locations,
        );

        $this->assertSame('custom-favicon.ico', $result);
    }

    #[DataProvider('faviconExtensionProvider')]
    public function testFindCustomFileFaviconExtensions(string $extension): void
    {
        touch($this->tempDir . '/new_upload/custom-favicon.' . $extension);

        $locations = [
            ['dir' => $this->tempDir . '/new_upload', 'url' => 'uploads/images'],
        ];

        $result = Page::findCustomFile(
            baseName: 'custom-favicon',
            extensions: ['png', 'gif', 'jpg', 'ico'],
            locations: $locations,
        );

        $this->assertSame('uploads/images/custom-favicon.' . $extension, $result);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function faviconExtensionProvider(): array
    {
        return [
            'png' => ['png'],
            'gif' => ['gif'],
            'jpg' => ['jpg'],
            'ico' => ['ico'],
        ];
    }

    #[DataProvider('querystringIntProvider')]
    public function testGetQuerystringIntAcceptsOnlyIntegerIds(mixed $value, ?int $expected): void
    {
        $this->fakeServer->SetQuerystring('id', $value);
        $page = new class () extends Page {
            public function __construct()
            {
                $this->server = ServiceLocator::GetServer();
            }

            public function PageLoad()
            {
            }

            public function ReadInt(string $key): ?int
            {
                return $this->GetQuerystringInt(key: $key);
            }
        };

        $this->assertSame($expected, $page->ReadInt(key: 'id'));
    }

    /**
     * @return array<string, array{0: mixed, 1: int|null}>
     */
    public static function querystringIntProvider(): array
    {
        return [
            'integer ID' => ['42', 42],
            'zero' => ['0', 0],
            'leading zeros' => ['007', 7],
            'multiple zeros' => ['000', 0],
            'largest integer' => [(string)PHP_INT_MAX, PHP_INT_MAX],
            'largest integer with leading zeros' => ['00' . PHP_INT_MAX, PHP_INT_MAX],
            'one past largest integer' => ['9223372036854775808', null],
            'very long digit string' => [str_repeat('9', 40), null],
            'missing' => [null, null],
            'empty' => ['', null],
            'negative' => ['-1', null],
            'decimal' => ['1.5', null],
            'prefixed' => ['r12', null],
            'trailing text' => ['12abc', null],
            'array' => [['1'], null],
        ];
    }

    #[DataProvider('formIntProvider')]
    public function testGetFormIntKeepsNegativeIntegers(mixed $value, ?int $expected): void
    {
        $this->fakeServer->SetForm('id', $value);

        $this->assertSame($expected, $this->CreateFormReadingPage()->ReadFormInt(key: 'id'));
    }

    /**
     * @return array<string, array{0: mixed, 1: int|null}>
     */
    public static function formIntProvider(): array
    {
        return [
            'integer ID' => ['42', 42],
            'zero' => ['0', 0],
            'unchanged sentinel' => ['-1', -1],
            'negative with leading zeros' => ['-007', -7],
            'negative zero' => ['-0', 0],
            'largest integer' => [(string)PHP_INT_MAX, PHP_INT_MAX],
            'smallest integer' => [(string)PHP_INT_MIN, PHP_INT_MIN],
            'one past largest integer' => ['9223372036854775808', null],
            'one past smallest integer' => ['-9223372036854775809', null],
            'missing' => [null, null],
            'empty' => ['', null],
            'minus only' => ['-', null],
            'double minus' => ['--1', null],
            'plus sign' => ['+1', null],
            'decimal' => ['1.5', null],
            'trailing text' => ['12abc', null],
            'array' => [['1'], null],
        ];
    }

    #[DataProvider('formFloatProvider')]
    public function testGetFormFloatKeepsDecimals(mixed $value, ?float $expected): void
    {
        $this->fakeServer->SetForm('credits', $value);

        $this->assertSame($expected, $this->CreateFormReadingPage()->ReadFormFloat(key: 'credits'));
    }

    /**
     * @return array<string, array{0: mixed, 1: float|null}>
     */
    public static function formFloatProvider(): array
    {
        return [
            'integer' => ['2', 2.0],
            'decimal' => ['1.5', 1.5],
            'two decimal places' => ['0.25', 0.25],
            'negative' => ['-1', -1.0],
            'missing' => [null, null],
            'empty' => ['', null],
            'not numeric' => ['abc', null],
            'trailing text' => ['1.5abc', null],
            'infinite' => ['1e999', null],
            'array' => [['1.5'], null],
        ];
    }

    #[DataProvider('formIntListProvider')]
    public function testGetFormIntListParsesSingleAndMultipleValues(mixed $value, array $expected): void
    {
        $this->fakeServer->SetForm('ids', $value);

        $this->assertSame($expected, $this->CreateFormReadingPage()->ReadFormIntList(key: 'ids'));
    }

    /**
     * @return array<string, array{0: mixed, 1: int[]}>
     */
    public static function formIntListProvider(): array
    {
        return [
            'missing' => [null, []],
            'empty' => ['', []],
            'single value' => ['5', [5]],
            'list' => [['5', '6'], [5, 6]],
            'negative kept' => [['-1', '2'], [-1, 2]],
            'invalid values dropped' => [['5', 'abc', '', '1.5', '6'], [5, 6]],
            'nested array dropped' => [['5', ['6']], [5]],
            'out of range dropped' => [['9223372036854775808', '7'], [7]],
        ];
    }

    #[DataProvider('querystringIntListProvider')]
    public function testGetQuerystringIntListParsesSingleAndMultipleValues(mixed $value, array $expected): void
    {
        $this->fakeServer->SetQuerystring('ids', $value);

        $this->assertSame($expected, $this->CreateFormReadingPage()->ReadQuerystringIntList(key: 'ids'));
    }

    /**
     * @return array<string, array{0: mixed, 1: int[]}>
     */
    public static function querystringIntListProvider(): array
    {
        return [
            'missing' => [null, []],
            'empty' => ['', []],
            'single value' => ['5', [5]],
            'list' => [['5', '6'], [5, 6]],
            'keys discarded' => [[3 => '5', 9 => '6'], [5, 6]],
            'negative dropped' => [['-1', '2'], [2]],
            'invalid values dropped' => [['5', 'abc', '', '1.5', '6'], [5, 6]],
            'nested array dropped' => [['5', ['6']], [5]],
            'out of range dropped' => [['9223372036854775808', '7'], [7]],
        ];
    }

    #[DataProvider('stringProvider')]
    public function testGetFormStringReturnsOnlySingleStrings(mixed $value, ?string $expected): void
    {
        $this->fakeServer->SetForm('name', $value);

        $this->assertSame($expected, $this->CreateFormReadingPage()->ReadFormString(key: 'name'));
    }

    #[DataProvider('stringProvider')]
    public function testGetQuerystringStringReturnsOnlySingleStrings(mixed $value, ?string $expected): void
    {
        $this->fakeServer->SetQuerystring('name', $value);

        $this->assertSame($expected, $this->CreateFormReadingPage()->ReadQuerystringString(key: 'name'));
    }

    /**
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function stringProvider(): array
    {
        return [
            'text' => ['Room 1', 'Room 1'],
            'empty kept' => ['', ''],
            'zero kept' => ['0', '0'],
            'missing' => [null, null],
            'array' => [['Room 1'], null],
            'empty array' => [[], null],
            'nested array' => [[['Room 1']], null],
        ];
    }

    #[DataProvider('formFirstStringProvider')]
    public function testGetFormFirstStringUsesFirstItemOfList(mixed $value, ?string $expected): void
    {
        $this->fakeServer->SetForm('value', $value);

        $this->assertSame($expected, $this->CreateFormReadingPage()->ReadFormFirstString(key: 'value'));
    }

    /**
     * @return array<string, array{0: mixed, 1: string|null}>
     */
    public static function formFirstStringProvider(): array
    {
        return [
            'text' => ['yes', 'yes'],
            'empty kept' => ['', ''],
            'missing' => [null, null],
            'single item list' => [['1'], '1'],
            'first of several' => [['a', 'b'], 'a'],
            'first by position, not key' => [[5 => 'a', 2 => 'b'], 'a'],
            'empty list' => [[], null],
            'nested list' => [[['a']], null],
        ];
    }

    #[DataProvider('formStringListProvider')]
    public function testGetFormStringListKeepsStringsAndKeys(mixed $value, array $expected): void
    {
        $this->fakeServer->SetForm('names', $value);

        $this->assertSame($expected, $this->CreateFormReadingPage()->ReadFormStringList(key: 'names'));
    }

    /**
     * @return array<string, array{0: mixed, 1: array<array-key, string>}>
     */
    public static function formStringListProvider(): array
    {
        return [
            'missing' => [null, []],
            'empty' => ['', []],
            'single value' => ['a', ['a']],
            'zero kept' => ['0', ['0']],
            'list' => [['a', 'b'], ['a', 'b']],
            'empty items kept' => [['a', '', 'b'], ['a', '', 'b']],
            'keys kept' => [[7 => 'a', 'x' => 'b'], [7 => 'a', 'x' => 'b']],
            'nested array dropped' => [['a', ['b'], 'c'], [0 => 'a', 2 => 'c']],
        ];
    }

    #[DataProvider('fontProvider')]
    public function testConfiguredFontRendersLocalStylesheet(string $font, string $stylesheet, bool $useLocalAssets): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::CSS_FONT, value: $font);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::USE_LOCAL_JS_LIBS, value: $useLocalAssets);

        $output = $this->renderHeader();

        $this->assertStringContainsString("data-font='{$font}'", $output);
        $this->assertStringContainsString("../../{$stylesheet}?v=", $output);
        $this->assertSame(1, substr_count(haystack: $output, needle: 'assets/fonts/'));
        $this->assertStringNotContainsString('fonts.googleapis.com', $output);
        $this->assertStringNotContainsString('fonts.gstatic.com', $output);
        $this->assertFileExists(ROOT_DIR . 'Web/' . $stylesheet);

        $css = file_get_contents(filename: ROOT_DIR . 'Web/' . $stylesheet);
        $this->assertNotFalse($css);
        $this->assertGreaterThan(0, preg_match_all(
            pattern: '/url\([\'"]?\.\/([^\'")]+\.woff2)[\'"]?\)/',
            subject: $css,
            matches: $matches
        ));
        foreach (array_unique(array: $matches[1]) as $fontFile) {
            $this->assertFileExists(dirname(path: ROOT_DIR . 'Web/' . $stylesheet) . '/' . $fontFile);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function fontProvider(): array
    {
        $cases = [];
        foreach (self::fontStylesheetProvider() as [$font, $stylesheet]) {
            $cases[$font . ' local'] = [$font, $stylesheet, true];
            $cases[$font . ' CDN'] = [$font, $stylesheet, false];
        }
        return $cases;
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function fontStylesheetProvider(): array
    {
        $cases = [];
        foreach (array_filter(array: Page::FONT_STYLESHEETS) as $font => $stylesheet) {
            $cases[$font] = [$font, $stylesheet];
        }
        return $cases;
    }

    public function testMissingFontUsesDefault(): void
    {
        $output = $this->renderHeader();

        $this->assertStringContainsString("data-font='inter'", $output);
        $this->assertStringContainsString('../../assets/fonts/inter/v20/inter.css?v=', $output);
    }

    #[DataProvider('localAssetsProvider')]
    public function testBootstrapFontDoesNotLoadBundledFonts(bool $useLocalAssets): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::CSS_FONT, value: 'none');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::USE_LOCAL_JS_LIBS, value: $useLocalAssets);

        $output = $this->renderHeader();

        $this->assertStringContainsString("data-font='none'", $output);
        $this->assertStringNotContainsString('assets/fonts/', $output);
        $this->assertStringNotContainsString('fonts.googleapis.com', $output);
        $this->assertStringNotContainsString('fonts.gstatic.com', $output);
    }

    /**
     * @return array<string, array{0: bool}>
     */
    public static function localAssetsProvider(): array
    {
        return [
            'local' => [true],
            'CDN' => [false],
        ];
    }

    public function testFontStylesheetsMatchConfigChoices(): void
    {
        $this->assertSame(
            array_keys(array: ConfigKeys::CSS_FONT['choices']),
            array_keys(array: Page::FONT_STYLESHEETS)
        );
    }

    #[DataProvider('fontStylesheetProvider')]
    public function testApplicationCssUsesTheFontFamilyOfEachStylesheet(string $font, string $stylesheet): void
    {
        $fontCss = file_get_contents(filename: ROOT_DIR . 'Web/' . $stylesheet);
        $appCss = file_get_contents(filename: ROOT_DIR . 'Web/css/librebooking.css');
        $this->assertNotFalse($fontCss);
        $this->assertNotFalse($appCss);
        $this->assertSame(1, preg_match(
            pattern: "/font-family:\\s*'([^']+)'/",
            subject: $fontCss,
            matches: $family
        ));

        $familyPattern = preg_quote(str: $family[1], delimiter: '/');
        if ($font === ConfigKeys::CSS_FONT['default']) {
            $rule = "/var\\(--app-font,\\s*'{$familyPattern}'\\)/";
        } else {
            $fontPattern = preg_quote(str: $font, delimiter: '/');
            $rule = "/body\\[data-font='{$fontPattern}'\\]\\s*\\{\\s*--app-font:\\s*'{$familyPattern}';/";
        }
        $this->assertSame(1, preg_match(pattern: $rule, subject: $appCss), "librebooking.css does not apply '{$family[1]}' for {$font}");
    }

    public function testInvalidFontUsesDefaultAndIsLogged(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::CSS_FONT, value: '../../invalid');

        $logs = $this->captureErrorLog(testFunction: function () {
            $output = $this->renderHeader();
            $this->assertStringContainsString("data-font='inter'", $output);
            $this->assertStringContainsString('../../assets/fonts/inter/v20/inter.css?v=', $output);
            $this->assertStringNotContainsString('../../invalid', $output);
        });

        $this->assertLogMessage(
            logs: $logs,
            expectedPattern: 'Invalid css.font or LB_CSS_FONT value',
            description: 'invalid font configuration'
        );
    }

    #[DataProvider('csrfTokenProvider')]
    public function testHasValidCSRFTokenChecksEveryRequestMethod(string $method, mixed $token, bool $expected): void
    {
        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = $method;
        $this->fakeUser->CSRFToken = 'session-token';
        $this->fakeServer->SetForm(FormKeys::CSRF_TOKEN, $token);

        try {
            $this->assertSame($expected, $this->CreateFormReadingPage()->HasValidCSRFToken());
        } finally {
            if ($previousMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $previousMethod;
            }
        }
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: bool}>
     */
    public static function csrfTokenProvider(): array
    {
        return [
            'GET without token' => ['GET', null, false],
            'GET with wrong token' => ['GET', 'other-token', false],
            'GET with valid token' => ['GET', 'session-token', true],
            'POST without token' => ['POST', null, false],
            'POST with empty token' => ['POST', '', false],
            'POST with wrong token' => ['POST', 'other-token', false],
            'POST with array token' => ['POST', ['session-token'], false],
            'POST with valid token' => ['POST', 'session-token', true],
        ];
    }

    public function testHasValidCSRFTokenSkipsAnonymousSessions(): void
    {
        $this->fakeServer->SetUserSession(new NullUserSession());

        $this->assertTrue($this->CreateFormReadingPage()->HasValidCSRFToken());
    }

    public function testTheRendererAndThePageShareTemplateVariables(): void
    {
        $page = new class () extends Page {
            public function __construct()
            {
                parent::__construct();
            }

            public function PageLoad()
            {
            }

            public function Renderer(): TemplateRenderer
            {
                return $this->renderer;
            }

            public function ReadVar(string $name): mixed
            {
                return $this->GetVar($name);
            }
        };

        $page->Set(var: 'SetOnThePage', value: 'page');
        $page->Renderer()->assign(name: 'AssignedToTheRenderer', value: 'renderer');

        $this->assertSame('page', $page->Renderer()->getTemplateVars(name: 'SetOnThePage'));
        $this->assertSame('renderer', $page->ReadVar(name: 'AssignedToTheRenderer'));
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('emailConfigWarningKeysProvider')]
    public function testOnlyAdministratorsAreToldEmailIsNotWorking(bool $isAdmin, string $smtpHost, array $expected): void
    {
        $this->fakeServer->SetUserSession(new FakeUserSession(isAdmin: $isAdmin));
        $this->db->SetRows([[ColumnNames::VERSION_NUMBER => (string)SchemaVersion::REQUIRED]]);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_ENABLED, value: true);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PHPMAILER_MAILER, value: 'smtp');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PHPMAILER_SMTP_HOST, value: $smtpHost);
        $page = new class () extends Page {
            public function __construct()
            {
                parent::__construct();
            }

            public function PageLoad()
            {
            }

            public function Renderer(): TemplateRenderer
            {
                return $this->renderer;
            }
        };

        $this->assertSame($expected, self::AdminWarningKeys(checks: $page->Renderer()->getTemplateVars(name: 'AdminChecks')));
    }

    public function testAdministratorsAreToldEveryProblemFound(): void
    {
        $this->fakeServer->SetUserSession(new FakeUserSession(isAdmin: true));
        $this->db->SetRows([[ColumnNames::VERSION_NUMBER => '4.0']]);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_ENABLED, value: true);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PHPMAILER_MAILER, value: 'smtp');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PHPMAILER_SMTP_HOST, value: '');
        $page = new class () extends Page {
            public function __construct()
            {
                parent::__construct();
            }

            public function PageLoad()
            {
            }

            public function Renderer(): TemplateRenderer
            {
                return $this->renderer;
            }
        };

        $this->assertSame([], $this->db->GetCommandsOfType(GetVersionCommand::class), 'the checks run when the header is rendered');
        $this->assertSame(
            ['DatabaseUpgradePendingWarning', 'EmailNotConfiguredWarning'],
            self::AdminWarningKeys(checks: $page->Renderer()->getTemplateVars(name: 'AdminChecks'))
        );
    }

    /**
     * @return array<string, array{bool, string, list<string>}>
     */
    public static function emailConfigWarningKeysProvider(): array
    {
        return [
            'administrator, no mail server' => [true, '', ['EmailNotConfiguredWarning']],
            'administrator, email working' => [true, 'smtp.example.com', []],
            'user, no mail server' => [false, '', []],
        ];
    }

    public function testTheRendererAndThePageShareValidators(): void
    {
        $page = new class () extends Page {
            public function __construct()
            {
                parent::__construct();
            }

            public function PageLoad()
            {
            }

            public function Renderer(): TemplateRenderer
            {
                return $this->renderer;
            }
        };
        $failing = new FakeValidator();
        $failing->_IsValid = false;

        $page->RegisterValidator(validatorId: 'failing', validator: $failing);

        $this->assertFalse($page->Renderer()->isValid());
        $this->assertSame(['failing' => $failing], $page->Renderer()->validators()->GetFailed());
    }

    /**
     * @param array<string, string> $templates template source by file name
     */
    #[DataProvider('engineSelections')]
    public function testDisplaySelectsTheEngineOfATemplate(
        TemplateEngine $engine,
        array $templates,
        string $expected
    ): void {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::TEMPLATE_ENGINE, value: $engine->value);
        $page = $this->createDisplayingPage(directories: [$templates]);
        $page->Set(var: 'greeting', value: 'hello');

        $this->assertSame($expected, $page->Render(templateName: 'probe.tpl'));
    }

    /**
     * @return array<string, array{TemplateEngine, array<string, string>, string}>
     */
    public static function engineSelections(): array
    {
        $smarty = ['probe.tpl' => 'smarty:{$greeting}'];
        $both = $smarty + ['probe.twig' => 'twig:{{ greeting }}'];

        return [
            'Smarty is configured and the template is migrated' => [TemplateEngine::SMARTY, $both, 'smarty:hello'],
            'Twig is configured and the template is migrated' => [TemplateEngine::TWIG, $both, 'twig:hello'],
            'Twig is configured and the template is not migrated' => [TemplateEngine::TWIG, $smarty, 'smarty:hello'],
        ];
    }

    public function testTwigTemplateIsTakenFromTheFirstDirectoryThatHasIt(): void
    {
        $this->useTwig();
        $page = $this->createDisplayingPage(directories: [
            ['other.twig' => 'other'],
            ['probe.twig' => 'second'],
            ['probe.twig' => 'third'],
        ]);

        $this->assertSame('second', $page->Render(templateName: 'probe.tpl'));
    }

    /**
     * Smarty keeps the directory of the language that was current when the
     * page was created. Twig has to show the same template.
     */
    public function testTwigTemplateIsTheOneOfTheLanguageThatThePageWasCreatedWith(): void
    {
        $this->useTwig();
        $name = 'PageTest' . bin2hex(random_bytes(self::UNIQUE_NAME_BYTES));
        $this->createLocalizedTemplate(language: self::ENGLISH, name: $name . '.twig', source: 'english');
        $this->createLocalizedTemplate(language: self::FRENCH, name: $name . '.twig', source: 'french');

        $this->fakeResources->CurrentLanguage = self::ENGLISH;
        $page = $this->createDisplayingPage(directories: []);
        $this->fakeResources->CurrentLanguage = self::FRENCH;

        $this->assertSame('english', $page->Render(templateName: $name . '.tpl'));
    }

    public function testTwigTemplateSeesTheValidatorsOfThePage(): void
    {
        $this->useTwig();
        $page = $this->createDisplayingPage(directories: [
            ['probe.twig' => "[{{ validator('failing', 'Failed') }}|{{ validator('passing', 'Passed') }}]"],
        ]);
        $failing = new FakeValidator();
        $failing->_IsValid = false;
        $passing = new FakeValidator();
        $passing->_IsValid = true;
        $page->RegisterValidator(validatorId: 'failing', validator: $failing);
        $page->RegisterValidator(validatorId: 'passing', validator: $passing);

        $this->assertSame('[<li>Failed</li>|]', $page->Render(templateName: 'probe.tpl'));
    }

    public function testTwigTemplateBuildsAddressesFromThePathOfThePage(): void
    {
        $this->useTwig();
        $page = $this->createDisplayingPage(
            directories: [['probe.twig' => "{{ jsfile('probe.js') }}"]],
            pageDepth: self::NESTED_PAGE_DEPTH
        );

        $this->assertSame(
            '<script type="text/javascript" src="' . str_repeat(string: '../', times: self::NESTED_PAGE_DEPTH)
                . 'scripts/probe.js?v=' . Configuration::VERSION . '"></script>',
            $page->Render(templateName: 'probe.tpl')
        );
    }

    /**
     * The second page has no query string, like an AJAX request of the first.
     */
    public function testEngineRequestedInDebugModeIsUsedForThisAndTheNextPage(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::APP_DEBUG, value: true);
        $this->fakeServer->SetQuerystring(name: QueryStringKeys::TEMPLATE_ENGINE, value: TemplateEngine::TWIG->value);
        $page = $this->createDisplayingPage(directories: [['probe.tpl' => 'smarty', 'probe.twig' => 'twig']]);
        $this->assertSame('twig', $page->Render(templateName: 'probe.tpl'));

        $this->fakeServer->Get = [];
        $this->assertSame('twig', $page->Again()->Render(templateName: 'probe.tpl'));
    }

    public function testRequestedEngineIsIgnoredWithoutDebugMode(): void
    {
        $this->fakeServer->SetQuerystring(name: QueryStringKeys::TEMPLATE_ENGINE, value: TemplateEngine::TWIG->value);
        $page = $this->createDisplayingPage(directories: [['probe.tpl' => 'smarty', 'probe.twig' => 'twig']]);

        $this->assertSame('smarty', $page->Render(templateName: 'probe.tpl'));
    }

    #[DataProvider('debugModes')]
    public function testFooterNamesTheEngineOnlyInDebugMode(bool $debug): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::APP_DEBUG, value: $debug);

        $footer = $this->createDisplayingPage(directories: [])->Render(templateName: 'globalfooter.tpl');

        $this->assertStringContainsString('</footer>', $footer);
        $this->assertSame($debug, str_contains(haystack: $footer, needle: 'Template engine: smarty'));
        $this->assertSame($debug, str_contains(haystack: $footer, needle: 'Template engine:'));
    }

    public function testTwigTemplateGetsTheNameOfItsEngineInDebugMode(): void
    {
        $this->useTwig();
        $this->fakeConfig->SetKey(configDef: ConfigKeys::APP_DEBUG, value: true);
        $page = $this->createDisplayingPage(directories: [['probe.twig' => '{{ TemplateEngineName }}']]);

        $this->assertSame('twig', $page->Render(templateName: 'probe.tpl'));
    }

    #[DataProvider('engines')]
    public function testMaintenancePageIsDisplayedWithTheSelectedEngine(TemplateEngine $engine): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::TEMPLATE_ENGINE, value: $engine->value);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::APP_DEBUG, value: true);
        $page = $this->createDisplayingPage(directories: [[
            'probe.tpl' => 'smarty',
            'probe.twig' => 'twig',
            'maintenance.twig' => '<div id="page-maintenance">Template engine: {{ TemplateEngineName }}</div>',
        ]]);
        $page->Maintenance = true;

        $output = $page->Render(templateName: 'probe.tpl');

        $this->assertStringContainsString('id="page-maintenance"', $output);
        $this->assertStringContainsString('Template engine: ' . $engine->value, $output);
    }

    #[DataProvider('engines')]
    public function testJsonIsDisplayedWithTheSelectedEngine(TemplateEngine $engine): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::TEMPLATE_ENGINE, value: $engine->value);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::APP_DEBUG, value: true);
        $page = $this->createDisplayingPage(directories: [['json_data.twig' => '{{ data|raw }}{{ error|raw }}']]);
        // JSON answers are not replaced by the maintenance page
        $page->Maintenance = true;

        $this->assertSame('{"name":"<b>"}', trim($page->RenderJson(value: ['name' => '<b>'])));
        $this->assertSame($engine->value, $page->EngineName());

        $this->assertSame(
            '{"response":null,"errors":["failed"]}',
            trim($page->Again()->RenderJson(value: null, error: ['failed']))
        );
    }

    /**
     * @return array<string, array{TemplateEngine}>
     */
    public static function engines(): array
    {
        return ['Smarty' => [TemplateEngine::SMARTY], 'Twig' => [TemplateEngine::TWIG]];
    }

    /**
     * The response header cannot be sent after the first output.
     *
     * @param array<string, string> $templates
     */
    #[DataProvider('csvEngines')]
    public function testCsvNamesTheEngineBeforeTheFirstOutput(
        array $templates,
        bool $maintenance,
        TemplateEngine $expected
    ): void {
        $this->useTwig();
        $this->fakeConfig->SetKey(configDef: ConfigKeys::APP_DEBUG, value: true);
        $page = $this->createDisplayingPage(directories: [$templates]);
        $page->Maintenance = $maintenance;

        $this->assertSame($expected->value, $page->EngineNameAtFirstCsvOutput(templateName: 'probe.tpl'));
    }

    /**
     * @return array<string, array{array<string, string>, bool, TemplateEngine}>
     */
    public static function csvEngines(): array
    {
        $smarty = ['probe.tpl' => 'smarty'];
        $both = $smarty + ['probe.twig' => 'twig'];

        return [
            'the template is migrated' => [$both, false, TemplateEngine::TWIG],
            'the template is not migrated' => [$smarty, false, TemplateEngine::SMARTY],
            'maintenance mode' => [$both, true, TemplateEngine::SMARTY],
            'maintenance mode with a migrated maintenance page' => [
                $smarty + ['maintenance.twig' => 'maintenance'],
                true,
                TemplateEngine::TWIG,
            ],
        ];
    }

    /**
     * @param array<string, string> $templates
     */
    #[DataProvider('comparedTemplates')]
    public function testComparisonDisplaysTheSmartyPage(
        TemplateEngine $engine,
        array $templates,
        ?string $logged
    ): void {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::TEMPLATE_ENGINE, value: $engine->value);
        $this->startComparison();
        $page = $this->createDisplayingPage(directories: [$templates]);
        $page->Set(var: 'greeting', value: 'hello');

        $log = $this->captureAppLog(function () use ($page): void {
            $this->assertStringStartsWith(
                '<!DOCTYPE html><p>hello</p><div id="template-comparison"',
                $page->Render(templateName: 'probe.tpl')
            );
        });

        $this->assertSame('smarty (forced by template_compare=1)', $page->EngineName());
        $this->assertSame($logged === 'mismatch', str_contains(haystack: $log, needle: 'comparison: mismatch'));
        $this->assertSame($logged === 'error', str_contains(haystack: $log, needle: 'comparison: error'));
        $this->assertStringNotContainsString('hello', $log);
    }

    /**
     * @return array<string, array{TemplateEngine, array<string, string>, string|null}>
     */
    public static function comparedTemplates(): array
    {
        $smarty = ['probe.tpl' => '<!DOCTYPE html><p>{$greeting}</p>'];
        $templates = [
            'equal' => [$smarty + ['probe.twig' => '<!DOCTYPE html><p>{{ greeting }}</p>'], null],
            'different' => [$smarty + ['probe.twig' => '<!DOCTYPE html><b>{{ greeting }}</b>'], 'mismatch'],
            'Twig fails' => [$smarty + ['probe.twig' => '{{ missing_function(greeting) }}'], 'error'],
            'not migrated' => [$smarty, null],
        ];

        $cases = [];
        foreach (self::engines() as $name => [$engine]) {
            foreach ($templates as $description => [$sources, $logged]) {
                $cases["{$description}, {$name} is configured"] = [$engine, $sources, $logged];
            }
        }

        return $cases;
    }

    #[DataProvider('comparedFooters')]
    public function testNameOfTheEngineIsNoMismatch(string $twigFooter, bool $mismatch): void
    {
        $this->useTwig();
        $this->startComparison();
        $page = $this->createDisplayingPage(directories: [[
            'probe.tpl' => '<!DOCTYPE html><i>Template engine: {$TemplateEngineName}</i>',
            'probe.twig' => '<!DOCTYPE html>' . $twigFooter,
        ]]);

        $log = $this->captureAppLog(function () use ($page): void {
            $page->Render(templateName: 'probe.tpl');
        });

        $this->assertSame($mismatch, str_contains(haystack: $log, needle: 'comparison: mismatch'));
        $this->assertStringNotContainsString('comparison: error', $log);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function comparedFooters(): array
    {
        return [
            'the same footer' => ['<i>Template engine: {{ TemplateEngineName }}</i>', false],
            'another footer' => ['<i>Engine: {{ TemplateEngineName }}</i>', true],
        ];
    }

    public function testTwigIsComparedWithTheVariablesThatThePageHasSet(): void
    {
        $this->startComparison();
        $page = $this->createDisplayingPage(directories: [[
            'probe.tpl' => '<!DOCTYPE html>{$greeting}{$changer->change()}',
            'probe.twig' => '<!DOCTYPE html>{{ greeting }}',
        ]]);
        $page->Set(var: 'greeting', value: 'hello');
        $page->Set(var: 'changer', value: new class ($page) {
            public function __construct(private Page $page)
            {
            }

            public function change(): string
            {
                $this->page->Set(var: 'greeting', value: 'changed');
                return '';
            }
        });

        $log = $this->captureAppLog(function () use ($page): void {
            $this->assertStringStartsWith(
                '<!DOCTYPE html>hello<div id="template-comparison"',
                $page->Render(templateName: 'probe.tpl')
            );
        });

        $this->assertStringNotContainsString('comparison: mismatch', $log);
        $this->assertStringNotContainsString('comparison: error', $log);
    }

    public function testNothingIsComparedWithoutDebugMode(): void
    {
        $this->startComparison();
        $this->fakeConfig->SetKey(configDef: ConfigKeys::APP_DEBUG, value: false);
        $page = $this->createDisplayingPage(directories: [[
            'probe.tpl' => '<!DOCTYPE html>smarty',
            'probe.twig' => '<!DOCTYPE html>twig',
        ]]);

        $log = $this->captureAppLog(function () use ($page): void {
            $this->assertSame('<!DOCTYPE html>smarty', $page->Render(templateName: 'probe.tpl'));
        });

        $this->assertSame('', $log);
    }

    public function testMaintenancePageAndJsonAreNotCompared(): void
    {
        $this->useTwig();
        $this->startComparison();
        $page = $this->createDisplayingPage(directories: [[
            'probe.tpl' => '<!DOCTYPE html>smarty',
            'maintenance.twig' => '<!DOCTYPE html>maintenance',
            'json_data.twig' => '{{ data|raw }}',
        ]]);
        $page->Maintenance = true;

        $log = $this->captureAppLog(function () use ($page): void {
            $this->assertSame('<!DOCTYPE html>maintenance', $page->Render(templateName: 'probe.tpl'));
            $this->assertSame('[1]', trim($page->RenderJson(value: [1])));
        });

        $this->assertSame(TemplateEngine::TWIG->value, $page->EngineName());
        $this->assertSame('', $log);
    }

    public function testCsvNamesSmartyDuringTheComparison(): void
    {
        $this->useTwig();
        $this->startComparison();
        $page = $this->createDisplayingPage(directories: [['probe.tpl' => 'smarty', 'probe.twig' => 'twig']]);

        $this->captureAppLog(function () use ($page): void {
            $this->assertSame(
                TemplateEngine::SMARTY->value,
                $page->EngineNameAtFirstCsvOutput(templateName: 'probe.tpl')
            );
        });
    }

    private function startComparison(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::APP_DEBUG, value: true);
        $this->fakeServer->SetQuerystring(name: QueryStringKeys::TEMPLATE_COMPARE, value: '1');
    }

    /**
     * Returns what $display writes to the application log.
     *
     * @param Closure(): void $display
     */
    private function captureAppLog(Closure $display): string
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::LOGGING_FOLDER, value: $this->tempDir);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::LOGGING_LEVEL, value: 'error');
        $instance = new ReflectionProperty(class: Log::class, property: '_instance');
        $instance->setValue(objectOrValue: null, value: null);
        try {
            $display();
        } finally {
            $instance->setValue(objectOrValue: null, value: null);
        }
        $file = $this->tempDir . '/app.log';

        return is_file($file) ? (string) file_get_contents($file) : '';
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function debugModes(): array
    {
        return ['debug mode' => [true], 'no debug mode' => [false]];
    }

    private function useTwig(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::TEMPLATE_ENGINE, value: TemplateEngine::TWIG->value);
    }

    /**
     * A page that looks for its templates in new directories with the given
     * templates, after tpl/ and the directory of the language.
     *
     * @param array<int, array<string, string>> $directories for each
     *                                                       directory, in the
     *                                                       order they are
     *                                                       searched, the
     *                                                       template source
     *                                                       by file name
     */
    private function createDisplayingPage(array $directories, int $pageDepth = 0): object
    {
        // Without the template cache nothing is written to tpl_c/twig
        $this->fakeConfig->SetKey(configDef: ConfigKeys::CACHE_TEMPLATES, value: false);

        $paths = [];
        foreach ($directories as $index => $templates) {
            $path = $this->tempDir . '/templates' . $index;
            mkdir($path);
            foreach ($templates as $name => $source) {
                file_put_contents(filename: $path . '/' . $name, data: $source);
            }
            $paths[] = $path;
        }

        return new class (templateDirectories: $paths, pageDepth: $pageDepth) extends Page {
            public bool $Maintenance = false;

            /**
             * @param string[] $templateDirectories
             */
            public function __construct(private array $templateDirectories, private int $pageDepth)
            {
                parent::__construct(pageDepth: $pageDepth);
                foreach ($templateDirectories as $directory) {
                    $this->smarty->AddTemplateDirectory(templateDirectory: $directory);
                }
            }

            /**
             * A new page with the same templates, for the next request.
             */
            public function Again(): self
            {
                return new self(templateDirectories: $this->templateDirectories, pageDepth: $this->pageDepth);
            }

            public function PageLoad()
            {
            }

            public function Render(string $templateName): string
            {
                return $this->outputOf(fn () => $this->Display($templateName));
            }

            /**
             * @param string[]|null $error
             */
            public function RenderJson(mixed $value, ?array $error = null): string
            {
                return $this->outputOf(fn () => $this->SetJson(objectToSerialize: $value, error: $error));
            }

            public function EngineName(): string
            {
                return $this->GetVar('TemplateEngineName');
            }

            private function outputOf(Closure $display): string
            {
                ob_start();
                try {
                    $display();

                    return (string) ob_get_contents();
                } finally {
                    ob_end_clean();
                }
            }

            /**
             * The engine that the page had named when the CSV output began.
             */
            public function EngineNameAtFirstCsvOutput(string $templateName): ?string
            {
                $names = [];
                // With a chunk size of 1 the callback runs after every output
                ob_start(
                    callback: function () use (&$names): string {
                        $names[] = $this->GetVar('TemplateEngineName');
                        return '';
                    },
                    chunk_size: 1
                );
                try {
                    $this->DisplayCsv(templateName: $templateName, fileName: 'probe.csv');
                } finally {
                    ob_end_clean();
                }

                return $names[0] ?? null;
            }

            protected function InMaintenanceMode(): bool
            {
                return $this->Maintenance;
            }
        };
    }

    /**
     * The file is in the directory of the language, next to its real
     * templates, and is deleted after the test.
     */
    private function createLocalizedTemplate(string $language, string $name, string $source): void
    {
        $file = ROOT_DIR . 'lang/' . $language . '/' . $name;
        file_put_contents(filename: $file, data: $source);
        $this->localizedTemplates[] = $file;
    }

    private function CreateFormReadingPage(): object
    {
        return new class () extends Page {
            public function __construct()
            {
                $this->server = ServiceLocator::GetServer();
            }

            public function PageLoad()
            {
            }

            public function ReadFormInt(string $key): ?int
            {
                return $this->GetFormInt(key: $key);
            }

            public function ReadFormFloat(string $key): ?float
            {
                return $this->GetFormFloat(key: $key);
            }

            /**
             * @return int[]
             */
            public function ReadFormIntList(string $key): array
            {
                return $this->GetFormIntList(key: $key);
            }

            /**
             * @return int[]
             */
            public function ReadQuerystringIntList(string $key): array
            {
                return $this->GetQuerystringIntList(key: $key);
            }

            public function ReadFormString(string $key): ?string
            {
                return $this->GetFormString(key: $key);
            }

            public function ReadFormFirstString(string $key): ?string
            {
                return $this->GetFormFirstString(key: $key);
            }

            public function ReadQuerystringString(string $key): ?string
            {
                return $this->GetQuerystringString(key: $key);
            }

            /**
             * @return array<array-key, string>
             */
            public function ReadFormStringList(string $key): array
            {
                return $this->GetFormStringList(key: $key);
            }
        };
    }

    private function renderHeader(): string
    {
        $page = new class () extends Page {
            public function __construct()
            {
                parent::__construct(pageDepth: 2);
            }

            public function PageLoad()
            {
            }

            public function renderHeader(): string
            {
                return $this->smarty->fetch(template: 'globalheader.tpl');
            }
        };

        return $page->renderHeader();
    }

    /**
     * @param list<AdminCheck> $checks
     * @return list<string>
     */
    private static function AdminWarningKeys(array $checks): array
    {
        $keys = [];
        foreach ($checks as $check) {
            foreach ($check->warnings() as $warning) {
                $keys[] = $warning->messageKey;
            }
        }

        return $keys;
    }
}
