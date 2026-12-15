<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use AvailableLanguage;
use PHPUnit\Framework\Attributes\DataProvider;
use Resources;
use TwigRenderer;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lang/AvailableLanguage.php');

/**
 * The templates that almost every page includes: the header, the footer and
 * the script elements.
 */
class GlobalIncludesGoldenTest extends GoldenTemplateTestCase
{
    private const LOCAL_LIBRARIES = ['UseLocalJquery' => true];

    private const ALL_LIBRARIES = [
        'Trumbowyg' => true,
        'DataTable' => true,
        'Responsive' => true,
        'Select2' => true,
        'Validator' => true,
        'Fullcalendar' => true,
    ];

    private const LOGGED_OUT = [
        'LoggedIn' => false,
        'CanViewAdmin' => false,
        'CanViewReports' => false,
        'ShowNewVersion' => false,
    ];

    private const IMPERSONATING = [
        'IsImpersonating' => true,
        'ImpersonationBannerText' => 'You are acting as <b>Ann O&#039;Neil</b>',
    ];

    private const SESSION_TIMEOUT_SECONDS = 1800;

    private ?Resources $savedResources = null;

    /** @var array<string, mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Another test may have left a fake, which does not translate
        $this->savedResources = Resources::GetInstance();
        Resources::SetInstance(null);
        $this->savedServer = $_SERVER;
        $_SERVER['REQUEST_URI'] = '/Web/dashboard.php?name=a b&other="c"';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        Resources::SetInstance($this->savedResources);

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('headers')]
    public function testHeader(array $vars): void
    {
        $this->assertEnginesMatch(templateName: 'globalheader', vars: $vars + $this->fixture('globalheader'));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function headers(): array
    {
        $admin = ['CanViewAdmin' => false, 'CanViewResponsibilities' => true];

        return [
            'administrator' => [[]],
            'every optional part' => [[
                'ShowParticipation' => true,
                'CreditsEnabled' => true,
                'PaymentsEnabled' => true,
                'ShowScheduleLink' => true,
            ]],
            'logged out' => [self::LOGGED_OUT],
            'logged out with a public schedule' => [self::LOGGED_OUT + ['ShowScheduleLink' => true]],
            'group administrator' => [$admin + ['CanViewGroupAdmin' => true]],
            'resource administrator' => [$admin + ['CanViewResourceAdmin' => true]],
            'schedule administrator' => [$admin + ['CanViewScheduleAdmin' => true]],
            'no navigation bar' => [['HideNavBar' => true]],
            'one language' => [self::oneLanguage()],
            'libraries from a CDN' => [self::ALL_LIBRARIES],
            'local libraries' => [self::LOCAL_LIBRARIES],
            'every local library' => [self::LOCAL_LIBRARIES + self::ALL_LIBRARIES],
            'data table that is not responsive' => [['DataTable' => true]],
            'local data table that is not responsive' => [self::LOCAL_LIBRARIES + ['DataTable' => true]],
            'style sheets' => [[
                'cssFiles' => 'assets/one.css,css/two.css',
                'printCssFiles' => 'css/print-one.css,css/print-two.css',
                'CssUrl' => 'custom-style.css',
                'CssStylingFile' => 'styling-plugin.php',
                'CssExtensionFile' => 'css/extension.css',
                'CssFontStylesheet' => '',
            ]],
            'shipped logo and favicon' => [[
                'LogoSvg' => '<svg viewBox="0 0 1 1"><path d="M0 0"/></svg>',
                'FaviconIsShipped' => true,
                'FaviconUrl' => 'img/favicons/dark.svg',
            ]],
            'logout after inactivity' => [['ShouldLogout' => true, 'SessionTimeoutSeconds' => self::SESSION_TIMEOUT_SECONDS]],
            'no company' => [['CompanyName' => '']],
            'impersonation' => [self::IMPERSONATING],
            'title from a key' => [['TitleKey' => 'ViewReservationHeading', 'TitleArgs' => 'R1']],
            'title from a key without arguments' => [['TitleKey' => 'Dashboard', 'TitleArgs' => '']],
            'title from a key with undefined arguments' => [['TitleKey' => 'Dashboard', 'TitleArgs' => null]],
            'script URL is not set' => [['ScriptUrl' => '']],
            'script URL without /Web' => [['ScriptUrlMissingWebSuffix' => true]],
            'entities in the names' => [[
                'Title' => 'Rooms &amp; Labs - Iniciar Sessi&oacute;',
                'AppTitle' => 'Rooms &amp; Labs',
                'CompanyName' => 'Smith &amp; Sons',
                'CompanyUrl' => 'https://example.com/?a=1&amp;b=2',
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('footers')]
    public function testFooter(array $vars): void
    {
        $this->assertEnginesMatch(templateName: 'globalfooter', vars: $vars + $this->fixture('globalfooter'));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function footers(): array
    {
        return [
            'logged in' => [[]],
            'logged out' => [['LoggedIn' => false]],
            'one language' => [self::oneLanguage()],
            'no company' => [['CompanyName' => '']],
            'impersonation' => [self::IMPERSONATING],
            'Google Analytics' => [['GoogleAnalyticsTrackingId' => 'G-TEST123']],
            'name of the engine' => [['TemplateEngineName' => 'smarty']],
            'characters that end a JavaScript string' => [self::IMPERSONATING + [
                'CSRFToken' => "a'b\\c</script>",
                'Path' => "../'",
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('scriptElements')]
    public function testJavascriptIncludes(array $vars): void
    {
        $this->assertEnginesMatch(templateName: 'javascript-includes', vars: $vars + ['HtmlLang' => 'en']);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function scriptElements(): array
    {
        return [
            'CDN' => [[]],
            'every library from a CDN' => [self::ALL_LIBRARIES],
            'local' => [self::LOCAL_LIBRARIES],
            'every local library' => [self::LOCAL_LIBRARIES + self::ALL_LIBRARIES],
            'data table that is not responsive' => [['DataTable' => true]],
            'local data table that is not responsive' => [self::LOCAL_LIBRARIES + ['DataTable' => true]],
            'calendar in another language' => [['Fullcalendar' => true, 'HtmlLang' => 'fr']],
        ];
    }

    /**
     * Smarty prints these values as they are. Twig escapes them.
     */
    public function testTwigEscapesConfiguredText(): void
    {
        $html = '"><script>alert(1)</script>';
        $vars = ['Title' => $html, 'AppTitle' => $html, 'CompanyName' => $html, 'CompanyUrl' => $html, 'HomeUrl' => $html];
        $twig = new TwigRenderer();

        foreach (['globalheader', 'globalfooter'] as $name) {
            $output = $twig->render(templateName: $name . '.twig', vars: $vars + $this->fixture($name));

            $this->assertStringContainsString('&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;', $output);
            $this->assertStringNotContainsString('<script>alert(1)', $output);
        }
    }

    /**
     * The ID is printed in an address and in a JavaScript string.
     */
    public function testTwigEscapesTheGoogleAnalyticsIdForEachPlace(): void
    {
        $vars = ['GoogleAnalyticsTrackingId' => "G-1'</script>"];

        $output = (new TwigRenderer())->render(
            templateName: 'globalfooter.twig',
            vars: $vars + $this->fixture('globalfooter')
        );

        $this->assertStringContainsString('gtag/js?id=G-1&#039;&lt;/script&gt;"', $output);
        $this->assertStringContainsString("gtag('config', 'G-1\\'<\\/script>');", $output);
    }

    /**
     * The menu to change the language needs at least two.
     *
     * @return array<string, mixed>
     */
    private static function oneLanguage(): array
    {
        return ['AvailableLanguages' => [
            new AvailableLanguage(languageCode: 'en_us', languageFile: 'en_us.php', displayName: 'English US'),
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return require __DIR__ . '/fixtures/' . $name . '.php';
    }
}
