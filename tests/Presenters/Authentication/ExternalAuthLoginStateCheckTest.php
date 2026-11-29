<?php

declare(strict_types=1);

use LibreBooking\Application\Authentication\OAuthLoginState;

require_once(ROOT_DIR . 'Pages/Authentication/ExternalAuthLoginPage.php');
require_once(ROOT_DIR . 'Presenters/Authentication/ExternalAuthLoginPresenter.php');

class ExternalAuthLoginStateCheckTest extends TestBase
{
    private FakeOAuthCallbackPage $page;
    private FakeWebAuthentication $authentication;
    private OAuthLoginState $loginState;

    public function setUp(): void
    {
        parent::setup();

        $this->page = new FakeOAuthCallbackPage();
        $this->authentication = new FakeWebAuthentication();
        $this->loginState = new OAuthLoginState(server: $this->fakeServer);
    }

    public function testRejectsCallbackThatWasNotStartedInThisSession(): void
    {
        $this->page->_Type = 'keycloak';
        $this->page->_State = 'state-of-an-attacker';

        $this->CreatePresenter()->PageLoad();

        $this->assertSame([Resources::GetInstance()->GetString(key: 'ExternalLoginNotStarted')], $this->page->_Errors);
        $this->assertFalse($this->authentication->_LoginCalled);
    }

    public function testRejectsCallbackWithAnotherState(): void
    {
        $this->loginState->Begin(provider: 'google', resumeUrl: null);
        $this->page->_Type = 'google';
        $this->page->_State = 'state-of-an-attacker';

        $this->CreatePresenter()->PageLoad();

        $this->assertSame([Resources::GetInstance()->GetString(key: 'ExternalLoginNotStarted')], $this->page->_Errors);
    }

    public function testMatchingStateContinuesToTheCodeExchange(): void
    {
        $params = $this->loginState->Begin(provider: 'keycloak', resumeUrl: '/Web/schedule.php');
        $this->page->_Type = 'keycloak';
        $this->page->_State = $params['state'];

        $this->CreatePresenter()->PageLoad();

        // Past the state check, the missing authorization code is reported.
        $this->assertSame(['Missing authorization code.'], $this->page->_Errors);
    }

    private function CreatePresenter(): ExternalAuthLoginPresenter
    {
        return new ExternalAuthLoginPresenter(
            page: $this->page,
            authentication: $this->authentication,
            registration: new FakeRegistration(),
            loginState: $this->loginState
        );
    }
}

class FakeOAuthCallbackPage extends ExternalAuthLoginPage
{
    public ?string $_Type = null;
    public ?string $_State = null;
    /** @var string[]|null */
    public ?array $_Errors = null;

    public function __construct()
    {
        // Intentionally bypass parent constructor; it builds a presenter and loads plugins.
    }

    public function GetType()
    {
        return $this->_Type;
    }

    public function GetState(): ?string
    {
        return $this->_State;
    }

    public function ShowError($messages)
    {
        $this->_Errors = $messages;
    }
}
