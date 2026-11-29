<?php

require_once(ROOT_DIR . 'Presenters/Authentication/LoginRedirector.php');

use LibreBooking\Application\Authentication\OAuthLoginState;

class ExternalAuthLoginPresenter
{
    /**
     * @var ExternalAuthLoginPage
     */
    private $page;
    /**
     * @var IWebAuthentication
     */
    private $authentication;
    /**
     * @var IRegistration
     */
    private $registration;

    private OAuthLoginState $loginState;

    public function __construct(ExternalAuthLoginPage $page, IWebAuthentication $authentication, IRegistration $registration, ?OAuthLoginState $loginState = null)
    {
        $this->page = $page;
        $this->authentication = $authentication;
        $this->registration = $registration;
        $this->loginState = $loginState ?? new OAuthLoginState(server: ServiceLocator::GetServer());
    }

    public function PageLoad()
    {
        $type = $this->page->GetType();

        if ($type == 'fb') {
            // The Facebook SDK checks its own state in facebook-auth.php.
            $this->ProcessFacebookSingleSignOn();
            return;
        }

        if (!in_array(needle: $type, haystack: ['google', 'microsoft', 'keycloak', 'oauth2'], strict: true)) {
            return;
        }

        $login = $this->loginState->Complete(provider: $type, state: $this->page->GetState());
        if ($login === null) {
            Log::Debug('Rejected %s login: it was not started in this session', $type);
            $this->page->ShowError(messages: [Resources::GetInstance()->GetString(key: 'ExternalLoginNotStarted')]);
            return;
        }

        if ($type == 'google') {
            $this->ProcessGoogleSingleSignOn(codeVerifier: $login['verifier'], resumeUrl: $login['resumeUrl']);
        }
        if ($type == 'microsoft') {
            $this->ProcessMicrosoftSingleSignOn(codeVerifier: $login['verifier'], resumeUrl: $login['resumeUrl']);
        }
        if ($type == 'keycloak') {
            $this->ProcessKeycloakSingleSignOn(codeVerifier: $login['verifier'], resumeUrl: $login['resumeUrl']);
        }
        if ($type == 'oauth2') {
            $this->ProcessOauth2SingleSignOn(codeVerifier: $login['verifier'], resumeUrl: $login['resumeUrl']);
        }
    }

    private function buildRedirectUri(string $configuredPath): string
    {
        $scriptUrl = rtrim(Configuration::Instance()->GetScriptUrl(), '/');
        $path = '/' . ltrim($configuredPath, '/');
        if (str_ends_with($scriptUrl, '/Web') && str_starts_with($path, '/Web/')) {
            $path = substr($path, 4);
        }
        return $scriptUrl . $path;
    }

    /**
     * Exchanges the code given by google in _GET for a token and with said token retrieves client data
     */
    private function ProcessGoogleSingleSignOn(string $codeVerifier, ?string $resumeUrl)
    {
        $client = new Google\Client();
        $client->setClientId(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_GOOGLE_CLIENT_ID));
        $client->setClientSecret(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_GOOGLE_CLIENT_SECRET));
        $client->setRedirectUri(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_GOOGLE_REDIRECT_URI));
        $client->addScope('email');
        $client->addScope('profile');

        if (isset($_GET['code'])) {
            //Token validations for the client
            $token = $client->fetchAccessTokenWithAuthCode(code: $_GET['code'], codeVerifier: $codeVerifier);
            //set the access token that it received
            $client->setAccessToken($token['access_token']);

            //Using the Google API to get the user information
            $google_oauth = new Google\Service\Oauth2($client);
            $google_account_info = $google_oauth->userinfo->get();

            //Save the informations needed to authenticate the login
            $email     =  $google_account_info->email;
            $firstName = $google_account_info->given_name;
            $lastName  = $google_account_info->family_name;

            //Process $userData as needed (e.g., create a user, log in, etc.)
            $this->processUserData(username: $email, email: $email, firstName: $firstName, lastName: $lastName, resumeUrl: $resumeUrl);
        }
    }

    /**
     * Exchanges the code given by microsoft in _GET for a token and with said token retrieves client data
     */
    private function ProcessMicrosoftSingleSignOn(string $codeVerifier, ?string $resumeUrl)
    {
        if (isset($_GET['code'])) {
            $code = filter_input(INPUT_GET, 'code');

            $tokenEndpoint = 'https://login.microsoftonline.com/'
                . urlencode(Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_MICROSOFT_TENANT_ID))
                . '/oauth2/v2.0/token';

            $postData = [
                'client_id' => Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_MICROSOFT_CLIENT_ID),
                'client_secret' => Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_MICROSOFT_CLIENT_SECRET),
                'redirect_uri' => Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_MICROSOFT_REDIRECT_URI),
                'code' => $code, // The authorization code obtained earlier
                'code_verifier' => $codeVerifier,
                'grant_type' => 'authorization_code',
                'scope' => 'user.read',
            ];

            $client = new \GuzzleHttp\Client();

            $response = $client->post($tokenEndpoint, [
                'form_params' => $postData,
            ]);

            // Decode the JSON response
            $tokenData = json_decode($response->getBody(), true);

            // Extract the access token from the response
            $accessToken = $tokenData['access_token'];

            //Get user information
            $graphApiEndpoint = 'https://graph.microsoft.com/v1.0/me';

            // Make a GET request to the Microsoft Graph API endpoint
            $response = $client->request('GET', $graphApiEndpoint, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $accessToken,
                ],
            ]);

            // Decode the JSON response
            $userData = json_decode($response->getBody(), true);

            // Handle the user data as needed
            $email     = $userData['mail'];
            $firstName = $userData['givenName'];
            ;
            $lastName  = $userData['surname'];

            //Process $userData as needed (e.g., create a user, log in, etc.)
            $this->processUserData(username: $email, email: $email, firstName: $firstName, lastName: $lastName, resumeUrl: $resumeUrl);
        }
    }

    /**
     * Gets token created in facebook-auth.php and exchanges it for the client data
     * Unlike the other two (microsoft and google) the token must be obtained directly in the redirect uri, therefore can't be sent here for exchange(?)
     */
    private function ProcessFacebookSingleSignOn()
    {

        $facebook_Client = new Facebook\Facebook([
            'app_id'                => Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_FACEBOOK_CLIENT_ID),
            'app_secret'            => Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_FACEBOOK_CLIENT_SECRET),
            'default_graph_version' => 'v2.5'
        ]);

        if (isset($_SESSION['facebook_access_token'])) {
            $facebook_Client->setDefaultAccessToken(unserialize($_SESSION['facebook_access_token']));
        }
        unset($_SESSION['facebook_access_token']);

        $profile_request = $facebook_Client->get('/me?fields=name,first_name,last_name,email');
        $profile = $profile_request->getGraphUser();

        $email     = $profile->getField('email');
        $firstName = $profile->getField('first_name');
        $lastName  = $profile->getField('last_name');

        //Process $userData as needed (e.g., create a user, log in, etc.)
        $this->processUserData($email, $email, $firstName, $lastName);
    }

    private function ProcessKeycloakSingleSignOn(string $codeVerifier, ?string $resumeUrl)
    {
        $code = filter_input(INPUT_GET, 'code', FILTER_UNSAFE_RAW);
        if (!$code) {
            $this->page->ShowError(['Missing authorization code.']);
            return;
        }

        $keycloakUrl = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_KEYCLOAK_URL);
        $realm = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_KEYCLOAK_REALM);
        $clientId = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_KEYCLOAK_CLIENT_ID);
        $clientSecret = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_KEYCLOAK_CLIENT_SECRET);
        $redirectUri = $this->buildRedirectUri(
            Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_KEYCLOAK_REDIRECT_URI)
        );

        $openIdConnectEndpoint = rtrim($keycloakUrl, '/') . '/realms/' . rawurlencode($realm) . '/protocol/openid-connect/';
        $tokenEndpoint = $openIdConnectEndpoint . 'token';
        $userInfoEndpoint = $openIdConnectEndpoint . 'userinfo';

        $postData = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'code_verifier' => $codeVerifier,
            'redirect_uri' => $redirectUri,
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
        ];

        $client = new \GuzzleHttp\Client();

        try {
            $response = $client->post($tokenEndpoint, ['form_params' => $postData]);
            $tokenData = json_decode($response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $accessToken = $tokenData['access_token'] ?? null;
            if (!$accessToken) {
                $this->page->ShowError(['Keycloak: access_token missing.']);
                return;
            }
            $uResp = $client->get($userInfoEndpoint, ['headers' => ['Authorization' => 'Bearer ' . $accessToken]]);
            $user = json_decode((string) $uResp->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Exception $e) {
            $this->page->ShowError(['Error retrieving Keycloak token: ' . $e->getMessage()]);
            return;
        }

        $email = $user['email'] ?? '';
        if ($email === '') {
            $this->page->ShowError(['Email is not set in your Keycloak profile.']);
            return;
        }

        $this->processUserData(
            username: $user['preferred_username'] ?? $email,
            email: $email,
            firstName: $user['given_name'] ?? '',
            lastName: $user['family_name'] ?? '',
            phone: $user['phone_number'] ?? '',
            organization: $user['organization'] ?? '',
            title: $user['title'] ?? '',
            resumeUrl: $resumeUrl
        );
    }

    private function ProcessOauth2SingleSignOn(string $codeVerifier, ?string $resumeUrl)
    {
        $code = filter_input(INPUT_GET, 'code', FILTER_UNSAFE_RAW);
        if (!$code) {
            $this->page->ShowError(['Missing authorization code.']);
            return;
        }

        $oauth2UrlToken  = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_URL_TOKEN);
        $oauth2UrlUserinfo = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_URL_USERINFO);
        $clientId     = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_CLIENT_ID);
        $clientSecret = Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_CLIENT_SECRET);
        $redirectUri = $this->buildRedirectUri(
            Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_OAUTH2_REDIRECT_URI)
        );
        // Prepare the POST data for the token request.
        $postData = [
            'grant_type'    => 'authorization_code',
            'code'          => $code,
            'code_verifier' => $codeVerifier,
            'redirect_uri'  => $redirectUri,
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
        ];

        $client = new \GuzzleHttp\Client();

        try {
            $response = $client->post($oauth2UrlToken, ['form_params' => $postData]);
            $tokenData = json_decode($response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $accessToken = $tokenData['access_token'] ?? null;
            if (!$accessToken) {
                $this->page->ShowError(['Oauth2: access_token missing.']);
                return;
            }
            $uResp = $client->get($oauth2UrlUserinfo, ['headers' => ['Authorization' => 'Bearer ' . $accessToken]]);
            $user = json_decode((string) $uResp->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Exception $e) {
            $this->page->ShowError(['Error retrieving Oauth2 token: ' . $e->getMessage()]);
            return;
        }

        $email = $user['email'] ?? '';
        if ($email === '') {
            $this->page->ShowError(['Email is not set in your Oauth2 profile.']);
            return;
        }

        $this->processUserData(
            username: $user['preferred_username'] ?? $email,
            email: $email,
            firstName: $user['given_name'] ?? '',
            lastName: $user['family_name'] ?? '',
            phone: $user['phone_number'] ?? '',
            organization: $user['organization'] ?? '',
            title: $user['title'] ?? '',
            resumeUrl: $resumeUrl
        );
    }


    /**
     * Processes user given data, creates a user in database if it doesn't exist and logs it in
     */
    private function processUserData($username, $email, $firstName, $lastName, $phone = null, $organization = null, $title = null, ?string $resumeUrl = null)
    {
        $requiredDomainValidator = new RequiredEmailDomainValidator($email);
        $requiredDomainValidator->Validate();
        $allowRegistration = Configuration::Instance()->GetKey(ConfigKeys::REGISTRATION_ALLOW_SELF, new BooleanConverter());
        if (!$requiredDomainValidator->IsValid()) {
            $this->page->ShowError([Resources::GetInstance()->GetString('InvalidEmailDomain')]);
            return;
        }
        if ($this->registration->UserExists($username, $email)) {
            $this->authentication->Login($email, new WebLoginContext(new LoginData()));
            LoginRedirector::Redirect(page: $this->page, resumeUrl: $resumeUrl);
        } else {
            if ($allowRegistration) {
                $this->registration->Synchronize(
                    user: new AuthenticatedUser(
                        $username,
                        $email,
                        $firstName,
                        $lastName,
                        Password::GenerateRandom(),
                        Resources::GetInstance()->CurrentLanguage,
                        Configuration::Instance()->GetDefaultTimezone(),
                        $phone,
                        $organization,
                        $title
                    ),
                    insertOnly: false,
                    overwritePassword: false
                );
                $this->authentication->Login($email, new WebLoginContext(new LoginData()));
                LoginRedirector::Redirect(page: $this->page, resumeUrl: $resumeUrl);
            } else {
                $this->page->ShowError([Resources::GetInstance()->GetString('SelfRegistrationDisabled')]);
                return;
            }
        }
    }
}
