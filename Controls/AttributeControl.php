<?php

require_once(ROOT_DIR . 'Controls/Control.php');

use LibreBooking\Domain\Attribute\AttributeType;

/**
 * Shows one attribute: its definition (`attribute`, a CustomAttribute) and a
 * value (`value`, a string or null). The caller decides that the viewer may
 * see the value.
 */
class AttributeControl extends Control
{
    private const TEMPLATES = [
        AttributeType::Checkbox->value => 'Checkbox.tpl',
        AttributeType::MultiLineText->value => 'MultiLineTextbox.tpl',
        AttributeType::Select->value => 'SelectList.tpl',
        AttributeType::SingleLineText->value => 'SingleLineTextbox.tpl',
        AttributeType::DateTime->value => 'Date.tpl',
    ];

    public function PageLoad()
    {
        /** @var CustomAttribute $attribute */
        $attribute = $this->Get('attribute');
        $value = $this->Get('value');
        $this->Set('value', $value === null ? null : (string) $value);

        $this->Set('attributeName', sprintf('%s%s[%s]', $this->Get('namePrefix'), FormKeys::ATTRIBUTE_PREFIX, $attribute->Id()));
        $this->Set('attributeId', sprintf('%s%s%s', $this->Get('idPrefix'), FormKeys::ATTRIBUTE_PREFIX, $attribute->Id()));
        $this->Display('Controls/Attributes/' . self::TEMPLATES[$attribute->Type()]);
    }
}
