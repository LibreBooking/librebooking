<div class="row form-inline">
    <div id="filter" class="text-center">

        <div class="d-flex justify-content-center align-items-center">
            {if isset($GroupName) && $GroupName}
                <span class="groupName fw-bold fs-5">{$GroupName|escape:'html':'UTF-8':false}</span>
            {else}
                <div>{indicator id=loadingIndicator}</div>
                <label class="visually-hidden" for="calendarFilter">{translate key="ChangeCalendar"}</label>
                <select id="calendarFilter" class="form-select w-auto">
                    {foreach from=$filters->GetFilters() item=filter}
                        <option value="s{$filter->Id()}" class="schedule" {if $filter->Selected()}selected="selected" {/if}>
                            {$filter->Name()|escape:'html':'UTF-8':false}</option>
                        {foreach from=$filter->GetFilters() item=subfilter}
                            <option value="r{$subfilter->Id()}" class="resource" {if $subfilter->Selected()}selected="selected"
                                {/if}>{$subfilter->Name()|escape:'html':'UTF-8':false}</option>
                        {/foreach}
                    {/foreach}
                </select>
            {/if}
            <div class="dropdown">
                <a href="#" id="showResourceGroups" class="link-primary ms-1 d-none" role="button" data-bs-toggle="dropdown"
                    data-bs-auto-close="outside" aria-expanded="false">{translate key=ResourceGroups}</a>
                <div id="resourceGroupsContainer" class="dropdown-menu overflow-auto text-start p-2">
                    <div id="resourceGroups"></div>
                </div>
            </div>
        </div>
    </div>


    {if false}
        <div class="d-flex justify-content-center align-items-center my-3">
            <div class="input-group me-3">
                <label class="input-group-text fw-bold" for="ownerFilter">{translate key=Owner}</label>
                <input {formname key=USER_ID} id="ownerId" type="hidden" value="{$OwnerId}" />
                <input type='search' id='ownerFilter' class="form-control input-sm search" {formname key=OWNER_TEXT}
                    value="{$OwnerText|escape:'html':'UTF-8':false}" />
            </div>
            {if $AllowParticipation}
                <div class="input-group me-3">
                    <label class="input-group-text fw-bold" for="participantFilter">{translate key=Participant}</label>
                    <input {formname key=PARTICIPANT_ID} id="participantId" type="hidden" value="{$ParticipantId}" /> <input
                        type='search' id='participantFilter' class="form-control input-sm search"
                        {formname key=PARTICIPANT_TEXT} value="{$ParticipantText|escape:'html':'UTF-8':false}" />
                </div>
            {/if}
            <div class="">
                <button id="clearUserFilter" class="btn btn-outline-secondary">{translate key=Reset}</button>
            </div>
        </div>
    {/if}

</div>

<script type="text/javascript">
    $(function() {
        $('#calendarFilter').select2();
    });
</script>
