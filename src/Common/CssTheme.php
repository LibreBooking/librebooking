<?php

declare(strict_types=1);

namespace LibreBooking\Common;

/**
 * Turns a css.theme value into the name of the theme to show.
 */
final class CssTheme
{
    /**
     * Value of css.theme in configurations written before the themes all had
     * a name. It has no colors of its own in the stylesheet.
     */
    public const DEFAULT_ALIAS = 'default';

    /**
     * @param string $theme        Value of css.theme
     * @param string $defaultTheme Name of the theme that is the default of css.theme
     */
    public static function resolve(string $theme, string $defaultTheme): string
    {
        return $theme === self::DEFAULT_ALIAS ? $defaultTheme : $theme;
    }
}
