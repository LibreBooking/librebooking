<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Application\Admin;

use ConfigKeys;
use LibreBooking\Application\Admin\EmailConfigurationCheck;
use TestBase;

class EmailConfigurationCheckTest extends TestBase
{
    /**
     * @return list<string>
     */
    private function Warnings(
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

        return (new EmailConfigurationCheck(config: $this->fakeConfig))->Warnings();
    }

    public function testEmailTurnedOffIsNotAProblemInItself(): void
    {
        $this->assertSame([], $this->Warnings(enabled: false));
    }

    public function testSmtpWithAnEmptyHostCannotSend(): void
    {
        $this->assertSame(['EmailNotConfiguredWarning'], $this->Warnings(enabled: true, host: ''));
    }

    public function testSmtpWithABlankHostCannotSend(): void
    {
        $this->assertSame(['EmailNotConfiguredWarning'], $this->Warnings(enabled: true, host: "  \t "));
    }

    public function testSmtpWithAHostIsFine(): void
    {
        $this->assertSame([], $this->Warnings(enabled: true));
    }

    public function testTheMailerIsComparedAsTheEmailServiceDoes(): void
    {
        // EmailService only sends over SMTP for exactly 'smtp'.
        $this->assertSame([], $this->Warnings(enabled: true, mailer: 'SMTP', host: ''));
    }

    public function testOtherMailersAreNotChecked(): void
    {
        $this->assertSame([], $this->Warnings(enabled: true, mailer: 'sendmail', host: ''));
        $this->assertSame([], $this->Warnings(enabled: true, mailer: 'mail', host: ''));
    }

    public function testEmailActivationWithoutEmailLeavesNewUsersPending(): void
    {
        $this->assertSame(['EmailActivationWithoutEmailWarning'], $this->Warnings(enabled: false, requireActivation: true));
    }

    public function testEmailActivationWithEmailIsFine(): void
    {
        $this->assertSame([], $this->Warnings(enabled: true, requireActivation: true));
    }

    public function testPasswordResetWithoutEmailSendsNothing(): void
    {
        $this->assertSame(['PasswordResetWithoutEmailWarning'], $this->Warnings(enabled: false, disableReset: false));
    }

    public function testPasswordResetDisabledWithoutEmailIsFine(): void
    {
        $this->assertSame([], $this->Warnings(enabled: false, disableReset: true));
    }

    public function testEveryProblemIsReported(): void
    {
        $this->assertSame(
            ['EmailActivationWithoutEmailWarning', 'PasswordResetWithoutEmailWarning'],
            $this->Warnings(enabled: false, requireActivation: true, disableReset: false)
        );
    }
}
