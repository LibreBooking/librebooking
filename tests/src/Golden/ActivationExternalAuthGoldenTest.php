<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The pages of the account activation, and the error page of a login with
 * another service.
 */
class ActivationExternalAuthGoldenTest extends GoldenTemplateTestCase
{
    #[DataProvider('activationPages')]
    public function testActivation(string $templateName): void
    {
        $this->assertEnginesMatch(templateName: $templateName, vars: ['LoggedIn' => false] + self::pageVariables());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function activationPages(): array
    {
        return [
            'e-mail sent' => ['Activation/activation-sent'],
            'error' => ['Activation/activation-error'],
        ];
    }

    public function testExternalLoginErrorIsEscapedByBothEngines(): void
    {
        $vars = [
            'LoggedIn' => false,
            'Errors' => ['Invalid email domain.', 'Error: <b>"A" & B</b>'],
            'ScriptUrl' => 'https://example.com/?a="b"&c=1',
        ] + self::pageVariables();

        $this->assertEnginesMatch(templateName: 'ExternalAuth/external-login-error', vars: $vars);

        $output = $this->twigRenderer()->render(templateName: 'ExternalAuth/external-login-error.twig', vars: $vars);
        $this->assertStringContainsString('<div>Error: &lt;b&gt;&quot;A&quot; &amp; B&lt;/b&gt;</div>', $output);
        $this->assertStringContainsString('<a href="https://example.com/?a=&quot;b&quot;&amp;c=1"', $output);
    }
}
