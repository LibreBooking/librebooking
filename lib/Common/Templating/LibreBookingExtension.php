<?php

use LibreBooking\Common\Templating\TemplateRenderer;
use LibreBooking\Common\Text\LinkifyText;
use Twig\Extension\AbstractExtension;
use Twig\Markup;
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

    private const TEXTBOX_CLASS = 'form-control form-control-sm';

    private const DEFAULT_INPUT_TYPE = 'text';

    private const PASSWORD_INPUT_TYPE = 'password';

    /**
     * @param TemplateRenderer $renderer the renderer of the templates that
     *                                   use this extension. It has the
     *                                   validators that the validator
     *                                   function reads
     */
    public function __construct(private Resources $resources, private TemplateRenderer $renderer)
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

            // Forms and validation. See formKey() for the names of form fields
            new TwigFunction(name: 'validator', callable: $this->validator(...), options: self::RETURNS_HTML),
            new TwigFunction(
                name: 'async_validator',
                callable: $this->asyncValidator(...),
                options: self::RETURNS_HTML
            ),
            new TwigFunction(
                name: 'validation_group',
                callable: self::validationGroup(...),
                options: self::RETURNS_HTML
            ),
            // needs_context: Twig passes the variables of the template as the first argument
            new TwigFunction(
                name: 'textbox',
                callable: $this->textbox(...),
                options: self::RETURNS_HTML + ['needs_context' => true]
            ),
            new TwigFunction(
                name: 'object_html_options',
                callable: self::objectHtmlOptions(...),
                options: self::RETURNS_HTML
            ),
            new TwigFunction(name: 'setfocus', callable: self::setFocus(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'formname', callable: self::formName(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'csrf_token', callable: self::csrfToken(...), options: self::RETURNS_HTML),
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
     * Replaces the Smarty validator plugin, SmartyPage::Validator(): the
     * list items with the messages of a validator that failed, and nothing
     * for one that passed or that the page does not have.
     *
     * The messages are not escaped, like the output of the Smarty plugin.
     * Unlike Smarty the id is escaped.
     *
     * @param string $key the translation key of a message to show in place
     *                    of the messages of the validator
     */
    private function validator(string $id, string $key = ''): string
    {
        $validator = $this->renderer->validators()->Get($id);
        if ($validator->IsValid()) {
            return '';
        }

        if ($key !== '') {
            return '<li>' . $this->translate(key: $key) . '</li>';
        }

        $items = '';
        foreach ($validator->Messages() ?? [] as $message) {
            $items .= sprintf('<li id="%s">%s</li>', self::escapeOnce($id), $message);
        }

        return $items;
    }

    /**
     * Replaces the Smarty async_validator plugin,
     * SmartyPage::AsyncValidator(): the list item that a script shows when
     * a form posted in the background fails the validator.
     *
     * Unlike Smarty the id is escaped.
     *
     * @param string $key the translation key of the message
     */
    private function asyncValidator(string $id, string $key = ''): string
    {
        return sprintf(
            '<li class="asyncValidation" id="%s">%s</li>',
            self::escapeOnce($id),
            $key === '' ? '' : $this->translate(key: $key)
        );
    }

    /**
     * Replaces the Smarty validation_group block,
     * SmartyPage::ValidationGroup(): the box around the messages of the
     * validators, and nothing when there is no message.
     *
     * A Twig function has no body, so a template captures the validators
     * first:
     *
     *     {% set messages %}{{ validator(id: 'fname') }}{% endset %}
     *     {{ validation_group(messages, class: 'alert alert-danger') }}
     *
     * Unlike Smarty the class is escaped.
     *
     * @param mixed $content the list items. What a set block captured is
     *                       HTML and is kept as it is. Any other value is
     *                       text and is escaped
     */
    private static function validationGroup(mixed $content, string $class = 'error'): string
    {
        $items = trim($content instanceof Markup ? (string) $content : self::escapeOnce($content));
        if ($items === '') {
            return '';
        }

        // The line breaks and the indentation are those of the Smarty plugin
        return '<div class="' . self::escapeOnce($class) . ' d-flex align-items-center">
                    <i class="bi bi-exclamation-triangle-fill fs-2 me-3"></i>
                    <div class="error-list">
                        <ul class="list-unstyled">' . $items . '</ul>
                    </div>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>';
    }

    /**
     * Replaces the Smarty textbox plugin, SmartyPage::Textbox(): an input
     * for a form field.
     *
     * The input shows the value that was posted for the field. Without one
     * it shows the template variable that $value names. That is a variable
     * of the template that calls the function, whether it was assigned to
     * the renderer or given to the call that renders the template. The
     * value is trimmed and escaped, and keeps the entities it already has.
     *
     * Like the plugin it takes "0" and an empty string as no value.
     *
     * Unlike the plugin an input of the type password never shows a value.
     * A password that was posted is not written back into the page.
     *
     * A Smarty plugin takes any extra parameter as an HTML attribute of the
     * input. Here a template passes those in $attributes, as in
     * textbox(name: 'EMAIL', attributes: {size: '20'}). The attributes are
     * written in the order of the Smarty plugin: a class that was given
     * comes first, and the class that every input gets comes last.
     *
     * @param array<string, mixed> $context the variables of the template,
     *                                      which Twig passes
     * @param string $name the name of a FormKeys constant
     * @param string $id the id of the input, which is the name of the form
     *                   field when empty
     * @param string|null $value the name of a template variable, and not a
     *                           value
     * @param string $placeholderkey the translation key of the placeholder
     * @param mixed $required anything that is true makes the field
     *                        required, as in required: 'required'
     * @param array<string, mixed> $attributes
     */
    private function textbox(
        array $context,
        string $name,
        string $type = self::DEFAULT_INPUT_TYPE,
        string $id = '',
        ?string $value = null,
        string $class = '',
        string $placeholderkey = '',
        mixed $required = false,
        array $attributes = []
    ): string {
        $fieldName = self::formKey(key: $name);

        $attributes = $class === ''
            ? $attributes + ['class' => self::TEXTBOX_CLASS]
            : ['class' => $class . ' ' . self::TEXTBOX_CLASS] + $attributes;

        if ($placeholderkey !== '') {
            $attributes['placeholder'] = $this->resources->GetString($placeholderkey);
        }

        $type = $type === '' ? self::DEFAULT_INPUT_TYPE : strtolower($type);
        $shownValue = $type === self::PASSWORD_INPUT_TYPE
            ? ''
            : self::textboxValue(context: $context, fieldName: $fieldName, variable: $value);

        // The spacing is that of SmartyTextbox::Html()
        return sprintf(
            '<input type="%s" name="%s" id="%s" value="%s"%s %s />',
            self::escapeOnce($type),
            self::escapeOnce($fieldName),
            self::escapeOnce($id === '' ? $fieldName : $id),
            self::escapeOnce($shownValue),
            $required ? ' required="required" ' : '',
            self::buildAttributes($attributes)
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function textboxValue(array $context, string $fieldName, ?string $variable): string
    {
        $posted = ServiceLocator::GetServer()->GetForm($fieldName);

        // A field posted as an array has no value to show again
        $value = is_string($posted) ? $posted : '';

        if (empty($value) && !empty($variable)) {
            $value = $context[$variable] ?? '';
        }

        if (empty($value) || !(is_scalar($value) || $value instanceof Stringable)) {
            return '';
        }

        return trim((string) $value);
    }

    /**
     * Replaces the Smarty object_html_options plugin,
     * SmartyPage::ObjectHtmlOptions(): one option of a select element for
     * each object of a list.
     *
     * The plugin can also read properties in place of calling methods. No
     * template uses that, and this function does not have it.
     *
     * @param iterable<object> $options
     * @param string $key the name of the method that returns the value of
     *                    an option
     * @param string $label the name of the method that returns the text of
     *                      an option
     * @param mixed $selected the value of the option to select. Null
     *                        selects what an empty string selects
     */
    private static function objectHtmlOptions(
        iterable $options,
        string $key,
        string $label,
        mixed $selected = ''
    ): string {
        $selected ??= '';

        $html = '';
        foreach ($options as $option) {
            $value = $option->{$key}();
            $text = self::escapeOnce($option->{$label}());

            $html .= sprintf(
                '<option label="%s" value="%s"%s>%s</option>',
                $text,
                self::escapeOnce($value),
                $value == $selected ? ' selected="selected"' : '',
                $text
            );
        }

        return $html;
    }

    /**
     * Replaces the Smarty setfocus plugin, SmartyPage::SetFocus(): a script
     * that puts the cursor into the input of a form field.
     *
     * The plugin also takes the id of an element. No template uses that,
     * and this function does not have it.
     *
     * @param string $key the name of a FormKeys constant
     */
    private static function setFocus(string $key): string
    {
        return sprintf(
            '<script type="text/javascript">document.getElementById(\'%s\').focus();</script>',
            self::formKey(key: $key)
        );
    }

    /**
     * Replaces the Smarty formname plugin, SmartyPage::GetFormName(): the
     * name attribute of a form field.
     *
     * Unlike Smarty multi: false is the same as no multi. Smarty writes
     * the brackets whenever the parameter is there.
     *
     * @param string $key the name of a FormKeys constant
     * @param bool $multi whether the field is posted as a list
     */
    private static function formName(string $key, bool $multi = false): string
    {
        return sprintf("name='%s%s'", self::formKey(key: $key), $multi ? '[]' : '');
    }

    /**
     * Replaces the Smarty csrf_token plugin, SmartyPage::CSRFToken(): the
     * hidden input with the token of the session, which every form that is
     * posted needs.
     *
     * Unlike Smarty the token is escaped.
     */
    private static function csrfToken(): string
    {
        return sprintf(
            '<input type="hidden" id="csrf_token" name="%s" value="%s"/>',
            FormKeys::CSRF_TOKEN,
            self::escapeOnce(ServiceLocator::GetServer()->GetUserSession()->CSRFToken)
        );
    }

    /**
     * The name of the form field for the name of a FormKeys constant, as
     * in 'EMAIL' or 'email' for FormKeys::EMAIL.
     *
     * Replaces FormKeys::Evaluate(), which evaluates the name as PHP code.
     * Here a name that is not a constant of FormKeys is an error.
     *
     * The values of the constants have no character that needs escaping,
     * in HTML or in a script.
     *
     * @throws InvalidArgumentException
     */
    private static function formKey(string $key): string
    {
        $constant = FormKeys::class . '::' . strtoupper($key);
        if (!defined($constant)) {
            throw new InvalidArgumentException(sprintf('"%s" is not the name of a form key.', $key));
        }

        return constant($constant);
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
