<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Common\Templating;

use LibreBooking\Common\Templating\TemplateEngine;
use LibreBooking\Common\Templating\TemplateEngineOverride;
use PHPUnit\Framework\Attributes\DataProvider;

class TemplateEngineOverrideTest extends \TestBase
{
    #[DataProvider('selections')]
    public function testSelectedEngine(
        bool $debug,
        TemplateEngine $configured,
        mixed $query,
        mixed $cookie,
        TemplateEngine $expected
    ): void {
        $this->configure(debug: $debug, engine: $configured);
        $this->request(query: $query, cookie: $cookie);

        $this->assertSame($expected, TemplateEngineOverride::selectedEngine());
    }

    /**
     * @return array<string, array{bool, TemplateEngine, mixed, mixed, TemplateEngine}>
     */
    public static function selections(): array
    {
        $smarty = TemplateEngine::SMARTY;
        $twig = TemplateEngine::TWIG;

        return [
            'nothing is requested, Smarty is configured' => [true, $smarty, null, null, $smarty],
            'nothing is requested, Twig is configured' => [true, $twig, null, null, $twig],
            'the query string selects Twig' => [true, $smarty, 'twig', null, $twig],
            'the query string selects Smarty' => [true, $twig, 'smarty', null, $smarty],
            'the cookie selects Twig' => [true, $smarty, null, 'twig', $twig],
            'the cookie selects Smarty' => [true, $twig, null, 'smarty', $smarty],
            'the query string wins over the cookie' => [true, $smarty, 'twig', 'smarty', $twig],
            'an unknown engine in the query string leaves the cookie' => [true, $smarty, 'mustache', 'twig', $twig],
            'an unknown engine in the cookie leaves the setting' => [true, $twig, null, 'mustache', $twig],
            'arrays are ignored' => [true, $twig, ['smarty'], ['smarty'], $twig],
            'without debug mode the query string is ignored' => [false, $smarty, 'twig', null, $smarty],
            'without debug mode the cookie is ignored' => [false, $smarty, null, 'twig', $smarty],
            'without debug mode the setting is used' => [false, $twig, 'smarty', 'smarty', $twig],
        ];
    }

    public function testRequestedEngineIsKeptInACookie(): void
    {
        $this->configure(debug: true, engine: TemplateEngine::SMARTY);
        $this->request(query: TemplateEngine::TWIG->value);

        TemplateEngineOverride::persistRequestedEngine();

        $cookie = $this->fakeServer->Cookies[\CookieKeys::TEMPLATE_ENGINE];
        $this->assertSame(TemplateEngine::TWIG->value, $cookie->Value);
        $this->assertFalse($cookie->Secure, 'the switch has to work without HTTPS');
        $this->assertTrue($cookie->HttpOnly);
    }

    #[DataProvider('requestsThatAreNotKept')]
    public function testNoCookieIsSet(bool $debug, mixed $query): void
    {
        $this->configure(debug: $debug, engine: TemplateEngine::SMARTY);
        $this->request(query: $query);

        TemplateEngineOverride::persistRequestedEngine();

        $this->assertSame([], $this->fakeServer->Cookies);
    }

    /**
     * @return array<string, array{bool, mixed}>
     */
    public static function requestsThatAreNotKept(): array
    {
        return [
            'nothing is requested' => [true, null],
            'the engine is unknown' => [true, '<script>'],
            'the value is an array' => [true, ['twig']],
            'debug mode is off' => [false, 'twig'],
        ];
    }

    private function configure(bool $debug, TemplateEngine $engine): void
    {
        $this->fakeConfig->SetKey(configDef: \ConfigKeys::APP_DEBUG, value: $debug);
        $this->fakeConfig->SetKey(configDef: \ConfigKeys::TEMPLATE_ENGINE, value: $engine->value);
    }

    private function request(mixed $query = null, mixed $cookie = null): void
    {
        $this->fakeServer->SetQuerystring(name: \QueryStringKeys::TEMPLATE_ENGINE, value: $query);
        if ($cookie !== null) {
            $this->fakeServer->SetCookie(new \Cookie(name: \CookieKeys::TEMPLATE_ENGINE, value: $cookie));
        }
    }
}
