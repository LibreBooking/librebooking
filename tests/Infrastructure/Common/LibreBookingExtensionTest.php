<?php

declare(strict_types=1);

require_once(__DIR__ . '/../../../lib/Common/namespace.php');
require_once(__DIR__ . '/../../../Domain/namespace.php');

use LibreBooking\Common\Templating\TemplateRenderer;
use LibreBooking\Common\Text\LinkifyText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

class LibreBookingExtensionTest extends TestCase
{
    private const TEMPLATE = 'template.twig';

    private const LABEL_FORMAT = '[%s]';

    /**
     * What the Smarty plugins write for submit=true and for submit="true".
     */
    private const SMARTY_SUBMIT_ATTRIBUTES = ['submit="1" ', 'submit="true" '];

    private Resources&Stub $resources;

    /**
     * @var array<string, mixed>
     */
    private array $originalServer;

    /**
     * @var array<string, mixed>
     */
    private array $originalCookies;

    public function setUp(): void
    {
        parent::setUp();

        $this->resources = $this->createStub(Resources::class);
        $this->originalServer = $_SERVER;
        $this->originalCookies = $_COOKIE;
    }

    public function tearDown(): void
    {
        $_SERVER = $this->originalServer;
        $_COOKIE = $this->originalCookies;

        parent::tearDown();
    }

    /**
     * A Smarty template reads a class constant directly, as in
     * {if $type == CustomAttributeTypes::CHECKBOX}. A Twig template cannot.
     * It uses Twig's built-in constant() function instead.
     */
    public function testTwigConstantFunctionResolvesAClassConstant(): void
    {
        $environment = $this->environmentWithTemplate(source: "{{ constant('CustomAttributeTypes::CHECKBOX') }}");

        $this->assertSame((string) CustomAttributeTypes::CHECKBOX, $environment->render(name: self::TEMPLATE));
    }

    /**
     * A function of that name in the extension would replace Twig's own
     * without any error.
     */
    public function testExtensionDoesNotRegisterAConstantFunction(): void
    {
        $functionNames = array_map(
            callback: static fn (TwigFunction $function): string => $function->getName(),
            array: $this->extension(resources: $this->resources)->getFunctions()
        );

        $this->assertNotContains('constant', $functionNames);
    }

    /**
     * Like SmartyPage::SmartyTranslate(), which passes an empty string and
     * not an empty list.
     */
    public function testTranslateWithoutArgumentsAsksForTheStringWithAnEmptyArgument(): void
    {
        $resources = $this->createMock(Resources::class);
        $resources->expects($this->once())
            ->method('GetString')
            ->with('Greeting', '')
            ->willReturn('Hello');

        $environment = $this->environmentWithTemplate(source: "{{ translate('Greeting') }}", resources: $resources);

        $this->assertSame('Hello', $environment->render(name: self::TEMPLATE));
    }

    /**
     * @param mixed $args the second argument of translate() in the template
     * @param string|string[] $expected what Resources::GetString() has to receive
     */
    #[DataProvider('translateArguments')]
    public function testTranslatePassesItsArgumentsToTheResources(mixed $args, string|array $expected): void
    {
        $resources = $this->createMock(Resources::class);
        $resources->expects($this->once())
            ->method('GetString')
            ->with('Greeting', $this->identicalTo($expected))
            ->willReturn('Hello');

        $environment = $this->environmentWithTemplate(
            source: "{{ translate('Greeting', args) }}",
            resources: $resources
        );

        $this->assertSame('Hello', $environment->render(name: self::TEMPLATE, context: ['args' => $args]));
    }

    /**
     * @return array<string, array{mixed, string|string[]}>
     */
    public static function translateArguments(): array
    {
        $stringable = new class () {
            public function __toString(): string
            {
                return 'a,b';
            }
        };

        return [
            'null means no arguments' => [null, ''],
            'an empty list means no arguments' => [[], ''],
            'one value' => ['a', ['a']],
            'values separated by commas' => ['a,b', ['a', 'b']],
            'an empty string' => ['', ['']],
            'the string 0' => ['0', ['0']],
            'the number 0' => [0, ['0']],
            'an object that converts to a string' => [$stringable, ['a', 'b']],
            'a value of a list keeps its comma' => [['a,b', 'c'], ['a,b', 'c']],
            'null in a list' => [[null, 'a'], ['', 'a']],
            'the number 0 in a list' => [[0], ['0']],
            'an object that converts to a string in a list' => [[$stringable], ['a,b']],
            'a list with keys' => [['first' => 'a', 'second' => 'b'], ['a', 'b']],
        ];
    }

    /**
     * Resources::GetString() answers a missing key with a question mark.
     */
    public function testTranslateAcceptsAKeyThatIsNull(): void
    {
        $resources = $this->createMock(Resources::class);
        $resources->expects($this->once())
            ->method('GetString')
            ->with(null, '')
            ->willReturn('?');

        $environment = $this->environmentWithTemplate(source: '{{ translate(key) }}', resources: $resources);

        $this->assertSame('?', $environment->render(name: self::TEMPLATE, context: ['key' => null]));
    }

    /**
     * Translations contain HTML. The Smarty plugin does not escape them either.
     */
    public function testTranslateDoesNotEscapeTheTranslation(): void
    {
        $this->resources->method('GetString')->willReturn('<b>Hello</b>');

        $environment = $this->environmentWithTemplate(source: "{{ translate('Greeting') }}");

        $this->assertSame('<b>Hello</b>', $environment->render(name: self::TEMPLATE));
    }

    public function testSanitizeRichTextRemovesUnsafeHtmlAndDoesNotEscapeTheRest(): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ text|sanitize_rich_text }}');

        $this->assertSame(
            '<b>bold</b>',
            $environment->render(name: self::TEMPLATE, context: ['text' => '<b>bold</b><script>alert(1)</script>'])
        );
    }

    public function testUrl2LinkLinksAUrl(): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ text|url2link }}');

        $this->assertSame(
            'visit <a href="http://example.com" target="_blank" rel="noopener noreferrer nofollow">'
                . 'http://example.com</a> today',
            $environment->render(name: self::TEMPLATE, context: ['text' => 'visit http://example.com today'])
        );
    }

    /**
     * Unlike the Smarty modifier, which keeps the HTML of whatever it is given.
     */
    public function testUrl2LinkEscapesTextThatIsNotSanitized(): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ text|url2link }}');

        $this->assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt; <a href="http://example.com" target="_blank"'
                . ' rel="noopener noreferrer nofollow">http://example.com</a>',
            $environment->render(
                name: self::TEMPLATE,
                context: ['text' => '<script>alert(1)</script> http://example.com']
            )
        );
    }

    /**
     * Twig decides what to escape when it compiles the template. It does not
     * know that the variable holds sanitized HTML.
     */
    public function testUrl2LinkEscapesSanitizedTextThatComesFromAVariable(): void
    {
        $environment = $this->environmentWithTemplate(
            source: '{% set clean = text|sanitize_rich_text %}{{ clean|url2link }}'
        );

        $this->assertSame(
            '&lt;b&gt;bold&lt;/b&gt;',
            $environment->render(name: self::TEMPLATE, context: ['text' => '<b>bold</b>'])
        );
    }

    /**
     * Twig does not escape the sanitized HTML again, so the links are the
     * same as with the Smarty modifiers.
     */
    public function testSanitizedTextWithQuotesNextToAUrlIsLinkedLikeWithSmarty(): void
    {
        $text = 'see "http://example.com" and \'http://example.org\' and http://example.net\'s <i title="x">page</i>';
        $environment = $this->environmentWithTemplate(source: '{{ text|sanitize_rich_text|url2link }}');

        // What the Smarty modifiers sanitize_rich_text and url2link call
        $withSmarty = LinkifyText::linkify(text: RichTextHtmlSanitizer::Sanitize($text));

        $this->assertStringContainsString('<a href="http://example.net', $withSmarty);
        $this->assertSame($withSmarty, $environment->render(name: self::TEMPLATE, context: ['text' => $text]));
    }

    /**
     * The filters of a rich text, in the order the Smarty templates use them.
     */
    public function testRichTextIsSanitizedThenLinkedThenGivenLineBreaks(): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ text|sanitize_rich_text|url2link|nl2br }}');

        $this->assertSame(
            '<b>see</b> <a href="http://example.com" target="_blank" rel="noopener noreferrer nofollow">'
                . "http://example.com</a><br />\nnext",
            $environment->render(
                name: self::TEMPLATE,
                context: ['text' => "<b>see</b> http://example.com<script>alert(1)</script>\nnext"]
            )
        );
    }

    public function testEscapeOnceEscapesForHtmlAndKeepsExistingEntities(): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ text|escape_once }}');

        $this->assertSame(
            'a &amp; b &lt;i&gt; &quot;q&quot; &#039;s&#039; O&#039;Brien',
            $environment->render(name: self::TEMPLATE, context: ['text' => 'a &amp; b <i> "q" \'s\' O&#039;Brien'])
        );
    }

    /**
     * Smarty's escape modifier prints nothing for such a value.
     */
    public function testEscapeOnceKeepsAValueThatIsNotValidUtf8(): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ text|escape_once }}');

        $this->assertSame(
            "caf\u{FFFD}",
            $environment->render(name: self::TEMPLATE, context: ['text' => "caf\xE9"])
        );
    }

    /**
     * The decoded text is escaped again by Twig, like any other value.
     */
    public function testHtmlEntityDecodeDecodesEntitiesToText(): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ text|html_entity_decode }}');

        $this->assertSame(
            'Café &lt;b&gt;',
            $environment->render(name: self::TEMPLATE, context: ['text' => 'Caf&eacute; &lt;b&gt;'])
        );
    }

    public function testHtmlEntityDecodeAcceptsNull(): void
    {
        $environment = $this->environmentWithTemplate(source: '[{{ text|html_entity_decode }}]');

        $this->assertSame('[]', $environment->render(name: self::TEMPLATE, context: ['text' => null]));
    }

    #[DataProvider('urlEncodedValues')]
    public function testUrlencodeEncodesLikeTheSmartyModifier(mixed $value, string $expected): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ value|urlencode }}');

        $this->assertSame($expected, $environment->render(name: self::TEMPLATE, context: ['value' => $value]));
        $this->assertSame($expected, (new SmartyPage())->UrlEncode($value));
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function urlEncodedValues(): array
    {
        return [
            'a space becomes a plus' => ['a b', 'a+b'],
            'a plus is encoded' => ['a+b', 'a%2Bb'],
            'a URL with a query string' => ['/schedule.php?sid=1&rid=2', '%2Fschedule.php%3Fsid%3D1%26rid%3D2'],
            'HTML special characters' => ['<a href="x">\'&', '%3Ca+href%3D%22x%22%3E%27%26'],
            'a tilde is encoded' => ['~user', '%7Euser'],
            'UTF-8' => ['café', 'caf%C3%A9'],
            'an integer' => [42, '42'],
            'null' => [null, ''],
        ];
    }

    /**
     * Twig's own url_encode filter follows RFC 3986, so the two filters
     * are not interchangeable.
     */
    public function testUrlencodeDiffersFromTwigUrlEncode(): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ value|urlencode }} {{ value|url_encode }}');

        $this->assertSame('a+b%7E a%20b~', $environment->render(name: self::TEMPLATE, context: ['value' => 'a b~']));
    }

    #[DataProvider('javascriptValues')]
    public function testEscapeJsEscapesLikeTheSmartyModifier(mixed $value, string $expected): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ value|escape_js }}');
        $smarty = new SmartyPage();
        $smarty->assign(tpl_var: 'value', value: $value);

        $this->assertSame($expected, $environment->render(name: self::TEMPLATE, context: ['value' => $value]));
        $this->assertSame($expected, $smarty->fetch(template: 'string:{$value|escape:\'javascript\'}'));
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function javascriptValues(): array
    {
        return [
            'text without special characters' => ['Room 1', 'Room 1'],
            'a single quote' => ["O'Brien", "O\\'Brien"],
            'a double quote' => ['say "hi"', 'say \\"hi\\"'],
            'a backslash' => ['a\\b', 'a\\\\b'],
            'line breaks' => ["a\r\nb", 'a\\r\\nb'],
            'the end of a script element' => ['</script>', '<\\/script>'],
            'the start of a script element' => ['<script><SCRIPT>', '<\\script><\\SCRIPT>'],
            'the start of an HTML comment' => ['<!-- a', '<\\!-- a'],
            'a backtick' => ['a`b', 'a\\`b'],
            'a placeholder of a template literal' => ['${a}', '\\$\\{a}'],
            'other HTML is kept' => ['<b>a & b</b>', '<b>a & b<\\/b>'],
            'a URL is kept' => ['https://example.com/a-b?c=1&d=2', 'https://example.com/a-b?c=1&d=2'],
            'UTF-8' => ['café', 'café'],
            'an integer' => [42, '42'],
            'null' => [null, ''],
        ];
    }

    /**
     * A script element is not decoded as HTML, so the value must not be
     * escaped for HTML there.
     */
    public function testEscapeJsIsNotEscapedForHtml(): void
    {
        $environment = $this->environmentWithTemplate(source: "var name = '{{ value|escape_js }}';");

        $this->assertSame(
            "var name = 'a & \\\"b\\\"';",
            $environment->render(name: self::TEMPLATE, context: ['value' => 'a & "b"'])
        );
    }

    /**
     * Without the second filter the double quote would end the attribute.
     */
    public function testEscapeJsFollowedByEscapeIsSafeInAnHtmlAttribute(): void
    {
        $environment = $this->environmentWithTemplate(
            source: '<a onclick="copy(\'{{ value|escape_js|e(\'html\') }}\')">'
        );

        $this->assertSame(
            '<a onclick="copy(\'a\\&quot; onmouseover=\\&quot;x\')">',
            $environment->render(name: self::TEMPLATE, context: ['value' => 'a" onmouseover="x'])
        );
    }

    /**
     * The filter writes more characters as \u escapes than the Smarty
     * modifier, so the JSON can differ. The decoded values are the same.
     */
    #[DataProvider('jsonValues')]
    public function testJsonEncodeWritesTheValueOfTheSmartyModifier(mixed $value, string $expected): void
    {
        $json = $this->environmentWithTemplate(source: '{{ value|json_encode }}')
            ->render(name: self::TEMPLATE, context: ['value' => $value]);

        $this->assertSame($expected, $json);
        $this->assertSame(
            json_decode($this->smartyModifierOutput(modifier: 'json_encode', value: $value)),
            json_decode($json)
        );
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function jsonValues(): array
    {
        return [
            'a list of numbers' => [[1, 2], '[1,2]'],
            'a list of strings' => [['1', 'a'], '["1","a"]'],
            'an empty list' => [[], '[]'],
            'a string with quotes' => ['O\'Brien "x"', '"O\\u0027Brien \\u0022x\\u0022"'],
            'the end of a script element' => ['</script>&', '"\\u003C\\/script\\u003E\\u0026"'],
            'a comment and a script element' => ['<!--<script>', '"\\u003C!--\\u003Cscript\\u003E"'],
            'true' => [true, 'true'],
            'false' => [false, 'false'],
            'null' => [null, 'null'],
            'a number' => [5, '5'],
            'an empty string' => ['', '""'],
        ];
    }

    /**
     * Smarty writes nothing for such a value, which breaks the script.
     */
    public function testJsonEncodeReplacesBytesThatAreNotValidUtf8(): void
    {
        $environment = $this->environmentWithTemplate(source: 'var name = {{ value|json_encode }};');

        $this->assertSame(
            'var name = "caf\\ufffd";',
            $environment->render(name: self::TEMPLATE, context: ['value' => "caf\xE9"])
        );
        $this->assertSame('', $this->smartyModifierOutput(modifier: 'json_encode', value: "caf\xE9"));
    }

    /**
     * Without the second filter the first double quote would end the
     * attribute.
     */
    public function testJsonEncodeFollowedByEscapeIsSafeInAnHtmlAttribute(): void
    {
        $environment = $this->environmentWithTemplate(source: '<i data-x="{{ value|json_encode|e(\'html\') }}">');

        $this->assertSame(
            '<i data-x="{&quot;a&quot;:&quot;\\u0022&quot;}">',
            $environment->render(name: self::TEMPLATE, context: ['value' => ['a' => '"']])
        );
    }

    #[DataProvider('csvValues')]
    public function testEscapeCsvEscapesLikeTheSmartyModifier(mixed $value, string $expected): void
    {
        $environment = $this->environmentWithTemplate(
            source: '{% autoescape false %}{{ value|escape_csv }}{% endautoescape %}'
        );

        $this->assertSame($expected, $environment->render(name: self::TEMPLATE, context: ['value' => $value]));
        $this->assertSame($expected, $this->smartyModifierOutput(modifier: 'escape_csv', value: $value));
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function csvValues(): array
    {
        return [
            'quotes are doubled' => ['a "b"', 'a ""b""'],
            'HTML is kept' => ['<b>a & b</b>', '<b>a & b</b>'],
            'a comma and a line break are kept' => ["a,\nb", "a,\nb"],
            'an integer' => [42, '42'],
            'null' => [null, ''],
        ];
    }

    public function testEscapeCsvIsEscapedByTwigInAnHtmlTemplate(): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ value|escape_csv }}');

        $this->assertSame(
            '&lt;b&gt;',
            $environment->render(name: self::TEMPLATE, context: ['value' => '<b>'])
        );
    }

    #[DataProvider('truncatedTexts')]
    public function testTruncateCutsLikeTheSmartyModifier(
        mixed $text,
        string $twigArguments,
        string $smartyArguments,
        string $expected
    ): void {
        $environment = $this->environmentWithTemplate(source: '{{ value|truncate' . $twigArguments . ' }}');

        $this->assertSame($expected, $environment->render(name: self::TEMPLATE, context: ['value' => $text]));
        $this->assertSame(
            $expected,
            $this->smartyModifierOutput(modifier: 'truncate' . $smartyArguments, value: $text)
        );
    }

    /**
     * @return array<string, array{mixed, string, string, string}>
     */
    public static function truncatedTexts(): array
    {
        return [
            'a text that is short enough' => ['one two', "(7, '...')", ':7:"..."', 'one two'],
            'a text that is cut inside a word' => ['one two three', "(9, '...')", ':9:"..."', 'one...'],
            'a text that is cut after a word' => ['one two three', "(10, '...')", ':10:"..."', 'one two...'],
            'a text without a space' => ['abcdefghij', "(6, '...')", ':6:"..."', 'abc...'],
            'another suffix' => ['one two three', "(8, '-')", ':8:"-"', 'one two-'],
            'a length that is shorter than the suffix' => ['one two', "(2, '...')", ':2:"..."', '...'],
            'a length of 0' => ['one two', "(0, '...')", ':0:"..."', ''],
            'UTF-8' => ['äöü äöü äöü', "(10, '...')", ':10:"..."', 'äöü äöü...'],
            'a text that is not valid UTF-8' => ["ab\xFF cdefgh", "(8, '...')", ':8:"..."', 'ab?...'],
            'the default length and suffix' => [str_repeat('a', 81), '', '', str_repeat('a', 77) . '...'],
            'null' => [null, '(5)', ':5', ''],
        ];
    }

    public function testTruncateIsEscapedByTwig(): void
    {
        $environment = $this->environmentWithTemplate(source: "{{ value|truncate(6, '...') }}");

        $this->assertSame(
            '&lt;b&gt;...',
            $environment->render(name: self::TEMPLATE, context: ['value' => '<b>bold</b>'])
        );
    }

    public function testServerAndCookieGlobalsHaveOnlyTheValuesThatTemplatesRead(): void
    {
        $_SERVER = [
            'SCRIPT_NAME' => '/Web/admin/manage_users.php',
            'REQUEST_URI' => '/Web/admin/manage_users.php?page=2',
            'HTTP_HOST' => 'booking.example.com',
            'HTTP_COOKIE' => 'session=secret',
            'PHP_AUTH_PW' => 'secret',
        ];
        $_COOKIE = [CookieKeys::LANGUAGE => 'fr_fr', 'session' => 'secret'];

        $this->assertSame(
            [
                'server' => [
                    'SCRIPT_NAME' => '/Web/admin/manage_users.php',
                    'REQUEST_URI' => '/Web/admin/manage_users.php?page=2',
                    'HTTP_HOST' => 'booking.example.com',
                ],
                'cookies' => [CookieKeys::LANGUAGE => 'fr_fr'],
            ],
            $this->extension(resources: $this->resources)->getGlobals()
        );
    }

    public function testTemplateReadsTheServerAndCookieGlobals(): void
    {
        $_SERVER = ['SCRIPT_NAME' => '/Web/profile.php', 'REQUEST_URI' => '/Web/profile.php?a=1', 'HTTP_HOST' => 'host'];
        $_COOKIE = [CookieKeys::LANGUAGE => 'de_de'];
        $environment = $this->environmentWithTemplate(
            source: '{{ server.SCRIPT_NAME }}|{{ server.REQUEST_URI }}|{{ server.HTTP_HOST }}|{{ cookies.language }}'
        );

        $this->assertSame('/Web/profile.php|/Web/profile.php?a=1|host|de_de', $environment->render(name: self::TEMPLATE));
    }

    public function testServerOrCookieGlobalThatIsNotInTheRequestIsEmpty(): void
    {
        $_SERVER = [];
        $_COOKIE = [];
        $environment = $this->environmentWithTemplate(
            source: '[{{ server.REQUEST_URI }}|{{ server.PHP_AUTH_PW }}|{{ cookies.language }}|{{ cookies.session }}]'
        );

        $this->assertSame('[|||]', $environment->render(name: self::TEMPLATE));
    }

    /**
     * The address of the request is whatever the visitor typed.
     */
    public function testServerGlobalIsEscapedForHtml(): void
    {
        $_SERVER = ['REQUEST_URI' => '/Web/?a="><script>alert(1)</script>'];
        $environment = $this->environmentWithTemplate(source: '<a href="{{ server.REQUEST_URI }}">');

        $this->assertSame(
            '<a href="/Web/?a=&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;">',
            $environment->render(name: self::TEMPLATE)
        );
    }

    /**
     * @param array<string, mixed> $smartyParams the parameters that give the same HTML with the Smarty plugin
     */
    #[DataProvider('buttonsAndIndicators')]
    public function testButtonOrIndicatorHasTheHtmlOfTheSmartyPlugin(
        string $source,
        string $expected,
        string $smartyMethod,
        array $smartyParams
    ): void {
        $this->translateEachKeyAs(format: self::LABEL_FORMAT);

        $this->assertSame($expected, $this->environmentWithTemplate(source: $source)->render(name: self::TEMPLATE));
        $this->assertSame(
            $this->smartyPluginOutput(method: $smartyMethod, params: $smartyParams),
            $this->environmentWithRealTranslations(source: $source)->render(name: self::TEMPLATE)
        );
    }

    /**
     * @return array<string, array{string, string, string, array<string, mixed>}>
     */
    public static function buttonsAndIndicators(): array
    {
        return [
            'cancel_button' => [
                '{{ cancel_button() }}',
                '<button type="button" class="btn btn-outline-secondary btn-sm cancel " data-bs-dismiss="modal" >'
                    . '[Cancel]</button>',
                'CancelButton',
                [],
            ],
            'cancel_button with everything' => [
                "{{ cancel_button(key: 'Done', class: 'cancelDelete', attributes: {id: 'cancelCreateSlot'}) }}",
                '<button type="button" class="btn btn-outline-secondary btn-sm cancel cancelDelete"'
                    . ' data-bs-dismiss="modal" id="cancelCreateSlot" >[Done]</button>',
                'CancelButton',
                ['key' => 'Done', 'class' => 'cancelDelete', 'id' => 'cancelCreateSlot'],
            ],
            'update_button' => [
                '{{ update_button() }}',
                '<button type="button" class="btn btn-primary btn-sm save " >'
                    . '<i class="bi bi-check2-circle"></i> [Update]</button>',
                'UpdateButton',
                [],
            ],
            'update_button with everything but submit' => [
                "{{ update_button(key: 'SendAsEmail', class: 'w-100', attributes: {form: 'emailForm'}) }}",
                '<button type="button" class="btn btn-primary btn-sm save  w-100 " form="emailForm" >'
                    . '<i class="bi bi-check2-circle"></i> [SendAsEmail]</button>',
                'UpdateButton',
                ['key' => 'SendAsEmail', 'class' => 'w-100', 'form' => 'emailForm'],
            ],
            'add_button' => [
                '{{ add_button() }}',
                '<button type="button" class="btn btn-primary btn-sm save " >'
                    . '<i class="bi bi-check2-circle"></i> [Add]</button>',
                'AddButton',
                [],
            ],
            'add_button with everything but submit' => [
                "{{ add_button(key: 'Import', class: 'w-100', attributes: {id: 'confirmCreateOK'}) }}",
                '<button type="button" class="btn btn-primary btn-sm save w-100" id="confirmCreateOK" >'
                    . '<i class="bi bi-check2-circle"></i> [Import]</button>',
                'AddButton',
                ['key' => 'Import', 'class' => 'w-100', 'id' => 'confirmCreateOK'],
            ],
            'delete_button' => [
                '{{ delete_button() }}',
                '<button type="button" class="btn btn-danger btn-sm save " >'
                    . '<i class="bi bi-trash3-fill"></i> [Delete]</button>',
                'DeleteButton',
                [],
            ],
            'delete_button with everything but submit' => [
                "{{ delete_button(key: 'Reject', class: 'btn-sm w-100', attributes: {id: 'deleteUsers'}) }}",
                '<button type="button" class="btn btn-danger btn-sm save btn-sm w-100" id="deleteUsers" >'
                    . '<i class="bi bi-trash3-fill"></i> [Reject]</button>',
                'DeleteButton',
                ['key' => 'Reject', 'class' => 'btn-sm w-100', 'id' => 'deleteUsers'],
            ],
            'reset_button' => [
                '{{ reset_button() }}',
                '<button type="reset" class="btn btn-outline-secondary btn-sm " >'
                    . '<i class="bi bi-arrow-counterclockwise me-1"></i>[Reset]</button>',
                'ResetButton',
                [],
            ],
            'reset_button with everything' => [
                "{{ reset_button(key: 'Cancel', class: 'w-100', attributes: {id: 'clearFilter'}) }}",
                '<button type="reset" class="btn btn-outline-secondary btn-sm w-100" id="clearFilter" >'
                    . '<i class="bi bi-arrow-counterclockwise me-1"></i>[Cancel]</button>',
                'ResetButton',
                ['key' => 'Cancel', 'class' => 'w-100', 'id' => 'clearFilter'],
            ],
            'filter_button' => [
                '{{ filter_button() }}',
                '<button type="submit" class="btn btn-primary btn-sm " ><i class="bi bi-search"></i> [Filter]</button>',
                'FilterButton',
                [],
            ],
            'filter_button with everything' => [
                "{{ filter_button(key: 'Update', class: 'w-100', attributes: {id: 'filter'}) }}",
                '<button type="submit" class="btn btn-primary btn-sm w-100" id="filter" >'
                    . '<i class="bi bi-search"></i> [Update]</button>',
                'FilterButton',
                ['key' => 'Update', 'class' => 'w-100', 'id' => 'filter'],
            ],
            'ok_button' => [
                '{{ ok_button() }}',
                '<button type="button" class="btn btn-primary btn-sm " >'
                    . '<i class="bi bi-check2-circle"></i> [OK]</button>',
                'OkButton',
                [],
            ],
            'ok_button with everything' => [
                "{{ ok_button(key: 'Done', class: 'w-100', attributes: {id: 'moveErrorOk'}) }}",
                '<button type="button" class="btn btn-primary btn-sm w-100" id="moveErrorOk" >'
                    . '<i class="bi bi-check2-circle"></i> [Done]</button>',
                'OkButton',
                ['key' => 'Done', 'class' => 'w-100', 'id' => 'moveErrorOk'],
            ],
            'several attributes keep their order' => [
                "{{ ok_button(attributes: {id: 'ok', 'data-action': 'confirm', title: 'Go'}) }}",
                '<button type="button" class="btn btn-primary btn-sm " id="ok" data-action="confirm" title="Go" >'
                    . '<i class="bi bi-check2-circle"></i> [OK]</button>',
                'OkButton',
                ['id' => 'ok', 'data-action' => 'confirm', 'title' => 'Go'],
            ],
            'indicator' => [
                '{{ indicator() }}',
                '<span id="" class="spinner-border spinner-border-sm indicator d-none"></span>',
                'DisplayIndicator',
                [],
            ],
            'indicator with an id' => [
                "{{ indicator('action-indicator') }}",
                '<span id="action-indicator" class="spinner-border spinner-border-sm indicator d-none"></span>',
                'DisplayIndicator',
                ['id' => 'action-indicator'],
            ],
            'indicator with everything' => [
                "{{ indicator(id: 'loading', size: 'lg', show: true, class: 'text-primary') }}",
                '<span id="loading" class="spinner-border spinner-border-lg text-primary "></span>',
                'DisplayIndicator',
                ['id' => 'loading', 'size' => 'lg', 'show' => true, 'class' => 'text-primary'],
            ],
        ];
    }

    /**
     * The Smarty plugins also write the submit parameter as an attribute of
     * the button: submit="1" for submit=true and submit="true" for
     * submit="true". That is the only difference.
     *
     * @param array<string, mixed> $smartyParams
     */
    #[DataProvider('submitButtons')]
    public function testButtonThatSubmitsHasTheHtmlOfTheSmartyPluginWithoutASubmitAttribute(
        string $source,
        string $expected,
        string $smartyMethod,
        array $smartyParams
    ): void {
        $this->translateEachKeyAs(format: self::LABEL_FORMAT);

        $this->assertSame($expected, $this->environmentWithTemplate(source: $source)->render(name: self::TEMPLATE));
        $this->assertSame(
            str_replace(
                search: self::SMARTY_SUBMIT_ATTRIBUTES,
                replace: '',
                subject: $this->smartyPluginOutput(method: $smartyMethod, params: $smartyParams)
            ),
            $this->environmentWithRealTranslations(source: $source)->render(name: self::TEMPLATE)
        );
    }

    /**
     * @return array<string, array{string, string, string, array<string, mixed>}>
     */
    public static function submitButtons(): array
    {
        return [
            'update_button has no save class' => [
                '{{ update_button(submit: true) }}',
                '<button type="submit" class="btn btn-primary btn-sm" >'
                    . '<i class="bi bi-check2-circle"></i> [Update]</button>',
                'UpdateButton',
                ['submit' => true],
            ],
            'update_button with a class and an attribute' => [
                "{{ update_button(submit: true, class: 'w-100', attributes: {form: 'permissionsForm'}) }}",
                '<button type="submit" class="btn btn-primary btn-sm w-100 " form="permissionsForm" >'
                    . '<i class="bi bi-check2-circle"></i> [Update]</button>',
                'UpdateButton',
                ['submit' => true, 'class' => 'w-100', 'form' => 'permissionsForm'],
            ],
            'update_button with submit as the string 1' => [
                "{{ update_button(submit: '1') }}",
                '<button type="submit" class="btn btn-primary btn-sm" >'
                    . '<i class="bi bi-check2-circle"></i> [Update]</button>',
                'UpdateButton',
                ['submit' => '1'],
            ],
            'update_button where the Smarty template passes the string true' => [
                "{{ update_button(submit: true, attributes: {form: 'permissionsForm'}) }}",
                '<button type="submit" class="btn btn-primary btn-sm" form="permissionsForm" >'
                    . '<i class="bi bi-check2-circle"></i> [Update]</button>',
                'UpdateButton',
                ['form' => 'permissionsForm', 'submit' => 'true'],
            ],
            'add_button' => [
                '{{ add_button(submit: true) }}',
                '<button type="submit" class="btn btn-primary btn-sm save " >'
                    . '<i class="bi bi-check2-circle"></i> [Add]</button>',
                'AddButton',
                ['submit' => true],
            ],
            'delete_button' => [
                '{{ delete_button(submit: true) }}',
                '<button type="submit" class="btn btn-danger btn-sm save " >'
                    . '<i class="bi bi-trash3-fill"></i> [Delete]</button>',
                'DeleteButton',
                ['submit' => true],
            ],
        ];
    }

    /**
     * The Smarty plugin makes a button that submits whenever the submit
     * parameter is there, also for submit=false.
     */
    public function testUpdateButtonWithSubmitFalseDoesNotSubmit(): void
    {
        $this->translateEachKeyAs(format: self::LABEL_FORMAT);
        $environment = $this->environmentWithTemplate(source: '{{ update_button(submit: false) }}');

        $this->assertSame(
            '<button type="button" class="btn btn-primary btn-sm save " >'
                . '<i class="bi bi-check2-circle"></i> [Update]</button>',
            $environment->render(name: self::TEMPLATE)
        );
    }

    /**
     * The Smarty plugin writes two more spaces into the class attribute
     * whenever the class parameter is there, also for class=''.
     */
    public function testUpdateButtonWithAnEmptyClassIsLikeOneWithoutAClass(): void
    {
        $this->translateEachKeyAs(format: self::LABEL_FORMAT);
        $environment = $this->environmentWithTemplate(source: "{{ update_button(class: '') }}");

        $this->assertSame(
            '<button type="button" class="btn btn-primary btn-sm save " >'
                . '<i class="bi bi-check2-circle"></i> [Update]</button>',
            $environment->render(name: self::TEMPLATE)
        );
    }

    /**
     * The Smarty plugin shows the indicator whenever the show parameter is
     * there, also for show=false.
     */
    public function testIndicatorWithShowFalseIsHidden(): void
    {
        $environment = $this->environmentWithTemplate(source: "{{ indicator(id: 'loading', show: false) }}");

        $this->assertSame(
            '<span id="loading" class="spinner-border spinner-border-sm indicator d-none"></span>',
            $environment->render(name: self::TEMPLATE)
        );
    }

    public function testButtonEscapesItsClassAndItsAttributeValuesAndKeepsExistingEntities(): void
    {
        $this->translateEachKeyAs(format: self::LABEL_FORMAT);
        $environment = $this->environmentWithTemplate(
            source: "{{ cancel_button(class: value, attributes: {'data-x': value}) }}"
        );

        $this->assertSame(
            '<button type="button" class="btn btn-outline-secondary btn-sm cancel'
                . ' &quot; onclick=&quot;alert(1) &amp; &lt;b&gt;" data-bs-dismiss="modal"'
                . ' data-x="&quot; onclick=&quot;alert(1) &amp; &lt;b&gt;" >[Cancel]</button>',
            $environment->render(name: self::TEMPLATE, context: ['value' => '" onclick="alert(1) &amp; <b>'])
        );
    }

    /**
     * Translations contain HTML, as with the Smarty plugins.
     */
    public function testButtonDoesNotEscapeItsLabel(): void
    {
        $this->translateEachKeyAs(format: '<em>%s</em>');
        $environment = $this->environmentWithTemplate(source: '{{ cancel_button() }}');

        $this->assertSame(
            '<button type="button" class="btn btn-outline-secondary btn-sm cancel " data-bs-dismiss="modal" >'
                . '<em>Cancel</em></button>',
            $environment->render(name: self::TEMPLATE)
        );
    }

    public function testIndicatorEscapesItsIdSizeAndClass(): void
    {
        $environment = $this->environmentWithTemplate(source: '{{ indicator(id: value, size: value, class: value) }}');

        $this->assertSame(
            '<span id="&quot;&lt;" class="spinner-border spinner-border-&quot;&lt; &quot;&lt; d-none"></span>',
            $environment->render(name: self::TEMPLATE, context: ['value' => '"<'])
        );
    }

    /**
     * Makes the translation of a key the key itself in the given format.
     */
    private function translateEachKeyAs(string $format): void
    {
        $this->resources->method('GetString')->willReturnCallback(
            static fn (string $key): string => sprintf($format, $key)
        );
    }

    /**
     * @param array<string, mixed> $params
     */
    private function smartyPluginOutput(string $method, array $params): string
    {
        $page = new SmartyPage();

        return $page->{$method}(
            params: $params,
            template: $page->createTemplate('string:')
        );
    }

    /**
     * @param string $modifier the name of the modifier and its arguments
     */
    private function smartyModifierOutput(string $modifier, mixed $value): string
    {
        $page = new SmartyPage();
        $page->assign(tpl_var: 'value', value: $value);

        return $page->fetch(template: 'string:{$value|' . $modifier . '}');
    }

    /**
     * The Smarty plugins take their translations from Resources::GetInstance().
     */
    private function environmentWithRealTranslations(string $source): Environment
    {
        $environment = new Environment(loader: new ArrayLoader(templates: [self::TEMPLATE => $source]));
        $environment->addExtension(extension: $this->extension(resources: Resources::GetInstance()));

        return $environment;
    }

    /**
     * @param Resources|null $resources the stub of the test when it is null
     */
    private function environmentWithTemplate(string $source, ?Resources $resources = null): Environment
    {
        $environment = new Environment(loader: new ArrayLoader(templates: [self::TEMPLATE => $source]));
        $environment->addExtension(extension: $this->extension(resources: $resources ?? $this->resources));

        return $environment;
    }

    /**
     * The functions and filters of these tests do not use the renderer.
     * LibreBookingExtensionFormTest has the tests of those that do.
     */
    private function extension(Resources $resources): LibreBookingExtension
    {
        return new LibreBookingExtension(
            resources: $resources,
            renderer: $this->createStub(TemplateRenderer::class),
            rootPath: ''
        );
    }
}
