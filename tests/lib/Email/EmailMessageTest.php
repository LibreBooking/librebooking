<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Email/namespace.php');

use LibreBooking\Common\Templating\TemplateRenderer;

class EmailMessageTest extends TestBase
{
    private const ENGLISH = 'en_us';
    private const GERMAN = 'de_de';
    private const ENGLISH_OUTPUT = 'english for LibreBooking';
    private const GERMAN_OUTPUT = 'german for LibreBooking';
    private const CUSTOM_OUTPUT = 'custom for LibreBooking';

    /**
     * Random bytes in the name of a fixture file or directory, enough to keep
     * the names of concurrent test runs apart.
     */
    private const UNIQUE_NAME_BYTES = 8;

    private ?string $compileDir = null;

    /**
     * @var string[]
     */
    private array $localizedTemplates = [];

    public function tearDown(): void
    {
        foreach ($this->localizedTemplates as $file) {
            unlink($file);
        }
        $this->localizedTemplates = [];

        if ($this->compileDir !== null) {
            array_map(callback: unlink(...), array: glob($this->compileDir . '/*') ?: []);
            rmdir($this->compileDir);
            $this->compileDir = null;
        }

        parent::tearDown();
    }

    public function testAVariableSetOnTheEmailReachesTheRendererAndTheSmartyPage(): void
    {
        $email = new EmailMessageTestEmail();

        $email->SetForTest(var: 'SetOnTheEmail', value: 'email');

        $this->assertSame('email', $email->Renderer()->getTemplateVars(name: 'SetOnTheEmail'));
        $this->assertSame('email', $email->SmartyPage()->getTemplateVars('SetOnTheEmail'));
    }

    public function testCharsetIsTheCharsetOfTheResources(): void
    {
        $this->fakeResources->Charset = 'iso-8859-2';

        $this->assertSame('iso-8859-2', (new EmailMessageTestEmail())->Charset());
    }

    public function testAnEmailForALanguageRendersTheTemplateOfThatLanguage(): void
    {
        $template = $this->createLocalizedTemplates();

        $this->assertSame(self::GERMAN_OUTPUT, $this->emailFor(language: self::GERMAN)->FetchBody(template: $template));
        $this->assertSame(self::ENGLISH_OUTPUT, $this->emailFor(language: self::ENGLISH)->FetchBody(template: $template));
    }

    public function testAnEmailForALanguageUsesItsCustomTemplate(): void
    {
        $template = $this->createLocalizedTemplates();
        $this->createCustomTemplate(template: $template, language: self::GERMAN);

        $this->assertSame(self::CUSTOM_OUTPUT, $this->emailFor(language: self::GERMAN)->FetchBody(template: $template));
    }

    /**
     * Invitation emails are created without a language. They are rendered in
     * the language that is current at that time.
     */
    public function testAnEmailWithoutALanguageRendersTheTemplateOfTheCurrentLanguage(): void
    {
        $template = $this->createLocalizedTemplates();
        $this->fakeResources->CurrentLanguage = self::GERMAN;

        $this->assertSame(self::GERMAN_OUTPUT, $this->emailFor(language: null)->FetchBody(template: $template));
    }

    /**
     * A customized template of the current language is used for an email
     * without a language too.
     */
    public function testAnEmailWithoutALanguageUsesTheCustomTemplateOfTheCurrentLanguage(): void
    {
        $template = $this->createLocalizedTemplates();
        $this->createCustomTemplate(template: $template, language: self::GERMAN);
        $this->fakeResources->CurrentLanguage = self::GERMAN;

        $this->assertSame(self::CUSTOM_OUTPUT, $this->emailFor(language: null)->FetchBody(template: $template));
    }

    /**
     * Before the email was rendered through the renderer, a customized
     * English template was used here, whatever the current language was.
     */
    public function testAnEmailWithoutALanguageIgnoresTheCustomTemplateOfAnotherLanguage(): void
    {
        $template = $this->createLocalizedTemplates();
        $this->createCustomTemplate(template: $template, language: self::ENGLISH);
        $this->fakeResources->CurrentLanguage = self::GERMAN;

        $this->assertSame(self::GERMAN_OUTPUT, $this->emailFor(language: null)->FetchBody(template: $template));
    }

    public function testTheStandardTemplateWinsOverTheCustomOneOfTheDefaultLanguage(): void
    {
        $template = $this->createLocalizedTemplates();
        $this->createCustomTemplate(template: $template, language: self::ENGLISH);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::DEFAULT_LANGUAGE, value: self::ENGLISH);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_ENFORCE_CUSTOM_TEMPLATE, value: false);

        $this->assertSame(self::GERMAN_OUTPUT, $this->emailFor(language: self::GERMAN)->FetchBody(template: $template));
    }

    public function testEnforcingCustomTemplatesUsesTheCustomOneOfTheDefaultLanguage(): void
    {
        $template = $this->createLocalizedTemplates();
        $this->createCustomTemplate(template: $template, language: self::ENGLISH);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::DEFAULT_LANGUAGE, value: self::ENGLISH);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_ENFORCE_CUSTOM_TEMPLATE, value: true);

        $this->assertSame(self::CUSTOM_OUTPUT, $this->emailFor(language: self::GERMAN)->FetchBody(template: $template));
    }

    public function testTheHeaderAndTheFooterSurroundTheBody(): void
    {
        $template = $this->createLocalizedTemplates();
        $email = $this->emailFor(language: self::ENGLISH);

        $withHeaders = $email->FetchBody(template: $template, includeHeaders: true);

        $this->assertSame(
            $email->Renderer()->fetch(templateName: 'Email/emailheader.tpl')
                . self::ENGLISH_OUTPUT
                . $email->Renderer()->fetch(templateName: 'Email/emailfooter.tpl'),
            $withHeaders
        );
        $this->assertNotSame(self::ENGLISH_OUTPUT, $withHeaders);
    }

    /**
     * Creates an English and a German template under a name that is unique to the
     * test, so installed or customized templates cannot interfere.
     *
     * @return string the template name
     */
    private function createLocalizedTemplates(): string
    {
        $template = 'EmailMessageTest' . $this->uniqueName() . '.tpl';

        foreach ([self::ENGLISH => 'english', self::GERMAN => 'german'] as $language => $word) {
            $file = ROOT_DIR . 'lang/' . $language . '/' . $template;
            file_put_contents(filename: $file, data: $word . ' for {$AppTitle}');
            $this->localizedTemplates[] = $file;
        }

        return $template;
    }

    /**
     * Creates the customized version of a localized template for one language.
     */
    private function createCustomTemplate(string $template, string $language): void
    {
        $customTemplate = str_replace(search: '.tpl', replace: '-custom.tpl', subject: $template);
        $file = ROOT_DIR . 'lang/' . $language . '/' . $customTemplate;
        file_put_contents(filename: $file, data: 'custom for {$AppTitle}');
        $this->localizedTemplates[] = $file;
    }

    private function emailFor(?string $language): EmailMessageTestEmail
    {
        if ($this->compileDir === null) {
            $compileDir = sys_get_temp_dir() . '/email-message-test-compile-' . $this->uniqueName();
            mkdir($compileDir);
            $this->compileDir = $compileDir;
        }

        $email = new EmailMessageTestEmail(languageCode: $language);
        $email->SmartyPage()->setCompileDir(compile_dir: $this->compileDir);

        return $email;
    }

    private function uniqueName(): string
    {
        return bin2hex(random_bytes(self::UNIQUE_NAME_BYTES));
    }
}

class EmailMessageTestEmail extends EmailMessage
{
    public function __construct(?string $languageCode = null)
    {
        parent::__construct($languageCode);
    }

    public function To()
    {
        return [];
    }

    public function Subject()
    {
        return '';
    }

    public function Body()
    {
        return '';
    }

    public function Renderer(): TemplateRenderer
    {
        return $this->renderer;
    }

    public function SmartyPage(): SmartyPage
    {
        return $this->email;
    }

    public function SetForTest(string $var, mixed $value): void
    {
        $this->Set(var: $var, value: $value);
    }

    public function FetchBody(string $template, bool $includeHeaders = false): string
    {
        return $this->FetchTemplate(templateName: $template, includeHeaders: $includeHeaders);
    }
}
