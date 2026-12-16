<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use LibreBooking\Common\Templating\HtmlNormalizer;
use PHPUnit\Framework\TestCase;
use Resources;
use Smarty\Smarty;
use SmartyRenderer;
use TwigRenderer;

require_once(ROOT_DIR . 'lib/Common/namespace.php');

/**
 * Base class of the tests that compare the output of a Twig template with
 * the output of the Smarty template it replaces. See
 * `tests/src/Golden/README.md`.
 */
abstract class GoldenTemplateTestCase extends TestCase
{
    private ?Resources $savedResources = null;

    /** @var array<string, mixed> */
    private array $savedServer = [];

    /** @var array<string, mixed> */
    private array $savedCookies = [];

    /**
     * A test may change `$_SERVER` and `$_COOKIE`: tearDown() restores them.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->savedServer = $_SERVER;
        $this->savedCookies = $_COOKIE;
        $_COOKIE = [];
        // Another test may have left a fake, which does not translate
        $this->savedResources = Resources::GetInstance();
        Resources::SetInstance(null);
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->savedServer;
        $_COOKIE = $this->savedCookies;
        Resources::SetInstance($this->savedResources);

        parent::tearDown();
    }

    /**
     * The variables that the header and the footer of a page need, for a
     * signed-in administrator.
     *
     * @return array<string, mixed>
     */
    protected static function pageVariables(): array
    {
        $header = require __DIR__ . '/fixtures/globalheader.php';
        $footer = require __DIR__ . '/fixtures/globalfooter.php';

        return $header + $footer;
    }

    /**
     * Creates the renderer that assertEnginesMatch() renders the Smarty
     * template with.
     */
    protected function smartyRenderer(): SmartyRenderer
    {
        return new SmartyRenderer();
    }

    /**
     * Creates the renderer that assertEnginesMatch() renders the Twig
     * template with.
     */
    protected function twigRenderer(): TwigRenderer
    {
        return new TwigRenderer();
    }

    /**
     * Renders a template with both engines and asserts that the HTML, once
     * normalized, is the same. It also fails when only one of the two
     * templates is changed later.
     *
     * @param string $templateName the name without an extension: both the
     *                             .tpl and the .twig file have to exist
     * @param array<string, mixed> $vars
     */
    protected function assertEnginesMatch(string $templateName, array $vars): void
    {
        $smarty = $this->smartyRenderer();
        $twig = $this->twigRenderer();
        // With the template cache switched on, neither engine looks for a
        // template that changed after it was compiled
        $smarty->smarty()->setCompileCheck(Smarty::COMPILECHECK_ON);
        $twig->environment()->enableAutoReload();

        $this->assertSame(
            HtmlNormalizer::normalize($smarty->render(templateName: $templateName . '.tpl', vars: $vars)),
            HtmlNormalizer::normalize($twig->render(templateName: $templateName . '.twig', vars: $vars)),
            "Smarty and Twig differ: $templateName"
        );
    }
}
