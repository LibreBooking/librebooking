<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');

class AttributeDescriptionTemplateTest extends TestBase
{
    public function testShowsHelpIconForDescriptionZero(): void
    {
        $this->assertStringContainsString('attributeDescriptionHelp', $this->render(description: '0'));
    }

    public function testShowsNoHelpIconWithoutDescription(): void
    {
        $this->assertStringNotContainsString('attributeDescriptionHelp', $this->render(description: ''));
    }

    private function render(string $description): string
    {
        $attribute = CustomAttribute::Create(
            label: 'Label',
            type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
            category: CustomAttributeCategory::RESERVATION,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 0
        );
        $attribute->WithDescription(description: $description);

        $page = new SmartyPage();
        $page->assign('attribute', $attribute);

        return $page->fetch('Controls/Attributes/Description.tpl');
    }
}
