<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use CustomAttribute;
use CustomAttributeCategory;
use CustomAttributeTypes;
use DashboardItem;
use LBAttribute;
use PHPUnit\Framework\Attributes\DataProvider;
use Resources;
use SmartyRenderer;
use TermsOfService;
use TwigRenderer;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');
require_once(ROOT_DIR . 'Controls/Dashboard/DashboardItem.php');
require_once(ROOT_DIR . 'Domain/TermsOfService.php');
require_once(ROOT_DIR . 'Presenters/RegistrationPresenter.php');
require_once(ROOT_DIR . 'Pages/Ajax/AutoCompletePage.php');

/**
 * The pages whose templates are directly in tpl/: dashboard, forgotten
 * password, answer to an invitation, registration, help and terms of service.
 */
class RootPagesGoldenTest extends GoldenTemplateTestCase
{
    private ?Resources $savedResources = null;

    /** @var array<string, mixed> */
    private array $savedServer = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Another test may have left a fake, which does not translate
        $this->savedResources = Resources::GetInstance();
        Resources::SetInstance(null);
        $this->savedServer = $_SERVER;
        $_SERVER['SCRIPT_NAME'] = '/Web/register.php';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        Resources::SetInstance($this->savedResources);

        parent::tearDown();
    }

    public function testDashboard(): void
    {
        $vars = ['items' => [self::dashboardItem(html: '<p>first</p>'), self::dashboardItem(html: '<p>second</p>')]];

        $this->assertEnginesMatch(templateName: 'dashboard', vars: $vars + self::pageVariables());
        $this->assertStringContainsString(
            '<div><p>second</p></div>',
            $this->twigRenderer()->render(templateName: 'dashboard.twig', vars: $vars + self::pageVariables())
        );
    }

    public function testDashboardWithoutItems(): void
    {
        $this->assertEnginesMatch(templateName: 'dashboard', vars: ['items' => []] + self::pageVariables());
    }

    /**
     * Smarty prints the URL as it is, so the engines cannot be compared.
     */
    public function testTwigEscapesTheScriptUrlOfTheDashboard(): void
    {
        $vars = ['items' => [], 'ScriptUrl' => "https://example.com/a'b\\c</script>"];

        $output = $this->twigRenderer()->render(
            templateName: 'dashboard.twig',
            vars: $vars + self::pageVariables()
        );

        $this->assertStringContainsString("scriptUrl: 'https://example.com/a\\'b\\\\c<\\/script>'", $output);
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('forgottenPasswordPages')]
    public function testForgottenPassword(array $vars): void
    {
        $this->assertEnginesMatch(
            templateName: 'forgot_pwd',
            vars: $vars + ['LoggedIn' => false] + self::pageVariables()
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function forgottenPasswordPages(): array
    {
        return [
            'form' => [['Enabled' => true]],
            'e-mail sent' => [['Enabled' => true, 'ShowResetEmailSent' => true]],
            'switched off' => [['Enabled' => false]],
        ];
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('guestParticipationPages')]
    public function testGuestParticipation(array $vars): void
    {
        $this->assertEnginesMatch(
            templateName: 'guest-participation',
            vars: $vars + ['LoggedIn' => false] + self::pageVariables()
        );
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function guestParticipationPages(): array
    {
        return [
            'missing information' => [['IsMissingInformation' => true]],
            'accepted as a guest' => [['InvitationAccepted' => true, 'IsGuest' => true]],
            'accepted, registration allowed' => [['InvitationAccepted' => true, 'AllowRegistration' => true]],
            'accepted, registration not allowed' => [['InvitationAccepted' => true, 'AllowRegistration' => false]],
            'declined' => [['InvitationDeclined' => true]],
            'too many participants' => [[
                'CapacityReached' => true,
                'CapacityErrorMessage' => 'Room 1 can only support 5 participants.',
            ]],
            'too many participants, name with an entity' => [[
                'CapacityReached' => true,
                'CapacityErrorMessage' => 'A &amp; B can only support 5 participants.',
            ]],
            'too many participants, name with HTML' => [[
                'CapacityReached' => true,
                'CapacityErrorMessage' => '<b>A</b> & B can only support 5 participants.',
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('registrationPages')]
    public function testRegistration(array $vars): void
    {
        $this->assertEnginesMatch(templateName: 'register', vars: $vars + self::registrationVariables());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function registrationPages(): array
    {
        return [
            'default settings' => [[]],
            'fields are hidden' => [['HidePhone' => true, 'HidePosition' => true, 'HideOrganization' => true]],
            'fields are required' => [[
                'RequirePhone' => true,
                'RequirePosition' => true,
                'RequireOrganization' => true,
            ]],
            'fields are hidden and required' => [[
                'HidePhone' => true,
                'HidePosition' => true,
                'HideOrganization' => true,
                'RequirePhone' => true,
                'RequirePosition' => true,
                'RequireOrganization' => true,
            ]],
            'captcha' => [['EnableCaptcha' => true]],
            'terms as a text' => [['Terms' => self::terms(text: 'Be nice')]],
            'terms on another site' => [['Terms' => self::terms(url: 'https://example.com/?a=1&b=2')]],
            'terms on another site, stored with an entity' => [[
                'Terms' => self::terms(url: 'https://example.com/?a=1&amp;b=2'),
            ]],
            'terms as a file' => [['Terms' => self::terms(fileName: 'tos.pdf')]],
            'attributes' => [['Attributes' => [
                self::attribute(id: 1, type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX),
                self::attribute(id: 2, type: CustomAttributeTypes::MULTI_LINE_TEXTBOX),
                self::attribute(id: 3, type: CustomAttributeTypes::SELECT_LIST),
                self::attribute(id: 4, type: CustomAttributeTypes::CHECKBOX),
                self::attribute(id: 5, type: CustomAttributeTypes::DATETIME),
            ]]],
        ];
    }

    public function testHelp(): void
    {
        $this->assertEnginesMatch(templateName: 'support-and-credits', vars: self::pageVariables());
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('termsOfServicePages')]
    public function testTermsOfService(array $vars): void
    {
        $this->assertEnginesMatch(templateName: 'tos', vars: $vars + self::pageVariables());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function termsOfServicePages(): array
    {
        return [
            'no terms' => [[]],
            'two lines' => [['TermsContent' => "Be nice.\nClean up."]],
            'text with entities' => [['TermsContent' => "Tom &amp; Jerry&#039;s\n&lt;b&gt;rules&lt;/b&gt;"]],
        ];
    }

    public function testTermsOfServiceAreEscapedByBothEngines(): void
    {
        $expected = "&lt;b&gt;A&lt;/b&gt; &amp; B<br />\n&amp; C";
        $vars = ['TermsContent' => "<b>A</b> & B\n&amp; C"] + self::pageVariables();

        $smarty = (new SmartyRenderer())->render(templateName: 'tos.tpl', vars: $vars);
        $twig = (new TwigRenderer())->render(templateName: 'tos.twig', vars: $vars);

        $this->assertStringContainsString($expected, $smarty);
        $this->assertStringContainsString($expected, $twig);
    }

    private static function dashboardItem(string $html): DashboardItem
    {
        return new class ($html) extends DashboardItem {
            public function __construct(private readonly string $html)
            {
                parent::__construct(new SmartyRenderer());
            }

            public function PageLoad(): void
            {
                echo $this->html;
            }
        };
    }

    private static function terms(string $text = '', string $url = '', string $fileName = ''): TermsOfService
    {
        return TermsOfService::Create(
            termsText: $text,
            termsUrl: $url,
            filename: $fileName,
            applicability: TermsOfService::REGISTRATION
        );
    }

    private static function attribute(int $id, int $type): LBAttribute
    {
        return new LBAttribute(new CustomAttribute(
            id: $id,
            label: 'Size &amp; color',
            type: $type,
            category: CustomAttributeCategory::USER,
            regex: '',
            required: true,
            possibleValues: 'small,large',
            sortOrder: $id
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private static function registrationVariables(): array
    {
        $registration = require __DIR__ . '/fixtures/register.php';

        return $registration + self::pageVariables();
    }

    /**
     * @return array<string, mixed>
     */
    private static function pageVariables(): array
    {
        $header = require __DIR__ . '/fixtures/globalheader.php';
        $footer = require __DIR__ . '/fixtures/globalfooter.php';

        return $header + $footer;
    }
}
