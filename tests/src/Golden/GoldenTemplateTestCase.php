<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use LibreBooking\Common\Templating\HtmlNormalizer;
use PHPUnit\Framework\TestCase;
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
