<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/namespace.php');

use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeType;

class ReservationAttributesTemplateTest extends TestBase
{
    public function testAnAttributeTheBookerMayNotChangeIsShownWithoutAField(): void
    {
        $required = static fn (int $id): CustomAttribute => new CustomAttribute(
            id: $id,
            label: "attribute {$id}",
            type: AttributeType::SingleLineText->value,
            category: AttributeCategory::Reservation->value,
            regex: null,
            required: true,
            possibleValues: null,
            sortOrder: $id
        );
        $page = new SmartyPage();
        $page->assign(tpl_var: 'ReadOnly', value: false);
        $page->assign(tpl_var: 'Attributes', value: [
            ['definition' => $required(1), 'value' => 'mine', 'readonly' => false],
            ['definition' => $required(2), 'value' => 'set by an admin', 'readonly' => true],
        ]);

        $output = $page->fetch(template: 'Ajax/reservation/reservation_attributes.tpl');

        $this->assertStringContainsString('name="psiattribute[1]"', $output);
        $this->assertStringNotContainsString('psiattribute[2]', $output);
        $this->assertStringContainsString('set by an admin', $output);
        $this->assertSame(1, substr_count($output, 'required="required"'));
    }
}
