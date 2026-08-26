<?php

declare(strict_types=1);

require_once(__DIR__ . '/../../../lib/Common/namespace.php');
require_once(__DIR__ . '/../../../Domain/namespace.php');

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

    private function environmentWithTemplate(string $source): Environment
    {
        $environment = new Environment(loader: new ArrayLoader(templates: [self::TEMPLATE => $source]));
        $environment->addExtension(extension: new LibreBookingExtension(resources: $this->resources));

        return $environment;
    }
}
