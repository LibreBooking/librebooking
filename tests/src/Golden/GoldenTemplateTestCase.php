<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use PHPUnit\Framework\TestCase;
use SmartyRenderer;

require_once(ROOT_DIR . 'lib/Common/namespace.php');

/**
 * Base class of the tests that compare the output of a Twig template with
 * the output of the Smarty template it replaces. The Smarty output is kept
 * in a baseline file. See `tests/src/Golden/README.md`.
 */
abstract class GoldenTemplateTestCase extends TestCase
{
    private const BASELINE_EXTENSION = '.html';

    protected function baselineDir(): string
    {
        return __DIR__ . '/baselines';
    }

    /**
     * Creates the renderer that renders the Smarty template of a baseline.
     */
    protected function smartyRenderer(): SmartyRenderer
    {
        return new SmartyRenderer();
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

    private function baselinePath(string $baselineName): string
    {
        return $this->baselineDir() . '/' . $baselineName . self::BASELINE_EXTENSION;
    }
}
