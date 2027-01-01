<?php

require_once(ROOT_DIR . 'lib/Config/namespace.php');
require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Presenters/Authentication/LoginRedirector.php');

use LibreBooking\Application\Authentication\OAuthLoginState;

class LoginPresenter
{
    /**
     * @var ILoginPage
     */
    private $_page = null;

    /**
     * @var IWebAuthentication
     */
    private $authentication = null;

    /**
     * @var ICaptchaService
     */
    private $captchaService;

    /**
     * @var IAnnouncementRepository
     */
    private $announcementRepository;

    private OAuthLoginState $oauthLoginState;

    /**
     * @param ILoginPage $page
     * @param IWebAuthentication $authentication
     * @param ICaptchaService $captchaService
     * @param IAnnouncementRepository $announcementRepository
     */
    public function __construct(ILoginPage &$page, $authentication = null, $captchaService = null, $announcementRepository = null)
    {
        $this->_page = &$page;
        $this->SetAuthentication($authentication);
        $this->SetCaptchaService($captchaService);
        $this->SetAnnouncementRepository($announcementRepository);
        $this->oauthLoginState = new OAuthLoginState(server: ServiceLocator::GetServer());

        $this->LoadValidators();
    }

    /**
     * @param IWebAuthentication $authentication
     */
    private function SetAuthentication($authentication)
    {
        if (is_null($authentication)) {
            $this->authentication = new WebAuthentication(PluginManager::Instance()->LoadAuthentication(), ServiceLocator::GetServer());
        } else {
            $this->authentication = $authentication;
        }
    }

    /**
     * @param ICaptchaService $captchaService
     */
    private function SetCaptchaService($captchaService)
    {
        if (is_null($captchaService)) {
            $this->captchaService = CaptchaService::Create();
        } else {
            $this->captchaService = $captchaService;
        }
    }

    /**
     * @param IAnnouncementRepository $announcementRepository
     */
    private function SetAnnouncementRepository($announcementRepository)
    {
        if (is_null($announcementRepository)) {
            $this->announcementRepository = new AnnouncementRepository();
        } else {
            $this->announcementRepository = $announcementRepository;
        }
    }

    public function PageLoad()
    {
        if ($this->authentication->IsLoggedIn()) {
            $this->_Redirect();
            return;
        }

        $this->SetSelectedLanguage();

        if ($this->authentication->AreCredentialsKnown()) {
            $this->Login();
            return;
        }

        $oauthProvider = $this->_page->GetOAuthProvider();
        if ($oauthProvider !== null && $this->StartOAuthLogin(name: $oauthProvider)) {
            return;
        }

        $allowRegistration = Configuration::Instance()->GetKey(ConfigKeys::REGISTRATION_ALLOW_SELF, new BooleanConverter());
        $allowAnonymousSchedule = Configuration::Instance()->GetKey(ConfigKeys::PRIVACY_VIEW_SCHEDULES, new BooleanConverter());
        $allowGuestBookings = Configuration::Instance()->GetKey(ConfigKeys::PRIVACY_ALLOW_GUEST_RESERVATIONS, new BooleanConverter());
        $hideLogin = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_HIDE_LOGIN_PROMPT, new BooleanConverter());
        $resetDisabled = Configuration::Instance()->GetKey(ConfigKeys::PASSWORD_DISABLE_RESET, new BooleanConverter());

        $showRegisterLink = ($allowRegistration && !$hideLogin);
        $showScheduleLink = ($allowAnonymousSchedule || $allowGuestBookings);

        $showForgot = (!$resetDisabled && $this->authentication->ShowForgotPasswordPrompt() && !$hideLogin);

        $showPasswordPrompt   = ($this->authentication->ShowPasswordPrompt() && !$hideLogin);
        $showUsernamePrompt   = ($this->authentication->ShowUsernamePrompt() && !$hideLogin);

        $this->_page->SetShowRegisterLink($showRegisterLink);
        $this->_page->SetShowScheduleLink($showScheduleLink);

        $this->_page->ShowForgotPasswordPrompt($showForgot);
        $this->_page->ShowPasswordPrompt($showPasswordPrompt);
        $this->_page->ShowUsernamePrompt($showUsernamePrompt);
        $registrationUrl = $this->authentication->GetRegistrationUrl();
        $this->_page->SetRegistrationUrl($showRegisterLink ? $registrationUrl : null);
        $this->_page->SetPasswordResetUrl($showForgot ? $this->authentication->GetPasswordResetUrl() : null);

        $this->_page->SetAnnouncements($this->announcementRepository->GetFuture(Pages::ID_LOGIN));
        $this->_page->SetSelectedLanguage(Resources::GetInstance()->CurrentLanguage);

        $googleEnabled    = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_GOOGLE_LOGIN_ENABLED, new BooleanConverter());
        $microsoftEnabled = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_MICROSOFT_LOGIN_ENABLED, new BooleanConverter());
        $facebookEnabled  = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_FACEBOOK_LOGIN_ENABLED, new BooleanConverter());
        $keycloakEnabled  = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_KEYCLOAK_LOGIN_ENABLED, new BooleanConverter());
        $oauth2Enabled    = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_LOGIN_ENABLED, new BooleanConverter());

        $this->_page->SetFacebookUrl($facebookEnabled ? $this->GetFacebookUrl() : null);

        $this->_page->SetGoogleUrl(googleUrl: $googleEnabled ? $this->GetOAuthStartUrl(name: 'google') : null);
        $this->_page->SetMicrosoftUrl(microsoftUrl: $microsoftEnabled ? $this->GetOAuthStartUrl(name: 'microsoft') : null);
        $this->_page->SetKeycloakUrl(keycloakUrl: $keycloakEnabled ? $this->GetOAuthStartUrl(name: 'keycloak') : null);
        $this->_page->SetOauth2Url(oauth2Url: $oauth2Enabled ? $this->GetOAuthStartUrl(name: 'oauth2') : null);
        $this->_page->SetOauth2Name($oauth2Enabled ? Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_NAME) : null);
    }

    public function Login()
    {
        if (!$this->_page->IsValid()) {
            return;
        }

        $id = $this->_page->GetEmailAddress();
        $isValid = false;
        try {
            $isValid = $this->authentication->Validate($id, $this->_page->GetPassword());
        } catch (Throwable $ex) {
            Log::Error('Authentication failure for user %s: %s', $id, $ex->getMessage());
            $this->_page->SetLoginErrorMessage(message: $this->GetLdapErrorMessage(ex: $ex));
            $this->_page->SetShowLoginError();
            return;
        }

        if ($isValid) {
            $context = new WebLoginContext(new LoginData(language: $this->_page->GetSelectedLanguage()));
            $this->authentication->Login($id, $context);
            $this->_Redirect();
        } else {
            sleep(2);
            $this->authentication->HandleLoginFailure($this->_page);
            $this->_page->SetShowLoginError();
        }
    }

    /**
     * Returns a user-facing message for known LDAP failures, or null for generic auth failures.
     *
     * @param Throwable $ex
     * @return string|null
     */
    private function GetLdapErrorMessage(Throwable $ex): ?string
    {
        $message = $ex->getMessage();
        $resources = Resources::GetInstance();

        if (str_contains($message, 'Could not connect to LDAP server') || str_contains($message, "Can't contact LDAP server")) {
            return $resources->GetString(key: 'LdapConnectionErrorMessage');
        }

        $isMissingLdapLibrary = str_contains($message, 'pear/net_ldap2')
            || preg_match('/Class\\s+"?Net_LDAP2"?\\s+not found/i', $message) === 1;

        if ($isMissingLdapLibrary) {
            return $resources->GetString(key: 'LdapDependencyMissingMessage');
        }

        return null;
    }

    public function postLogout()
    {
        $url = Configuration::Instance()->GetKey(ConfigKeys::LOGOUT_URL);
        if (empty($url)) {
            $url = htmlspecialchars_decode($this->_page->GetResumeUrl());
            $url = sprintf('%s?%s=%s', Pages::LOGIN, QueryStringKeys::REDIRECT, urlencode($url));
        }
        $this->authentication->postLogout(ServiceLocator::GetServer()->GetUserSession());
        $this->_page->Redirect($url);
    }

    public function ChangeLanguage()
    {
        $resources = Resources::GetInstance();

        $languageCode = $this->_page->GetRequestedLanguage();

        if ($resources->SetLanguage($languageCode)) {
            ServiceLocator::GetServer()->SetCookie(new Cookie(CookieKeys::LANGUAGE, $languageCode, secure: false));
            $this->_page->SetSelectedLanguage($languageCode);
            $this->_page->Redirect(Pages::LOGIN);
        }
    }

    public function Logout()
    {
        $url = Configuration::Instance()->GetKey(ConfigKeys::LOGOUT_URL);
        if (empty($url)) {
            $url = htmlspecialchars_decode($this->_page->GetResumeUrl() ?? '');
            $url = sprintf('%s?%s=%s', Pages::LOGIN, QueryStringKeys::REDIRECT, urlencode($url));
        }
        $this->authentication->Logout(ServiceLocator::GetServer()->GetUserSession());
        $this->_page->Redirect($url);
    }

    private function _Redirect()
    {
        LoginRedirector::Redirect(page: $this->_page, resumeUrl: $this->_page->GetResumeUrl());
    }

    private function SetSelectedLanguage()
    {
        $requestedLanguage = $this->_page->GetRequestedLanguage();
        if (!empty($requestedLanguage)) {
            // this is handled by ChangeLanguage()
            return;
        }

        $languageCookie = ServiceLocator::GetServer()->GetCookie(CookieKeys::LANGUAGE);
        $languageHeader = ServiceLocator::GetServer()->GetLanguage();
        $languageCode = Configuration::Instance()->GetKey(ConfigKeys::DEFAULT_LANGUAGE);

        $resources = Resources::GetInstance();

        if ($resources->IsLanguageSupported($languageCookie)) {
            $languageCode = $languageCookie;
        } else {
            if ($resources->IsLanguageSupported($languageHeader)) {
                $languageCode = $languageHeader;
            }
        }

        $this->_page->SetSelectedLanguage(strtolower($languageCode));
        $resources->SetLanguage($languageCode);
    }

    protected function LoadValidators()
    {
        // Credentials known to the plugin (SSO) sign in without the form, so there is no captcha to check
        if (Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_CAPTCHA_ON_LOGIN, new BooleanConverter())
            && !$this->authentication->AreCredentialsKnown()) {
            $this->_page->RegisterValidator('captcha', new CaptchaValidator($this->_page->GetCaptcha(), $this->captchaService));
        }
    }

    /**
     * The login button's URL: the login page with the provider, carrying the resume URL.
     */
    private function GetOAuthStartUrl(string $name): string
    {
        $parameters = [QueryStringKeys::OAUTH_PROVIDER => $name];
        $resumeUrl = $this->_page->GetResumeUrl();
        if ($resumeUrl !== null && $resumeUrl !== '') {
            $parameters[QueryStringKeys::REDIRECT] = htmlspecialchars_decode(string: $resumeUrl);
        }

        return Pages::LOGIN . '?' . http_build_query(data: $parameters, encoding_type: PHP_QUERY_RFC3986);
    }

    /**
     * Starts the login with the provider whose button was clicked and sends the browser
     * there. The pending login is created only now, so its expiry counts from the click
     * and further login page views do not push it out.
     */
    private function StartOAuthLogin(string $name): bool
    {
        $isEnabled = static fn (array $key): bool => (bool)Configuration::Instance()->GetKey(configDef: $key, converter: new BooleanConverter());
        $resumeUrl = $this->_page->GetResumeUrl() ?: null;

        $url = match ($name) {
            'google' => $isEnabled(ConfigKeys::AUTHENTICATION_GOOGLE_LOGIN_ENABLED) ? $this->GetGoogleUrl(resumeUrl: $resumeUrl) : null,
            'microsoft' => $isEnabled(ConfigKeys::AUTHENTICATION_MICROSOFT_LOGIN_ENABLED) ? $this->GetMicrosoftUrl(resumeUrl: $resumeUrl) : null,
            'keycloak' => $isEnabled(ConfigKeys::AUTHENTICATION_KEYCLOAK_LOGIN_ENABLED) ? $this->GetKeycloakUrl(resumeUrl: $resumeUrl) : null,
            'oauth2' => $isEnabled(ConfigKeys::AUTHENTICATION_OAUTH2_LOGIN_ENABLED) ? $this->GetOauth2Url(resumeUrl: $resumeUrl) : null,
            default => null,
        };
        if ($url === null) {
            Log::Debug('Ignored the start of a %s login: no such provider is enabled', $name);
            return false;
        }

        $this->_page->RedirectToIdentityProvider(url: $url);
        return true;
    }

    private function buildRedirectUri(string $configuredPath): string
    {
        $scriptUrl = rtrim(Configuration::Instance()->GetScriptUrl(), '/');
        $path = '/' . ltrim($configuredPath, '/');
        if (str_ends_with($scriptUrl, '/Web') && str_starts_with($path, '/Web/')) {
            $path = substr($path, 4); // remove the first "/Web"
        }

        return $scriptUrl . $path;
    }

    /**
     * Checks in the config files if google authentication is active creating a new client if true and setting it's config keys.
     * Returns the created google url for the authentication
     */
    public function GetGoogleUrl(?string $resumeUrl = null)
    {
        $client = new Google\Client();
        $client->setClientId(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_GOOGLE_CLIENT_ID));
        $client->setClientSecret(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_GOOGLE_CLIENT_SECRET));
        $client->setRedirectUri(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_GOOGLE_REDIRECT_URI));
        $client->addScope('email');
        $client->addScope('profile');
        $client->setPrompt('select_account');
        $loginParams = $this->oauthLoginState->Begin(provider: 'google', resumeUrl: $resumeUrl);
        $client->setState(state: $loginParams['state']);

        return $client->createAuthUrl(queryParams: [
            'code_challenge' => $loginParams['code_challenge'],
            'code_challenge_method' => $loginParams['code_challenge_method'],
        ]);
    }

    /**
     * Checks in the config files if microsoft authentication is active creating the url if true with the respective keys
     * Returns the created microsoft url for the authentication
     */
    public function GetMicrosoftUrl(?string $resumeUrl = null)
    {

        $tenantId = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_MICROSOFT_TENANT_ID);
        $clientId = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_MICROSOFT_CLIENT_ID);
        $redirectUri = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_MICROSOFT_REDIRECT_URI);

        $baseUrl = 'https://login.microsoftonline.com/' . rawurlencode($tenantId) . '/oauth2/v2.0/authorize';
        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'scope' => 'user.read',
            'response_type' => 'code',
            'prompt' => 'select_account'
        ];

        $params += $this->oauthLoginState->Begin(provider: 'microsoft', resumeUrl: $resumeUrl);

        return $baseUrl . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);

    }

    /**
     * Checks in the config files if facebook authentication is active creating the url if true with the respective keys
     * Returns the created facebook url for the authentication
     */
    public function GetFacebookUrl()
    {
        // The SDK picks session storage for its CSRF state when it is created,
        // so the session must be active before that.
        ServiceLocator::GetServer()->EnsureSessionStarted();

        $facebook_Client = new Facebook\Facebook([
            'app_id' => Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_FACEBOOK_CLIENT_ID),
            'app_secret' => Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_FACEBOOK_CLIENT_SECRET),
            'default_graph_version' => 'v2.5'
        ]);

        $helper = $facebook_Client->getRedirectLoginHelper();

        $permissions = ['email', 'public_profile']; // Add other permissions as needed

        // Build the full redirect URL
        $redirectUri = $this->buildRedirectUri(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_FACEBOOK_REDIRECT_URI));

        $FacebookUrl = $helper->getLoginUrl(
            $redirectUri,
            $permissions
        );

        return $FacebookUrl;
    }

    public function GetKeycloakUrl(?string $resumeUrl = null)
    {
        // Retrieve Keycloak configuration values
        $baseUrl    = rtrim(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_KEYCLOAK_URL), '/');
        $realm = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_KEYCLOAK_REALM);
        $clientId = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_KEYCLOAK_CLIENT_ID);
        $redirectUri = $this->buildRedirectUri(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_KEYCLOAK_REDIRECT_URI));

        $authorizeEndpoint = $baseUrl . '/realms/' . rawurlencode($realm) . '/protocol/openid-connect/auth';

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'scope' => 'openid email profile',
            'response_type' => 'code'
        ];

        $params += $this->oauthLoginState->Begin(provider: 'keycloak', resumeUrl: $resumeUrl);

        return $authorizeEndpoint . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public function GetOauth2Url(?string $resumeUrl = null)
    {
        // Retrieve Oauth2 configuration values
        $removeTrailingSlash = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_STRIP_TRAILING_SLASH);
        $baseUrl = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_URL_AUTHORIZE);
        if ($removeTrailingSlash) {
            $baseUrl = rtrim($baseUrl, '/');
        }
        $clientId = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_CLIENT_ID);
        $redirectUri = $this->buildRedirectUri(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_REDIRECT_URI));

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'scope' => 'openid email profile',
            'response_type' => 'code'
        ];

        $params += $this->oauthLoginState->Begin(provider: 'oauth2', resumeUrl: $resumeUrl);

        return $baseUrl . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

}
