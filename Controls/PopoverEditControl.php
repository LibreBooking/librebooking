<?php

/**
 * Class PopoverEditControl
 *
 * Renders a field that is edited inline through a Bootstrap 5 popover.
 *
 * Usage:
 * {control type="PopoverEditControl"
 *     FieldId='scheduleName'
 *     FieldValue=$schedule->GetName()
 *     PrimaryKey=$schedule->GetId()
 *     ParameterName=FormKeys::SCHEDULE_NAME
 *     SubmitUrl='schedules.php?action=updateSchedule'
 * }
 *
 * Optional: DisplayValue, CssClass, Required,
 *     FieldType ('text' | 'number' | 'select' | 'checkbox' | 'textarea' | 'richtext',
 *     defaults to 'text'),
 *     DisplayHtml (true to render DisplayValue as HTML; it must already be
 *     sanitized, e.g. with sanitize_rich_text),
 *     Options (array [value => text], 'select' and 'checkbox' only),
 *     OptionsUrl ('select' only: URL returning [{value, text}], fetched
 *     when the popover opens),
 *     AutocompleteUrl ('text' only: user autocomplete URL; suggestions fill
 *     the field with "Name <email>" and free text is still allowed),
 *     EmptyText (text shown when the value is empty),
 *     Label (field name announced by screen readers inside the editor;
 *     usually the translated label shown next to the field),
 *     Min, Max, Step ('number' only; integers by default, 'any' allows decimals)
 */

require_once(ROOT_DIR . 'Controls/Control.php');

class PopoverEditControl extends Control
{
    public function __construct(SmartyPage $smarty)
    {
        parent::__construct($smarty);
    }

    public function PageLoad()
    {
        // Required parameters
        $fieldId = $this->Get('FieldId');
        $fieldValue = $this->Get('FieldValue') ?? '';
        $primaryKey = $this->Get('PrimaryKey');
        $parameterName = $this->Get('ParameterName');
        $submitUrl = $this->Get('SubmitUrl');

        // Optional parameters
        $displayValue = $this->Get('DisplayValue') ?? $fieldValue;
        $cssClass = $this->Get('CssClass') ?? '';
        $required = $this->Get('Required') ?? false;
        $fieldType = $this->Get('FieldType') ?? 'text';
        $options = $this->Get('Options') ?? [];
        $min = $this->Get('Min');
        $max = $this->Get('Max');
        $optionsUrl = $this->Get('OptionsUrl') ?? '';
        $autocompleteUrl = $this->Get('AutocompleteUrl') ?? '';
        $step = $this->Get('Step') ?? '1';
        $emptyText = $this->Get('EmptyText') ?? '';
        $label = $this->Get('Label') ?? '';

        // Validation
        if (empty($fieldId) || empty($parameterName) || empty($submitUrl)) {
            trigger_error(
                'PopoverEditControl: FieldId, ParameterName and SubmitUrl are required',
                E_USER_WARNING
            );
            return;
        }

        // Editor configuration, read by popover-edit.js when the field is first clicked.
        // The translated messages are shared by the page (globalfooter.tpl).
        $config = [
            'fieldId' => $fieldId,
            'primaryKey' => $primaryKey,
            'parameterName' => $parameterName,
            'submitUrl' => $submitUrl,
            'fieldValue' => $fieldValue,
            'required' => $required,
            'fieldType' => $fieldType,
            'options' => $this->NormalizeOptions($options),
            'min' => $min,
            'max' => $max,
            'step' => $step,
            'emptyText' => $emptyText,
            'optionsUrl' => $optionsUrl,
            'autocompleteUrl' => $autocompleteUrl,
            'label' => $label,
        ];

        $this->Set('FieldId', $fieldId);
        $this->Set('DisplayValue', $displayValue);
        $this->Set('DisplayHtml', (bool)($this->Get('DisplayHtml') ?? false));
        $this->Set('CssClass', $cssClass);
        // Multi-line values keep their line breaks when displayed (white-space: pre-wrap)
        $this->Set(var: 'Multiline', value: $fieldType === 'textarea');
        $this->Set(var: 'ConfigAttribute', value: $this->EncodeForAttribute(data: $config));

        $this->Display('Controls/PopoverEdit.tpl');
    }

    /**
     * Converts [value => text] into [['value' => value, 'text' => text], ...]
     */
    private function NormalizeOptions($options): array
    {
        $normalized = [];
        foreach ((array)$options as $value => $text) {
            $normalized[] = ['value' => (string)$value, 'text' => (string)$text];
        }
        return $normalized;
    }

    /**
     * JSON escaped for a double-quoted HTML attribute
     */
    private function EncodeForAttribute(array $data): string
    {
        return htmlspecialchars(
            string: json_encode(
                value: $data,
                flags: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
                | JSON_THROW_ON_ERROR
            ),
            flags: ENT_QUOTES | ENT_SUBSTITUTE,
            encoding: 'UTF-8'
        );
    }
}
