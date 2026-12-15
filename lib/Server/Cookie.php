<?php

require_once(ROOT_DIR . 'lib/Common/Date.php');
require_once(ROOT_DIR . 'lib/Common/Helpers/String.php');

class Cookie
{
    /** The path of a cookie that is sent to every page of the host. */
    private const ROOT_PATH = '/';

    public $Name;
    public $Value;
    public $Expiration;
    public $Path;
    public $Secure;
    public $HttpOnly;
    public $SameSite;

    public function __construct($name, $value, $expiration = null, $path = null, $secure = true, $httpOnly = true, $sameSite = 'Lax')
    {
        if (is_null($expiration)) {
            $expiration = Date::Now()->AddDays(30)->TimeStamp();
        }

        if (is_null($path)) {
            $path = Configuration::Instance()->GetScriptUrl();
        }

        if (BookedStringHelper::StartsWith($path, 'http')) {
            $parts = parse_url($path);
            $path = isset($parts['path']) ? $parts['path'] : '';
        }

        $this->Name = $name;
        $this->Value = $value;
        $this->Expiration = $expiration;    // date(DATE_COOKIE, $expiration);
        // Without a path a browser limits the cookie to the directory of the
        // page that sets it, such as /ajax
        $this->Path = $path === '' ? self::ROOT_PATH : $path;
        $this->Secure = $secure;
        $this->HttpOnly = $httpOnly;
        $this->SameSite = $sameSite;
    }

    public function Delete()
    {
        $this->Expiration = date(DATE_COOKIE, Date::Now()->AddDays(-30)->Timestamp());
    }

    public function __toString()
    {
        return sprintf('%s %s %s %s', $this->Name, $this->Value, $this->Expiration, $this->Path);
    }
}
