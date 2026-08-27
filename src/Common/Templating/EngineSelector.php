<?php

declare(strict_types=1);

namespace LibreBooking\Common\Templating;

/**
 * Finds the Twig template that replaces a Smarty template.
 *
 * The pages and controls name their templates with the extension of Smarty.
 * A template is migrated by adding a file of the same name with the
 * extension of Twig next to it.
 */
final class EngineSelector
{
    private const SMARTY_EXTENSION = '.tpl';

    private const TWIG_EXTENSION = '.twig';

    /**
     * The name of the Twig template that replaces a Smarty one. Any other
     * name is returned as it is.
     */
    public static function twigName(string $templateName): string
    {
        if (!str_ends_with(haystack: $templateName, needle: self::SMARTY_EXTENSION)) {
            return $templateName;
        }

        return substr(string: $templateName, offset: 0, length: -strlen(self::SMARTY_EXTENSION))
            . self::TWIG_EXTENSION;
    }

    /**
     * The name of the Twig template to render in place of $templateName, or
     * null when none of the directories has that template. A file with
     * another extension is never a Twig template.
     *
     * @param string $templateName the name of a template, relative to a
     *                             template directory, as in
     *                             'Admin/manage_users.tpl'
     * @param string[] $directories the template directories, with or
     *                              without a slash at the end
     */
    public static function existingTwigName(string $templateName, array $directories): ?string
    {
        $twigName = self::twigName(templateName: $templateName);
        if (!str_ends_with(haystack: $twigName, needle: self::TWIG_EXTENSION)) {
            return null;
        }

        foreach ($directories as $directory) {
            if (is_file(rtrim(string: $directory, characters: '/') . '/' . $twigName)) {
                return $twigName;
            }
        }

        return null;
    }
}
