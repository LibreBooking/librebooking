<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Common;

use LibreBooking\Common\ThemedFaviconGenerator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ThemedFaviconGeneratorTest extends TestCase
{
    private const CSS = <<<'CSS'
        :root {
          --reserved: #4995e2;
        }

        [data-bs-theme='default'] {
          --primary: #2b6b6b;
          --text-color-btn: #ffffff;
        }

        [data-bs-theme='dark_red'] {
          --primary: #6b2d3a;
        }

        [data-bs-theme='orange'] {
          --primary: #B05E2A;
        }
        CSS;

    private const SVG = "<svg xmlns=\"http://www.w3.org/2000/svg\"><path class=\"lb-dark\" fill=\"#2B6B6B\" d=\"M0 0\"/></svg>\n";

    private const DEFAULT = 'Web/img/favicons/default.svg';

    private const DARK_RED = 'Web/img/favicons/dark_red.svg';

    private const ORANGE = 'Web/img/favicons/orange.svg';

    private string $rootDir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->rootDir = sys_get_temp_dir() . '/librebooking_favicons_' . uniqid();
        mkdir(directory: $this->rootDir . '/Web/css', recursive: true);
        file_put_contents(filename: $this->rootDir . '/Web/css/librebooking.css', data: self::CSS);
        file_put_contents(filename: $this->rootDir . '/Web/favicon.svg', data: self::SVG);
    }

    protected function tearDown(): void
    {
        $generated = glob($this->rootDir . '/Web/img/favicons/*');
        $files = array_merge(
            $generated === false ? [] : $generated,
            [$this->rootDir . '/Web/css/librebooking.css', $this->rootDir . '/Web/favicon.svg'],
        );
        foreach ($files as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        foreach (['/Web/img/favicons', '/Web/img', '/Web/css', '/Web', ''] as $directory) {
            if (is_dir($this->rootDir . $directory)) {
                rmdir($this->rootDir . $directory);
            }
        }
        parent::tearDown();
    }

    public function testThemeColorsReadsThePrimaryColorOfEachTheme(): void
    {
        $this->assertSame(
            ['default' => '#2b6b6b', 'dark_red' => '#6b2d3a', 'orange' => '#B05E2A'],
            ThemedFaviconGenerator::themeColors(css: self::CSS),
        );
    }

    public function testRecolorAddsTheThemeColorAndKeepsTheFileWellFormed(): void
    {
        $svg = ThemedFaviconGenerator::recolor(svg: self::SVG, color: '#6b2d3a');

        $this->assertStringStartsWith('<svg ', $svg);
        $this->assertStringContainsString('<!-- Generated from Web/favicon.svg', $svg);
        $this->assertStringContainsString('.lb-dark { fill: #6b2d3a; }', $svg);
        $this->assertStringContainsString('.lb-light { fill: oklch(from #6b2d3a ', $svg);
        $this->assertStringEndsWith("</style></svg>\n", $svg);

        $document = new \DOMDocument();
        $this->assertTrue($document->loadXML($svg));
    }

    public function testRecolorKeepsAnXmlDeclarationAtTheStart(): void
    {
        $source = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<!DOCTYPE svg PUBLIC \"-//W3C//DTD SVG 1.1//EN\" \"http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd\">\n"
            . "<!-- Creator: a drawing program -->\n"
            . self::SVG;

        $svg = ThemedFaviconGenerator::recolor(svg: $source, color: '#6b2d3a');

        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $svg);
        $this->assertStringContainsString('.lb-dark { fill: #6b2d3a; }', $svg);

        $document = new \DOMDocument();
        $this->assertTrue($document->loadXML($svg, LIBXML_NONET));
    }

    public function testRecolorRejectsAnImageThatIsNotWellFormed(): void
    {
        $this->expectException(RuntimeException::class);

        ThemedFaviconGenerator::recolor(svg: '<svg><path></svg>', color: '#6b2d3a');
    }

    public function testRecolorRejectsAFileThatIsNotSvg(): void
    {
        $this->expectException(RuntimeException::class);

        ThemedFaviconGenerator::recolor(svg: 'not an image', color: '#6b2d3a');
    }

    public function testFilesHasOneFaviconForEachThemeIncludingTheDefault(): void
    {
        $files = ThemedFaviconGenerator::files(rootDir: $this->rootDir);

        $this->assertSame([self::DEFAULT, self::DARK_RED, self::ORANGE], array_keys($files));
        $this->assertStringContainsString('fill: #2b6b6b;', $files[self::DEFAULT]);
        $this->assertStringContainsString('fill: #6b2d3a;', $files[self::DARK_RED]);
        $this->assertStringContainsString('fill: #B05E2A;', $files[self::ORANGE]);
    }

    public function testFilesFailsWhenTheStylesheetHasNoThemes(): void
    {
        file_put_contents(filename: $this->rootDir . '/Web/css/librebooking.css', data: 'body { color: red; }');

        $this->expectException(RuntimeException::class);

        ThemedFaviconGenerator::files(rootDir: $this->rootDir);
    }

    public function testCheckReportsMissingFavicons(): void
    {
        $this->assertSame(
            [self::DEFAULT . ' is missing.', self::DARK_RED . ' is missing.', self::ORANGE . ' is missing.'],
            ThemedFaviconGenerator::check(rootDir: $this->rootDir),
        );
    }

    public function testWriteMakesTheCheckPass(): void
    {
        $written = ThemedFaviconGenerator::write(rootDir: $this->rootDir);

        $this->assertSame([self::DEFAULT, self::DARK_RED, self::ORANGE], $written);
        $this->assertSame([], ThemedFaviconGenerator::check(rootDir: $this->rootDir));
    }

    public function testCheckReportsAFaviconThatNoLongerMatchesTheStylesheet(): void
    {
        ThemedFaviconGenerator::write(rootDir: $this->rootDir);
        file_put_contents(
            filename: $this->rootDir . '/Web/css/librebooking.css',
            data: str_replace(search: '#6b2d3a', replace: '#7a1f2e', subject: self::CSS),
        );

        $this->assertSame(
            [self::DARK_RED . ' is out of date.'],
            ThemedFaviconGenerator::check(rootDir: $this->rootDir),
        );
    }

    public function testFaviconOfARemovedThemeIsReportedAndThenRemoved(): void
    {
        ThemedFaviconGenerator::write(rootDir: $this->rootDir);
        $stale = 'Web/img/favicons/old_theme.svg';
        file_put_contents(filename: $this->rootDir . '/' . $stale, data: self::SVG);

        $this->assertSame(
            [$stale . ' does not belong to a theme.'],
            ThemedFaviconGenerator::check(rootDir: $this->rootDir),
        );

        ThemedFaviconGenerator::write(rootDir: $this->rootDir);

        $this->assertFileDoesNotExist($this->rootDir . '/' . $stale);
        $this->assertSame([], ThemedFaviconGenerator::check(rootDir: $this->rootDir));
    }

    public function testShippedFaviconHasTheClassesTheGeneratedStyleUses(): void
    {
        $svg = file_get_contents(ROOT_DIR . 'Web/favicon.svg');
        $this->assertIsString($svg);

        foreach (['lb-dark', 'lb-light', 'lb-stop-0', 'lb-stop-1', 'lb-stop-2'] as $class) {
            $this->assertStringContainsString('class="' . $class . '"', $svg);
        }
    }
}
