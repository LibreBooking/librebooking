<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use PHPUnit\Framework\Attributes\DataProvider;
use Resources;
use SmartyRenderer;
use TwigRenderer;

require_once(ROOT_DIR . 'lib/Common/namespace.php');

/**
 * The error page, and the box that is shown while a request is running.
 */
class ErrorAndWaitBoxGoldenTest extends GoldenTemplateTestCase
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
        $_SERVER['HTTP_HOST'] = 'localhost:8080';
        $_SERVER['REQUEST_URI'] = '/Web/error.php';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        Resources::SetInstance($this->savedResources);

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $vars
     */
    #[DataProvider('errorPages')]
    public function testErrorPage(array $vars, string $address): void
    {
        $_SERVER['REQUEST_URI'] = $address;

        $this->assertEnginesMatch(templateName: 'error', vars: $vars + self::pageVariables());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function errorPages(): array
    {
        $address = '/Web/error.php';

        return [
            'unknown error' => [[], $address],
            'another error' => [['ErrorMessage' => 'InsufficientPermissionsError'], $address],
            'title from a key' => [['TitleKey' => 'Error'], $address],
            'logged out' => [['LoggedIn' => false], $address],
            'address with a query string' => [[], $address . '?a=1&b=2'],
            'address with quotes' => [[], $address . '?a="b"&c=\'d\''],
        ];
    }

    public function testAddressOfTheErrorPageIsEscapedByBothEngines(): void
    {
        $_SERVER['HTTP_HOST'] = 'host"<i>';
        $_SERVER['REQUEST_URI'] = '/?a="><b>&c';
        $link = 'href="//host&quot;&lt;i&gt;/?a=&quot;&gt;&lt;b&gt;&amp;c"';
        $vars = self::pageVariables();

        $smarty = (new SmartyRenderer())->render(templateName: 'error.tpl', vars: $vars);
        $twig = (new TwigRenderer())->render(templateName: 'error.twig', vars: $vars);

        $this->assertStringContainsString($link, $smarty);
        $this->assertStringContainsString($link, $twig);
    }

    #[DataProvider('waitBoxMessages')]
    public function testWaitBox(string $translateKey): void
    {
        $this->assertEnginesMatch(templateName: 'wait-box', vars: ['translateKey' => $translateKey]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function waitBoxMessages(): array
    {
        return ['working' => ['Working'], 'approving' => ['Approving']];
    }

    /**
     * @return array<string, mixed>
     */
    private static function pageVariables(): array
    {
        $header = require __DIR__ . '/fixtures/globalheader.php';
        $footer = require __DIR__ . '/fixtures/globalfooter.php';

        return ['ErrorMessage' => 'UnknownError'] + $header + $footer;
    }
}
