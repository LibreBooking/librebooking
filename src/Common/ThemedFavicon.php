<?php

declare(strict_types=1);

namespace LibreBooking\Common;

/**
 * Finds the default favicon in the color of a css.theme.
 *
 * A favicon is a separate document, so the page's stylesheet cannot recolor
 * it the way it recolors the inlined default logo. Each theme has its own
 * file instead, written by ThemedFaviconGenerator.
 */
final class ThemedFavicon
{
    /** Directory of the generated favicons, relative to Web/. */
    public const DIRECTORY = 'img/favicons';

    public const EXTENSION = '.svg';

    /** css.theme can come from LB_CSS_THEME unvalidated, and it becomes part of a file path. */
    private const THEME_NAME_PATTERN = '/^[a-z0-9_]+$/';

    /**
     * @param string $theme  Value of css.theme
     * @param string $webDir Path of the Web/ directory
     *
     * @return string|null Path of the theme's favicon relative to Web/, or null when the name
     *                     is not a theme
     */
    public static function urlFor(string $theme, string $webDir): ?string
    {
        if (preg_match(self::THEME_NAME_PATTERN, $theme) !== 1) {
            return null;
        }

        $url = self::DIRECTORY . '/' . $theme . self::EXTENSION;

        return is_file(rtrim($webDir, '/') . '/' . $url) ? $url : null;
    }
}
