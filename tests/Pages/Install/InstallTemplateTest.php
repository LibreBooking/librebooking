<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');

/**
 * Renders the form of the install page on its own; the page around it needs
 * the whole application set up.
 */
class InstallTemplateTest extends TestBase
{
    private const TEMPLATE = 'tpl/Install/install.tpl';
    private const FORM = '/<form class="register".*?<\/form>/s';
    private const MINIMUM_VERSION = '2.8';

    public function testASchemaThatIsTooOldShowsItsMessageAndNothingToSubmit(): void
    {
        $xpath = $this->render(variables: [
            'ShowSchemaTooOld' => true,
            'MinimumSchemaVersion' => self::MINIMUM_VERSION,
        ]);

        // FakeResources appends the arguments to the key
        $this->assertSame('SchemaTooOldToUpgrade' . self::MINIMUM_VERSION, $this->textOf(xpath: $xpath, id: 'schemaTooOld'));
        $this->assertCount(0, $xpath->query(expression: '//*[@id="schemaVersionUnknown"]'));
        $this->assertNothingToSubmit(xpath: $xpath);
    }

    public function testAnUnknownSchemaVersionShowsItsMessageAndNothingToSubmit(): void
    {
        $xpath = $this->render(variables: ['ShowSchemaVersionUnknown' => true]);

        $this->assertSame('SchemaVersionUnknown', $this->textOf(xpath: $xpath, id: 'schemaVersionUnknown'));
        $this->assertCount(0, $xpath->query(expression: '//*[@id="schemaTooOld"]'));
        $this->assertNothingToSubmit(xpath: $xpath);
    }

    public function testAnUpgradableSchemaShowsNeitherMessage(): void
    {
        $xpath = $this->render(variables: ['ShowDatabasePrompt' => true, 'ShowUpgradeOptions' => true]);

        $this->assertCount(0, $xpath->query(expression: '//*[@id="schemaTooOld"]'));
        $this->assertCount(0, $xpath->query(expression: '//*[@id="schemaVersionUnknown"]'));
        $this->assertCount(1, $xpath->query(expression: '//button[@name="run_upgrade"]'));
    }

    public function testASuccessfulInstallWithIncompleteSampleDataShowsTheWarning(): void
    {
        $xpath = $this->render(variables: ['InstallCompletedSuccessfully' => true, 'SampleDataIncomplete' => true]);

        $this->assertSame('SampleDataIncomplete', $this->textOf(xpath: $xpath, id: 'sampleDataIncomplete'));
    }

    public function testASuccessfulInstallShowsNoSampleDataWarning(): void
    {
        $xpath = $this->render(variables: ['InstallCompletedSuccessfully' => true, 'SampleDataIncomplete' => false]);

        $this->assertCount(0, $xpath->query(expression: '//*[@id="sampleDataIncomplete"]'));
    }

    public function testAFailedInstallShowsNoSampleDataWarning(): void
    {
        $xpath = $this->render(variables: ['InstallFailed' => true, 'SampleDataIncomplete' => true]);

        $this->assertCount(0, $xpath->query(expression: '//*[@id="sampleDataIncomplete"]'));
    }

    private function assertNothingToSubmit(DOMXPath $xpath): void
    {
        $this->assertCount(0, $xpath->query(expression: '//input'));
        $this->assertCount(0, $xpath->query(expression: '//button'));
    }

    private function textOf(DOMXPath $xpath, string $id): string
    {
        $elements = $xpath->query(expression: sprintf('//*[@id="%s"]', $id));
        $this->assertNotFalse($elements);
        $this->assertCount(1, $elements);

        return trim(string: (string)$elements->item(index: 0)?->textContent);
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function render(array $variables): DOMXPath
    {
        $template = file_get_contents(filename: ROOT_DIR . self::TEMPLATE);
        $this->assertSame(
            1,
            preg_match(pattern: self::FORM, subject: (string)$template, matches: $matches),
            'form not found in ' . self::TEMPLATE
        );

        $page = new SmartyPage();
        foreach ($variables as $name => $value) {
            $page->assign(tpl_var: $name, value: $value);
        }

        $document = new DOMDocument();
        $document->loadHTML(source: $page->fetch(template: 'string:' . $matches[0]));

        return new DOMXPath(document: $document);
    }
}
