<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Server/namespace.php');

use PHPUnit\Framework\Attributes\DataProvider;

class CookieTest extends TestBase
{
    #[DataProvider('scriptUrls')]
    public function testDefaultPathIsTheOneOfTheScriptUrl(string $scriptUrl, string $expected): void
    {
        $this->fakeConfig->_ScriptUrl = $scriptUrl;

        $cookie = new Cookie(name: 'name', value: 'value');

        $this->assertSame($expected, $cookie->Path);
    }

    /**
     * The URLs have no slash at the end: GetScriptUrl() removes it.
     *
     * @return array<string, array{string, string}>
     */
    public static function scriptUrls(): array
    {
        return [
            'host only' => ['https://booking.example.org', '/'],
            'host and port' => ['http://localhost:8080', '/'],
            'host and path' => ['https://example.org/booked/Web', '/booked/Web'],
            'a path only' => ['/booked/Web', '/booked/Web'],
            'not configured' => ['', '/'],
        ];
    }

    public function testGivenPathIsKept(): void
    {
        $this->fakeConfig->_ScriptUrl = 'https://example.org/booked/Web';

        $cookie = new Cookie(name: 'name', value: 'value', path: '/other');

        $this->assertSame('/other', $cookie->Path);
    }
}
