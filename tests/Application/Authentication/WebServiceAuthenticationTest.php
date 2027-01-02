<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');

class WebServiceAuthenticationTest extends TestBase
{
    /**
     * @var FakeAuth
     */
    private $fakeAuth;

    /**
     * @var WebServiceAuthentication
     */
    private $webAuth;

    private $username = 'LoGInName';
    private $password = 'password';

    private IUserSessionRepository&\PHPUnit\Framework\MockObject\Stub $userSessionRepository;

    public function setUp(): void
    {
        parent::setup();

        WebServiceSessionToken::$_Token = 'hard coded token';

        $this->fakeAuth = new FakeAuth();
        $this->userSessionRepository = $this->createStub('IUserSessionRepository');

        $this->webAuth = $this->createWebAuth();
    }

    private function createWebAuth(?IUserSessionRepository $userSessionRepository = null): WebServiceAuthentication
    {
        return new WebServiceAuthentication(
            authentication: $this->fakeAuth,
            userSessionRepository: $userSessionRepository ?? $this->userSessionRepository
        );
    }

    public function testValidatePassesThrough()
    {
        $this->fakeAuth->_ValidateResult = true;

        $isValid = $this->webAuth->Validate($this->username, $this->password);

        $this->assertEquals($this->username, $this->fakeAuth->_LastLogin);
        $this->assertEquals($this->password, $this->fakeAuth->_LastPassword);
        $this->assertTrue($isValid);
    }

    public function testSuccessfulLoginSetsSessionInDatabase()
    {
        $session = new FakeUserSession();
        $this->fakeAuth->_Session = $session;
        $expectedSession = WebServiceUserSession::FromSession($session);

        $userSessionRepository = $this->createMock('IUserSessionRepository');
        $userSessionRepository->expects($this->once())
                ->method('LoadBySessionToken')
                ->with($this->equalTo($expectedSession->SessionToken))
                ->willReturn(null);

        $userSessionRepository->expects($this->once())
                ->method('Add')
                ->with($this->equalTo($expectedSession));

        $webAuth = $this->createWebAuth(userSessionRepository: $userSessionRepository);

        $actualSession = $webAuth->Login($this->username);

        $this->assertEquals($expectedSession, $actualSession);
    }

    public function testUpdateWhenSessionExistsInDatabase()
    {
        $user = new FakeUserSession();
        $this->fakeAuth->_Session = $user;
        $expectedSession = WebServiceUserSession::FromSession($user);

        $userSessionRepository = $this->createMock('IUserSessionRepository');
        $userSessionRepository->expects($this->once())
                ->method('LoadBySessionToken')
                ->with($this->equalTo($expectedSession->SessionToken))
                ->willReturn(new WebServiceUserSession(123));

        $userSessionRepository->expects($this->once())
                ->method('Update')
                ->with($this->equalTo($expectedSession));

        $webAuth = $this->createWebAuth(userSessionRepository: $userSessionRepository);

        $actualSession = $webAuth->Login($this->username);

        $this->assertEquals($expectedSession, $actualSession);
    }

    public function testLogsUserOutIfUserIdAndSessionTokenMatch()
    {
        $sessionToken = 'token';
        $userId = 91919;

        $userSession = new WebServiceUserSession($userId);
        $userSession->UserId = $userId;

        $userSessionRepository = $this->createMock('IUserSessionRepository');
        $userSessionRepository->expects($this->once())
                ->method('LoadBySessionToken')
                ->with($this->equalTo($sessionToken))
                ->willReturn($userSession);

        $userSessionRepository->expects($this->once())
                ->method('Delete')
                ->with($this->equalTo($userSession));

        $webAuth = $this->createWebAuth(userSessionRepository: $userSessionRepository);

        $webAuth->Logout($userId, $sessionToken);

        $this->assertTrue($this->fakeAuth->_LogoutCalled);
    }

    public function testDoesNotLogUserOutIfUserIdAndSessionTokenMismatch()
    {
        $userId = 123;
        $sessionToken = 'token';

        $userSession = new WebServiceUserSession(999);

        $userSessionRepository = $this->createMock('IUserSessionRepository');
        $userSessionRepository->expects($this->once())
                ->method('LoadBySessionToken')
                ->with($this->equalTo($sessionToken))
                ->willReturn($userSession);

        $webAuth = $this->createWebAuth(userSessionRepository: $userSessionRepository);

        $webAuth->Logout($userId, $sessionToken);

        $this->assertFalse($this->fakeAuth->_LogoutCalled);
    }
}
