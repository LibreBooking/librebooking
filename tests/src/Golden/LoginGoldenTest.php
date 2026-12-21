<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use Announcement;
use AvailableLanguage;
use Date;
use FakeValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use SmartyRenderer;
use TwigRenderer;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lang/AvailableLanguage.php');
require_once(ROOT_DIR . 'Domain/Announcement.php');
require_once(ROOT_DIR . 'tests/fakes/FakeValidator.php');

/**
 * The login page.
 */
class LoginGoldenTest extends GoldenTemplateTestCase
{
    private bool $isCaptchaCorrect = true;

    protected function setUp(): void
    {
        parent::setUp();

        $_SERVER['SCRIPT_NAME'] = '/Web/index.php';
    }

    protected function smartyRenderer(): SmartyRenderer
    {
        $renderer = parent::smartyRenderer();
        $renderer->validators()->Register(id: 'captcha', validator: $this->captchaValidator());

        return $renderer;
    }

    protected function twigRenderer(): TwigRenderer
    {
        $renderer = parent::twigRenderer();
        $renderer->validators()->Register(id: 'captcha', validator: $this->captchaValidator());

        return $renderer;
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('loginPages')]
    public function testLoginPage(array $vars): void
    {
        $this->assertEnginesMatch(templateName: 'login', vars: $vars + self::loginVariables());
    }

    public function testTwigLoginHidesOnlyTheLoginPagesNavigationLink(): void
    {
        $renderer = $this->twigRenderer();
        $renderer->environment()->enableAutoReload();
        $guest = ['LoggedIn' => false] + self::loginVariables();

        $login = $renderer->render(templateName: 'login.twig', vars: $guest);
        $this->assertStringContainsString('id="login"', $login);
        $this->assertStringContainsString('type="submit"', $login);
        $this->assertStringNotContainsString('id="navLogIn"', $login);

        $guestHeader = $renderer->render(templateName: 'globalheader.twig', vars: $guest);
        $this->assertSame(1, substr_count(haystack: $guestHeader, needle: 'id="navLogIn"'));
        $this->assertStringNotContainsString('id="navSignOut"', $guestHeader);

        $signedInHeader = $renderer->render(templateName: 'globalheader.twig', vars: self::pageVariables());
        $this->assertSame(1, substr_count(haystack: $signedInHeader, needle: 'id="navSignOut"'));
        $this->assertStringNotContainsString('id="navLogIn"', $signedInHeader);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function loginPages(): array
    {
        return [
            'default settings' => [[]],
            'title with an entity' => [['Title' => 'A &amp; B']],
            'shipped logo' => [['LogoSvg' => '<svg><linearGradient id="lb-logo-gradient"/><path fill="url(#lb-logo-gradient)"/></svg>']],
            'login error' => [['ShowLoginError' => true]],
            'login error with a message' => [[
                'ShowLoginError' => true,
                'LoginErrorMessage' => 'Install <code>pear/net_ldap2</code>',
            ]],
            // Server::GetQuerystring() returns the address escaped
            'redirect with two parameters' => [['ResumeUrl' => 'schedule.php?sid=1&amp;sd=2026-01-01']],
            'redirect with quotes' => [['ResumeUrl' => 'schedule.php?a=&quot;b&quot;&amp;c=&#039;d&#039;']],
            'no username prompt' => [['ShowUsernamePrompt' => false]],
            'no password prompt' => [['ShowPasswordPrompt' => false]],
            'hidden login prompt' => [[
                'ShowUsernamePrompt' => false,
                'ShowPasswordPrompt' => false,
                'ShowRegisterLink' => false,
                'ShowForgotPasswordPrompt' => false,
            ]],
            'registration and password reset on another site' => [[
                'RegisterUrl' => 'https://example.com/register?a=1&b=2',
                'RegisterUrlNew' => "target='_new'",
                'ForgotPasswordUrl' => 'https://example.com/reset?a=1&amp;b=2',
                'ForgotPasswordUrlNew' => "target='_new'",
            ]],
            'Google' => [['AllowGoogleLogin' => true]],
            'Microsoft' => [['AllowMicrosoftLogin' => true]],
            'Facebook' => [['AllowFacebookLogin' => true]],
            'Facebook error' => [['AllowFacebookLogin' => true, 'facebookError' => true]],
            'Keycloak' => [['AllowKeycloakLogin' => true]],
            'OAuth2' => [['AllowOauth2Login' => true]],
            'OAuth2 with a name that has an ampersand' => [['AllowOauth2Login' => true, 'Oauth2Name' => 'A & B']],
            'one language' => [[
                'Languages' => [
                    'en_us' => new AvailableLanguage(
                        languageCode: 'en_us',
                        languageFile: 'en_us.php',
                        displayName: 'English US'
                    ),
                ],
            ]],
            'another selected language' => [['SelectedLanguage' => 'fr_fr']],
        ];
    }

    public function testAnnouncements(): void
    {
        $announcements = [
            self::announcement(id: 1, text: 'Closed on Monday'),
            self::announcement(id: 2, text: '<p>Open <b>late</b> &amp; early</p><script>alert(1)</script>'),
            self::announcement(id: 3, text: '&lt;p&gt;Stored with entities&lt;/p&gt;'),
        ];

        $this->assertEnginesMatch(
            templateName: 'login',
            vars: ['Announcements' => $announcements] + self::loginVariables()
        );
    }

    #[DataProvider('captchaResults')]
    public function testCaptcha(bool $isCorrect): void
    {
        $this->isCaptchaCorrect = $isCorrect;
        $vars = ['EnableCaptcha' => true] + self::loginVariables();

        $this->assertEnginesMatch(templateName: 'login', vars: $vars);

        $html = $this->twigRenderer()->render(templateName: 'login.twig', vars: $vars);
        $this->assertStringContainsString('id="captchaDiv"', $html);
        $this->assertSame(!$isCorrect, str_contains(haystack: $html, needle: 'class="error-list"'));
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function captchaResults(): array
    {
        return ['correct' => [true], 'wrong' => [false]];
    }

    #[DataProvider('languageCookies')]
    public function testLanguageCookie(string $cookie, string $expected): void
    {
        $_COOKIE['language'] = $cookie;
        $vars = self::loginVariables();

        $this->assertEnginesMatch(templateName: 'login', vars: $vars);
        $this->assertStringContainsString(
            "var langCode = '$expected';",
            $this->twigRenderer()->render(templateName: 'login.twig', vars: $vars)
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function languageCookies(): array
    {
        return [
            'a language' => ['de_de', 'de_de'],
            'a script' => ["';alert(1)//</script>", "\\';alert(1)//<\\/script>"],
        ];
    }

    public function testLinksToOtherLoginsAreEscapedByBothEngines(): void
    {
        $link = 'href="index.php?oauth=google&amp;redirect=schedule.php%3Fsid%3D1%26sd%3D2026-01-01"';
        $vars = ['AllowGoogleLogin' => true] + self::loginVariables();

        $smarty = $this->smartyRenderer()->render(templateName: 'login.tpl', vars: $vars);
        $twig = $this->twigRenderer()->render(templateName: 'login.twig', vars: $vars);

        $this->assertStringContainsString($link, $smarty);
        $this->assertStringContainsString($link, $twig);
    }

    private function captchaValidator(): FakeValidator
    {
        $validator = new FakeValidator();
        $validator->_IsValid = $this->isCaptchaCorrect;

        return $validator;
    }

    private static function announcement(int $id, string $text): Announcement
    {
        $now = Date::Now();

        return new Announcement(
            id: $id,
            text: $text,
            start: $now,
            end: $now,
            priority: 1,
            groupIds: [],
            resourceIds: [],
            displayPage: null
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function loginVariables(): array
    {
        $login = require __DIR__ . '/fixtures/login.php';

        return $login + self::pageVariables();
    }
}
