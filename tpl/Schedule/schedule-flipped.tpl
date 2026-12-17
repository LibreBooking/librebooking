{function name=displaySlotTall}
    {call name=$DisplaySlotFactory->GetFunction($Slot, $AccessAllowed) Slot=$Slot Href=$Href SlotRef=$SlotRef ResourceId=$ResourceId}
{/function}

{extends file="Schedule/schedule.tpl"}


{block name="reservations"}

    {assign var=TodaysDate value=Date::Now()}
    {* Is this a view page and guests are allowed to book *}
    {assign var=GuestViewBookable value=($LoadViewOnly && $AllowGuestBooking)}

    {capture name="resources"}
        <tr>
            <td class="resourcename">&nbsp;</td>
            {foreach from=$Resources item=resource name=resource_loop}
                {assign var=resourceId value=$resource->Id}
                {assign var=href value="{$CreateReservationPage}?rid={$resource->Id}&sid={$ScheduleId}"}
                <td class="resourcename" resourceId="{$resource->Id}"
                    {if $resource->HasColor()}style="background-color:{$resource->GetColor()|escape:'html'} !important" {/if}>
                    {if $resource->CanAccess}
                        <span resourceId="{$resourceId}" class="d-sm-inline-block d-md-none resourceNameSelector bi bi-info-circle-fill"
                            data-show-event="click" {if $resource->HasColor()}style="color:{$resource->GetTextColor()|escape:'html'} !important"
                            {/if}></span>
                    {/if}
                    {if $resource->CanBook || ($resource->CanAccess && $GuestViewBookable)}
                        <a href="{$href|escape:'html'}" resourceId="{$resourceId}" class="resourceNameSelector"
                            {if $resource->HasColor()}style="color:{$resource->GetTextColor()|escape:'html'} !important" {/if}>{$resource->Name|escape:'html':'UTF-8':false}</a>

                    {else}
                        <span resourceId="{$resourceId}" class="resourceNameSelector"
                            {if $resource->HasColor()}style="color:{$resource->GetTextColor()|escape:'html'} !important"
                            {/if}>{$resource->Name|escape:'html':'UTF-8':false}</span>
                    {/if}
                </td>
            {/foreach}
        </tr>
    {/capture}

    {foreach from=$BoundDates item=date}
        {assign var=ts value=$date->Timestamp()}
        {$periods.$ts = $DailyLayout->GetPeriods($date, false)}
        {assign var=count value=$periods[$ts]|default:array()|count}
        {if $count== 0}{continue}{*dont show if there are no slots*}{/if}
        {assign var=min value=$periods[$ts][0]->BeginDate()->TimeStamp()}
        {assign var=max value=$periods[$ts][$count-1]->EndDate()->TimeStamp()}
        <table class="reservations reservations-tall" border="1" cellpadding="0" width="100%" data-min="{$min}"
            data-max="{$max}">
            <thead>
                {if $date->DateEquals($TodaysDate)}
                    <tr class="today">
                    {else}
                    <tr>
                    {/if}
                    <td class="resdate" colspan="{$Resources|@count+1}">{formatdate date=$date key="schedule_daily"}</td>
                </tr>
                {$smarty.capture.resources}
            </thead>
            <tbody>
                {foreach from=$periods.$ts item=period name=period_loop}
                    <tr class="slots" id="{$period->Id()}">
                        <td class="reslabel">{$period->Label($date)|escape:'html':'UTF-8':false}</td>
                        {foreach from=$Resources item=resource name=resource_loop}
                            {assign var=resourceId value=$resource->Id}
                            {assign var=slotRef value="{$period->BeginDate()->Format('YmdHis')}{$resourceId}"}
                            {assign var=slotHref value="{$CreateReservationPage}?rid={$resourceId}&sid={$ScheduleId}&rd={formatdate date=$date key=url}"}
                            {displaySlotTall Slot=$period Href=$slotHref AccessAllowed=($resource->CanBook || ($resource->CanAccess && $GuestViewBookable)) SlotRef=$slotRef ResourceId=$resourceId}
                        {/foreach}
                    </tr>
                {/foreach}
            </tbody>
            {$smarty.capture.resources}
        </table>
    {/foreach}

{/block}

{block name="scripts-before"}
{/block}
