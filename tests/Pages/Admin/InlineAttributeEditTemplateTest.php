<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'Controls/PopoverEditControl.php');

use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

class InlineAttributeEditTemplateTest extends TestBase
{
    private const TEMPLATE = 'Admin/InlineAttributeEdit.tpl';

    /**
     * The editor finds the displayed value by its ID, so two fields must never share one
     */
    public function testFieldIdsSeparateTheAttributeAndEntityIds(): void
    {
        $first = $this->render(attributeId: 1, entityId: 23);
        $second = $this->render(attributeId: 12, entityId: 3);

        $this->assertStringContainsString('<span id="inline1_23" ', $first);
        $this->assertStringContainsString('<span id="inline12_3" ', $second);
    }

    public function testACheckboxShowsYesOnlyWhenChecked(): void
    {
        $checked = $this->render(type: AttributeType::Checkbox->value, value: '1');
        $unchecked = $this->render(type: AttributeType::Checkbox->value, value: '');
        $zero = $this->render(type: AttributeType::Checkbox->value, value: '0');

        $this->assertStringContainsString('class="editable-value">Yes</span>', $checked);
        $this->assertStringContainsString('class="editable-value">-</span>', $unchecked);
        $this->assertStringContainsString('class="editable-value">-</span>', $zero);
    }

    public function testOnlyAnOptionalSelectListOffersAnEmptyChoice(): void
    {
        $optional = $this->editorConfig(
            output: $this->render(type: AttributeType::Select->value, value: 'Blue', possibleValues: 'Red,Blue')
        );
        $required = $this->editorConfig(
            output: $this->render(
                type: AttributeType::Select->value,
                value: 'Blue',
                possibleValues: 'Red,Blue',
                required: true
            )
        );

        $this->assertSame('select', $optional['fieldType']);
        $this->assertSame(['', 'Red', 'Blue'], array_column(array: $optional['options'], column_key: 'value'));
        $this->assertSame(['Red', 'Blue'], array_column(array: $required['options'], column_key: 'value'));
    }

    private function render(
        int $attributeId = 1,
        int $entityId = 23,
        int $type = AttributeType::SingleLineText->value,
        string $value = 'A-1',
        ?string $possibleValues = null,
        bool $required = false
    ): string {
        $attribute = new CustomAttribute(
            id: $attributeId,
            label: 'Badge',
            type: $type,
            category: AttributeCategory::User->value,
            regex: null,
            required: $required,
            possibleValues: $possibleValues,
            sortOrder: 1
        );

        $page = new SmartyPage();
        $page->assign(tpl_var: 'attribute', value: $attribute);
        $page->assign(tpl_var: 'id', value: $entityId);
        $page->assign(tpl_var: 'value', value: $value);
        $page->assign(tpl_var: 'url', value: 'manage_users.php?action=updateAttribute');

        return $page->fetch(template: self::TEMPLATE);
    }

    /**
     * @return array<string, mixed> the editor configuration from data-popover-edit
     */
    private function editorConfig(string $output): array
    {
        $this->assertSame(
            1,
            preg_match(pattern: '/data-popover-edit="([^"]*)"/', subject: $output, matches: $matches)
        );

        return json_decode(
            json: html_entity_decode(string: $matches[1], flags: ENT_QUOTES),
            associative: true,
            flags: JSON_THROW_ON_ERROR
        );
    }
}
