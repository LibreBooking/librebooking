<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Application\Admin;

use ConfigKeys;
use LibreBooking\Application\Admin\AdminWarning;
use LibreBooking\Application\Admin\EmailConfigurationCheck;
use TestBase;

class EmailConfigurationCheckTest extends TestBase
{
    /**
     * @return list<string>
     */
    private function warnings(
        bool $enabled,
        string $mailer = 'smtp',
        string $host = 'smtp.example.com',
        bool $requireActivation = false,
        bool $disableReset = true
    ): array {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_ENABLED, value: $enabled);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PHPMAILER_MAILER, value: $mailer);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PHPMAILER_SMTP_HOST, value: $host);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::REGISTRATION_REQUIRE_EMAIL_ACTIVATION, value: $requireActivation);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PASSWORD_DISABLE_RESET, value: $disableReset);

        return array_map(
            static fn (AdminWarning $warning): string => $warning->messageKey,
            (new EmailConfigurationCheck(config: $this->fakeConfig))->warnings()
        );
    }

    public function testLinksToTheConfigurationPageWhenItIsEnabled(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PAGES_CONFIGURATION_ENABLED, value: true);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_ENABLED, value: true);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PHPMAILER_MAILER, value: 'smtp');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PHPMAILER_SMTP_HOST, value: '');

        $warnings = (new EmailConfigurationCheck(config: $this->fakeConfig))->warnings();

        $this->assertEquals(
            [new AdminWarning(messageKey: 'EmailNotConfiguredWarning', linkPath: 'admin/manage_configuration.php', linkKey: 'EmailSettingsLink')],
            $warnings
        );
    }

    public function testHasNoLinkWhenTheConfigurationPageIsDisabled(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PAGES_CONFIGURATION_ENABLED, value: false);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_ENABLED, value: true);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PHPMAILER_MAILER, value: 'smtp');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PHPMAILER_SMTP_HOST, value: '');

        $warnings = (new EmailConfigurationCheck(config: $this->fakeConfig))->warnings();

        $this->assertEquals([new AdminWarning(messageKey: 'EmailNotConfiguredWarning')], $warnings);
    }

    public function testEmailTurnedOffIsNotAProblemInItself(): void
    {
        $this->assertSame([], $this->warnings(enabled: false));
    }

    public function testSmtpWithAnEmptyHostCannotSend(): void
    {
        $this->assertSame(['EmailNotConfiguredWarning'], $this->warnings(enabled: true, host: ''));
    }

    public function testSmtpWithABlankHostCannotSend(): void
    {
        $this->assertSame(['EmailNotConfiguredWarning'], $this->warnings(enabled: true, host: "  \t "));
    }

    public function testSmtpWithAHostIsFine(): void
    {
        $this->assertSame([], $this->warnings(enabled: true));
    }

    public function testTheMailerIsComparedAsTheEmailServiceDoes(): void
    {
        // EmailService only sends over SMTP for exactly 'smtp'.
        $this->assertSame([], $this->warnings(enabled: true, mailer: 'SMTP', host: ''));
    }

    public function testOtherMailersAreNotChecked(): void
    {
        $this->assertSame([], $this->warnings(enabled: true, mailer: 'sendmail', host: ''));
        $this->assertSame([], $this->warnings(enabled: true, mailer: 'mail', host: ''));
    }

    public function testEmailActivationWithoutEmailLeavesNewUsersPending(): void
    {
        $this->assertSame(['EmailActivationWithoutEmailWarning'], $this->warnings(enabled: false, requireActivation: true));
    }

    public function testEmailActivationWithEmailIsFine(): void
    {
        $this->assertSame([], $this->warnings(enabled: true, requireActivation: true));
    }

    public function testPasswordResetWithoutEmailSendsNothing(): void
    {
        $this->assertSame(['PasswordResetWithoutEmailWarning'], $this->warnings(enabled: false, disableReset: false));
    }

    public function testPasswordResetDisabledWithoutEmailIsFine(): void
    {
        $this->assertSame([], $this->warnings(enabled: false, disableReset: true));
    }

    public function testEveryProblemIsReported(): void
    {
        $this->assertSame(
            ['EmailActivationWithoutEmailWarning', 'PasswordResetWithoutEmailWarning'],
            $this->warnings(enabled: false, requireActivation: true, disableReset: false)
        );
    }
}
