{ldelim}
{if $Attributes|default:array()|count > 0}
    {foreach from=$Attributes item=attribute name=attributes}
        {assign var='definition' value=$attribute.definition}
        {assign var='attributeValue' value=$attribute.value|default:''}
        {if $definition->Type() eq $CustomAttributeTypeDateTime && $attribute.value neq null}
            {capture assign='attributeValue'}{formatdate date=$attribute.value key=general_datetime}{/capture}
        {/if}
        {$definition->Id()|cat:''|json_encode:15} :
        [ {$definition->Type()|json_encode:15} ,
        {$definition->Label()|default:''|json_encode:15} ,
        {$attributeValue|json_encode:15} ] {if $smarty.foreach.attributes.last}{else},{/if}
    {/foreach}
{/if}
{rdelim}
