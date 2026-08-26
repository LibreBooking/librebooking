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

    private const ICON_CONFIRM = '<i class="bi bi-check2-circle"></i> ';

    private const ICON_DELETE = '<i class="bi bi-trash3-fill"></i> ';

    private const ICON_RESET = '<i class="bi bi-arrow-counterclockwise me-1"></i>';

    private const ICON_FILTER = '<i class="bi bi-search"></i> ';

    public function __construct(private Resources $resources)
    {
    }

    public function getFunctions(): array
    {
        return [
            // See translate() for what is not escaped
            new TwigFunction(name: 'translate', callable: $this->translate(...), options: self::RETURNS_HTML),

            // See button() for what the buttons have in common
            new TwigFunction(name: 'cancel_button', callable: $this->cancelButton(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'update_button', callable: $this->updateButton(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'add_button', callable: $this->addButton(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'delete_button', callable: $this->deleteButton(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'reset_button', callable: $this->resetButton(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'filter_button', callable: $this->filterButton(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'ok_button', callable: $this->okButton(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'indicator', callable: self::indicator(...), options: self::RETURNS_HTML),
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
     * Replaces the Smarty cancel_button plugin, SmartyPage::CancelButton().
     * The button closes the Bootstrap modal it is in.
     *
     * @param array<string, mixed> $attributes
     */
    private function cancelButton(string $key = 'Cancel', string $class = '', array $attributes = []): string
    {
        return $this->button(
            type: self::buttonType(submit: false),
            class: 'btn btn-outline-secondary btn-sm cancel ' . $class,
            key: $key,
            attributes: ['data-bs-dismiss' => 'modal'] + $attributes
        );
    }

    /**
     * Replaces the Smarty update_button plugin, SmartyPage::UpdateButton().
     * A button that submits its form does not get the "save" class.
     *
     * Unlike Smarty an empty class is the same as no class. Smarty writes
     * two more spaces into the class attribute for class=''.
     *
     * @param array<string, mixed> $attributes
     */
    private function updateButton(
        string $key = 'Update',
        string $class = '',
        bool $submit = false,
        array $attributes = []
    ): string {
        $save = $submit ? '' : ' save ';
        $extraClass = $class === '' ? '' : ' ' . $class . ' ';

        return $this->button(
            type: self::buttonType(submit: $submit),
            class: 'btn btn-primary btn-sm' . $save . $extraClass,
            key: $key,
            attributes: $attributes,
            icon: self::ICON_CONFIRM
        );
    }

    /**
     * Replaces the Smarty add_button plugin, SmartyPage::AddButton().
     *
     * @param array<string, mixed> $attributes
     */
    private function addButton(
        string $key = 'Add',
        string $class = '',
        bool $submit = false,
        array $attributes = []
    ): string {
        return $this->button(
            type: self::buttonType(submit: $submit),
            class: 'btn btn-primary btn-sm save ' . $class,
            key: $key,
            attributes: $attributes,
            icon: self::ICON_CONFIRM
        );
    }

    /**
     * Replaces the Smarty delete_button plugin, SmartyPage::DeleteButton().
     *
     * @param array<string, mixed> $attributes
     */
    private function deleteButton(
        string $key = 'Delete',
        string $class = '',
        bool $submit = false,
        array $attributes = []
    ): string {
        return $this->button(
            type: self::buttonType(submit: $submit),
            class: 'btn btn-danger btn-sm save ' . $class,
            key: $key,
            attributes: $attributes,
            icon: self::ICON_DELETE
        );
    }

    /**
     * Replaces the Smarty reset_button plugin, SmartyPage::ResetButton().
     *
     * @param array<string, mixed> $attributes
     */
    private function resetButton(string $key = 'Reset', string $class = '', array $attributes = []): string
    {
        return $this->button(
            type: 'reset',
            class: 'btn btn-outline-secondary btn-sm ' . $class,
            key: $key,
            attributes: $attributes,
            icon: self::ICON_RESET
        );
    }

    /**
     * Replaces the Smarty filter_button plugin, SmartyPage::FilterButton().
     * The button submits its form.
     *
     * @param array<string, mixed> $attributes
     */
    private function filterButton(string $key = 'Filter', string $class = '', array $attributes = []): string
    {
        return $this->button(
            type: self::buttonType(submit: true),
            class: 'btn btn-primary btn-sm ' . $class,
            key: $key,
            attributes: $attributes,
            icon: self::ICON_FILTER
        );
    }

    /**
     * Replaces the Smarty ok_button plugin, SmartyPage::OkButton().
     *
     * @param array<string, mixed> $attributes
     */
    private function okButton(string $key = 'OK', string $class = '', array $attributes = []): string
    {
        return $this->button(
            type: self::buttonType(submit: false),
            class: 'btn btn-primary btn-sm ' . $class,
            key: $key,
            attributes: $attributes,
            icon: self::ICON_CONFIRM
        );
    }

    /**
     * The HTML of a button, with the same spacing as the Smarty plugins
     * write.
     *
     * A Smarty plugin takes any extra parameter as an HTML attribute of the
     * button. Here a template passes those in $attributes, as in
     * cancel_button(attributes: {id: 'cancelDelete'}).
     *
     * Unlike Smarty the class is escaped, and the submit parameter is not
     * written as an attribute of the button.
     *
     * @param string $key the translation key of the label. The label is
     *                    not escaped, because translations contain HTML
     * @param array<string, mixed> $attributes
     */
    private function button(string $type, string $class, string $key, array $attributes, string $icon = ''): string
    {
        return sprintf(
            '<button type="%s" class="%s" %s>%s%s</button>',
            $type,
            self::escapeOnce($class),
            self::buildAttributes($attributes),
            $icon,
            $this->resources->GetString($key)
        );
    }

    private static function buttonType(bool $submit): string
    {
        return $submit ? 'submit' : 'button';
    }

    /**
     * Replaces SmartyPage::AppendAttributes(). It writes each attribute as
     * name="value" followed by a space, in the order given.
     *
     * The values are escaped and keep the entities they already have. The
     * names are written as they are: they have to come from the template
     * and not from data.
     *
     * @param array<string, mixed> $attributes
     */
    private static function buildAttributes(array $attributes): string
    {
        $result = '';
        foreach ($attributes as $name => $value) {
            $result .= sprintf('%s="%s" ', $name, self::escapeOnce($value));
        }

        return $result;
    }

    /**
     * Replaces the Smarty indicator plugin, SmartyPage::DisplayIndicator():
     * a spinner that is hidden until a script shows it.
     *
     * Unlike Smarty the id, the size and the class are escaped.
     *
     * @param string $size the suffix of a Bootstrap spinner-border-* class
     * @param bool $show whether the spinner is visible from the start
     */
    private static function indicator(
        string $id = '',
        string $size = 'sm',
        bool $show = false,
        string $class = 'indicator'
    ): string {
        return sprintf(
            '<span id="%s" class="spinner-border spinner-border-%s %s %s"></span>',
            self::escapeOnce($id),
            self::escapeOnce($size),
            self::escapeOnce($class),
            $show ? '' : 'd-none'
        );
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
