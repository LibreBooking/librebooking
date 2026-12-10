<?php

declare(strict_types=1);

namespace LibreBooking\Common;

use RuntimeException;

/**
 * Writes one copy of the default favicon for each theme, in the theme's color.
 *
 * The colors are the --primary values of the themes in the stylesheet, so
 * that file stays the only place where they are defined. The default theme
 * gets a copy as well, so its favicon follows the stylesheet too. Run it with
 * `composer favicons:generate` after changing a theme color or the favicon.
 */
final class ThemedFaviconGenerator
{
    private const SOURCE = 'Web/favicon.svg';

    private const STYLESHEET = 'Web/css/librebooking.css';

    private const THEME_PATTERN = "/\[data-bs-theme='([a-z0-9_]+)'\]\s*\{\s*--primary:\s*(#[0-9a-fA-F]{6})\s*;/";

    /**
     * Added at the end of the image, with %1$s for the theme color. Nothing
     * may come before an XML declaration, so nothing is added at the start.
     *
     * The rules are the same as for the default logo in the stylesheet.
     * Without relative color support the browser keeps the colors of the
     * source file.
     */
    private const STYLE = "<!-- Generated from Web/favicon.svg by `composer favicons:generate`. Do not edit. -->\n"
        . '<style>@supports (color: oklch(from red l c h)) {'
        . '.lb-dark { fill: %1$s; }'
        . '.lb-stop-0 { stop-color: %1$s; }'
        . '.lb-light { fill: oklch(from %1$s calc(l + 0.22) calc(c * 1.2) h); }'
        . '.lb-stop-1 { stop-color: oklch(from %1$s calc(l + 0.14) calc(c * 1.2) h); }'
        . '.lb-stop-2 { stop-color: oklch(from %1$s calc(l + 0.29) calc(c * 1.2) h); }'
        . '}</style>';

    private const SVG_END = '</svg>';

    /**
     * @return array<string, string> Primary color of each theme in the stylesheet, by theme name
     */
    public static function themeColors(string $css): array
    {
        preg_match_all(self::THEME_PATTERN, $css, $matches);

        return array_combine($matches[1], $matches[2]);
    }

    /**
     * @param string $svg   The default favicon, whose shapes carry the lb-* classes
     * @param string $color Primary color of the theme
     */
    public static function recolor(string $svg, string $color): string
    {
        $end = strrpos(haystack: $svg, needle: self::SVG_END);
        if ($end === false) {
            throw new RuntimeException('The favicon has no closing svg tag.');
        }

        $themed = substr_replace(
            string: $svg,
            replace: sprintf(self::STYLE, $color),
            offset: $end,
            length: 0,
        );
        if (!self::isWellFormed(xml: $themed)) {
            throw new RuntimeException('The generated favicon is not well-formed XML.');
        }

        return $themed;
    }

    /**
     * @return array<string, string> Content of each generated favicon, by path relative to $rootDir
     */
    public static function files(string $rootDir): array
    {
        $svg = self::read(path: $rootDir . '/' . self::SOURCE);
        $colors = self::themeColors(css: self::read(path: $rootDir . '/' . self::STYLESHEET));
        if ($colors === []) {
            throw new RuntimeException('Found no theme colors in ' . self::STYLESHEET . '.');
        }

        $files = [];
        foreach ($colors as $theme => $color) {
            $files[self::directory() . '/' . $theme . ThemedFavicon::EXTENSION] = self::recolor(svg: $svg, color: $color);
        }

        return $files;
    }

    /**
     * @return list<string> What differs from the generated favicons; empty when they are up to date
     */
    public static function check(string $rootDir): array
    {
        $files = self::files(rootDir: $rootDir);

        $problems = [];
        foreach ($files as $path => $content) {
            $file = $rootDir . '/' . $path;
            if (!is_file($file)) {
                $problems[] = "{$path} is missing.";
            } elseif (file_get_contents($file) !== $content) {
                $problems[] = "{$path} is out of date.";
            }
        }
        foreach (self::existing(rootDir: $rootDir) as $path) {
            if (!isset($files[$path])) {
                $problems[] = "{$path} does not belong to a theme.";
            }
        }

        return $problems;
    }

    /**
     * Writes the favicons and removes the ones of themes that no longer exist.
     *
     * @return list<string> Paths written, relative to $rootDir
     */
    public static function write(string $rootDir): array
    {
        $files = self::files(rootDir: $rootDir);

        $directory = $rootDir . '/' . self::directory();
        if (!is_dir($directory) && !mkdir(directory: $directory, recursive: true)) {
            throw new RuntimeException("Cannot create {$directory}.");
        }

        foreach ($files as $path => $content) {
            if (file_put_contents(filename: $rootDir . '/' . $path, data: $content) === false) {
                throw new RuntimeException("Cannot write {$path}.");
            }
        }
        foreach (self::existing(rootDir: $rootDir) as $path) {
            if (!isset($files[$path]) && !unlink($rootDir . '/' . $path)) {
                throw new RuntimeException("Cannot remove {$path}.");
            }
        }

        return array_keys($files);
    }

    /**
     * @param list<string> $argv
     */
    public static function main(array $argv): int
    {
        $mode = $argv[1] ?? '--write';
        $rootDir = rtrim($argv[2] ?? dirname(__DIR__, levels: 2), '/');

        try {
            switch ($mode) {
                case '--check':
                    $problems = self::check(rootDir: $rootDir);
                    if ($problems === []) {
                        fwrite(stream: STDOUT, data: "The theme favicons are up-to-date.\n");
                        return 0;
                    }
                    fwrite(
                        stream: STDERR,
                        data: implode(separator: "\n", array: $problems) . "\nRun: composer favicons:generate\n",
                    );
                    return 1;

                case '--write':
                    foreach (self::write(rootDir: $rootDir) as $path) {
                        fwrite(stream: STDOUT, data: "Generated {$path}\n");
                    }
                    return 0;

                default:
                    fwrite(stream: STDERR, data: "Usage: generate-favicons.php [--write|--check] [root directory]\n");
                    return 2;
            }
        } catch (RuntimeException $e) {
            fwrite(stream: STDERR, data: "Error: {$e->getMessage()}\n");
            return 1;
        }
    }

    private static function directory(): string
    {
        return 'Web/' . ThemedFavicon::DIRECTORY;
    }

    /**
     * @return list<string> Favicons now in the directory, by path relative to $rootDir
     */
    private static function existing(string $rootDir): array
    {
        $found = glob($rootDir . '/' . self::directory() . '/*' . ThemedFavicon::EXTENSION);
        if ($found === false) {
            return [];
        }

        return array_map(
            callback: static fn (string $file): string => self::directory() . '/' . basename($file),
            array: $found,
        );
    }

    private static function isWellFormed(string $xml): bool
    {
        $previous = libxml_use_internal_errors(true);
        $loaded = new \DOMDocument()->loadXML(source: $xml, options: LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded;
    }

    private static function read(string $path): string
    {
        $content = is_readable($path) ? file_get_contents($path) : false;
        if ($content === false) {
            throw new RuntimeException("Cannot read {$path}.");
        }

        return $content;
    }
}
