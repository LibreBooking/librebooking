<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Server/namespace.php');

use PHPUnit\Framework\Attributes\DataProvider;

class ServerTest extends TestBase
{
    public function testGetUserSessionReturnsUserSessionForValidPayload()
    {
        $server = new InMemorySessionServer();
        $expected = new UserSession(123);
        $expected->FirstName = 'Test';
        $expected->LastName = 'User';
        $server->SetSession(SessionKeys::USER_SESSION, $expected);

        $session = $server->GetUserSession();

        $this->assertInstanceOf(UserSession::class, $session);
        $this->assertNotInstanceOf(NullUserSession::class, $session);
        $this->assertSame($expected, $session);
        $this->assertTrue($session->IsLoggedIn());
    }

    public function testGetUserSessionPreservesNullUserSessionType()
    {
        $server = new InMemorySessionServer();
        $server->SetSession(SessionKeys::USER_SESSION, new NullUserSession());

        $session = $server->GetUserSession();

        $this->assertInstanceOf(NullUserSession::class, $session);
        $this->assertFalse($session->IsLoggedIn());
        $this->assertTrue($session->IsGuest());
    }

    public function testGetUserSessionReturnsNullUserSessionForUnknownPayload()
    {
        $server = new InMemorySessionServer();
        $server->SetSession(SessionKeys::USER_SESSION, (object) ['foo' => 'bar']);

        $session = $server->GetUserSession();

        $this->assertInstanceOf(NullUserSession::class, $session);
        $this->assertFalse($session->IsLoggedIn());
        $this->assertTrue($session->IsGuest());
    }

    public function testGetFormEscapesSubmittedList(): void
    {
        $_POST['field'] = [' a ', '<b>'];

        $this->assertSame(['a', '&lt;b&gt;'], (new Server())->GetForm('field'));
    }

    public function testGetFormEscapesNestedArraysInsteadOfFailing(): void
    {
        $_POST['field'] = ['5', ['x' => ' <i> '], [['6']]];

        $this->assertSame(['5', ['x' => '&lt;i&gt;'], [['6']]], (new Server())->GetForm('field'));
    }

    public function testSessionCookieParamsAreHardened(): void
    {
        $this->fakeConfig->_ScriptUrl = 'http://localhost/booked/Web';
        unset($_SERVER['HTTPS']);

        $params = (new Server())->GetSessionCookieParams();

        $this->assertSame(0, $params['lifetime']);
        $this->assertSame('/booked/Web', $params['path']);
        $this->assertTrue($params['httponly']);
        $this->assertArrayNotHasKey('samesite', $params);
        $this->assertFalse($params['secure']);
    }

    public function testSessionIdRenewedBySsoIsKeptOnTheInstanceAndClearedWhenTaken(): void
    {
        $server = new InMemorySessionServer();
        $this->assertFalse($server->TakeSessionIdRenewedBySso());

        $server->MarkSessionIdRenewedBySso();

        $this->assertTrue($server->TakeSessionIdRenewedBySso());
        $this->assertFalse($server->TakeSessionIdRenewedBySso());
        $this->assertFalse((new InMemorySessionServer())->TakeSessionIdRenewedBySso());
    }

    /**
     * @param array<string, string> $serverVars
     */
    #[DataProvider('httpsRequestProvider')]
    public function testHttpsAndTheSessionCookieSecureFlagFollowTheRequest(
        array $serverVars,
        string $scriptUrl,
        bool $expected
    ): void {
        $this->fakeConfig->_ScriptUrl = $scriptUrl;
        foreach ($serverVars as $name => $value) {
            $_SERVER[$name] = $value;
        }
        $server = new Server();

        $this->assertSame($expected, $server->GetIsHttps());
        $this->assertSame($expected, $server->GetSessionCookieParams()['secure']);
    }

    /**
     * @return array<string, array{array<string, string>, string, bool}>
     */
    public static function httpsRequestProvider(): array
    {
        $http = 'http://localhost/booked/Web';

        return [
            'no header' => [[], $http, false],
            'HTTPS=on' => [['HTTPS' => 'on'], $http, true],
            'HTTPS=1' => [['HTTPS' => '1'], $http, true],
            'HTTPS=off' => [['HTTPS' => 'off'], $http, false],
            'HTTPS=OFF' => [['HTTPS' => 'OFF'], $http, false],
            'HTTPS=0' => [['HTTPS' => '0'], $http, false],
            'X-Forwarded-Proto https' => [['HTTP_X_FORWARDED_PROTO' => 'https'], $http, true],
            'X-Forwarded-Proto HTTPS' => [['HTTP_X_FORWARDED_PROTO' => 'HTTPS'], $http, true],
            'X-Forwarded-Proto https, http' => [['HTTP_X_FORWARDED_PROTO' => 'https, http'], $http, true],
            'X-Forwarded-Proto http, https' => [['HTTP_X_FORWARDED_PROTO' => 'http, https'], $http, false],
            'X-Forwarded-Proto http' => [['HTTP_X_FORWARDED_PROTO' => 'http'], $http, false],
            'X-Forwarded-Ssl on' => [['HTTP_X_FORWARDED_SSL' => 'on'], $http, true],
            'X-Forwarded-Ssl off' => [['HTTP_X_FORWARDED_SSL' => 'off'], $http, false],
            'https script.url over plain http' => [[], 'https://example.com/booked/Web', false],
        ];
    }

    public function tearDown(): void
    {
        unset($_POST['field'], $_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_X_FORWARDED_SSL']);
        parent::tearDown();
    }
}

class InMemorySessionServer extends Server
{
    private array $session = [];

    public function SetSession($name, $value)
    {
        $this->session[$name] = $value;
    }

    public function GetSession($name)
    {
        return $this->session[$name] ?? null;
    }
}
