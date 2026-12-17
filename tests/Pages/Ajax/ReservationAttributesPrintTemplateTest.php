<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');

class ReservationAttributesPrintTemplateTest extends TestBase
{
    public function testValuesAreSentAsJsonThatCannotBeReadAsHtml(): void
    {
        $attribute = new CustomAttribute(
            id: 4,
            label: '<b>Label</b>',
            type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
            category: CustomAttributeCategory::RESERVATION,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 1
        );
        $page = new SmartyPage();
        $page->assign(tpl_var: 'Attributes', value: [['definition' => $attribute, 'value' => '<script>alert("x")</script>']]);
        $page->assign(tpl_var: 'CustomAttributeTypeDateTime', value: CustomAttributeTypes::DATETIME);

        $output = $page->fetch(template: 'Ajax/reservation/reservation_attributes_print.tpl');

        $this->assertStringNotContainsString('<script>', $output);
        $this->assertStringNotContainsString('<b>', $output);
        $this->assertSame(
            ['4' => [CustomAttributeTypes::SINGLE_LINE_TEXTBOX, '<b>Label</b>', '<script>alert("x")</script>']],
            json_decode(json: $output, associative: true, flags: JSON_THROW_ON_ERROR)
        );
    }
}
