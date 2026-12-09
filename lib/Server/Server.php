<?php

require_once(ROOT_DIR . 'lib/Server/UserSession.php');

class Server
{
    public const sessionId = 'booked';

    /** A time in the past, to expire a cookie. */
    private const EXPIRED_COOKIE_TIME = 1;

    private bool $sessionIdRenewedBySso = false;

    public function __construct()
    {
    }

    public function SetCookie(Cookie $cookie)
    {
        setcookie(
            $cookie->Name,
            $cookie->Value,
            [
                'expires' => $cookie->Expiration,
                'path' => $cookie->Path,
                'secure' => $cookie->Secure,
                'httponly' => $cookie->HttpOnly,
                'samesite' => $cookie->SameSite
            ]
        );
    }

    public function DeleteCookie(Cookie $cookie)
    {
        setcookie($cookie->Name, '', -1, $cookie->Path);
    }

    public function GetCookie($name)
    {
        if (isset($_COOKIE[$name])) {
            return $_COOKIE[$name];
        }
        return null;
    }

    /**
     * Starts the session with the inactivity timeout and the cookie
     * parameters, unless one is already active.
     */
    public function EnsureSessionStarted(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $seconds = Configuration::Instance()->GetKey(configDef: ConfigKeys::INACTIVITY_TIMEOUT, converter: new IntConverter()) * 60;
        ini_set(option: 'session.gc_maxlifetime', value: $seconds);
        session_set_cookie_params($this->GetSessionCookieParams());
        @session_start();
    }

    /**
     * @return array{lifetime: int, path: string, secure: bool, httponly: bool}
     */
    public function GetSessionCookieParams(): array
    {
        $parts = parse_url(Configuration::Instance()->GetScriptUrl());

        return [
            'lifetime' => 0,
            'path' => $parts['path'] ?? '',
            'secure' => $this->GetIsHttps(),
            'httponly' => true,
        ];
    }

    public function GetSession($name)
    {
        if (PHP_SAPI !== 'cli') {
            $this->EnsureSessionStarted();
        }
        if (isset($_SESSION[self::sessionId][$name])) {
            return $_SESSION[self::sessionId][$name];
        }
        return null;
    }

    public function SetSession($name, $value)
    {
        $this->EnsureSessionStarted();

        $_SESSION[self::sessionId][$name] = $value;
    }

    /**
     * @return UserSession
     */
    public function GetUserSession()
    {
        $userSession = $this->GetSession(SessionKeys::USER_SESSION);

        if (empty($userSession)) {
            return new NullUserSession();
        }

        if ($userSession instanceof UserSession) {
            return $userSession;
        }

        // Fail closed for unexpected session payloads instead of coercing them
        // into authenticated UserSession instances.
        return new NullUserSession();
    }

    /**
     * @param $userSession UserSession
     * @return void
     */
    public function SetUserSession($userSession)
    {
        $this->SetSession(name: SessionKeys::USER_SESSION, value: $userSession);
    }

    /**
     * Renews the session id, dropping the old one, so an id known before
     * sign-in is not valid afterwards. Deleting the old session at once can
     * make a request still in flight with the old id lose its session; that
     * is accepted, the old id must not stay valid.
     *
     * @return bool false if the id could not be renewed
     */
    public function RegenerateSessionId(): bool
    {
        $this->EnsureSessionStarted();

        return session_regenerate_id(delete_old_session: true);
    }

    /**
     * Records that single sign-on already renewed the session id in this
     * request. Kept on the instance, not in the session, so it cannot
     * outlive the request.
     */
    public function MarkSessionIdRenewedBySso(): void
    {
        $this->sessionIdRenewedBySso = true;
    }

    /**
     * Returns whether single sign-on renewed the session id in this request,
     * and clears the flag.
     */
    public function TakeSessionIdRenewedBySso(): bool
    {
        $renewed = $this->sessionIdRenewedBySso;
        $this->sessionIdRenewedBySso = false;

        return $renewed;
    }

    public function EndSession($name)
    {
        $this->SetSession(name: $name, value: null);
        // Read before the session is destroyed: the cookie must be expired
        // with the same name, path and flags it was set with.
        $params = session_get_cookie_params();
        $cookieName = session_name();
        @session_unset();
        @session_destroy();

        if (PHP_SAPI !== 'cli' && !headers_sent()) {
            unset($params['lifetime']);
            $params['expires'] = self::EXPIRED_COOKIE_TIME;
            setcookie(name: $cookieName, value: '', expires_or_options: $params);
        }
    }

    /**
     * Returns an array when the parameter is submitted as name[].
     */
    public function GetQuerystring(string $name): string|array|null
    {
        if (isset($_GET[$name])) {
            $value = $_GET[$name];

            if ($value != '' && $value != null && !is_array($value)) {
                return htmlspecialchars(trim($value));
            } else {
                if (is_array($value)) {
                    array_walk($value, [$this, 'specialchars']);
                    return $value;
                }
            }

            return '';
        }
        return null;
    }

    /**
     * Escapes a submitted value in place. Nested arrays (for example from a
     * name[a][]=1 field) are escaped recursively instead of being passed to
     * trim(), which would throw a TypeError.
     */
    private static function specialchars(mixed &$val): void
    {
        if (is_array($val)) {
            array_walk($val, [self::class, 'specialchars']);
            return;
        }

        if (is_string($val)) {
            $val = htmlspecialchars(trim($val));
        }
    }

    /**
     * Returns an array when the field is submitted as name[].
     */
    public function GetForm(string $name): string|array|null
    {
        $value = $this->GetRawForm($name);
        if (!empty($value) && !is_array($value)) {
            return htmlspecialchars(trim($value));
        }

        if (is_array($value)) {
            array_walk($value, [$this, 'specialchars']);
            return $value;
        }

        return $value;
    }

    /**
     * Returns an array when the field is submitted as name[].
     */
    public function GetRawForm(string $name): string|array|null
    {
        if (isset($_POST[$name])) {
            if (is_array($_POST[$name])) {
                return $_POST[$name];
            }

            return trim($_POST[$name]);
        }
        return null;
    }

    /**
     * @param string $name
     * @return null|UploadedFile
     */
    public function GetFile($name)
    {
        if (isset($_FILES[$name])) {
            return new UploadedFile($_FILES[$name]);
        }
        return null;
    }

    /**
     * @param string $name
     * @return array|UploadedFile[]
     */
    public function GetFiles($name)
    {
        $uploadedFiles = [];

        if (isset($_FILES[$name])) {
            $files = $_FILES[$name];
            if (is_array($files['name'])) {
                // convert the files from the weird PHP multi-file array to a normal array of objects
                // taken from PHP.net
                $file_ary = [];
                $file_count = count($files['name']);
                $file_keys = array_keys($files);

                for ($i = 0; $i < $file_count; $i++) {
                    foreach ($file_keys as $key) {
                        $file_ary[$i][$key] = $files[$key][$i];
                    }

                    $uploadedFiles[] = new UploadedFile($file_ary[$i]);
                }
            } else {
                $uploadedFiles[] = new UploadedFile($_FILES[$name]);
            }
        }
        return $uploadedFiles;
    }

    public function GetUrl()
    {
        $url = $_SERVER['SCRIPT_NAME'];

        if (isset($_SERVER['QUERY_STRING'])) {
            $qs = http_build_query($_GET);
            $url .= '?' . $qs;
        }

        return $url;
    }

    /**
     * @return string
     */
    public function GetRequestMethod()
    {
        return $this->GetHeader('REQUEST_METHOD');
    }

    /**
     * Returns null when no usable Accept-Language header is sent.
     */
    public function GetLanguage(): ?string
    {
        $lang = $this->GetHeader('HTTP_ACCEPT_LANGUAGE');
        if (strlen($lang) > 4) {
            return substr(str_replace('-', '_', $lang), 0, 5);
        }
        return null;
    }

    /**
     * @param string $headerCode
     * @return string
     */
    public function GetHeader($headerCode)
    {
        return $_SERVER[$headerCode] ?? '';
    }

    /**
     * @return string
     */
    public function GetRemoteAddress()
    {
        return $this->GetHeader('REMOTE_ADDR');
    }

    /**
     * True for HTTPS and behind a proxy that terminated TLS: the HTTPS
     * header is set and not off or 0, the first value of X-Forwarded-Proto is
     * https, or X-Forwarded-Ssl is on. The proxy headers are trusted
     * because they only make the session cookie stricter (Secure); a client
     * that forges them changes only its own request. The result
     * also decides the scheme of a protocol-relative script.url, see
     * Configuration::GetScriptUrl() and ScriptUrlSuggestion. It is not
     * taken from script.url: a browser drops a Secure cookie received over
     * plain http.
     *
     * @return bool
     */
    public function GetIsHttps()
    {
        $https = $this->GetHeader(headerCode: 'HTTPS');
        $forwardedProto = explode(separator: ',', string: $this->GetHeader(headerCode: 'HTTP_X_FORWARDED_PROTO'))[0];

        return !in_array(needle: strtolower($https), haystack: ['', '0', 'off'], strict: true)
            || strtolower(trim($forwardedProto)) === 'https'
            || strtolower($this->GetHeader(headerCode: 'HTTP_X_FORWARDED_SSL')) === 'on';
    }

    /**
     * @return string
     */
    public function GetRequestUri()
    {
        return $this->GetUrl();
        //return $this->GetHeader('REQUEST_URI');
    }
}
