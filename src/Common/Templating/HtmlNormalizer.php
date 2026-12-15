<?php

declare(strict_types=1);

namespace LibreBooking\Common\Templating;

use RuntimeException;

/**
 * Removes differences between two renderings of a page that a browser does
 * not show, so the output of Smarty and Twig can be compared. The rules and
 * their limits are listed in `tests/src/Golden/README.md`.
 */
class HtmlNormalizer
{
    private const QUOTED_OR_OTHER = '(?:"[^"]*"|\'[^\']*\'|[^"\'<>]++)*+';

    /**
     * Splits HTML into comments and declarations, the elements whose
     * content is handled apart, tags, and text.
     */
    private const TOKENS = '/'
        . '(?<comment><!--.*?-->|<![^>]*>)'
        . '|(?<open><(?<name>script|style|textarea|pre)\b' . self::QUOTED_OR_OTHER . '>)'
        . '(?<content>(?:[^<]++|<(?!\/\k<name>\s*>))*+)'
        . '(?<close><\/\k<name>\s*>)'
        . '|(?<tag><\/?[a-zA-Z]' . self::QUOTED_OR_OTHER . '>)'
        . '|[^<]+'
        . '|<'
        . '/is';

    /**
     * Elements whose content is not HTML: an entity is not decoded there.
     */
    private const RAW_TEXT_ELEMENTS = ['script', 'style'];

    /**
     * Whitespace between two tags becomes one space and is not removed. A
     * browser shows that space between inline elements, such as two links.
     */
    public static function normalize(string $html): string
    {
        $found = preg_match_all(
            pattern: self::TOKENS,
            subject: $html,
            matches: $tokens,
            flags: PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL
        );
        if ($found === false) {
            throw new RuntimeException('Cannot normalize the HTML: ' . preg_last_error_msg());
        }

        $normalized = '';
        foreach ($tokens as $token) {
            $normalized .= match (true) {
                $token['open'] !== null => self::element(
                    name: strtolower($token['name']),
                    open: $token['open'],
                    content: $token['content'],
                    close: $token['close']
                ),
                $token['tag'] !== null => self::tag($token['tag']),
                $token['comment'] !== null => self::collapse($token['comment']),
                default => self::collapse(self::entities($token[0])),
            };
        }

        return trim($normalized);
    }

    /**
     * A script or a style sheet is kept as it is. Whitespace can change
     * what a script does: a line break ends a `//` comment, and a string
     * may contain spaces.
     *
     * In a `<textarea>` or `<pre>` whitespace is shown, and kept, except
     * for the newline right after the start tag, which a browser drops.
     */
    private static function element(string $name, string $open, string $content, string $close): string
    {
        if (!in_array(needle: $name, haystack: self::RAW_TEXT_ELEMENTS, strict: true)) {
            $content = self::entities(preg_replace(pattern: '/^\r?\n/', replacement: '', subject: $content));
        }

        return self::tag($open) . $content . self::tag($close);
    }

    /**
     * Double quotes around attribute values, and one space between
     * attributes. A value keeps its whitespace, and keeps its single quotes
     * when it contains a double quote.
     */
    private static function tag(string $tag): string
    {
        return preg_replace_callback(
            pattern: '/"[^"]*"|\'([^\']*)\'|\s+/',
            callback: static fn (array $match): string => match (true) {
                str_starts_with(haystack: $match[0], needle: '"') => self::entities($match[0]),
                !str_starts_with(haystack: $match[0], needle: "'") => ' ',
                str_contains(haystack: $match[1], needle: '"') => self::entities($match[0]),
                default => self::entities('"' . $match[1] . '"'),
            },
            subject: $tag
        );
    }

    /**
     * Writes the numeric entities of the quotes in one way: no leading
     * zeros, and by name.
     */
    private static function entities(string $html): string
    {
        $html = preg_replace_callback(
            pattern: '/&#0*(\d+);/',
            callback: static fn (array $match): string => '&#' . (int) $match[1] . ';',
            subject: $html
        );

        return str_replace(search: ['&#39;', '&#34;'], replace: ['&apos;', '&quot;'], subject: $html);
    }

    private static function collapse(string $html): string
    {
        return preg_replace(pattern: '/\s+/', replacement: ' ', subject: $html);
    }
}
