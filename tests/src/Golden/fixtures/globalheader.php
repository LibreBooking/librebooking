<?php

require_once(ROOT_DIR . 'lang/AvailableLanguage.php');

return [
    'HtmlLang' => 'en',
    'HtmlTextDirection' => 'ltr',
    'Title' => 'LibreBooking - Dashboard',
    'Charset' => 'UTF-8',
    'Path' => '../',
    'FaviconIsShipped' => false,
    'FaviconUrl' => 'custom-favicon.png',
    'UseLocalJquery' => false,
    'cssTheme' => 'light',
    'CssFont' => 'inter',
    'CssFontStylesheet' => 'assets/fonts/inter/v20/inter.css',
    'ScriptUrl' => 'https://example.com/Web',
    'ScriptUrlMissingWebSuffix' => false,
    'HomeUrl' => '../dashboard.php',
    'LogoUrl' => 'custom-logo.png',
    'LogoSvg' => null,
    'Version' => '1.2.3',
    'CompanyName' => 'Test Corp',
    'CompanyUrl' => 'https://example.com',
    'AppTitle' => 'LibreBooking',
    'LoggedIn' => true,
    'AvailableLanguages' => [
        new AvailableLanguage(languageCode: 'en_us', languageFile: 'en_us.php', displayName: 'English US'),
        new AvailableLanguage(languageCode: 'fr_fr', languageFile: 'fr_fr.php', displayName: 'Français'),
    ],
    'CurrentLanguage' => 'en_us',
    'CanViewAdmin' => true,
    'ShowNewVersion' => true,
    'EnableConfigurationPage' => true,
    'CanViewReports' => true,
];
