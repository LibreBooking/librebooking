<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');

use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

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
            type: AttributeType::SingleLineText->value,
            category: AttributeCategory::Reservation->value,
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
