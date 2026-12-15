<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Common\Templating;

use LibreBooking\Common\Templating\EngineSelector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EngineSelectorTest extends TestCase
{
    /**
     * Random bytes in the name of a fixture directory, enough to keep the
     * names of concurrent test runs apart.
     */
    private const UNIQUE_NAME_BYTES = 8;

    /**
     * @var string[]
     */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            array_map(unlink(...), glob($directory . '/*/*') ?: []);
            array_map(rmdir(...), glob(pattern: $directory . '/*', flags: GLOB_ONLYDIR) ?: []);
            array_map(unlink(...), glob($directory . '/*') ?: []);
            rmdir($directory);
        }
        $this->directories = [];

        parent::tearDown();
    }

    #[DataProvider('templateNames')]
    public function testTwigNameReplacesTheExtensionOfSmarty(string $templateName, string $expected): void
    {
        $this->assertSame($expected, EngineSelector::twigName(templateName: $templateName));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function templateNames(): array
    {
        return [
            'a Smarty template' => ['login.tpl', 'login.twig'],
            'a Smarty template in a directory' => ['Admin/manage_users.tpl', 'Admin/manage_users.twig'],
            'a Twig template' => ['login.twig', 'login.twig'],
            'another extension' => ['data.json', 'data.json'],
            'the extension inside the name' => ['a.tpl.txt', 'a.tpl.txt'],
            'only the extension' => ['.tpl', '.twig'],
        ];
    }

    public function testExistingTwigNameIsTheTwigTemplateNextToTheSmartyOne(): void
    {
        $directory = $this->createDirectory(files: ['foo.tpl', 'foo.twig']);

        $this->assertSame(
            'foo.twig',
            EngineSelector::existingTwigName(templateName: 'foo.tpl', directories: [$directory])
        );
    }

    public function testThereIsNoTwigNameForATemplateThatOnlySmartyHas(): void
    {
        $directory = $this->createDirectory(files: ['foo.tpl']);

        $this->assertNull(EngineSelector::existingTwigName(templateName: 'foo.tpl', directories: [$directory]));
    }

    public function testThereIsNoTwigNameForATemplateThatDoesNotExist(): void
    {
        $directory = $this->createDirectory(files: []);

        $this->assertNull(EngineSelector::existingTwigName(templateName: 'foo.tpl', directories: [$directory]));
    }

    public function testThereIsNoTwigNameWithoutDirectories(): void
    {
        $this->assertNull(EngineSelector::existingTwigName(templateName: 'foo.tpl', directories: []));
    }

    public function testEveryDirectoryIsSearched(): void
    {
        $first = $this->createDirectory(files: ['bar.tpl']);
        $second = $this->createDirectory(files: ['bar.twig']);

        $this->assertSame(
            'bar.twig',
            EngineSelector::existingTwigName(templateName: 'bar.tpl', directories: [$first, $second])
        );
    }

    public function testTemplateInADirectoryOfATemplateDirectoryIsFound(): void
    {
        $directory = $this->createDirectory(files: ['Sub/bar.twig']);

        $this->assertSame(
            'Sub/bar.twig',
            EngineSelector::existingTwigName(templateName: 'Sub/bar.tpl', directories: [$directory])
        );
    }

    public function testNameOfATwigTemplateIsLookedUpAsItIs(): void
    {
        $directory = $this->createDirectory(files: ['foo.twig']);

        $this->assertSame(
            'foo.twig',
            EngineSelector::existingTwigName(templateName: 'foo.twig', directories: [$directory])
        );
    }

    public function testFileWithAnotherExtensionIsNotATwigTemplate(): void
    {
        $directory = $this->createDirectory(files: ['data.json']);

        $this->assertNull(EngineSelector::existingTwigName(templateName: 'data.json', directories: [$directory]));
    }

    /**
     * Smarty gives its directories with a slash at the end.
     */
    public function testDirectoryMayEndWithASlash(): void
    {
        $directory = $this->createDirectory(files: ['foo.twig']);

        $this->assertSame(
            'foo.twig',
            EngineSelector::existingTwigName(templateName: 'foo.tpl', directories: [$directory . '/'])
        );
    }

    public function testDirectoryWithTheNameOfTheTemplateIsNotATemplate(): void
    {
        $directory = $this->createDirectory(files: ['foo.twig/inside.txt']);

        $this->assertNull(EngineSelector::existingTwigName(templateName: 'foo.tpl', directories: [$directory]));
    }

    /**
     * The first page of the application that Twig renders as a whole.
     */
    public function testRealLoginTemplateSelectsTwig(): void
    {
        $this->assertSame(
            'login.twig',
            EngineSelector::existingTwigName(templateName: 'login.tpl', directories: [ROOT_DIR . 'tpl'])
        );
    }

    /**
     * @param string[] $files names of empty files to create, at most one
     *                        directory deep
     */
    private function createDirectory(array $files): string
    {
        $directory = sys_get_temp_dir() . '/engine-selector-test-' . bin2hex(random_bytes(self::UNIQUE_NAME_BYTES));
        mkdir($directory);
        $this->directories[] = $directory;

        foreach ($files as $file) {
            $parent = dirname($directory . '/' . $file);
            if (!is_dir($parent)) {
                mkdir($parent);
            }
            touch($directory . '/' . $file);
        }

        return $directory;
    }
}
