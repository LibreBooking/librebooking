<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');

class AttributeListTemplateTest extends TestBase
{
    private const TEMPLATE = 'Admin/Attributes/attribute-list.tpl';

    /**
     * Required() is a bool; printed as is, false leaves `required: ,` and breaks the script.
     */
    public function testEmitsBooleansForTheRequiredFlag(): void
    {
        $output = $this->render(attributes: [
            $this->attribute(id: 1, required: true),
            $this->attribute(id: 2, required: false),
        ]);

        $this->assertSame(1, preg_match(pattern: '/attributeList\[1\] = \{.*?required: (\w*),/s', subject: $output, matches: $required));
        $this->assertSame(1, preg_match(pattern: '/attributeList\[2\] = \{.*?required: (\w*),/s', subject: $output, matches: $optional));
        $this->assertSame('true', $required[1]);
        $this->assertSame('false', $optional[1]);
    }

    /**
     * @param CustomAttribute[] $attributes
     */
    private function render(array $attributes): string
    {
        $page = new SmartyPage();
        $page->assign(tpl_var: 'Attributes', value: $attributes);
        $page->assign(tpl_var: 'Category', value: CustomAttributeCategory::USER);
        $page->assign(tpl_var: 'Types', value: [CustomAttributeTypes::SINGLE_LINE_TEXTBOX => 'Type']);

        return $page->fetch(template: self::TEMPLATE);
    }

    private function attribute(int $id, bool $required): CustomAttribute
    {
        return new CustomAttribute(
            id: $id,
            label: 'Badge',
            type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
            category: CustomAttributeCategory::USER,
            regex: null,
            required: $required,
            possibleValues: null,
            sortOrder: 1
        );
    }
}
