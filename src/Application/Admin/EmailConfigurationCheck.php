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
class EmailConfigurationCheck implements AdminCheck
{
    public function __construct(private readonly IConfiguration $config)
    {
    }

    public function warnings(): array
    {
        $canLink = $this->isOn(configDef: ConfigKeys::PAGES_CONFIGURATION_ENABLED);

        return array_map(
            static fn (string $messageKey): AdminWarning => $canLink
                ? new AdminWarning(messageKey: $messageKey, linkPath: 'admin/manage_configuration.php', linkKey: 'EmailSettingsLink')
                : new AdminWarning(messageKey: $messageKey),
            $this->messageKeys()
        );
    }

    /**
     * @return list<string>
     */
    private function messageKeys(): array
    {
        if ($this->isOn(configDef: ConfigKeys::EMAIL_ENABLED)) {
            // Compared as EmailService does. The mail and sendmail mailers
            // cannot be checked without sending.
            $smtpWithoutHost = $this->config->GetKey(configDef: ConfigKeys::PHPMAILER_MAILER) === 'smtp'
                && $this->config->GetKey(configDef: ConfigKeys::PHPMAILER_SMTP_HOST) === '';

            return $smtpWithoutHost ? ['EmailNotConfiguredWarning'] : [];
        }

        $warnings = [];
        if ($this->isOn(configDef: ConfigKeys::REGISTRATION_REQUIRE_EMAIL_ACTIVATION)) {
            $warnings[] = 'EmailActivationWithoutEmailWarning';
        }

        // forgot.php works whenever reset is allowed, also with the login
        // prompt hidden. Single sign-on plugins turn it off themselves, but
        // the plugin is not loaded here. The warning only advises turning
        // email on: password.disable.reset also turns off password change.
        if (!$this->isOn(configDef: ConfigKeys::PASSWORD_DISABLE_RESET)) {
            $warnings[] = 'PasswordResetWithoutEmailWarning';
        }

        return $warnings;
    }

    /**
     * @param array<string, mixed> $configDef
     */
    private function isOn(array $configDef): bool
    {
        return (bool) $this->config->GetKey(configDef: $configDef, converter: new BooleanConverter());
    }
}
