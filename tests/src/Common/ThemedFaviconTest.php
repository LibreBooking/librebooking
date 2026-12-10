<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Common;

use ConfigKeys;
use LibreBooking\Common\CssTheme;
use LibreBooking\Common\ThemedFavicon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ThemedFaviconTest extends TestCase
{
    private const WEB_DIR = ROOT_DIR . 'Web';

    #[DataProvider('notAThemeProvider')]
    public function testNameThatIsNotAThemeHasNoFavicon(string $theme): void
    {
        $this->assertNull(ThemedFavicon::urlFor(theme: $theme, webDir: self::WEB_DIR));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notAThemeProvider(): array
    {
        return [
            'unknown' => ['no_such_theme'],
            'empty' => [''],
            'path traversal' => ['../../favicon'],
            'upper case' => ['DARK_RED'],
        ];
    }

    #[DataProvider('themeProvider')]
    public function testThemeHasAFavicon(string $theme): void
    {
        $url = ThemedFavicon::urlFor(theme: $theme, webDir: self::WEB_DIR);

        $this->assertSame('img/favicons/' . $theme . '.svg', $url);
        $this->assertFileExists(self::WEB_DIR . '/' . $url);
    }

    public function testTrailingSlashOnTheWebDirectoryIsAccepted(): void
    {
        $this->assertSame(
            'img/favicons/dark_red.svg',
            ThemedFavicon::urlFor(theme: 'dark_red', webDir: self::WEB_DIR . '/'),
        );
    }

    /**
     * Every css.theme choice that names a theme.
     *
     * @return array<string, array{string}>
     */
    public static function themeProvider(): array
    {
        $themes = [];
        foreach (array_keys(ConfigKeys::CSS_THEME['choices']) as $theme) {
            if ($theme !== CssTheme::DEFAULT_ALIAS) {
                $themes[$theme] = [$theme];
            }
        }

        return $themes;
    }

    public function testDefaultAliasHasNoFaviconOfItsOwn(): void
    {
        $this->assertNull(ThemedFavicon::urlFor(theme: CssTheme::DEFAULT_ALIAS, webDir: self::WEB_DIR));
    }
}
