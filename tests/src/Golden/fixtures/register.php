<?php

// What RegistrationPage and RegistrationPresenter set with the default
// settings, with shorter lists of timezones and homepages. The presenter
// does not set Terms when there are none for the registration.
return [
    'Title' => 'LibreBooking - Registration',
    'LoggedIn' => false,
    'EnableCaptcha' => false,
    'RequirePhone' => false,
    'RequirePosition' => false,
    'RequireOrganization' => false,
    'HidePhone' => false,
    'HidePosition' => false,
    'HideOrganization' => false,
    'TimezoneValues' => ['America/Chicago', 'America/New_York', 'Europe/Paris'],
    'TimezoneOutput' => ['America/Chicago', 'America/New_York', 'Europe/Paris'],
    'Timezone' => 'America/New_York',
    'HomepageValues' => [1, 2, 3],
    'HomepageOutput' => ['Dashboard', 'Schedule', 'My Calendar'],
    'Homepage' => 1,
    'Attributes' => [],
];
