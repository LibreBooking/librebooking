<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Common;

use ConfigKeys;
use LibreBooking\Common\CssTheme;
use LibreBooking\Common\ThemedFaviconGenerator;
use PHPUnit\Framework\TestCase;

class CssThemeTest extends TestCase
{
    public function testDefaultAliasBecomesTheDefaultTheme(): void
    {
        $this->assertSame('teal', CssTheme::resolve(theme: 'default', defaultTheme: 'teal'));
        $this->assertSame('orange', CssTheme::resolve(theme: 'default', defaultTheme: 'orange'));
    }

    public function testNamedThemeIsKept(): void
    {
        $this->assertSame('dark_red', CssTheme::resolve(theme: 'dark_red', defaultTheme: 'teal'));
        $this->assertSame('teal', CssTheme::resolve(theme: 'teal', defaultTheme: 'orange'));
    }

    public function testDefaultAliasIsStillAChoiceOfTheSetting(): void
    {
        $this->assertArrayHasKey(CssTheme::DEFAULT_ALIAS, ConfigKeys::CSS_THEME['choices']);
    }

    public function testEveryChoiceResolvesToAThemeOfTheStylesheet(): void
    {
        $css = file_get_contents(ROOT_DIR . 'Web/css/librebooking.css');
        $this->assertIsString($css);
        $themes = ThemedFaviconGenerator::themeColors(css: $css);

        $this->assertArrayNotHasKey(CssTheme::DEFAULT_ALIAS, $themes);
        foreach (array_keys(ConfigKeys::CSS_THEME['choices']) as $choice) {
            $theme = CssTheme::resolve(theme: $choice, defaultTheme: ConfigKeys::CSS_THEME['default']);
            $this->assertArrayHasKey($theme, $themes);
        }
    }
}
