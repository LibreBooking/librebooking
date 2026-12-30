<div class="form-group {$class}">
    {if $readonly && isset($tooltip) && $tooltip}
        <span class="customAttribute readonly">{$attribute->Label()}{if $attribute->Required() && !$searchmode}
                <i class="bi bi-asterisk text-danger align-top text-small"></i>
            {/if}:</span>
    {else}
        <label class="customAttribute {if $readonly}readonly{elseif $searchmode}search{else}standard{/if} fw-bold"
            for="{$attributeId}">{$attribute->Label()}{if $attribute->Required() && !$searchmode}
                <i class="bi bi-asterisk text-danger align-top text-small"></i>
            {/if}{include file='Controls/Attributes/Description.tpl'}</label>
    {/if}
    {if $readonly}
        <span class="attributeValue {$class}">{$attribute->Value()|escape:'html':'UTF-8':false}</span>
    {else}
        <select id="{$attributeId}" name="{$attributeName}"
            class="customAttribute form-select form-select-sm {if !$searchmode && $attribute->Required()}has-feedback{/if}"
            {if $attribute->Required() && !$searchmode}required{/if}>
            <option value="">--</option>
            {foreach from=$attribute->PossibleValueList() item=value}
                <option value="{$value}" {if $attribute->Value() == $value}selected="selected" {/if}>{$value}</option>
            {/foreach}
        </select>
    {/if}
</div>
