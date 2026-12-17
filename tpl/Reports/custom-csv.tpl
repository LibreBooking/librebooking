{strip}
{* {strip} joins these lines; {linebreak} emits the row separators. *}
{foreach from=$Definition->GetColumnHeaders() item=column name=columnIterator}
    {capture assign=columnTitle}
        {if $column->HasTitle()}
            {$column->Title()}
        {else}
            {translate key=$column->TitleKey()}
        {/if}
    {/capture}
    {if !$smarty.foreach.columnIterator.first},{/if}
    "{$columnTitle|escape_csv}"
{/foreach}
{linebreak}
{foreach from=$Report->GetData()->Rows() item=row}
    {foreach from=$Definition->GetRow($row) item=data name=dataIterator}
        {if !$smarty.foreach.dataIterator.first},{/if}
        "{$data->Value()|escape_csv}"
    {/foreach}
    {linebreak}
{/foreach}
{/strip}
