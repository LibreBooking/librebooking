<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once ROOT_DIR . 'lang/AvailableLanguages.php';
require_once ROOT_DIR . 'lang/Language.php';
require_once ROOT_DIR . 'lang/en_us.php';

/**
 * en_us is the reference language: the application only reads keys that
 * en_us defines. A key that another language defines and en_us does not is
 * never displayed, so it is either a leftover or a misspelled key.
 */
class LanguageKeysTest extends TestCase
{
    private const REFERENCE_LANGUAGE = 'en_us';

    /**
     * Files in lang/ that do not define a language.
     */
    private const NON_LANGUAGE_FILES = ['Language', 'AvailableLanguage', 'AvailableLanguages'];

    /**
     * Language properties that hold entries indexed by key.
     */
    private const KEYED_PROPERTIES = ['Strings', 'Dates', 'Days', 'Months'];

    /**
     * Matches a line that assigns one entry, such as "$strings['Name'] = ...",
     * and captures the variable name and the key.
     */
    private const KEY_ASSIGNMENT_PATTERN = '/^\s*\$(\w+)\[\s*([\'"])(.+?)\2\s*\]\s*=/';

    /**
     * Every language, including the reference language.
     *
     * @return array<string, array{string}>
     */
    public static function allLanguagesProvider(): array
    {
        $languages = [];

        foreach (glob(ROOT_DIR . 'lang/*.php') as $file) {
            $language = basename(path: $file, suffix: '.php');

            if (!in_array(needle: $language, haystack: self::NON_LANGUAGE_FILES, strict: true)) {
                $languages[$language] = [$language];
            }
        }

        return $languages;
    }

    /**
     * Every language except the reference language.
     *
     * @return array<string, array{string}>
     */
    public static function languageProvider(): array
    {
        $languages = self::allLanguagesProvider();
        unset($languages[self::REFERENCE_LANGUAGE]);

        return $languages;
    }

    #[DataProvider('languageProvider')]
    public function testLanguageDefinesNoKeysMissingFromReferenceLanguage(string $language): void
    {
        require_once ROOT_DIR . 'lang/' . $language . '.php';

        $reference = new (self::REFERENCE_LANGUAGE)();
        $translation = new $language();

        $extraKeys = [];
        foreach (self::KEYED_PROPERTIES as $property) {
            foreach (array_diff(array_keys($translation->$property), array_keys($reference->$property)) as $key) {
                $extraKeys[] = $property . "['" . $key . "']";
            }
        }

        $this->assertSame(
            [],
            $extraKeys,
            sprintf(
                'lang/%s.php defines keys that lang/%s.php does not. Remove them, or add them to %s if they are used.',
                $language,
                self::REFERENCE_LANGUAGE,
                self::REFERENCE_LANGUAGE
            )
        );
    }

    /**
     * PHP keeps only the last value assigned to a key, so an earlier
     * definition of the same key in the same file is never used. This reads
     * the source text, because the loaded language no longer shows it.
     */
    #[DataProvider('allLanguagesProvider')]
    public function testLanguageDefinesEachKeyOnlyOnce(string $language): void
    {
        $linesByKey = [];
        foreach (file(ROOT_DIR . 'lang/' . $language . '.php') as $index => $line) {
            if (preg_match(pattern: self::KEY_ASSIGNMENT_PATTERN, subject: $line, matches: $matches) === 1) {
                $linesByKey['$' . $matches[1] . "['" . $matches[3] . "']"][] = $index + 1;
            }
        }

        $duplicates = [];
        foreach ($linesByKey as $key => $lines) {
            if (count($lines) > 1) {
                $duplicates[] = $key . ' on lines ' . implode(separator: ', ', array: $lines);
            }
        }

        $this->assertNotEmpty($linesByKey, 'No key assignments found in lang/' . $language . '.php.');
        $this->assertSame(
            [],
            $duplicates,
            sprintf('lang/%s.php defines keys more than once. Only the last definition of a key is used.', $language)
        );
    }

    /**
     * The provider finds languages by scanning lang/. Compare it with the
     * application's own language registry, so that a broken scan cannot
     * silently skip languages.
     */
    public function testEveryRegisteredLanguageIsChecked(): void
    {
        $registered = [];
        foreach (AvailableLanguages::GetAvailableLanguages() as $language) {
            if ($language->LanguageClass !== self::REFERENCE_LANGUAGE) {
                $registered[] = $language->LanguageClass;
            }
        }

        $this->assertNotEmpty($registered);
        $this->assertSame(
            [],
            array_values(array_diff($registered, array_keys(self::languageProvider()))),
            'Registered languages that the language provider does not check.'
        );
    }
}
