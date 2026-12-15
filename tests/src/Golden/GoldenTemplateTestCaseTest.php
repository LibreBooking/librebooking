<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use PHPUnit\Framework\ExpectationFailedException;
use SmartyRenderer;
use TwigRenderer;

class GoldenTemplateTestCaseTest extends GoldenTemplateTestCase
{
    /**
     * Random bytes in the name of a fixture directory, enough to keep the
     * names of concurrent test runs apart.
     */
    private const UNIQUE_NAME_BYTES = 8;

    private const TEMPLATE = 'golden-test-sample';

    private string $baselineDir;

    private string $compileDir;

    private string $templateDir;

    protected function setUp(): void
    {
        parent::setUp();

        $unique = bin2hex(random_bytes(self::UNIQUE_NAME_BYTES));
        // Not created here: the first capture has to create it
        $this->baselineDir = sys_get_temp_dir() . '/golden-test-baselines-' . $unique;
        $this->compileDir = sys_get_temp_dir() . '/golden-test-compile-' . $unique;
        $this->templateDir = sys_get_temp_dir() . '/golden-test-templates-' . $unique;
        mkdir($this->compileDir);
        mkdir($this->templateDir);
    }

    protected function tearDown(): void
    {
        foreach ([$this->baselineDir, $this->compileDir, $this->templateDir] as $directory) {
            if (is_dir($directory)) {
                array_map(callback: unlink(...), array: glob($directory . '/*') ?: []);
                rmdir($directory);
            }
        }

        parent::tearDown();
    }

    protected function baselineDir(): string
    {
        return $this->baselineDir;
    }

    /**
     * Compiles into a directory of its own, so the tests leave nothing in
     * the compile directory of the application.
     */
    protected function smartyRenderer(): SmartyRenderer
    {
        $renderer = new SmartyRenderer();
        $renderer->smarty()->setCompileDir(compile_dir: $this->compileDir);
        $renderer->addTemplateDirectory($this->templateDir);

        return $renderer;
    }

    protected function twigRenderer(): TwigRenderer
    {
        $renderer = new TwigRenderer(templateDirectories: [$this->templateDir]);
        $renderer->environment()->setCache(false);

        return $renderer;
    }

    public function testCaptureWritesTheNormalizedSmartyOutput(): void
    {
        $this->captureSmartyBaseline(
            templateName: "string:<p class='a'>\n  {\$Name}\n</p>",
            vars: ['Name' => 'value'],
            baselineName: 'sample'
        );

        $this->assertSame(
            '<p class="a"> value </p>',
            file_get_contents($this->baselineDir . '/sample.html')
        );
    }

    public function testCaptureReplacesAnExistingBaseline(): void
    {
        $this->captureSmartyBaseline(templateName: 'string:<p>old</p>', vars: [], baselineName: 'sample');
        $this->captureSmartyBaseline(templateName: 'string:<p>new</p>', vars: [], baselineName: 'sample');

        $this->assertSame('<p>new</p>', file_get_contents($this->baselineDir . '/sample.html'));
    }

    public function testHtmlThatNormalizesToTheBaselineMatches(): void
    {
        $this->captureSmartyBaseline(templateName: 'string:<p class="a">value</p>', vars: [], baselineName: 'sample');

        $this->assertMatchesBaseline(baselineName: 'sample', renderedHtml: "<p class='a'>value</p>\n");
    }

    public function testABaselineWithAFinalNewlineMatches(): void
    {
        $this->captureSmartyBaseline(templateName: 'string:<p>value</p>', vars: [], baselineName: 'sample');
        file_put_contents(filename: $this->baselineDir . '/sample.html', data: "<p>value</p>\n");

        $this->assertMatchesBaseline(baselineName: 'sample', renderedHtml: '<p>value</p>');
    }

    public function testOtherHtmlDoesNotMatch(): void
    {
        $this->captureSmartyBaseline(templateName: 'string:<p>value</p>', vars: [], baselineName: 'sample');

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('Golden mismatch: sample');

        $this->assertMatchesBaseline(baselineName: 'sample', renderedHtml: '<p>other</p>');
    }

    public function testAMissingBaselineFailsAndIsNotWritten(): void
    {
        try {
            $this->assertMatchesBaseline(baselineName: 'missing', renderedHtml: '<p>value</p>');
            $failed = false;
        } catch (ExpectationFailedException $exception) {
            $failed = true;
            $this->assertStringContainsString('No baseline: missing', $exception->getMessage());
        }

        $this->assertTrue($failed);
        $this->assertFileDoesNotExist($this->baselineDir . '/missing.html');
    }

    public function testEnginesThatRenderTheSamePageMatch(): void
    {
        $this->createTemplates(smarty: "<p class='a'>{\$Name}</p>", twig: '<p class="a">{{ Name }}</p>');

        $this->assertEnginesMatch(templateName: self::TEMPLATE, vars: ['Name' => 'value']);
    }

    public function testEnginesThatRenderDifferentPagesDoNotMatch(): void
    {
        $this->createTemplates(smarty: '<p>{$Name}</p>', twig: '<p>{{ Name }}!</p>');

        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessage('Smarty and Twig differ: ' . self::TEMPLATE);

        $this->assertEnginesMatch(templateName: self::TEMPLATE, vars: ['Name' => 'value']);
    }

    private function createTemplates(string $smarty, string $twig): void
    {
        file_put_contents(filename: $this->templateDir . '/' . self::TEMPLATE . '.tpl', data: $smarty);
        file_put_contents(filename: $this->templateDir . '/' . self::TEMPLATE . '.twig', data: $twig);
    }
}
