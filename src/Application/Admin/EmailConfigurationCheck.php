<?php

declare(strict_types=1);

namespace LibreBooking\Application\Admin;

use BooleanConverter;
use ConfigKeys;
use IConfiguration;

/**
 * Finds email settings that leave users stuck, from the configuration alone.
 * Nothing is sent, and no server is contacted. Email turned off is not a
 * problem in itself: the configuration page shows what depends on it.
 */
class EmailConfigurationCheck
{
    public function __construct(private readonly IConfiguration $config)
    {
    }

    /**
     * @return list<string> language keys, one per problem found
     */
    public function Warnings(): array
    {
        if ($this->IsOn(configDef: ConfigKeys::EMAIL_ENABLED)) {
            // Compared as EmailService does. The mail and sendmail mailers
            // cannot be checked without sending.
            $smtpWithoutHost = $this->config->GetKey(ConfigKeys::PHPMAILER_MAILER) === 'smtp'
                && $this->config->GetKey(ConfigKeys::PHPMAILER_SMTP_HOST) === '';

            return $smtpWithoutHost ? ['EmailNotConfiguredWarning'] : [];
        }

        $warnings = [];
        if ($this->IsOn(configDef: ConfigKeys::REGISTRATION_REQUIRE_EMAIL_ACTIVATION)) {
            $warnings[] = 'EmailActivationWithoutEmailWarning';
        }

        // forgot.php works whenever reset is allowed, also with the login
        // prompt hidden. Single sign-on plugins turn it off themselves, but
        // the plugin is not loaded here; disabling reset silences this.
        if (!$this->IsOn(configDef: ConfigKeys::PASSWORD_DISABLE_RESET)) {
            $warnings[] = 'PasswordResetWithoutEmailWarning';
        }

        return $warnings;
    }

    /**
     * @param array<string, mixed> $configDef
     */
    private function IsOn(array $configDef): bool
    {
        return (bool) $this->config->GetKey(configDef: $configDef, converter: new BooleanConverter());
    }
}
