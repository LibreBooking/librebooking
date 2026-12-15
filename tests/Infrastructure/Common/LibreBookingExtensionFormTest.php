<?php

declare(strict_types=1);

require_once(__DIR__ . '/../../../lib/Common/namespace.php');

use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Error\RuntimeError;
use Twig\Loader\ArrayLoader;

/**
 * The form and validation functions of LibreBookingExtension. They read the
 * validators and the template variables of the renderer, the posted form
 * and the session, which LibreBookingExtensionTest does not set up.
 */
class LibreBookingExtensionFormTest extends TestBase
{
    private const TEMPLATE = 'template.twig';

    private const CSRF_TOKEN = 'token-of-the-session';

    private const FAILED_VALIDATOR = 'failed';

    private const PASSED_VALIDATOR = 'passed';

    private const VALIDATOR_MESSAGES = ['First message', 'Second <b>message</b>'];

    private const EMAIL_VARIABLE = 'Email';

    private const EMAIL = 'user@example.com';

    private const CAPTURED_MESSAGES = "{% set messages %}{{ validator(id: 'failed') }}{% endset %}";

    private const MESSAGE_ITEMS = '<li id="failed">First message</li><li id="failed">Second <b>message</b></li>';

    private const FORM_KEY_VALUE_PATTERN = '/^[A-Za-z0-9_]+$/';

    private TwigRenderer $renderer;

    private SmartyPage $page;

    public function setUp(): void
    {
        parent::setUp();

        $this->fakeUser->CSRFToken = self::CSRF_TOKEN;

        $this->renderer = new TwigRenderer();
        $this->renderer->assign(name: self::EMAIL_VARIABLE, value: self::EMAIL);
        $this->registerValidators(validators: $this->renderer->validators());

        $this->page = new SmartyPage();
        $this->page->assign(tpl_var: self::EMAIL_VARIABLE, value: self::EMAIL);
        $this->registerValidators(validators: $this->page->Validators);
    }

    /**
     * @param array<string, mixed> $smartyParams
     */
    #[DataProvider('formFunctions')]
    public function testFormFunctionHasTheHtmlOfTheSmartyPlugin(
        string $source,
        string $smartyMethod,
        array $smartyParams,
        string $expected
    ): void {
        $html = $this->render(source: $source);

        $this->assertSame($expected, $html);
        $this->assertSame($this->smartyPluginOutput(method: $smartyMethod, params: $smartyParams), $html);
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>, string}>
     */
    public static function formFunctions(): array
    {
        return [
            'validator that failed, with a key' => [
                "{{ validator(id: 'failed', key: 'ValidEmailRequired') }}",
                'Validator',
                ['id' => 'failed', 'key' => 'ValidEmailRequired'],
                '<li>ValidEmailRequired</li>',
            ],
            'validator that failed, with positional arguments' => [
                "{{ validator('failed', 'ValidEmailRequired') }}",
                'Validator',
                ['id' => 'failed', 'key' => 'ValidEmailRequired'],
                '<li>ValidEmailRequired</li>',
            ],
            'validator that failed, without a key' => [
                "{{ validator(id: 'failed') }}",
                'Validator',
                ['id' => 'failed'],
                self::MESSAGE_ITEMS,
            ],
            'validator that failed, with an empty key' => [
                "{{ validator(id: 'failed', key: '') }}",
                'Validator',
                ['id' => 'failed', 'key' => ''],
                self::MESSAGE_ITEMS,
            ],
            'validator that passed' => [
                "{{ validator(id: 'passed', key: 'ValidEmailRequired') }}",
                'Validator',
                ['id' => 'passed', 'key' => 'ValidEmailRequired'],
                '',
            ],
            'validator that the page does not have' => [
                "{{ validator(id: 'unknown', key: 'ValidEmailRequired') }}",
                'Validator',
                ['id' => 'unknown', 'key' => 'ValidEmailRequired'],
                '',
            ],
            'async_validator without a key' => [
                "{{ async_validator(id: 'emailformat') }}",
                'AsyncValidator',
                ['id' => 'emailformat'],
                '<li class="asyncValidation" id="emailformat"></li>',
            ],
            'async_validator with an empty key' => [
                "{{ async_validator(id: 'emailformat', key: '') }}",
                'AsyncValidator',
                ['id' => 'emailformat', 'key' => ''],
                '<li class="asyncValidation" id="emailformat"></li>',
            ],
            'async_validator with a key' => [
                "{{ async_validator(id: 'emailformat', key: 'ValidEmailRequired') }}",
                'AsyncValidator',
                ['id' => 'emailformat', 'key' => 'ValidEmailRequired'],
                '<li class="asyncValidation" id="emailformat">ValidEmailRequired</li>',
            ],
            'textbox with a name only' => [
                "{{ textbox(name: 'ATTRIBUTE_LABEL') }}",
                'Textbox',
                ['name' => 'ATTRIBUTE_LABEL'],
                '<input type="text" name="ATTRIBUTE_LABEL" id="ATTRIBUTE_LABEL" value=""'
                    . ' class="form-control form-control-sm"  />',
            ],
            'textbox with a name in lower case' => [
                "{{ textbox(name: 'first_name') }}",
                'Textbox',
                ['name' => 'first_name'],
                '<input type="text" name="fname" id="fname" value="" class="form-control form-control-sm"  />',
            ],
            'textbox with a class and an id' => [
                "{{ textbox(name: 'ATTRIBUTE_LABEL', class: 'required has-feedback', id: 'editAttributeLabel') }}",
                'Textbox',
                ['name' => 'ATTRIBUTE_LABEL', 'class' => 'required has-feedback', 'id' => 'editAttributeLabel'],
                '<input type="text" name="ATTRIBUTE_LABEL" id="editAttributeLabel" value=""'
                    . ' class="required has-feedback form-control form-control-sm"  />',
            ],
            'textbox with the value of a template variable' => [
                "{{ textbox(name: 'EMAIL', type: 'email', class: 'input', value: 'Email', required: true) }}",
                'Textbox',
                ['name' => 'EMAIL', 'type' => 'email', 'class' => 'input', 'value' => 'Email', 'required' => true],
                '<input type="email" name="email" id="email" value="user@example.com" required="required" '
                    . ' class="input form-control form-control-sm"  />',
            ],
            'textbox with a template variable that is not set' => [
                "{{ textbox(name: 'LOGIN', value: 'Login') }}",
                'Textbox',
                ['name' => 'LOGIN', 'value' => 'Login'],
                '<input type="text" name="login" id="login" value="" class="form-control form-control-sm"  />',
            ],
            'textbox with required as a string' => [
                "{{ textbox(type: 'password', name: 'PASSWORD', class: 'required', required: 'required', value: '') }}",
                'Textbox',
                [
                    'type' => 'password',
                    'name' => 'PASSWORD',
                    'class' => 'required',
                    'required' => 'required',
                    'value' => '',
                ],
                '<input type="password" name="password" id="password" value="" required="required" '
                    . ' class="required form-control form-control-sm"  />',
            ],
            'textbox with required false' => [
                "{{ textbox(name: 'EMAIL', required: false) }}",
                'Textbox',
                ['name' => 'EMAIL', 'required' => false],
                '<input type="text" name="email" id="email" value="" class="form-control form-control-sm"  />',
            ],
            'textbox with a type in upper case' => [
                "{{ textbox(name: 'PASSWORD', type: 'PASSWORD') }}",
                'Textbox',
                ['name' => 'PASSWORD', 'type' => 'PASSWORD'],
                '<input type="password" name="password" id="password" value=""'
                    . ' class="form-control form-control-sm"  />',
            ],
            'textbox with attributes after a class' => [
                "{{ textbox(type: 'password', name: 'INSTALL_PASSWORD', class: 'textbox', attributes: {size: '20'}) }}",
                'Textbox',
                ['type' => 'password', 'name' => 'INSTALL_PASSWORD', 'class' => 'textbox', 'size' => '20'],
                '<input type="password" name="install_password" id="install_password" value=""'
                    . ' class="textbox form-control form-control-sm" size="20"  />',
            ],
            'textbox with attributes and no class' => [
                "{{ textbox(name: 'INSTALL_DB_USER', id: 'dbUser', attributes: {size: '20', tabindex: '10'}) }}",
                'Textbox',
                ['name' => 'INSTALL_DB_USER', 'id' => 'dbUser', 'size' => '20', 'tabindex' => '10'],
                '<input type="text" name="install_db_user" id="dbUser" value=""'
                    . ' size="20" tabindex="10" class="form-control form-control-sm"  />',
            ],
            'textbox with an attribute that needs escaping' => [
                "{{ textbox(name: 'EMAIL', attributes: {'data-bv-notempty-message': 'a \"b\" &amp; <c>'}) }}",
                'Textbox',
                ['name' => 'EMAIL', 'data-bv-notempty-message' => 'a "b" &amp; <c>'],
                '<input type="text" name="email" id="email" value=""'
                    . ' data-bv-notempty-message="a &quot;b&quot; &amp; &lt;c&gt;"'
                    . ' class="form-control form-control-sm"  />',
            ],
            'textbox with a placeholder' => [
                "{{ textbox(name: 'EMAIL', class: 'input', placeholderkey: 'Email', attributes: {size: '20'}) }}",
                'Textbox',
                ['name' => 'EMAIL', 'class' => 'input', 'placeholderkey' => 'Email', 'size' => '20'],
                '<input type="text" name="email" id="email" value=""'
                    . ' class="input form-control form-control-sm" size="20" placeholder="Email"  />',
            ],
            'setfocus' => [
                "{{ setfocus(key: 'CURRENT_PASSWORD') }}",
                'SetFocus',
                ['key' => 'CURRENT_PASSWORD'],
                '<script type="text/javascript">document.getElementById(\'currentPassword\').focus();</script>',
            ],
            'setfocus with a positional argument' => [
                "{{ setfocus('EMAIL') }}",
                'SetFocus',
                ['key' => 'EMAIL'],
                '<script type="text/javascript">document.getElementById(\'email\').focus();</script>',
            ],
            'formname' => [
                "{{ formname(key: 'RESERVATION_TITLE') }}",
                'GetFormName',
                ['key' => 'RESERVATION_TITLE'],
                "name='reservationTitle'",
            ],
            'formname with a positional argument' => [
                "{{ formname('EMAIL') }}",
                'GetFormName',
                ['key' => 'EMAIL'],
                "name='email'",
            ],
            'formname with a key in lower case' => [
                "{{ formname('first_name') }}",
                'GetFormName',
                ['key' => 'first_name'],
                "name='fname'",
            ],
            'formname of a field that is posted as a list' => [
                "{{ formname(key: 'RESOURCE_ID', multi: true) }}",
                'GetFormName',
                ['key' => 'RESOURCE_ID', 'multi' => true],
                "name='resourceId[]'",
            ],
            'csrf_token' => [
                '{{ csrf_token() }}',
                'CSRFToken',
                [],
                '<input type="hidden" id="csrf_token" name="CSRF_TOKEN" value="token-of-the-session"/>',
            ],
        ];
    }

    #[DataProvider('selectedOptions')]
    public function testObjectHtmlOptionsHasTheHtmlOfTheSmartyPlugin(mixed $selected, string $expected): void
    {
        $options = [
            self::option(id: 0, name: 'None'),
            self::option(id: 2, name: 'Tom & Jerry <b>'),
            self::option(id: 'a"b', name: 'Stored &amp; encoded'),
        ];

        $html = $this->render(
            source: "{{ object_html_options(options: options, key: 'GetId', label: 'GetName', selected: selected) }}",
            context: ['options' => $options, 'selected' => $selected]
        );

        $this->assertSame($expected, $html);
        $this->assertSame(
            $this->smartyPluginOutput(
                method: 'ObjectHtmlOptions',
                params: ['options' => $options, 'key' => 'GetId', 'label' => 'GetName', 'selected' => $selected]
            ),
            $html
        );
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function selectedOptions(): array
    {
        $none = '<option label="None" value="0"%s>None</option>';
        $tomAndJerry = '<option label="Tom &amp; Jerry &lt;b&gt;" value="2"%s>Tom &amp; Jerry &lt;b&gt;</option>';
        $stored = '<option label="Stored &amp; encoded" value="a&quot;b"%s>Stored &amp; encoded</option>';
        $isSelected = ' selected="selected"';

        return [
            'an id' => [
                2,
                sprintf($none, '') . sprintf($tomAndJerry, $isSelected) . sprintf($stored, ''),
            ],
            'an id as a string' => [
                '2',
                sprintf($none, '') . sprintf($tomAndJerry, $isSelected) . sprintf($stored, ''),
            ],
            'a string that needs escaping' => [
                'a"b',
                sprintf($none, '') . sprintf($tomAndJerry, '') . sprintf($stored, $isSelected),
            ],
            'zero' => [
                0,
                sprintf($none, $isSelected) . sprintf($tomAndJerry, '') . sprintf($stored, ''),
            ],
            'an empty string' => [
                '',
                sprintf($none, '') . sprintf($tomAndJerry, '') . sprintf($stored, ''),
            ],
            'null selects nothing, and not the option with the value 0' => [
                null,
                sprintf($none, '') . sprintf($tomAndJerry, '') . sprintf($stored, ''),
            ],
        ];
    }

    public function testObjectHtmlOptionsWithoutSelectedSelectsNothing(): void
    {
        $options = [self::option(id: 1, name: 'One'), self::option(id: 2, name: 'Two')];

        $html = $this->render(
            source: "{{ object_html_options(options: options, label: 'GetName', key: 'GetId') }}",
            context: ['options' => $options]
        );

        $this->assertSame(
            '<option label="One" value="1">One</option><option label="Two" value="2">Two</option>',
            $html
        );
        $this->assertSame(
            $this->smartyPluginOutput(
                method: 'ObjectHtmlOptions',
                params: ['options' => $options, 'label' => 'GetName', 'key' => 'GetId']
            ),
            $html
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    #[DataProvider('optionLists')]
    public function testHtmlOptionsHasTheHtmlOfSmarty(
        string $source,
        string $smartySource,
        array $context,
        string $expected
    ): void {
        $this->assertSame($expected, $this->render(source: $source, context: $context));
        $this->assertSame($expected, $this->smartyTemplateOutput(source: $smartySource, context: $context));
    }

    /**
     * @return array<string, array{string, string, array<string, mixed>, string}>
     */
    public static function optionLists(): array
    {
        $choices = ['' => 'All', 'yes' => 'Yes', 'no' => 'No'];
        $values = ['UTC', 'Europe/Paris'];
        $output = ['Universal', 'Paris'];

        $optionsAndSelected = '{{ html_options(options: options, selected: selected) }}';
        $smartyOptionsAndSelected = '{html_options options=$options selected=$selected}';
        $valuesAndSelected = '{{ html_options(values: values, output: output, selected: selected) }}';
        $smartyValuesAndSelected = '{html_options values=$values output=$output selected=$selected}';

        return [
            'options with a selected value' => [
                $optionsAndSelected,
                $smartyOptionsAndSelected,
                ['options' => $choices, 'selected' => 'no'],
                "<option value=\"\">All</option>\n"
                . "<option value=\"yes\">Yes</option>\n"
                . "<option value=\"no\" selected=\"selected\">No</option>\n",
            ],
            'options without selected select nothing' => [
                '{{ html_options(options: options) }}',
                '{html_options options=$options}',
                ['options' => $choices],
                "<option value=\"\">All</option>\n"
                . "<option value=\"yes\">Yes</option>\n"
                . "<option value=\"no\">No</option>\n",
            ],
            'a selected null selects the option with an empty value' => [
                $optionsAndSelected,
                $smartyOptionsAndSelected,
                ['options' => $choices, 'selected' => null],
                "<option value=\"\" selected=\"selected\">All</option>\n"
                . "<option value=\"yes\">Yes</option>\n"
                . "<option value=\"no\">No</option>\n",
            ],
            'a selected value that no option has' => [
                $optionsAndSelected,
                $smartyOptionsAndSelected,
                ['options' => $choices, 'selected' => 'maybe'],
                "<option value=\"\">All</option>\n"
                . "<option value=\"yes\">Yes</option>\n"
                . "<option value=\"no\">No</option>\n",
            ],
            'numbers as values, selected as a number' => [
                $optionsAndSelected,
                $smartyOptionsAndSelected,
                ['options' => [0 => 'None', 15 => 'Fifteen'], 'selected' => 15],
                "<option value=\"0\">None</option>\n<option value=\"15\" selected=\"selected\">Fifteen</option>\n",
            ],
            'numbers as values, selected as a string' => [
                $optionsAndSelected,
                $smartyOptionsAndSelected,
                ['options' => [0 => 'None', 15 => 'Fifteen'], 'selected' => '0'],
                "<option value=\"0\" selected=\"selected\">None</option>\n<option value=\"15\">Fifteen</option>\n",
            ],
            'an empty selected value does not select the value 0' => [
                $optionsAndSelected,
                $smartyOptionsAndSelected,
                ['options' => [0 => 'None', 15 => 'Fifteen'], 'selected' => ''],
                "<option value=\"0\">None</option>\n<option value=\"15\">Fifteen</option>\n",
            ],
            'a list of selected values' => [
                $optionsAndSelected,
                $smartyOptionsAndSelected,
                ['options' => $choices, 'selected' => ['yes', 'no']],
                "<option value=\"\">All</option>\n"
                . "<option value=\"yes\" selected=\"selected\">Yes</option>\n"
                . "<option value=\"no\" selected=\"selected\">No</option>\n",
            ],
            'values and output with a selected value' => [
                $valuesAndSelected,
                $smartyValuesAndSelected,
                ['values' => $values, 'output' => $output, 'selected' => 'Europe/Paris'],
                "<option value=\"UTC\">Universal</option>\n"
                . "<option value=\"Europe/Paris\" selected=\"selected\">Paris</option>\n",
            ],
            'values and output without selected' => [
                '{{ html_options(values: values, output: output) }}',
                '{html_options values=$values output=$output}',
                ['values' => $values, 'output' => $output],
                "<option value=\"UTC\">Universal</option>\n<option value=\"Europe/Paris\">Paris</option>\n",
            ],
            'values and output with other keys are matched by position' => [
                '{{ html_options(values: values, output: output) }}',
                '{html_options values=$values output=$output}',
                ['values' => ['a' => 'UTC', 'b' => 'Europe/Paris'], 'output' => [5 => 'Universal', 9 => 'Paris']],
                "<option value=\"UTC\">Universal</option>\n<option value=\"Europe/Paris\">Paris</option>\n",
            ],
            'a value without output has no text' => [
                '{{ html_options(values: values, output: output) }}',
                '{html_options values=$values output=$output}',
                ['values' => $values, 'output' => ['Universal']],
                "<option value=\"UTC\">Universal</option>\n<option value=\"Europe/Paris\"></option>\n",
            ],
            'options are used when values are given too' => [
                '{{ html_options(values: values, output: output, options: options) }}',
                '{html_options values=$values output=$output options=$options}',
                ['values' => $values, 'output' => $output, 'options' => ['yes' => 'Yes']],
                "<option value=\"yes\">Yes</option>\n",
            ],
            'values and texts that need escaping, and entities they already have' => [
                $optionsAndSelected,
                $smartyOptionsAndSelected,
                [
                    'options' => ['a&b"c' => 'Tom & Jerry <b>', "it's" => "It's &amp; \"that\""],
                    'selected' => 'a&b"c',
                ],
                "<option value=\"a&amp;b&quot;c\" selected=\"selected\">Tom &amp; Jerry &lt;b&gt;</option>\n"
                . "<option value=\"it's\">It's &amp; &quot;that&quot;</option>\n",
            ],
            'an empty list' => [
                $optionsAndSelected,
                $smartyOptionsAndSelected,
                ['options' => [], 'selected' => 'yes'],
                '',
            ],
            'no list' => [
                '{{ html_options(selected: selected) }}',
                '{html_options selected=$selected}',
                ['selected' => 'yes'],
                '',
            ],
        ];
    }

    #[DataProvider('unknownHtmlOptionsArguments')]
    public function testHtmlOptionsWithAnotherArgumentIsAnError(string $source, string $name): void
    {
        try {
            $this->render(source: $source, context: ['options' => ['yes' => 'Yes']]);
            $this->fail('The template was rendered.');
        } catch (RuntimeError $error) {
            $cause = $error->getPrevious();

            $this->assertInstanceOf(InvalidArgumentException::class, $cause);
            $this->assertSame(
                sprintf('html_options does not have the argument "%s".', $name),
                $cause->getMessage()
            );
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unknownHtmlOptionsArguments(): array
    {
        return [
            'the name of the select element, which Smarty has' => [
                "{{ html_options(options: options, name: 'approval') }}",
                'name',
            ],
            'an argument without a name' => ['{{ html_options(options) }}', '0'],
        ];
    }

    /**
     * @param array<string, string> $smartyParams
     */
    #[DataProvider('validationGroupClasses')]
    public function testValidationGroupHasTheHtmlOfTheSmartyBlock(
        string $call,
        array $smartyParams,
        string $class
    ): void {
        $html = $this->render(source: self::CAPTURED_MESSAGES . '{{ ' . $call . ' }}');

        $expected = '<div class="' . $class . ' d-flex align-items-center">' . "\n"
            . '                    <i class="bi bi-exclamation-triangle-fill fs-2 me-3"></i>' . "\n"
            . '                    <div class="error-list">' . "\n"
            . '                        <ul class="list-unstyled">' . self::MESSAGE_ITEMS . '</ul>' . "\n"
            . '                    </div>' . "\n"
            . '                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"'
            . ' aria-label="Close"></button>' . "\n"
            . '                </div>';

        $this->assertSame($expected, $html);
        $this->assertSame(
            $this->smartyValidationGroupOutput(params: $smartyParams, content: self::MESSAGE_ITEMS),
            $html
        );
    }

    /**
     * @return array<string, array{string, array<string, string>, string}>
     */
    public static function validationGroupClasses(): array
    {
        return [
            'no class' => ['validation_group(messages)', [], 'error'],
            'a named class' => [
                "validation_group(messages, class: 'alert alert-danger')",
                ['class' => 'alert alert-danger'],
                'alert alert-danger',
            ],
            'a positional class' => [
                "validation_group(messages, 'alert alert-danger')",
                ['class' => 'alert alert-danger'],
                'alert alert-danger',
            ],
        ];
    }

    #[DataProvider('contentsWithoutMessages')]
    public function testValidationGroupWithoutMessagesIsEmpty(string $capture, string $smartyContent): void
    {
        $html = $this->render(source: $capture . "{{ validation_group(messages, 'alert alert-danger') }}");

        $this->assertSame('', $html);
        $this->assertSame(
            $this->smartyValidationGroupOutput(params: ['class' => 'alert alert-danger'], content: $smartyContent),
            $html
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function contentsWithoutMessages(): array
    {
        return [
            'validators that passed' => [
                "{% set messages %}\n    {{ validator(id: 'passed') }}\n{% endset %}",
                "\n    \n",
            ],
            'nothing' => ['{% set messages %}{% endset %}', ''],
            'an empty string' => ["{% set messages = '' %}", ''],
        ];
    }

    /**
     * Only what a set block captured is HTML.
     */
    public function testValidationGroupEscapesContentThatIsNotCaptured(): void
    {
        $html = $this->render(source: "{{ validation_group('<li>text</li>') }}");

        $this->assertStringContainsString(
            '<ul class="list-unstyled">&lt;li&gt;text&lt;/li&gt;</ul>',
            $html
        );
    }

    public function testValidationGroupEscapesItsClass(): void
    {
        $html = $this->render(
            source: self::CAPTURED_MESSAGES . '{{ validation_group(messages, class: value) }}',
            context: ['value' => '"<']
        );

        $this->assertStringStartsWith('<div class="&quot;&lt; d-flex align-items-center">', $html);
    }

    public function testValidatorEscapesItsId(): void
    {
        $this->renderer->validators()->Register(
            id: '"<',
            validator: self::failedValidator(messages: ['Message'])
        );

        $this->assertSame(
            '<li id="&quot;&lt;">Message</li>',
            $this->render(source: '{{ validator(id: value) }}', context: ['value' => '"<'])
        );
    }

    public function testAsyncValidatorEscapesItsId(): void
    {
        $this->assertSame(
            '<li class="asyncValidation" id="&quot;&lt;"></li>',
            $this->render(source: '{{ async_validator(id: value) }}', context: ['value' => '"<'])
        );
    }

    public function testCsrfTokenEscapesTheToken(): void
    {
        $this->fakeUser->CSRFToken = '"<';

        $this->assertSame(
            '<input type="hidden" id="csrf_token" name="CSRF_TOKEN" value="&quot;&lt;"/>',
            $this->render(source: '{{ csrf_token() }}')
        );
    }

    /**
     * A stored value is HTML-encoded when it was saved through a web form
     * and raw otherwise.
     */
    public function testTextboxEscapesItsValueAndKeepsTheEntitiesItHas(): void
    {
        $value = '"<b>" &amp; &lt;i&gt;';
        $this->renderer->assign(name: self::EMAIL_VARIABLE, value: $value);
        $this->page->assign(tpl_var: self::EMAIL_VARIABLE, value: $value);

        $html = $this->render(source: "{{ textbox(name: 'EMAIL', value: 'Email') }}");

        $this->assertSame(
            '<input type="text" name="email" id="email" value="&quot;&lt;b&gt;&quot; &amp; &lt;i&gt;"'
                . ' class="form-control form-control-sm"  />',
            $html
        );
        $this->assertSame(
            $this->smartyPluginOutput(method: 'Textbox', params: ['name' => 'EMAIL', 'value' => 'Email']),
            $html
        );
    }

    public function testTextboxShowsThePostedValueInPlaceOfTheTemplateVariable(): void
    {
        $this->fakeServer->SetForm(name: FormKeys::EMAIL, value: 'posted@example.com');

        $html = $this->render(
            source: "{{ textbox(name: 'EMAIL', value: 'Email') }}",
            context: [self::EMAIL_VARIABLE => 'rendered@example.com']
        );

        $this->assertSame(
            '<input type="text" name="email" id="email" value="posted@example.com"'
                . ' class="form-control form-control-sm"  />',
            $html
        );
        $this->assertSame(
            $this->smartyPluginOutput(method: 'Textbox', params: ['name' => 'EMAIL', 'value' => 'Email']),
            $html
        );
    }

    /**
     * Unlike the Smarty plugin, which writes a posted password back into
     * the page.
     */
    #[DataProvider('passwordTypes')]
    public function testTextboxOfTheTypePasswordNeverShowsAValue(string $type): void
    {
        $this->fakeServer->SetForm(name: FormKeys::PASSWORD, value: 'posted-password');

        $html = $this->render(
            source: "{{ textbox(name: 'PASSWORD', type: type, value: 'Password') }}",
            context: ['type' => $type, 'Password' => 'password-of-the-template']
        );

        $this->assertSame(
            '<input type="password" name="password" id="password" value=""'
                . ' class="form-control form-control-sm"  />',
            $html
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function passwordTypes(): array
    {
        return [
            'lower case' => ['password'],
            'upper case' => ['PASSWORD'],
        ];
    }

    /**
     * Like the Smarty plugin, which takes "0" as no value.
     */
    public function testTextboxWithAPostedZeroShowsTheTemplateVariable(): void
    {
        $this->fakeServer->SetForm(name: FormKeys::EMAIL, value: '0');

        $html = $this->render(source: "{{ textbox(name: 'EMAIL', value: 'Email') }}");

        $this->assertSame(
            '<input type="text" name="email" id="email" value="user@example.com"'
                . ' class="form-control form-control-sm"  />',
            $html
        );
        $this->assertSame(
            $this->smartyPluginOutput(method: 'Textbox', params: ['name' => 'EMAIL', 'value' => 'Email']),
            $html
        );
    }

    public function testTextboxTrimsItsValue(): void
    {
        $html = $this->render(
            source: "{{ textbox(name: 'EMAIL', value: 'Email') }}",
            context: [self::EMAIL_VARIABLE => "  spaced@example.com \n"]
        );

        $this->assertSame(
            '<input type="text" name="email" id="email" value="spaced@example.com"'
                . ' class="form-control form-control-sm"  />',
            $html
        );
    }

    public function testTextboxShowsAVariableThatIsOnlyGivenToRender(): void
    {
        $html = $this->render(
            source: "{{ textbox(name: 'LOGIN', value: 'Login') }}",
            context: ['Login' => 'rendered-login']
        );

        $this->assertSame(
            '<input type="text" name="login" id="login" value="rendered-login"'
                . ' class="form-control form-control-sm"  />',
            $html
        );
    }

    public function testTextboxShowsAVariableGivenToRenderInPlaceOfAnAssignedOne(): void
    {
        $html = $this->render(
            source: "{{ textbox(name: 'EMAIL', value: 'Email') }}",
            context: [self::EMAIL_VARIABLE => 'rendered@example.com']
        );

        $this->assertSame(
            '<input type="text" name="email" id="email" value="rendered@example.com"'
                . ' class="form-control form-control-sm"  />',
            $html
        );
    }

    public function testTextboxDoesNotChangeTheAssignedVariables(): void
    {
        $this->render(
            source: "{{ textbox(name: 'EMAIL', value: 'Email') }}{{ textbox(name: 'LOGIN', value: 'Login') }}",
            context: [self::EMAIL_VARIABLE => 'rendered@example.com', 'Login' => 'rendered-login']
        );

        $this->assertSame([self::EMAIL_VARIABLE => self::EMAIL], $this->renderer->getTemplateVars());
        $this->assertSame(
            '<input type="text" name="email" id="email" value="user@example.com"'
                . ' class="form-control form-control-sm"  />',
            $this->render(source: "{{ textbox(name: 'EMAIL', value: 'Email') }}")
        );
    }

    public function testTextboxInAControlTemplateShowsAVariableOfTheControl(): void
    {
        $this->assertSame(
            '<input type="text" name="login" id="login" value="control-login"'
                . ' class="form-control form-control-sm"  />',
            $this->renderControl(
                source: "{{ textbox(name: 'LOGIN', value: 'Login') }}",
                vars: ['Login' => 'control-login']
            )
        );
    }

    /**
     * A control template does not see the variables of the page.
     */
    public function testTextboxInAControlTemplateDoesNotShowAnAssignedVariable(): void
    {
        $this->assertSame(
            '<input type="text" name="email" id="email" value="" class="form-control form-control-sm"  />',
            $this->renderControl(source: "{{ textbox(name: 'EMAIL', value: 'Email') }}", vars: [])
        );
    }

    public function testTextboxShowsNothingForAVariableThatIsNotText(): void
    {
        $html = $this->render(
            source: "{{ textbox(name: 'EMAIL', value: 'Email') }}",
            context: [self::EMAIL_VARIABLE => ['a list']]
        );

        $this->assertSame(
            '<input type="text" name="email" id="email" value="" class="form-control form-control-sm"  />',
            $html
        );
    }

    /**
     * Smarty writes the brackets whenever the template has the parameter.
     */
    public function testFormNameWithMultiFalseIsNotAList(): void
    {
        $this->assertSame("name='resourceId'", $this->render(source: "{{ formname('RESOURCE_ID', multi: false) }}"));
    }

    /**
     * A name has to be the name of a constant of FormKeys. Anything else,
     * such as an expression or the name of a method, is not evaluated.
     */
    #[DataProvider('namesThatAreNotFormKeys')]
    public function testFunctionWithANameThatIsNotAFormKeyIsAnError(string $function, string $name): void
    {
        try {
            $this->render(source: '{{ ' . $function . ' }}', context: ['name' => $name]);
            $this->fail('The template was rendered.');
        } catch (RuntimeError $error) {
            $cause = $error->getPrevious();

            $this->assertInstanceOf(InvalidArgumentException::class, $cause);
            $this->assertSame(sprintf('"%s" is not the name of a form key.', $name), $cause->getMessage());
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function namesThatAreNotFormKeys(): array
    {
        $cases = [];
        foreach (['formname(key: name)', 'setfocus(key: name)', 'textbox(name: name)'] as $function) {
            foreach (['NO_SUCH_KEY', '', 'class', 'Evaluate', "EMAIL . 'x'"] as $name) {
                $cases[sprintf('%s with "%s"', $function, $name)] = [$function, $name];
            }
        }

        return $cases;
    }

    /**
     * The functions write the name of a form field into HTML and into a
     * script without escaping it.
     */
    public function testNoFormKeyNeedsEscaping(): void
    {
        $formKeys = (new ReflectionClass(objectOrClass: FormKeys::class))->getConstants();

        $this->assertNotEmpty($formKeys);
        foreach ($formKeys as $name => $value) {
            $this->assertMatchesRegularExpression(self::FORM_KEY_VALUE_PATTERN, $value, $name);
        }
    }

    private function registerValidators(PageValidators $validators): void
    {
        $validators->Register(
            id: self::FAILED_VALIDATOR,
            validator: self::failedValidator(messages: self::VALIDATOR_MESSAGES)
        );
        $validators->Register(id: self::PASSED_VALIDATOR, validator: new NullValidator());
    }

    /**
     * @param string[] $messages
     */
    private static function failedValidator(array $messages): IValidator
    {
        return new class ($messages) extends ValidatorBase {
            /**
             * @param string[] $messages
             */
            public function __construct(array $messages)
            {
                $this->isValid = false;
                foreach ($messages as $message) {
                    $this->AddMessage($message);
                }
            }

            public function Validate()
            {
            }
        };
    }

    /**
     * An object like those that the pages give to object_html_options.
     */
    private static function option(int|string $id, string $name): object
    {
        return new class (id: $id, name: $name) {
            public function __construct(private int|string $id, private string $name)
            {
            }

            public function GetId(): int|string
            {
                return $this->id;
            }

            public function GetName(): string
            {
                return $this->name;
            }
        };
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $source, array $context = []): string
    {
        $this->renderer->environment()->setLoader(
            loader: new ArrayLoader(templates: [self::TEMPLATE => $source])
        );

        return $this->renderer->render(templateName: self::TEMPLATE, vars: $context);
    }

    /**
     * @param array<string, mixed> $vars
     */
    private function renderControl(string $source, array $vars): string
    {
        $this->renderer->environment()->setLoader(
            loader: new ArrayLoader(templates: [self::TEMPLATE => $source])
        );

        return $this->renderer->renderControlTemplate(templateName: self::TEMPLATE, vars: $vars);
    }

    /**
     * @param array<string, mixed> $params
     */
    private function smartyPluginOutput(string $method, array $params): string
    {
        return $this->page->{$method}(
            params: $params,
            template: $this->page->createTemplate('string:')
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function smartyTemplateOutput(string $source, array $context): string
    {
        foreach ($context as $name => $value) {
            $this->page->assign(tpl_var: $name, value: $value);
        }

        return $this->page->fetch(template: 'string:' . $source);
    }

    /**
     * What the block writes when Smarty calls it for its closing tag.
     *
     * @param array<string, string> $params
     */
    private function smartyValidationGroupOutput(array $params, string $content): string
    {
        $repeat = false;

        return $this->page->ValidationGroup(
            params: $params,
            content: $content,
            template: $this->page->createTemplate('string:'),
            repeat: $repeat
        );
    }
}
