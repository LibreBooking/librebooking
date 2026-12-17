<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');

use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

class ReservationAttributesPrintTemplateTest extends TestBase
{
    public function testValuesAreSentAsJsonThatCannotBeReadAsHtml(): void
    {
        $attribute = new CustomAttribute(
            id: 4,
            label: '<b>Label</b>',
            type: AttributeType::SingleLineText->value,
            category: AttributeCategory::Reservation->value,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 1
        );
        $page = new SmartyPage();
        $page->assign(tpl_var: 'Attributes', value: [['definition' => $attribute, 'value' => '<script>alert("x")</script>']]);
        $page->assign(tpl_var: 'CustomAttributeTypeDateTime', value: AttributeType::DateTime->value);

        $output = $page->fetch(template: 'Ajax/reservation/reservation_attributes_print.tpl');

        $this->assertStringNotContainsString('<script>', $output);
        $this->assertStringNotContainsString('<b>', $output);
        $this->assertSame(
            ['4' => [AttributeType::SingleLineText->value, '<b>Label</b>', '<script>alert("x")</script>']],
            json_decode(json: $output, associative: true, flags: JSON_THROW_ON_ERROR)
        );
    }
}
