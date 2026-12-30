<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

class AttributeControlTemplatesTest extends TestBase
{
    /**
     * @return array<string, array{string, int}>
     */
    public static function templates(): array
    {
        return [
            'checkbox' => ['Checkbox.tpl', CustomAttributeTypes::CHECKBOX],
            'date' => ['Date.tpl', CustomAttributeTypes::DATETIME],
            'multi-line' => ['MultiLineTextbox.tpl', CustomAttributeTypes::MULTI_LINE_TEXTBOX],
            'select' => ['SelectList.tpl', CustomAttributeTypes::SELECT_LIST],
            'single-line' => ['SingleLineTextbox.tpl', CustomAttributeTypes::SINGLE_LINE_TEXTBOX],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('templates')]
    public function testTheLabelIsShownAsText(string $template, int $type): void
    {
        $output = $this->render(template: $template, type: $type, label: '<b>Badge</b>', options: null);

        $this->assertStringNotContainsString('<b>Badge</b>', $output);
        $this->assertStringContainsString('&lt;b&gt;Badge&lt;/b&gt;', $output);
    }

    public function testSelectOptionsAreShownAsText(): void
    {
        $output = $this->render(template: 'SelectList.tpl', type: CustomAttributeTypes::SELECT_LIST, label: 'Colour', options: '<i>red</i>,"green"');

        $this->assertStringNotContainsString('<i>red</i>', $output);
        $this->assertStringContainsString('<option value="&lt;i&gt;red&lt;/i&gt;"', $output);
        $this->assertStringContainsString('<option value="&quot;green&quot;"', $output);
    }

    public function testAnUntickedCheckboxSubmitsABlank(): void
    {
        $output = $this->render(template: 'Checkbox.tpl', type: CustomAttributeTypes::CHECKBOX, label: 'Agree', options: null);

        // the browser sends the checkbox's value after the hidden blank, so a ticked box wins
        $this->assertMatchesRegularExpression(
            '/<input type="hidden" name="psiattribute\[4\]" value="" \/>\s*<input type="checkbox" value="1" id="psiattribute4" name="psiattribute\[4\]"/',
            $output
        );
    }

    private function render(string $template, int $type, string $label, ?string $options): string
    {
        $attribute = new CustomAttribute(
            id: 4,
            label: $label,
            type: $type,
            category: CustomAttributeCategory::USER,
            regex: null,
            required: false,
            possibleValues: $options,
            sortOrder: 1
        );

        // FakeResources::GetMonths() returns a string; the date picker setup implodes an array.
        Resources::SetInstance(new class () extends FakeResources {
            public function GetMonths($key)
            {
                return ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            }

            public function GetDateFormat($key)
            {
                return 'Y-m-d';
            }
        });

        $page = new SmartyPage();
        $page->assign(tpl_var: 'attribute', value: new LBAttribute(attributeDefinition: $attribute, value: ''));
        $page->assign(tpl_var: 'attributeName', value: 'psiattribute[4]');
        $page->assign(tpl_var: 'attributeId', value: 'psiattribute4');
        $page->assign(tpl_var: 'readonly', value: false);
        $page->assign(tpl_var: 'searchmode', value: false);
        $page->assign(tpl_var: 'class', value: '');

        return $page->fetch(template: 'Controls/Attributes/' . $template);
    }
}
