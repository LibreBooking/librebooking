{if $resource->GetResourceGroupIds()|default:array()|count == 0}
    {translate key=None}
{/if}
{foreach from=$resource->GetResourceGroupIds() item=resourceGroupId name=eachGroup}
    <span class="resourceGroupId"
        data-value="{$resourceGroupId}">{$ResourceGroupList[$resourceGroupId]->name|escape:'html':'UTF-8':false}</span>{if !$smarty.foreach.eachGroup.last},
    {/if}
{/foreach}