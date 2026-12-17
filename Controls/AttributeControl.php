<?php

require_once(ROOT_DIR . 'Controls/Control.php');

/**
 * Shows one attribute: its definition (`attribute`, a CustomAttribute) and a
 * value (`value`, a string or null). The caller decides that the viewer may
 * see the value.
 */
class AttributeControl extends Control
{
    private const TEMPLATES = [
        CustomAttributeTypes::CHECKBOX => 'Checkbox.tpl',
        CustomAttributeTypes::MULTI_LINE_TEXTBOX => 'MultiLineTextbox.tpl',
        CustomAttributeTypes::SELECT_LIST => 'SelectList.tpl',
        CustomAttributeTypes::SINGLE_LINE_TEXTBOX => 'SingleLineTextbox.tpl',
        CustomAttributeTypes::DATETIME => 'Date.tpl',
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
