<?php

declare(strict_types=1);

require_once(__DIR__ . '/../../../lib/Common/namespace.php');
require_once(__DIR__ . '/../../../Domain/namespace.php');

use LibreBooking\Common\Text\LinkifyText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

class LibreBookingExtensionTest extends TestCase
{
    private const TEMPLATE = 'template.twig';

    private Resources&MockObject $resources;

    public function setUp(): void
    {
        parent::setUp();

        $this->resources = $this->createMock(Resources::class);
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
            array: (new LibreBookingExtension(resources: $this->resources))->getFunctions()
        );

        $this->assertNotContains('constant', $functionNames);
    }

    /**
     * Like SmartyPage::SmartyTranslate(), which passes an empty string and
     * not an empty list.
     */
    public function testTranslateWithoutArgumentsAsksForTheStringWithAnEmptyArgument(): void
    {
        $this->resources->expects($this->once())
            ->method('GetString')
            ->with('Greeting', '')
            ->willReturn('Hello');

        $environment = $this->environmentWithTemplate(source: "{{ translate('Greeting') }}");

        $this->assertSame('Hello', $environment->render(name: self::TEMPLATE));
    }

    /**
     * @param mixed $args the second argument of translate() in the template
     * @param string|string[] $expected what Resources::GetString() has to receive
     */
    #[DataProvider('translateArguments')]
    public function testTranslatePassesItsArgumentsToTheResources(mixed $args, string|array $expected): void
    {
        $this->resources->expects($this->once())
            ->method('GetString')
            ->with('Greeting', $this->identicalTo($expected))
            ->willReturn('Hello');

        $environment = $this->environmentWithTemplate(source: "{{ translate('Greeting', args) }}");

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
        $this->resources->expects($this->once())
            ->method('GetString')
            ->with(null, '')
            ->willReturn('?');

        $environment = $this->environmentWithTemplate(source: '{{ translate(key) }}');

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

    private function environmentWithTemplate(string $source): Environment
    {
        $environment = new Environment(loader: new ArrayLoader(templates: [self::TEMPLATE => $source]));
        $environment->addExtension(extension: new LibreBookingExtension(resources: $this->resources));

        return $environment;
    }
}
