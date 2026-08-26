<?php

use LibreBooking\Common\Text\LinkifyText;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The Twig functions and filters that replace LibreBooking's Smarty plugins
 * and modifiers.
 *
 * They are added as the plugins are ported.
 */
class LibreBookingExtension extends AbstractExtension
{
    private const ARGUMENT_SEPARATOR = ',';

    /**
     * Twig escapes the output of a template for HTML. A function or filter
     * with this option returns HTML, which Twig then does not escape again.
     */
    private const RETURNS_HTML = ['is_safe' => ['html']];

    public function __construct(private Resources $resources)
    {
    }

    public function getFunctions(): array
    {
        return [
            // See translate() for what is not escaped
            new TwigFunction(name: 'translate', callable: $this->translate(...), options: self::RETURNS_HTML),
        ];
    }

    /**
     * Smarty's strtolower and count modifiers have no filter here. Twig's own
     * lower and length filters replace them.
     */
    public function getFilters(): array
    {
        return [
            new TwigFilter(
                name: 'sanitize_rich_text',
                callable: RichTextHtmlSanitizer::Sanitize(...),
                options: self::RETURNS_HTML
            ),
            // pre_escape: Twig escapes the text first, unless it comes from a filter that returns HTML
            new TwigFilter(
                name: 'url2link',
                callable: self::url2link(...),
                options: self::RETURNS_HTML + ['pre_escape' => 'html']
            ),
            new TwigFilter(name: 'escape_once', callable: self::escapeOnce(...), options: self::RETURNS_HTML),
            // The result is text, which Twig escapes like any other value
            new TwigFilter(name: 'html_entity_decode', callable: self::htmlEntityDecode(...)),
            new TwigFilter(name: 'urlencode', callable: self::urlEncode(...)),
        ];
    }

    /**
     * Replaces SmartyPage::SmartyTranslate().
     *
     * The result is not escaped, like the output of the Smarty plugin,
     * because translations contain HTML. That includes the values put into
     * the placeholders: a template has to escape a value that is not safe
     * HTML itself, as in translate('Key', [name|e]).
     *
     * @param mixed $args the values for the placeholders of the translation:
     *                    a list, or one string with the values separated by
     *                    commas as in a Smarty template. A value of a list
     *                    may contain a comma. Null and an empty list mean
     *                    that there are no values.
     */
    private function translate(?string $key, mixed $args = null): string
    {
        if ($args === null || $args === []) {
            // An empty string, and not an empty list, as SmartyTranslate() passes
            return $this->resources->GetString(key: $key, args: '');
        }

        $values = is_array($args)
            ? array_values($args)
            : explode(separator: self::ARGUMENT_SEPARATOR, string: (string) $args);

        // Resources::GetString() expects a list of strings. A null in it raises a deprecation there
        return $this->resources->GetString(key: $key, args: array_map(callback: strval(...), array: $values));
    }

    /**
     * Replaces the Smarty url2link modifier, SmartyPage::CreateUrl().
     *
     * Use it directly after sanitize_rich_text, as in
     * {{ text|sanitize_rich_text|url2link|nl2br }}. The HTML that the
     * sanitizer returns is then kept as it is.
     *
     * Any other text is escaped by Twig before it gets here, unlike with
     * the Smarty modifier, which keeps the HTML of whatever it is given.
     * Twig decides that when it compiles the template. Sanitized HTML that
     * comes from a variable, and not from the filter itself, is escaped
     * too.
     */
    private static function url2link(mixed $text): string
    {
        return LinkifyText::linkify(text: (string) $text);
    }

    /**
     * Replaces Smarty's escape:'html':'UTF-8':false. It escapes a value for
     * HTML and leaves the entities it already has as they are. It is for
     * stored text, which is HTML-encoded when it was saved through a web
     * form and raw otherwise.
     *
     * Unlike Smarty it keeps a value that is not valid UTF-8, with the
     * invalid bytes replaced. Smarty prints nothing for such a value.
     */
    private static function escapeOnce(mixed $value): string
    {
        return htmlspecialchars(
            string: (string) $value,
            flags: ENT_QUOTES | ENT_SUBSTITUTE,
            encoding: 'UTF-8',
            double_encode: false
        );
    }

    /**
     * Replaces the Smarty html_entity_decode modifier,
     * SmartyPage::HtmlEntityDecode().
     */
    private static function htmlEntityDecode(mixed $value): string
    {
        return html_entity_decode((string) $value);
    }

    /**
     * Replaces the Smarty urlencode modifier, SmartyPage::UrlEncode().
     *
     * It encodes a value for a query string with PHP's urlencode(), where
     * a space becomes a plus sign. Twig's own url_encode filter encodes
     * with rawurlencode(), where a space becomes %20.
     *
     * The result has no character that Twig escapes for HTML.
     */
    private static function urlEncode(mixed $value): string
    {
        return urlencode((string) $value);
    }
}
