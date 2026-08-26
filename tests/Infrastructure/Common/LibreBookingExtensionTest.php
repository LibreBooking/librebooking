<?php

declare(strict_types=1);

require_once(__DIR__ . '/../../../lib/Common/namespace.php');
require_once(__DIR__ . '/../../../Domain/namespace.php');

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

class LibreBookingExtensionTest extends TestCase
{
    private const TEMPLATE = 'template.twig';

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
            array: (new LibreBookingExtension())->getFunctions()
        );

        $this->assertNotContains('constant', $functionNames);
    }

    private function environmentWithTemplate(string $source): Environment
    {
        $environment = new Environment(loader: new ArrayLoader(templates: [self::TEMPLATE => $source]));
        $environment->addExtension(extension: new LibreBookingExtension());

        return $environment;
    }
}
