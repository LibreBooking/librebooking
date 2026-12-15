<?php

require_once(ROOT_DIR . 'lang/AvailableLanguage.php');

return [
    'CompanyName' => 'Test Corp',
    'CompanyUrl' => 'https://example.com',
    'DisplayVersion' => '1.0.0',
    'LoggedIn' => true,
    'AvailableLanguages' => [
        new AvailableLanguage(languageCode: 'en_us', languageFile: 'en_us.php', displayName: 'English US'),
        new AvailableLanguage(languageCode: 'fr_fr', languageFile: 'fr_fr.php', displayName: 'Français'),
    ],
    'CSRFToken' => 'test-csrf-token',
    'Path' => '../',
    'GoogleAnalyticsTrackingId' => '',
];
