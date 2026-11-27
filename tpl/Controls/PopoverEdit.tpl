{* tpl/Controls/PopoverEdit.tpl
   Inline edit field using a Bootstrap 5 popover
   Variables:
   - $FieldId: field ID
   - $DisplayValue: displayed value
   - $DisplayHtml: when true, DisplayValue is rendered as HTML (already sanitized)
   - $CssClass: additional CSS classes
   - $Label: field name, added to the trigger's accessible name ("Edit Name")
   - $Multiline: true for textarea fields, whose value keeps its line breaks
   - $ConfigAttribute: editor configuration, JSON escaped for an attribute

   No script per field: popover-edit.js creates the editor when the trigger
   is first clicked.
*}

{assign var="btnId" value="{$FieldId}_edit_btn"}

{capture name=popoverTrigger assign=popoverTrigger}
    {* Popover trigger: a native button, so Enter and Space both open the editor.
       Its accessible name includes the field label when there is one. *}
    <button type="button" id="{$btnId|escape:'html'}" class="btn btn-link link-primary p-0 border-0 align-baseline text-decoration-none"
        aria-label="{translate key=Edit}{if $Label neq ''} {$Label|escape:'html':'UTF-8':false}{/if}"
        data-popover-edit="{$ConfigAttribute}">
        <i class="bi bi-pencil-square" aria-hidden="true"></i>
    </button>
{/capture}

{if $DisplayHtml}
    {* Rich text is block content (paragraphs, lists): show the trigger first,
       next to the label, and the value below it *}
    <span class="ms-2">{$popoverTrigger nofilter}</span>
    <div id="{$FieldId|escape:'html'}" class="editable-value {$CssClass}">{$DisplayValue nofilter}</div>
{else}
    <div class="d-inline-flex align-items-center gap-2 {$CssClass}">
        {* Element showing the current value. Escaped without double encoding: stored
           values are already entity-encoded (Server::GetForm), other markup must not run *}
        <span id="{$FieldId|escape:'html'}" class="editable-value{if $Multiline} editable-value-multiline{/if}">{$DisplayValue|escape:'html':'UTF-8':false}</span>
        {$popoverTrigger nofilter}
    </div>
{/if}
