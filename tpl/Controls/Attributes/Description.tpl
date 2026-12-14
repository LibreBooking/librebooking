{if $attribute->Description() !== null && !(isset($readonly) && $readonly)}
    <i class="attributeDescriptionHelp bi bi-question-circle-fill link-primary ms-1" tabindex="0" role="img"
        aria-label="{$attribute->Description()|escape:'html':'UTF-8':false}"
        title="{$attribute->Description()|escape:'html':'UTF-8':false}"></i>
{/if}
