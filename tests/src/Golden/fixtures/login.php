<?php

require_once(ROOT_DIR . 'lang/AvailableLanguage.php');

// What LoginPage and LoginPresenter set with the default settings, where no
// other login is enabled. The URLs of the other logins are the ones that the
// page gets when it is opened with a redirect that has two parameters.
return [
    'Title' => 'LibreBooking - Log In',
    'LoggedIn' => false,
    'EnableCaptcha' => false,
    'Announcements' => [],
    'ShowLoginError' => false,
    'LoginErrorMessage' => null,
    'ShowUsernamePrompt' => true,
    'ShowPasswordPrompt' => true,
    'ResumeUrl' => null,
    'ShowRegisterLink' => true,
    'RegisterUrl' => 'register.php',
    'ShowForgotPasswordPrompt' => true,
    'ForgotPasswordUrl' => 'forgot.php',
    'AllowGoogleLogin' => false,
    'GoogleUrl' => 'index.php?oauth=google&redirect=schedule.php%3Fsid%3D1%26sd%3D2026-01-01',
    'AllowMicrosoftLogin' => false,
    'MicrosoftUrl' => 'index.php?oauth=microsoft&redirect=schedule.php%3Fsid%3D1%26sd%3D2026-01-01',
    'AllowFacebookLogin' => false,
    'FacebookUrl' => 'https://www.facebook.com/v2.5/dialog/oauth?client_id=1&state=abc&response_type=code',
    'AllowKeycloakLogin' => false,
    'KeycloakUrl' => 'index.php?oauth=keycloak&redirect=schedule.php%3Fsid%3D1%26sd%3D2026-01-01',
    'AllowOauth2Login' => false,
    'Oauth2Url' => 'index.php?oauth=oauth2&redirect=schedule.php%3Fsid%3D1%26sd%3D2026-01-01',
    'Oauth2Name' => 'OAuth2',
    'facebookError' => false,
    'Languages' => [
        'en_us' => new AvailableLanguage(languageCode: 'en_us', languageFile: 'en_us.php', displayName: 'English US'),
        'fr_fr' => new AvailableLanguage(languageCode: 'fr_fr', languageFile: 'fr_fr.php', displayName: 'Français'),
    ],
    'SelectedLanguage' => 'en_us',
];
