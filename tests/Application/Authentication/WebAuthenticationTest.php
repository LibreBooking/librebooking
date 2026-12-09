<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');
require_once(ROOT_DIR . 'Pages/LoginPage.php');

class WebAuthenticationTest extends TestBase
{
    /**
     * @var WebLoginContext
     */
    private $loginContext;

    /**
     * @var FakeAuth
     */
    private $fakeAuth;

    /**
     * @var WebAuthentication
     */
    private $webAuth;

    private $username = 'LoGInName';
    private $password = 'password';

    public function setUp(): void
    {
        parent::setup();

        $this->fakeAuth = new FakeAuth();
        $this->loginContext = $loginContext = new WebLoginContext(new LoginData(true));
        $this->webAuth = new WebAuthentication($this->fakeAuth, $this->fakeServer);
    }

    public function testValidatePassesThrough()
    {
        $this->fakeAuth->_ValidateResult = true;

        $isValid = $this->webAuth->Validate($this->username, $this->password);

        $this->assertEquals($this->username, $this->fakeAuth->_LastLogin);
        $this->assertEquals($this->password, $this->fakeAuth->_LastPassword);
        $this->assertTrue($isValid);
    }

    public function testSuccessfulLoginSetsSession()
    {
        $user = new FakeUserSession();
        $this->fakeAuth->_Session = $user;

        $this->webAuth->Login($this->username, $this->loginContext);

        $this->assertEquals($user, $this->fakeServer->GetUserSession());
    }

    public function testSuccessfulLoginRenewsTheSessionId()
    {
        $this->fakeAuth->_Session = new FakeUserSession();

        $this->webAuth->Login($this->username, $this->loginContext);

        $this->assertSame(1, $this->fakeServer->_SessionIdRenewals);
    }

    public function testLoginIsRefusedWhenTheSessionIdCannotBeRenewed()
    {
        $this->fakeServer->_SessionIdRenewalFails = true;
        $before = $this->fakeServer->GetUserSession();
        $this->fakeAuth->_Session = new FakeUserSession();

        $this->webAuth->Login($this->username, $this->loginContext);

        $this->assertSame($before, $this->fakeServer->GetUserSession());
    }

    public function testLoginDoesNotRenewTheSessionIdWhenTheSessionIsNotSignedIn()
    {
        $this->fakeAuth->_Session = new NullUserSession();

        $this->webAuth->Login($this->username, $this->loginContext);

        $this->assertSame(0, $this->fakeServer->_SessionIdRenewals);
    }

    public function testLoginDoesNotRenewTheSessionIdWhenSsoAlreadyRenewedIt()
    {
        $this->fakeServer->MarkSessionIdRenewedBySso();
        $this->fakeAuth->_Session = new FakeUserSession();

        $this->webAuth->Login($this->username, $this->loginContext);

        $this->assertSame(0, $this->fakeServer->_SessionIdRenewals);

        $this->webAuth->Login($this->username, $this->loginContext);

        $this->assertSame(1, $this->fakeServer->_SessionIdRenewals);
    }

    public function testLoginClearsStashedImpersonatorSession()
    {
        $this->fakeAuth->_Session = new FakeUserSession();
        $this->fakeServer->SetSession(SessionKeys::IMPERSONATOR_SESSION, new FakeUserSession());

        $this->webAuth->Login($this->username, $this->loginContext);

        $this->assertNull($this->fakeServer->GetSession(SessionKeys::IMPERSONATOR_SESSION));
    }

    public function testLoginDoesNotSetAPersistentLoginCookie()
    {
        $this->fakeAuth->_Session = new FakeUserSession();
        $this->assertTrue($this->loginContext->GetData()->Persist, 'The deprecated flag is set for this test');

        $this->webAuth->Login($this->username, $this->loginContext);

        $this->assertNull($this->fakeServer->GetCookie(CookieKeys::PERSIST_LOGIN));
        $this->assertSame([], $this->fakeServer->Cookies);
    }

    public function testLogsUserOut()
    {
        $userSession = new FakeUserSession();
        $userSession->UserId = 100;

        $this->webAuth->Logout($userSession);

        $this->assertPersistentLoginCookieWasExpired();
        $this->assertEquals(SessionKeys::USER_SESSION, $this->fakeServer->_EndedSession);
        $this->assertTrue($this->fakeAuth->_LogoutCalled);
    }

    public function testPostLogoutExpiresThePersistentLoginCookieAndEndsTheSession()
    {
        $this->assertFalse(method_exists($this->fakeAuth, 'postLogout'), 'The default fake has no postLogout() hook');

        $this->webAuth->postLogout(new FakeUserSession());

        $this->assertPersistentLoginCookieWasExpired();
        $this->assertEquals(SessionKeys::USER_SESSION, $this->fakeServer->_EndedSession);
    }

    public function testPostLogoutCallsThePluginHookWhenItExists()
    {
        // postLogout() is not part of IAuthentication; only some plugins provide it.
        $auth = new class () extends FakeAuth {
            public ?UserSession $_PostLogoutUser = null;

            public function postLogout(UserSession $user): void
            {
                $this->_PostLogoutUser = $user;
            }
        };
        $userSession = new FakeUserSession();
        $webAuth = new WebAuthentication($auth, $this->fakeServer);

        $webAuth->postLogout($userSession);

        $this->assertSame($userSession, $auth->_PostLogoutUser);
        $this->assertEquals(SessionKeys::USER_SESSION, $this->fakeServer->_EndedSession);
    }

    public function testLogoutExpiresThePersistentLoginCookieWithoutAUserSession()
    {
        $this->webAuth->Logout(new NullUserSession());

        $this->assertPersistentLoginCookieWasExpired();
        $this->assertEquals(SessionKeys::USER_SESSION, $this->fakeServer->_EndedSession);
    }

    public function testLoggingOutRepeatedlyIsHarmless()
    {
        $userSession = new FakeUserSession();

        $this->webAuth->Logout($userSession);
        $this->webAuth->Logout($userSession);
        $this->webAuth->postLogout($userSession);
        $this->webAuth->postLogout($userSession);

        $this->assertPersistentLoginCookieWasExpired();
        $this->assertEquals(SessionKeys::USER_SESSION, $this->fakeServer->_EndedSession);
    }

    public function testLogoutWritesAuditEntryWhenImpersonating()
    {
        $this->fakeServer->SetSession(name: SessionKeys::IMPERSONATOR_SESSION, value: new FakeUserSession(isAdmin: true, userId: 7));
        $userSession = new FakeUserSession(userId: 42);

        $log = $this->captureLog(fn () => $this->webAuth->Logout($userSession));

        $this->assertStringContainsString('AUDIT: UserId=7 stopped impersonating UserId=42 by logging out', $log);
    }

    public function testPostLogoutWritesAuditEntryWhenImpersonating()
    {
        $this->fakeServer->SetSession(name: SessionKeys::IMPERSONATOR_SESSION, value: new FakeUserSession(isAdmin: true, userId: 7));
        $userSession = new FakeUserSession(userId: 42);

        $log = $this->captureLog(fn () => $this->webAuth->postLogout($userSession));

        $this->assertStringContainsString('AUDIT: UserId=7 stopped impersonating UserId=42 by logging out', $log);
    }

    public function testLogoutWritesAuditEntryBeforeThePluginEndsTheRequest()
    {
        // CAS-managed logout destroys the session and throws from inside the plugin's Logout().
        $terminatingAuth = new class () extends FakeAuth {
            public function Logout(UserSession $user)
            {
                ServiceLocator::GetServer()->SetSession(name: SessionKeys::IMPERSONATOR_SESSION, value: null);
                throw new RuntimeException('request terminated');
            }
        };
        $webAuth = new WebAuthentication($terminatingAuth, $this->fakeServer);
        $this->fakeServer->SetSession(name: SessionKeys::IMPERSONATOR_SESSION, value: new FakeUserSession(isAdmin: true, userId: 7));
        $userSession = new FakeUserSession(userId: 42);

        $log = $this->captureLog(function () use ($webAuth, $userSession): void {
            try {
                $webAuth->Logout($userSession);
            } catch (RuntimeException) {
                // The plugin ended the request.
            }
        });

        $this->assertStringContainsString('AUDIT: UserId=7 stopped impersonating UserId=42 by logging out', $log);
    }

    public function testLogoutWritesNoAuditEntryWithoutImpersonation()
    {
        $log = $this->captureLog(fn () => $this->webAuth->Logout(new FakeUserSession()));

        $this->assertStringNotContainsString('AUDIT:', $log);
    }

    public function testHandlesLoginFailure()
    {
        $page = $this->createMock('ILoginPage');
        $this->webAuth->HandleLoginFailure($page);

        $this->assertTrue($this->fakeAuth->_HandleLoginFailureCalled);
    }

    /**
     * Runs $action with error logging into a temporary folder and returns what was logged.
     */
    private function captureLog(callable $action): string
    {
        $folder = sys_get_temp_dir() . '/librebooking_log_' . uniqid();
        mkdir(directory: $folder);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::LOGGING_LEVEL, value: 'error');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::LOGGING_FOLDER, value: $folder);
        // Log keeps its handlers in a singleton; reset it so they pick up the folder.
        $instance = new ReflectionProperty(class: Log::class, property: '_instance');
        $instance->setValue(null, null);

        try {
            $action();
            $file = $folder . '/app.log';
            return file_exists($file) ? (string) file_get_contents($file) : '';
        } finally {
            $instance->setValue(null, null);
            array_map('unlink', glob($folder . '/*') ?: []);
            rmdir(directory: $folder);
        }
    }

    private function assertPersistentLoginCookieWasExpired(): void
    {
        $deleted = $this->fakeServer->_DeletedCookie;
        $this->assertInstanceOf(Cookie::class, $deleted);
        $this->assertSame(CookieKeys::PERSIST_LOGIN, $deleted->Name);
        $this->assertSame('', $deleted->Value);
    }
}
