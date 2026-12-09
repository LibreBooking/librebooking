<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Server/namespace.php');

class FakeServer extends Server
{
    public $Cookies = [];
    public $Session = [];
    public $Post = [];
    public $Get = [];
    public $Form = [];
    public ?string $Url = null;

    public $_DeletedCookie;
    public $_EndedSession;
    public int $_SessionIdRenewals = 0;
    public bool $_SessionIdRenewalFails = false;

    /**
     * @var UserSession
     */
    public $UserSession;

    public function __construct()
    {
        $this->UserSession = new FakeUserSession();
        $this->SetSession(SessionKeys::USER_SESSION, $this->UserSession);
    }

    public function SetCookie(Cookie $cookie)
    {
        $this->Cookies[$cookie->Name] = $cookie;
    }

    public function DeleteCookie(Cookie $cookie)
    {
        unset($this->Cookies[$cookie->Name]);
        $this->_DeletedCookie = $cookie;
    }

    /**
     * @param string $name
     * @return string|null
     */
    public function GetCookie($name)
    {
        if (array_key_exists($name, $this->Cookies)) {
            $cookie = $this->Cookies[$name];
            if (!is_null($cookie)) {
                return $cookie->Value;
            }
        }

        return null;
    }

    public function SetSession($name, $value)
    {
        $this->Session[$name] = $value;
    }

    public function GetSession($name)
    {
        if (array_key_exists($name, $this->Session)) {
            return $this->Session[$name];
        }
        return null;
    }

    public function EndSession($name)
    {
        $this->SetSession($name, null);
        $this->_EndedSession = $name;
    }

    public function EnsureSessionStarted(): void
    {
        // Never start a real session in tests.
    }

    public function RegenerateSessionId(): bool
    {
        $this->_SessionIdRenewals++;
        return !$this->_SessionIdRenewalFails;
    }

    public function GetUrl()
    {
        return $this->Url ?? parent::GetUrl();
    }

    public function SetQuerystring($name, $value)
    {
        $this->Get[$name] = $value;
    }

    public function GetQuerystring(string $name): string|array|null
    {
        if (isset($this->Get[$name])) {
            return $this->Get[$name];
        }
        return null;
    }

    public function SetForm($name, $value)
    {
        $this->Form[$name] = $value;
    }

    public function GetForm(string $name): string|array|null
    {
        if (isset($this->Form[$name])) {
            return $this->Form[$name];
        }

        return null;
    }

    public function SetUserSession($userSession)
    {
        $this->UserSession = $userSession;
    }

    public function GetUserSession()
    {
        return $this->UserSession;
    }

    public function GetLanguage(): ?string
    {
        return 'en_us';
    }

    public function GetRemoteAddress()
    {
        return 'localhost';
    }
}
