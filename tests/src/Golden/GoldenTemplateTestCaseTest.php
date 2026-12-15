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

    private string $compileDir;

    private string $templateDir;

    protected function setUp(): void
    {
        parent::setUp();

        $unique = bin2hex(random_bytes(self::UNIQUE_NAME_BYTES));
        $this->compileDir = sys_get_temp_dir() . '/golden-test-compile-' . $unique;
        $this->templateDir = sys_get_temp_dir() . '/golden-test-templates-' . $unique;
        mkdir($this->compileDir);
        mkdir($this->templateDir);
    }

    protected function tearDown(): void
    {
        foreach ([$this->compileDir, $this->templateDir] as $directory) {
            if (is_dir($directory)) {
                array_map(callback: unlink(...), array: glob($directory . '/*') ?: []);
                rmdir($directory);
            }
        }

        parent::tearDown();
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
