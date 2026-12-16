<div class="fs-4">{$Attributes|default:array()|count} {translate key=Attributes}</div>
{if $Attributes|default:array()|count > 0}
    {assign var=tableId value='attributeListTable'}
    <div class="table-responsive">
        <table class="table table-striped table-hover border-top w-100" id="{$tableId}">
            <thead>
                <tr>
                    <th>{translate key=DisplayLabel}</th>
                    <th>ID</th>
                    <th>{translate key=SortOrder}</th>
                    <th>{translate key=Type}</th>
                    <th>{translate key=Required}</th>
                    <th>{translate key=AttributeCollected}</th>
                    <th>{translate key=ValidationExpression}</th>
                    <th>{translate key=PossibleValues}</th>
                    <th class="action">{translate key=Edit}</th>
                    <th class="action">{translate key=Delete}</th>
                </tr>
            </thead>
            <tbody>
                {foreach from=$Attributes item=attribute}
                    <tr attributeId="{$attribute->Id()}">
                        <td>{$attribute->Label()|escape:'html':'UTF-8':false}</td>
                        <td data-order="{$attribute->Id()}">att{$attribute->Id()}</td>
                        <td>{$attribute->SortOrder()}</td>
                        <td>{translate key=$Types[$attribute->Type()]}</td>
                        <td>{if $attribute->Required()}
                                {translate key=Yes}
                            {else}
                                {translate key=No}
                            {/if}</td>
                        <td>{$Summaries[$attribute->Id()]|escape:'html':'UTF-8':false}</td>
                        <td>{$attribute->Regex()|escape:'html':'UTF-8':false}</td>
                        <td>{$attribute->PossibleValues()|escape:'html':'UTF-8':false}</td>
                        <td class="action">
                            <a href="#" class="update edit link-primary">
                                <span class="visually-hidden">{translate key=Edit}</span>
                                <i class="bi bi-pencil-square icon edit"></i>
                            </a>
                        </td>
                        <td class="action">
                            <a href="#" class="update delete" attributeId="{$attribute->Id()}">
                                <span class="visually-hidden">{translate key=Remove}</span>
                                <span class="bi bi-trash3-fill text-danger icon remove"></span>
                            </a>
                        </td>
                    </tr>
                {/foreach}
            </tbody>
        </table>
    </div>
    {datatable tableId={$tableId}}
{/if}
<script type="text/javascript">
    var attributeList = {$AttributeData};
    $('#attributeList').data('list', attributeList);
</script>
