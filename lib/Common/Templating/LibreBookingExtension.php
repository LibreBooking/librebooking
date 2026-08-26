<?php

use Twig\Extension\AbstractExtension;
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

    public function __construct(private Resources $resources)
    {
    }

    public function getFunctions(): array
    {
        return [
            // Marked as safe HTML, so Twig does not escape the result. See translate()
            new TwigFunction(name: 'translate', callable: $this->translate(...), options: ['is_safe' => ['html']]),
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
}
