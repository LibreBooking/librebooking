<div class="form-group {$class}">
    {if $readonly}
        {if isset($tooltip) && $tooltip}
            <span class="customAttribute readonly">{$attribute->Label()|escape:'html':'UTF-8':false}{if $attribute->Required() && !$searchmode}
                    <i class="bi bi-asterisk text-danger align-top text-small"></i>
                {/if}:</span>
        {else}
            <label class="customAttribute fw-bold readonly"
                for="{$attributeId}">{$attribute->Label()|escape:'html':'UTF-8':false}{if $attribute->Required() && !$searchmode}
                    <i class="bi bi-asterisk text-danger align-top text-small"></i>
                {/if}{include file='Controls/Attributes/Description.tpl'}</label>
        {/if}
        <span
            class="attributeValue {$class}">{if $attribute->Value() == "1"}{translate key='True'}{else}{translate key='False'}{/if}</span>
    {elseif $searchmode}
        <label class="customAttribute fw-bold search" for="{$attributeId}">{$attribute->Label()|escape:'html':'UTF-8':false}{include file='Controls/Attributes/Description.tpl'}</label>
        <select id="{$attributeId}" name="{$attributeName}" class="customAttribute form-select form-select-sm">
            <option value="">--</option>
            <option value="0" {if $attribute->Value() == "0"}selected="selected" {/if}>{translate key=No}</option>
            <option value="1" {if $attribute->Value() == "1"}selected="selected" {/if}>{translate key=Yes}</option>
        </select>
    {else}
        <div class="form-check">
            {* An unticked checkbox submits nothing; the blank before it clears the value *}
            <input type="hidden" name="{$attributeName}" value="" />
            <input type="checkbox" value="1" id="{$attributeId}" name="{$attributeName}"
                {if $attribute->Value() == "1"}checked="checked" {/if} class="form-check-input" />
            <label class="customAttribute standard form-check-label fw-bold" for="{$attributeId}">{$attribute->Label()|escape:'html':'UTF-8':false}
                {if $attribute->Required() && !$searchmode}
                    <i class="bi bi-asterisk"></i>
                {/if}
                {include file='Controls/Attributes/Description.tpl'}
            </label>
        </div>
    {/if}
</div>
