<?php

use LibreBooking\Common\Templating\TemplateRenderer;
use LibreBooking\Common\Text\LinkifyText;
use LibreBooking\Common\Url\QueryStringReplacer;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\Markup;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * The Twig functions and filters that replace LibreBooking's Smarty plugins
 * and modifiers.
 *
 * They are added as the plugins are ported.
 */
class LibreBookingExtension extends AbstractExtension implements GlobalsInterface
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

    /**
     * The values of $_SERVER that a template can read.
     */
    private const SERVER_GLOBALS = ['SCRIPT_NAME', 'REQUEST_URI', 'HTTP_HOST'];

    /**
     * The cookies that a template can read.
     */
    private const COOKIE_GLOBALS = [CookieKeys::LANGUAGE];

    /**
     * What Smarty's escape:'javascript' replaces in a value, in a compiled
     * template. Smarty has a second list for a modifier that is called at
     * run time, which puts one more backslash in front of a backtick and
     * of "${". The templates only get the list below.
     */
    private const JAVASCRIPT_ESCAPES = [
        '\\' => '\\\\',
        "'" => "\\'",
        '"' => '\\"',
        "\r" => '\\r',
        "\n" => '\\n',
        '</' => '<\/',
        '<!--' => '<\!--',
        '<s' => '<\s',
        '<S' => '<\S',
        '`' => '\\`',
        '${' => '\\$\\{',
    ];

    private const DEFAULT_TRUNCATE_LENGTH = 80;

    private const TRUNCATE_SUFFIX = '...';

    /**
     * The last word of a text and the space before it, or only the space
     * when the text ends with one. The pattern is that of Smarty.
     */
    private const LAST_WORD_PATTERN = '/\s+?(\S+)?$/u';

    private const CONTROL_PATH = 'Controls/';

    /**
     * Letters, digits and underscores, and nothing after them.
     */
    private const CONTROL_NAME_PATTERN = '/^\w+$/D';

    private const TEXTBOX_CLASS = 'form-control form-control-sm';

    /**
     * The arguments of html_options().
     */
    private const HTML_OPTIONS_ARGUMENTS = ['options', 'values', 'output', 'selected'];

    private const DEFAULT_INPUT_TYPE = 'text';

    private const PASSWORD_INPUT_TYPE = 'password';

    private const DEFAULT_DATE_FORMAT_KEY = 'general_date';

    /**
     * The character of a PHP date format that stands for the name of the
     * day, which PHP writes in English.
     */
    private const DAY_NAME_FORMAT = 'l';

    private const FULL_DAY_NAMES = 'full';

    private const DEFAULT_CURRENCY = 'USD';

    private const NO_AMOUNT = 0.0;

    /**
     * For a value that is written into a script of a page. The characters
     * that could end the script or an HTML attribute become \u escapes.
     */
    private const SCRIPT_JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    private const SCRIPT_PATH = 'scripts/';

    private const STYLESHEET_PATH = 'css/';

    private const VENDOR_PATH = 'assets/vendor/';

    /**
     * The table of a report, which is not sorted in the browser.
     */
    private const REPORT_RESULTS_TABLE = 'report-results';

    /**
     * The rows on a page of a table when none are configured.
     */
    private const DEFAULT_PAGE_SIZE = 50;

    /**
     * The page sizes that the user of a table can choose from.
     */
    private const PAGE_SIZES = [25, 50, 75, 100];

    /**
     * The page size of a DataTable that shows all of its rows.
     */
    private const DATA_TABLE_ALL_ROWS = -1;

    private const FIRST_PAGE = 1;

    private const PAGE_LINK_CLASS = 'page-link';

    private const VIEW_ALL_LINK_CLASS = 'link-primary';

    /**
     * @param TemplateRenderer $renderer the renderer of the templates that
     *                                   use this extension. It has the
     *                                   validators that the validator
     *                                   function reads, and it renders the
     *                                   templates of the controls
     * @param string $rootPath the path from the requested page back to
     *                         Web/, which html_link and the functions for
     *                         scripts and stylesheets put in front of a
     *                         relative address
     */
    public function __construct(
        private Resources $resources,
        private TemplateRenderer $renderer,
        private string $rootPath
    ) {
    }

    /**
     * Replaces Smarty's {$smarty.server.NAME} and {$smarty.cookies.NAME}
     * with server.NAME and cookies.NAME.
     *
     * Smarty gives a template every value of the request. Here a template
     * only gets the ones in SERVER_GLOBALS and COOKIE_GLOBALS, and any other
     * name is empty. The values come from the request as they are: Twig
     * escapes them for HTML like any other value, and a template has to
     * encode them itself for any other place, such as a script.
     *
     * @return array{server: array<string, mixed>, cookies: array<string, mixed>}
     */
    public function getGlobals(): array
    {
        return [
            'server' => array_intersect_key($_SERVER, array_flip(self::SERVER_GLOBALS)),
            'cookies' => array_intersect_key($_COOKIE, array_flip(self::COOKIE_GLOBALS)),
        ];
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

            // A control writes its own HTML
            new TwigFunction(name: 'control', callable: $this->control(...), options: self::RETURNS_HTML),
            new TwigFunction(
                name: 'dashboard_item',
                callable: $this->dashboardItem(...),
                options: self::RETURNS_HTML
            ),

            // A partial escapes its own variables
            new TwigFunction(
                name: 'render_partial',
                callable: $this->renderPartial(...),
                options: self::RETURNS_HTML
            ),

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
            // is_variadic: Twig passes the named arguments as one array
            new TwigFunction(
                name: 'html_options',
                callable: self::htmlOptions(...),
                options: self::RETURNS_HTML + ['is_variadic' => true]
            ),
            new TwigFunction(name: 'setfocus', callable: self::setFocus(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'formname', callable: self::formName(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'csrf_token', callable: self::csrfToken(...), options: self::RETURNS_HTML),

            // Links and addresses. The addresses are text, which Twig escapes like any other value
            new TwigFunction(name: 'html_link', callable: $this->htmlLink(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'add_querystring', callable: self::addQueryString(...)),
            new TwigFunction(name: 'resource_image', callable: self::resourceImage(...)),

            // Names, dates and amounts. Smarty has two names for the date plugin, and the templates use both
            new TwigFunction(name: 'fullname', callable: $this->fullName(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'formatdate', callable: $this->formatDate(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'format_date', callable: $this->formatDate(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'formatcurrency', callable: $this->formatCurrency(...)),

            // The dates are Date objects, which a template compares or formats. See datePattern() for its result
            new TwigFunction(name: 'now', callable: Date::Now(...)),
            new TwigFunction(name: 'date_min', callable: Date::Min(...)),
            new TwigFunction(name: 'date_pattern', callable: $this->datePattern(...)),

            new TwigFunction(name: 'current_user_id', callable: self::currentUserId(...)),

            new TwigFunction(name: 'js_array', callable: self::jsArray(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'linebreak', callable: self::lineBreak(...)),
            new TwigFunction(name: 'flush', callable: self::flushMarker(...), options: self::RETURNS_HTML),

            // The scripts and stylesheets of a page
            new TwigFunction(name: 'jsfile', callable: $this->jsFile(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'cssfile', callable: $this->cssFile(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'vendor_js', callable: $this->vendorJs(...), options: self::RETURNS_HTML),
            new TwigFunction(name: 'vendor_css', callable: $this->vendorCss(...), options: self::RETURNS_HTML),

            // Tables. See dataTable() for what their scripts do not escape
            new TwigFunction(name: 'datatable', callable: $this->dataTable(...), options: self::RETURNS_HTML),
            new TwigFunction(
                name: 'datatablefilter',
                callable: $this->dataTableFilter(...),
                options: self::RETURNS_HTML
            ),
            new TwigFunction(name: 'pagination', callable: $this->pagination(...), options: self::RETURNS_HTML),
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
            // See escapeJs() for where the result is safe
            new TwigFilter(name: 'escape_js', callable: self::escapeJs(...), options: self::RETURNS_HTML),
            // In place of Twig's own filter of that name. See jsonEncode() for where the result is safe
            new TwigFilter(name: 'json_encode', callable: self::jsonEncode(...), options: self::RETURNS_HTML),
            // The results are text, which Twig escapes like any other value
            new TwigFilter(name: 'escape_csv', callable: self::escapeCsv(...)),
            new TwigFilter(name: 'truncate', callable: self::truncate(...)),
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
     * Replaces the Smarty control plugin, SmartyPage::DisplayControl(): the
     * HTML of a control, such as a date picker or the input of a custom
     * attribute.
     *
     * A Smarty plugin takes any extra parameter as a variable of the
     * control. Here a template passes those in $params.
     *
     * The control writes its HTML itself, directly or with a template of
     * its own, which the renderer of this extension renders. That HTML is
     * returned as it is.
     *
     * @param string $type the name of a class in Controls/, as in
     *                     'CaptchaControl'
     * @param array<string, mixed> $params the variables of the control
     * @throws InvalidArgumentException when $type is not such a name
     */
    private function control(string $type, array $params = []): string
    {
        $control = $this->createControl(type: $type);
        foreach ($params as $name => $value) {
            $control->Set(var: $name, value: $value);
        }

        return self::controlOutput(control: $control);
    }

    /**
     * Replaces {$dashboardItem->PageLoad()}: the HTML of an item of the
     * dashboard.
     *
     * The presenter creates the items before the page picks its engine, so
     * they get the renderer of this extension here.
     */
    private function dashboardItem(DashboardItem $item): string
    {
        $item->UseRenderer($this->renderer);

        return self::controlOutput(control: $item);
    }

    /**
     * Replaces Smarty's {include} for a template that may not have a .twig
     * file yet, as in
     * {{ render_partial('wait-box.tpl', _context|merge({translateKey: 'Working'})) }}.
     *
     * The name is that of the .tpl file. The .twig file of the same name is
     * rendered when there is one, and otherwise Smarty renders the .tpl
     * file. For a template that has a .twig file Twig's own include is
     * enough.
     *
     * Unlike with {include} the template only has the variables in $vars. A
     * page passes _context to give it all of its own. A .tpl file that
     * calls a {function} of the template that includes it cannot be
     * rendered this way.
     *
     * @param array<string, mixed> $vars
     */
    private function renderPartial(string $name, array $vars = []): string
    {
        return $this->renderer->renderControlTemplate(templateName: $name, vars: $vars);
    }

    /**
     * A control prints its HTML.
     */
    private static function controlOutput(Control $control): string
    {
        ob_start();
        try {
            $control->PageLoad();

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /**
     * The file of a control is only loaded for a name that is one word, so
     * that a name cannot lead to a file outside of Controls/.
     *
     * @throws InvalidArgumentException
     */
    private function createControl(string $type): Control
    {
        $file = ROOT_DIR . self::CONTROL_PATH . $type . '.php';
        if (preg_match(pattern: self::CONTROL_NAME_PATTERN, subject: $type) === 1 && is_file($file)) {
            require_once $file;

            if (is_subclass_of(object_or_class: $type, class: Control::class)) {
                return new $type($this->renderer);
            }
        }

        throw new InvalidArgumentException(sprintf('"%s" is not the name of a control.', $type));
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
     * Replaces Smarty's html_options: one option of a select element for
     * each entry of a list. The list is either "options", with the values
     * of the options as keys and their texts as values, or "values" with
     * the texts in "output". "options" is used when both are given.
     *
     * The arguments come as one array, because it matters whether
     * "selected" is given: without it no option is selected, and with a
     * null it is the option with an empty value, as in Smarty.
     *
     * Smarty can also write the select element and groups of options. No
     * template uses that, and this function does not have it.
     *
     * @param array<array-key, mixed> $arguments "options", "values", "output"
     *                                           and "selected", which is the
     *                                           value of the option to
     *                                           select or a list of values
     *
     * @throws InvalidArgumentException when there is another argument
     */
    private static function htmlOptions(array $arguments = []): string
    {
        foreach (array_keys($arguments) as $name) {
            if (!in_array(needle: $name, haystack: self::HTML_OPTIONS_ARGUMENTS, strict: true)) {
                throw new InvalidArgumentException(sprintf('html_options does not have the argument "%s".', $name));
            }
        }

        $selected = null;
        if (array_key_exists(key: 'selected', array: $arguments)) {
            $given = $arguments['selected'];
            $selected = array_values(array_map(
                callback: self::escapeOptionText(...),
                array: is_array($given) ? $given : [$given]
            ));
        }

        $html = '';
        if (array_key_exists(key: 'options', array: $arguments)) {
            foreach ((array) $arguments['options'] as $value => $text) {
                $html .= self::option(value: $value, text: $text, selected: $selected);
            }

            return $html;
        }

        $texts = array_values((array) ($arguments['output'] ?? []));
        foreach (array_values((array) ($arguments['values'] ?? [])) as $index => $value) {
            $html .= self::option(value: $value, text: $texts[$index] ?? '', selected: $selected);
        }

        return $html;
    }

    /**
     * One option of htmlOptions(), followed by a line break as in Smarty.
     *
     * @param list<string>|null $selected the escaped values of the options
     *                                    to select
     */
    private static function option(mixed $value, mixed $text, ?array $selected): string
    {
        $value = self::escapeOptionText($value);

        return sprintf(
            "<option value=\"%s\"%s>%s</option>\n",
            $value,
            $selected !== null && in_array(needle: $value, haystack: $selected, strict: true)
                ? ' selected="selected"'
                : '',
            self::escapeOptionText($text)
        );
    }

    /**
     * Escapes like Smarty's html_options: a single quote is kept, and so
     * are the entities that the text already has.
     */
    private static function escapeOptionText(mixed $text): string
    {
        return htmlspecialchars(string: (string) $text, flags: ENT_COMPAT, encoding: 'UTF-8', double_encode: false);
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
     * Replaces the Smarty html_link plugin, SmartyPage::PrintLink(): a
     * link with the icon of a group of people.
     *
     * A Smarty plugin takes any extra parameter as an HTML attribute of the
     * link. Here a template passes those in $attributes.
     *
     * @param string $key the translation key of the text of the link
     * @param string $href the address. One that does not start with a
     *                     slash is relative to Web/
     * @param string|null $title the translation key of the title. Without
     *                           one the title is the text of the link
     * @param array<string, mixed> $attributes
     */
    private function htmlLink(string $key, string $href, ?string $title = null, array $attributes = []): string
    {
        $text = $this->resources->GetString($key);

        return sprintf(
            '<a href="%s" class="link-primary" title="%s" %s><i class="bi bi-people-fill me-1"></i>%s</a>',
            self::escapeOnce(str_starts_with(haystack: $href, needle: '/') ? $href : $this->rootPath . $href),
            self::escapeOnce($title === null ? $text : $this->resources->GetString($title)),
            self::buildAttributes($attributes),
            self::escapeOnce($text)
        );
    }

    /**
     * Replaces the Smarty add_querystring plugin,
     * SmartyPage::AddQueryString(): the address of the requested page with
     * one more parameter in its query string.
     *
     * The result is text. Twig escapes it, unlike Smarty, which writes the
     * address as it is.
     *
     * @param string $key the name of a QueryStringKeys constant, as in
     *                    'SHOW_FULL_WEEK'
     * @param string|int|null $value null is an empty value, as in Smarty
     * @throws InvalidArgumentException when $key is not such a name
     */
    private static function addQueryString(string $key, string|int|null $value): string
    {
        $constant = QueryStringKeys::class . '::' . $key;
        if (!defined($constant)) {
            throw new InvalidArgumentException(sprintf('"%s" is not the name of a query string key.', $key));
        }

        $url = new Url(ServiceLocator::GetServer()->GetUrl());
        $url->AddQueryString(name: constant($constant), value: $value);

        return $url->ToString();
    }

    /**
     * Replaces the Smarty resource_image plugin,
     * SmartyPage::GetResourceImage(): the address of an uploaded image of
     * a resource.
     *
     * Like the plugin it takes the configured image address as relative to
     * the address of the application unless it has "http://" in it.
     *
     * The result is text. Twig escapes it, unlike Smarty, which writes the
     * address as it is.
     *
     * @param string $image the file name of the image
     */
    private static function resourceImage(string $image): string
    {
        $config = Configuration::Instance();
        $imageUrl = (string) $config->GetKey(ConfigKeys::UPLOAD_IMAGE_URL);

        if (!str_contains(haystack: $imageUrl, needle: 'http://')) {
            $imageUrl = $config->GetScriptUrl() . '/' . $imageUrl;
        }

        return $imageUrl . '/' . $image;
    }

    /**
     * Replaces the Smarty fullname plugin, SmartyPage::DisplayFullName():
     * the name of a user in the configured format.
     *
     * Someone who is not an administrator gets the translation of
     * "Private" in place of the name when the application hides the
     * details of users.
     *
     * The name is escaped and keeps the entities it already has, because
     * a stored name is HTML-encoded when it was saved through a web form
     * and raw otherwise. The translation of "Private" is not escaped.
     *
     * Like the plugin it reads $ignorePrivacy and $csv as PHP's
     * FILTER_VALIDATE_BOOLEAN does: true, 1, "1", "true", "on" and "yes"
     * are true, and anything else is false. PHP itself would take "false"
     * for true.
     *
     * @param mixed $ignorePrivacy show the name even when the application
     *                             hides the details of users
     * @param mixed $csv return the name for a quoted field of a CSV file:
     *                   its quotes doubled and nothing escaped for HTML.
     *                   Only for a template that is not escaped
     */
    private function fullName(?string $first, ?string $last, mixed $ignorePrivacy = false, mixed $csv = false): string
    {
        $ignorePrivacy = filter_var(value: $ignorePrivacy, filter: FILTER_VALIDATE_BOOLEAN);
        $csv = filter_var(value: $csv, filter: FILTER_VALIDATE_BOOLEAN);

        $hideUserDetails = Configuration::Instance()->GetKey(
            configDef: ConfigKeys::PRIVACY_HIDE_USER_DETAILS,
            converter: new BooleanConverter()
        );

        if (!$ignorePrivacy && $hideUserDetails && !ServiceLocator::GetServer()->GetUserSession()->IsAdmin) {
            $private = $this->resources->GetString('Private');

            return $csv ? self::escapeCsv($private) : $private;
        }

        $fullName = (string) new FullName(firstName: $first, lastName: $last);

        return $csv ? self::escapeCsv($fullName) : self::escapeOnce($fullName);
    }

    /**
     * Replaces the Smarty escape_csv modifier, SmartyPage::EscapeCsv(). It
     * doubles the quotes of a value for a quoted field of a CSV file. The
     * template writes the quotes around the field.
     *
     * The result is not safe in HTML. The template of a CSV file switches
     * off the escaping of Twig with {% autoescape false %}.
     */
    private static function escapeCsv(mixed $value): string
    {
        return str_replace(search: '"', replace: '""', subject: (string) $value);
    }

    /**
     * Replaces the Smarty formatdate and format_date plugins,
     * SmartyPage::FormatDate(): a date as text, and nothing for no date.
     *
     * The result is not escaped, like the output of the Smarty plugin. It
     * is made of the format, which comes from the template or from the
     * translations, and of numbers and translated names.
     *
     * @param mixed $date a Date, or a string that Date::Parse() reads
     * @param string|null $timezone the timezone to show the date in.
     *                              Without one it is that of the date
     * @param string|null $format a PHP date format. It is used as it is:
     *                            the name of a day stays in English
     * @param string $key the key of a date format of the translations,
     *                    which is used when there is no $format. The name
     *                    of a day is translated
     */
    private function formatDate(
        mixed $date = null,
        ?string $timezone = null,
        ?string $format = null,
        string $key = self::DEFAULT_DATE_FORMAT_KEY
    ): string {
        if (empty($date)) {
            return '';
        }

        if (is_string($date)) {
            $date = Date::Parse($date);
        }

        if ($timezone !== null) {
            $date = $date->ToTimezone($timezone);
        }

        if ($format !== null) {
            return $date->Format($format);
        }

        $format = (string) $this->resources->GetDateFormat($key);
        $formatted = $date->Format($format);

        if (!str_contains(haystack: $format, needle: self::DAY_NAME_FORMAT)) {
            return $formatted;
        }

        return str_replace(
            search: $date->Format(self::DAY_NAME_FORMAT),
            replace: $this->resources->GetDays(self::FULL_DAY_NAMES)[$date->Weekday()],
            subject: $formatted
        );
    }

    /**
     * Replaces {Resources::GetInstance()->GetDateFormat('key')}: a PHP date
     * format of the translations, for a script that formats dates itself.
     * formatDate() is for a date that the template writes.
     *
     * The result is text. Twig escapes it for HTML, and a script needs
     * {{ date_pattern('schedule_daily')|escape_js }}.
     *
     * @param string $key the key of the date format. One that the
     *                    translations do not have gives "?"
     */
    private function datePattern(string $key): string
    {
        return (string) $this->resources->GetDateFormat($key);
    }

    /**
     * Replaces {ServiceLocator::GetServer()->GetUserSession()->UserId}: the
     * id of the user who requested the page, and 0 for someone who is not
     * logged in.
     *
     * A session that was created without an id has an empty string.
     */
    private static function currentUserId(): int|string
    {
        return ServiceLocator::GetServer()->GetUserSession()->UserId;
    }

    /**
     * Replaces the Smarty formatcurrency plugin,
     * SmartyPage::FormatCurrency(): an amount of money in the format of
     * the current language.
     *
     * The plugin can also do without PHP's intl extension. The
     * application requires the extension, and this function does not have
     * that.
     *
     * The result is text. Twig escapes it, unlike Smarty, which writes it
     * as it is.
     *
     * @param mixed $amount anything that is not a number is no amount
     * @param string|null $currency the ISO 4217 code of the currency.
     *                              Null is the default currency, as in
     *                              Smarty
     */
    private function formatCurrency(mixed $amount = null, ?string $currency = self::DEFAULT_CURRENCY): string
    {
        $formatter = new NumberFormatter(
            locale: $this->resources->CurrentLanguage,
            style: NumberFormatter::CURRENCY
        );

        return (string) $formatter->formatCurrency(
            amount: is_numeric($amount) ? (float) $amount : self::NO_AMOUNT,
            currency: $currency ?? self::DEFAULT_CURRENCY
        );
    }

    /**
     * Replaces the Smarty js_array plugin,
     * SmartyPage::CreateJavascriptArray(): a list of strings as a
     * JavaScript array, for a script in a page.
     *
     * The result is not escaped by Twig. The characters that could end the
     * script or an HTML attribute are written as \u escapes.
     *
     * @param array<mixed> $array the keys are not used
     */
    private static function jsArray(array $array): string
    {
        return json_encode(
            value: array_map(callback: strval(...), array: array_values($array)),
            flags: self::SCRIPT_JSON_FLAGS
        );
    }

    /**
     * Replaces the Smarty linebreak plugin, SmartyPage::LineBreak(): the
     * end of a line, for a template that has to be one line itself, as
     * those of the CSV files are.
     */
    private static function lineBreak(): string
    {
        return "\n";
    }

    /**
     * Replaces the Smarty flush plugin, SmartyPage::Flush(). It writes the
     * same comment into the page.
     *
     * Unlike the plugin it does not call PHP's flush(). The renderer
     * returns the page as one string, so there is no part of the page to
     * send at that point, and flush() would only send the HTTP headers
     * before the page is complete.
     */
    private static function flushMarker(): string
    {
        return '<!-- flushing -->';
    }

    /**
     * Replaces the Smarty jsfile plugin, SmartyPage::IncludeJavascriptFile():
     * the script element of a script of the application.
     *
     * @param string $src the path of the file below Web/scripts/
     */
    private function jsFile(string $src): string
    {
        return $this->scriptElement(path: self::SCRIPT_PATH . $src);
    }

    /**
     * Replaces the Smarty vendor_js plugin,
     * SmartyPage::IncludeVendorJavascriptFile(): the script element of a
     * bundled third-party script.
     *
     * @param string $src the path of the file below Web/assets/vendor/
     */
    private function vendorJs(string $src): string
    {
        return $this->scriptElement(path: self::VENDOR_PATH . $src);
    }

    /**
     * Replaces the Smarty cssfile plugin, SmartyPage::IncludeCssFile(): the
     * link element of a stylesheet of the application.
     *
     * @param string $src a file name, for a file in Web/css/, or a path
     *                    with a slash in it, which is relative to Web/
     */
    private function cssFile(string $src): string
    {
        return $this->stylesheetElement(
            path: str_contains(haystack: $src, needle: '/') ? $src : self::STYLESHEET_PATH . $src
        );
    }

    /**
     * Replaces the Smarty vendor_css plugin,
     * SmartyPage::IncludeVendorCssFile(): the link element of a bundled
     * third-party stylesheet.
     *
     * @param string $src the path of the file below Web/assets/vendor/
     */
    private function vendorCss(string $src): string
    {
        return $this->stylesheetElement(path: self::VENDOR_PATH . $src);
    }

    /**
     * The address ends with the version of the application, so that a
     * browser does not use the file that it cached from an earlier version.
     *
     * Unlike the Smarty plugins it escapes the address.
     *
     * @param string $path the path of the script, relative to Web/
     */
    private function scriptElement(string $path): string
    {
        return sprintf(
            '<script type="text/javascript" src="%s?v=%s"></script>',
            self::escapeOnce($this->rootPath . $path),
            Configuration::VERSION
        );
    }

    /**
     * See scriptElement() for the version and the escaping.
     *
     * @param string $path the path of the stylesheet, relative to Web/
     */
    private function stylesheetElement(string $path): string
    {
        return sprintf(
            "<link rel='stylesheet' type='text/css' href='%s?v=%s'/>",
            self::escapeOnce($this->rootPath . $path),
            Configuration::VERSION
        );
    }

    /**
     * Replaces the Smarty datatable plugin, SmartyPage::CreateDataTable():
     * the script that turns a table into a DataTable with buttons to copy,
     * export and print it. The server divides the rows into pages; see
     * pagination().
     *
     * The script has translations in it, which are written as they are,
     * like in Smarty: the translation files are trusted. The id of the
     * table is encoded for the script, unlike in Smarty.
     *
     * @param string $tableId the id of the table element
     * @param bool $responsive true to move the columns that do not fit the
     *                         screen into a row below. It needs the
     *                         Responsive library, which the header and the
     *                         script includes load when they get
     *                         Responsive=true
     */
    private function dataTable(string $tableId, bool $responsive = false): string
    {
        if ($tableId === self::REPORT_RESULTS_TABLE) {
            $pagination = '"paging": false,
                "lengthChange": false,
                "searching": false,
                "info": false,
                "ordering": false,';
        } else {
            $pagination = '"paging": false, "info": false,';
        }

        // The listHiddenNodes renderer moves the real cell nodes into the expanded child
        // row. The default renderer (listHidden) rebuilds them from the HTML captured when
        // the table was created, so inline editors (x-editable, popover editor, flatpickr)
        // lose their values, event handlers and state, and their ids get duplicated.
        // A header with the class dtr-no-title passes it to the child row item, whose
        // label datatable-responsive.js then hides.
        $responsiveOptions = $responsive
            ? '"responsive": { details: { renderer: DataTable.Responsive.renderer.listHiddenNodes() } },
                "columnDefs": [{ targets: "dtr-no-title", className: "dtr-no-title" }],'
            : '';

        $searchText = $this->resources->GetString('Filter');
        $noResultsFoundText = $this->resources->GetString('NoResultsFound');
        $copyText = $this->resources->GetString('Copy');
        $exportText = $this->resources->GetString('Export');
        $printText = $this->resources->GetString('Print');
        $showHideText = $this->resources->GetString('ShowHide');
        $infoText = $this->resources->GetString('Info');
        $lengthMenuText = $this->resources->GetString('LengthMenu');

        return '<script>
           var table =  new DataTable(' . self::tableSelector($tableId) . ', {
                "searching": false,
                "dom": \'<"d-flex justify-content-center flex-wrap"B><"d-flex justify-content-between flex-wrap mt-2"fil>rt<"d-flex justify-content-center"i><"d-flex justify-content-center"p><"clear">\',
                ' . $pagination . '
                ' . $responsiveOptions . '
                "language": {
                    search: "' . $searchText . '",
                    info: "' . $infoText . '",
                    infoEmpty: "' . $noResultsFoundText . '",
                    infoFiltered: "",
                    lengthMenu: "' . $lengthMenuText . '",
                    zeroRecords: "' . $noResultsFoundText . '",
                },
                "buttons": [
                    {
                        extend: "copyHtml5",
                        text: "<i class=\"bi bi-copy me-1\"></i><div class=\"d-none d-sm-inline-block\">' . $copyText . '</div>",
                    },
                    {
                        extend: "excelHtml5",
                        text: "<i class=\"bi bi-file-earmark-spreadsheet me-1\"></i><div class=\"d-none d-sm-inline-block\">' . $exportText . ' Excel</div>",
                    },
                    {
                        extend: "pdfHtml5",
                        text: "<i class=\"bi bi-filetype-pdf me-1\"></i><div class=\"d-none d-sm-inline-block\">' . $exportText . ' PDF</div>",
                    },
                    {
                        extend: "print",
                        text: "<i class=\"bi bi-printer me-1\"></i><div class=\"d-none d-sm-inline-block\">' . $printText . '</div>",
                    },
                    {
                        extend: "colvis",
                        text: "<i class=\"bi bi-list-check me-1\"></i><div class=\"d-none d-sm-inline-block\">' . $showHideText . '</div>",
                    }
                ],
                "initComplete": function(settings, json) {
                    $(".dt-buttons .btn-secondary").removeClass("btn-secondary").addClass("btn-primary");
                    $(".dt-buttons").addClass("btn-group-sm");
                    $(".buttons-collection").addClass("btn-sm");
                },
                "drawCallback": function (settings) {
                    if (typeof setUpEditables !== "undefined") {
                        setUpEditables();
                    }
                }
            });
        </script>
        ';
    }

    /**
     * Replaces the Smarty datatablefilter plugin,
     * SmartyPage::CreateDataTableFilter(): the script that turns a table
     * into a DataTable that the browser filters and sorts into pages.
     *
     * See dataTable() for what is escaped. The texts of "info" and
     * "infoEmpty" are those of the plugin.
     *
     * @param string $tableId the id of the table element
     */
    private function dataTableFilter(string $tableId): string
    {
        $searchText = $this->resources->GetString('Filter');
        $noResultsFoundText = $this->resources->GetString('NoResultsFound');
        $infoText = $this->resources->GetString('Info');
        $lengthMenuText = $this->resources->GetString('LengthMenu');

        return '<script>
           const tableFilter =  new DataTable(' . self::tableSelector($tableId) . ', {
                "dom": \'<"d-flex justify-content-between my-1"fl><t>t<"d-flex justify-content-center"i><"d-flex justify-content-center"p><"clear">\',
                "pageLength": ' . self::defaultPageSize() . ',
                "lengthMenu": ' . $this->lengthMenu() . ',
                language: {
                    search: "' . $searchText . '",
                    info: "' . $searchText . '",
                    infoEmpty: "' . $infoText . '",
                    infoFiltered: "",
                    lengthMenu: "' . $lengthMenuText . '",
                    zeroRecords: "' . $noResultsFoundText . '"
                },
                "drawCallback": function (settings) {
                    if (typeof setUpEditables !== "undefined") {
                        setUpEditables();
                    }
                }
            });
        </script>
        ';
    }

    /**
     * The CSS selector of a table as a JavaScript string, with its quotes.
     */
    private static function tableSelector(string $tableId): string
    {
        return json_encode(value: '#' . $tableId, flags: self::SCRIPT_JSON_FLAGS);
    }

    /**
     * Replaces SmartyPage::GetDefaultDataTablePageSize().
     */
    private static function defaultPageSize(): int
    {
        $pageSize = (int) Configuration::Instance()->GetKey(ConfigKeys::DEFAULT_PAGE_SIZE);

        return $pageSize > 0 ? $pageSize : self::DEFAULT_PAGE_SIZE;
    }

    /**
     * Replaces SmartyPage::BuildDataTableLengthMenu(): the page sizes of a
     * DataTable and their labels, as two JavaScript arrays in one. The
     * configured page size is one of them, and the last one shows all rows.
     */
    private function lengthMenu(): string
    {
        $pageSizes = self::PAGE_SIZES;
        $defaultPageSize = self::defaultPageSize();
        if (!in_array(needle: $defaultPageSize, haystack: $pageSizes, strict: true)) {
            $pageSizes[] = $defaultPageSize;
            sort($pageSizes);
        }

        $labels = array_map(callback: strval(...), array: $pageSizes);
        $labels[] = $this->resources->GetString('All');

        return sprintf(
            '[%s, %s]',
            json_encode(value: array_merge($pageSizes, [self::DATA_TABLE_ALL_ROWS]), flags: JSON_THROW_ON_ERROR),
            json_encode(value: $labels, flags: self::SCRIPT_JSON_FLAGS | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * Replaces the Smarty pagination plugin, SmartyPage::CreatePagination():
     * the count of the rows of a table that the server divides into pages,
     * and a link to each page.
     *
     * The translations are written as they are, like in Smarty.
     *
     * @param PageInfo|null $pageInfo nothing is written without one, or
     *                                for one without rows
     */
    private function pagination(?PageInfo $pageInfo): string
    {
        if ($pageInfo === null || empty($pageInfo->Total)) {
            return '';
        }

        $pageSize = (int) $pageInfo->PageSize;
        $currentPage = (int) $pageInfo->CurrentPage;
        $totalPages = (int) $pageInfo->TotalPages;

        $viewAll = $totalPages === self::FIRST_PAGE ? '' : self::pageLink(
            page: self::FIRST_PAGE,
            pageSize: PageInfo::All,
            text: $this->resources->GetString('ViewAll'),
            class: self::VIEW_ALL_LINK_CLASS
        );
        $count = sprintf(
            '<div class="pagination-rows text-center mt-2">%s: %d - %d (%d)<span>&nbsp;</span>%s</div>',
            $this->resources->GetString('Rows'),
            $pageInfo->ResultsStart,
            $pageInfo->ResultsEnd,
            $pageInfo->Total,
            $viewAll
        );

        $items = [
            self::pageItem(page: max(self::FIRST_PAGE, $currentPage - 1), pageSize: $pageSize, text: '&laquo;'),
        ];
        for ($page = self::FIRST_PAGE; $page <= $totalPages; $page++) {
            $items[] = self::pageItem(
                page: $page,
                pageSize: $pageSize,
                text: (string) $page,
                isCurrent: $page === $currentPage
            );
        }
        $items[] = self::pageItem(page: min($totalPages, $currentPage + 1), pageSize: $pageSize, text: '&raquo;');

        return $count . '<ul class="pagination justify-content-center flex-wrap">' . implode($items) . '</ul>';
    }

    /**
     * @param string $text HTML, which is not escaped
     */
    private static function pageItem(int $page, int $pageSize, string $text, bool $isCurrent = false): string
    {
        return sprintf(
            '<li class="%s">%s</li>',
            $isCurrent ? 'active page-item' : 'page-item',
            self::pageLink(page: $page, pageSize: $pageSize, text: $text)
        );
    }

    /**
     * Replaces SmartyPage::CreatePageLink(): a link to the requested page
     * with another page number and page size in its query string.
     *
     * @param string $text HTML, which is not escaped
     */
    private static function pageLink(
        int $page,
        int $pageSize,
        string $text,
        string $class = self::PAGE_LINK_CLASS
    ): string {
        $url = QueryStringReplacer::replace(
            url: ServiceLocator::GetServer()->GetUrl(),
            key: QueryStringKeys::PAGE,
            value: $page
        );
        $url = QueryStringReplacer::replace(url: $url, key: QueryStringKeys::PAGE_SIZE, value: $pageSize);

        return sprintf(
            '<a class="%s" href="%s" data-page="%d" data-page-size="%d">%s</a>',
            $class,
            htmlspecialchars(string: $url, flags: ENT_QUOTES | ENT_SUBSTITUTE, encoding: 'UTF-8'),
            $page,
            $pageSize,
            $text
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

    /**
     * Replaces Smarty's escape:'javascript'. It escapes a value for a
     * quoted string in a script element, as in
     * var name = '{{ name|escape_js }}';
     *
     * The result is the same as with Smarty, which the scripts of the
     * templates rely on. Twig's own e('js') writes most characters as
     * \uXXXX, also inside a URL.
     *
     * The result is not escaped for HTML, because a script element is not
     * decoded as HTML. In an HTML attribute, such as onclick, it has to be
     * escaped as well: {{ url|escape_js|e('html') }}.
     */
    private static function escapeJs(mixed $value): string
    {
        return strtr((string) $value, self::JAVASCRIPT_ESCAPES);
    }

    /**
     * Replaces Smarty's json_encode modifier: a value as JSON, for a script
     * element, as in var ids = {{ ids|json_encode }};
     *
     * The characters <, >, & and quotes in a string are written as \u
     * escapes. Smarty and Twig's own json_encode filter keep <!-- and
     * <script, which can stop the browser from seeing the end of the
     * script element. A script reads the same value.
     *
     * Bytes that are not valid UTF-8 are replaced. Smarty writes nothing
     * for a value that has them.
     *
     * A string in the result has double quotes around it. In an HTML
     * attribute it has to be escaped as well:
     * {{ value|json_encode|e('html') }}.
     */
    private static function jsonEncode(mixed $value): string
    {
        return json_encode(value: $value, flags: self::SCRIPT_JSON_FLAGS);
    }

    /**
     * Replaces Smarty's truncate modifier. A text that is longer than
     * $length characters is cut after the last whole word that fits. The
     * suffix counts towards the length.
     *
     * Smarty can also cut inside a word or in the middle of the text. No
     * template uses that, and this filter does not have it.
     */
    private static function truncate(
        mixed $text,
        int $length = self::DEFAULT_TRUNCATE_LENGTH,
        string $suffix = self::TRUNCATE_SUFFIX
    ): string {
        $text = (string) $text;
        if ($length === 0) {
            return '';
        }
        if (mb_strlen(string: $text, encoding: 'UTF-8') <= $length) {
            return $text;
        }

        $length -= min($length, mb_strlen(string: $suffix, encoding: 'UTF-8'));
        $start = mb_substr(string: $text, start: 0, length: $length + 1, encoding: 'UTF-8');
        $words = (string) preg_replace(pattern: self::LAST_WORD_PATTERN, replacement: '', subject: $start);

        return mb_substr(string: $words, start: 0, length: $length, encoding: 'UTF-8') . $suffix;
    }
}
