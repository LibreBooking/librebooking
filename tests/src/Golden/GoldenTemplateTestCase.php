<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use PHPUnit\Framework\TestCase;
use Smarty\Smarty;
use SmartyRenderer;
use TwigRenderer;

require_once(ROOT_DIR . 'lib/Common/namespace.php');

/**
 * Base class of the tests that compare the output of a Twig template with
 * the output of the Smarty template it replaces. The Smarty output is
 * rendered in the test or kept in a baseline file. See
 * `tests/src/Golden/README.md`.
 */
abstract class GoldenTemplateTestCase extends TestCase
{
    private const BASELINE_EXTENSION = '.html';

    protected function baselineDir(): string
    {
        return __DIR__ . '/baselines';
    }

    /**
     * Creates the renderer that renders the Smarty templates, for a baseline
     * and for assertEnginesMatch().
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
     * Renders a Smarty template and writes the normalized output as a
     * baseline, replacing an existing one.
     *
     * @param array<string, mixed> $vars
     */
    protected function captureSmartyBaseline(string $templateName, array $vars, string $baselineName): void
    {
        $directory = $this->baselineDir();
        if (!is_dir($directory)) {
            mkdir(directory: $directory, recursive: true);
        }

        $html = $this->smartyRenderer()->render(templateName: $templateName, vars: $vars);
        file_put_contents(
            filename: $this->baselinePath($baselineName),
            data: HtmlNormalizer::normalize($html)
        );
    }

    /**
     * Asserts that the rendered HTML, once normalized, equals a baseline.
     * A baseline that does not exist is a failure. It is never written
     * here, because the HTML to check is not the output of Smarty.
     */
    protected function assertMatchesBaseline(string $baselineName, string $renderedHtml): void
    {
        $path = $this->baselinePath($baselineName);

        $this->assertFileExists(
            $path,
            "No baseline: $baselineName. Capture it from the Smarty template, see tests/src/Golden/README.md"
        );
        // An editor may have added a final newline to the baseline
        $this->assertSame(
            rtrim(string: file_get_contents($path), characters: "\r\n"),
            HtmlNormalizer::normalize($renderedHtml),
            "Golden mismatch: $baselineName"
        );
    }

    /**
     * Renders a template with both engines and asserts that the HTML, once
     * normalized, is the same. It needs no baseline, so it also fails when
     * only one of the two templates is changed later.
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

    private function baselinePath(string $baselineName): string
    {
        return $this->baselineDir() . '/' . $baselineName . self::BASELINE_EXTENSION;
    }
}
