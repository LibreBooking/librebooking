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
 * The page must load the editor script, which no shared template includes:
 * {jsfile src="popover-edit.js"}
 * Rich text fields also need Trumbowyg and DOMPurify (the page's Trumbowyg
 * flag), and AutocompleteUrl needs autocomplete.js.
 *
 * Optional: DisplayValue (defaults to FieldValue; for 'select' and 'checkbox'
 *     with Options, to the text of the stored choice), CssClass, Required,
 *     FieldType ('text' | 'number' | 'select' | 'checkbox' | 'textarea' | 'richtext',
 *     defaults to 'text'),
 *     DisplayHtml (true to render DisplayValue as HTML; it must already be
 *     sanitized, e.g. with sanitize_rich_text),
 *     Options (array [value => text], 'select' and 'checkbox' only),
 *     OptionsUrl ('select' only: URL returning [{value, text}], fetched
 *     when the popover opens),
 *     AutocompleteUrl ('text' only: user autocomplete URL; suggestions fill
 *     the field with "Name <email>" and free text is still allowed),
 *     RequireSuggestion (with AutocompleteUrl: true to accept only a suggested
 *     user; the stored value may stay and the field may be cleared. The editor
 *     enforces this, the server action must do its own check),
 *     EmptyText (text shown when the value is empty, both when the page is
 *     rendered and after a save),
 *     Label (field name announced by screen readers on the edit trigger and
 *     inside the editor; usually the translated label shown next to the field),
 *     Min, Max, Step ('number' only; Step defaults to 1, which accepts
 *     integers only; a fractional step accepts decimals with as many places
 *     as the step, e.g. '0.01' for two; 'any' accepts any decimals)
 */

require_once(ROOT_DIR . 'Controls/Control.php');

class PopoverEditControl extends Control
{
    public function PageLoad(): void
    {
        // Required parameters
        $fieldId = $this->Get('FieldId');
        $fieldValue = $this->Get('FieldValue') ?? '';
        $primaryKey = $this->Get('PrimaryKey');
        $parameterName = $this->Get('ParameterName');
        $submitUrl = $this->Get('SubmitUrl');

        // Optional parameters
        $cssClass = $this->Get('CssClass') ?? '';
        $required = $this->Get('Required') ?? false;
        $fieldType = $this->Get('FieldType') ?? 'text';
        $options = (array)($this->Get('Options') ?? []);
        $displayValue = $this->Get('DisplayValue') ?? $this->DefaultDisplayValue(
            fieldType: $fieldType,
            fieldValue: $fieldValue,
            options: $options
        );
        $min = $this->Get('Min');
        $max = $this->Get('Max');
        $optionsUrl = $this->Get('OptionsUrl') ?? '';
        $autocompleteUrl = $this->Get('AutocompleteUrl') ?? '';
        $requireSuggestion = (bool)($this->Get('RequireSuggestion') ?? false);
        $step = $this->Get('Step') ?? '1';
        $emptyText = $this->Get('EmptyText') ?? '';
        $label = $this->Get('Label') ?? '';

        // Validation
        if (empty($fieldId) || empty($parameterName) || empty($submitUrl)) {
            trigger_error(
                message: 'PopoverEditControl: FieldId, ParameterName and SubmitUrl are required',
                error_level: E_USER_WARNING
            );
            return;
        }

        $displayHtml = (bool)($this->Get('DisplayHtml') ?? false);

        // An empty value shows EmptyText from the start, as popover-edit.js does after a save.
        // EmptyText is plain text, so it is escaped where the value is rendered as HTML.
        if ($displayValue === '') {
            $displayValue = $displayHtml
                ? htmlspecialchars(string: $emptyText, flags: ENT_QUOTES | ENT_SUBSTITUTE, encoding: 'UTF-8')
                : $emptyText;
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
            'requireSuggestion' => $requireSuggestion,
            'label' => $label,
        ];

        $this->Set(var: 'FieldId', value: $fieldId);
        $this->Set(var: 'DisplayValue', value: $displayValue);
        $this->Set(var: 'DisplayHtml', value: $displayHtml);
        $this->Set(var: 'CssClass', value: $cssClass);
        $this->Set(var: 'Label', value: $label);
        // Multi-line values keep their line breaks when displayed (white-space: pre-wrap)
        $this->Set(var: 'Multiline', value: $fieldType === 'textarea');
        $this->Set(var: 'ConfigAttribute', value: $this->EncodeForAttribute(data: $config));

        $this->Display('Controls/PopoverEdit.tpl');
    }

    /**
     * What a field shows when the caller gives no DisplayValue: the text of the
     * stored choice for selects and checkboxes, as popover-edit.js shows after a
     * save, and the stored value itself for the other types. A select whose
     * options come from OptionsUrl has no text to show, so it needs DisplayValue.
     *
     * @param array<int|string, mixed> $options
     */
    private function DefaultDisplayValue(string $fieldType, mixed $fieldValue, array $options): mixed
    {
        if ($fieldType === 'checkbox') {
            return (string)$fieldValue === '1' && $options !== [] ? (string)reset(array: $options) : '';
        }

        $isOptionKey = is_int(value: $fieldValue) || is_string(value: $fieldValue);
        if ($fieldType === 'select' && $isOptionKey && array_key_exists(key: $fieldValue, array: $options)) {
            return (string)$options[$fieldValue];
        }

        return $fieldValue;
    }

    /**
     * Converts [value => text] into [['value' => value, 'text' => text], ...]
     *
     * @param array<int|string, mixed> $options
     * @return list<array{value: string, text: string}>
     */
    private function NormalizeOptions(array $options): array
    {
        $normalized = [];
        foreach ($options as $value => $text) {
            $normalized[] = ['value' => (string)$value, 'text' => (string)$text];
        }
        return $normalized;
    }

    /**
     * JSON escaped for a double-quoted HTML attribute
     *
     * @param array<string, mixed> $data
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
