{extends file="Schedule/schedule.tpl"}

{function name=displaySlot}
    {call name=$DisplaySlotFactory->GetFunction($Slot, $AccessAllowed) Slot=$Slot Href=$Href SlotRef=$SlotRef ResourceId=$ResourceId}
{/function}

{block name="reservations"}
    {assign var=TodaysDate value=Date::Now()}
    {* Is this a view page and guests are allowed to book *}
    {assign var=GuestViewBookable value=($LoadViewOnly && $AllowGuestBooking)}
    {assign var=min value=null}
    {assign var=max value=null}
    {foreach from=$BoundDates item=date}
        {assign var=ts value=$date->Timestamp()}
        {$periods.$ts = $DailyLayout->GetPeriods($date, false)}
        {$slots.$ts = $periods.$ts}
        {assign var=slotCount value=$slots[$ts]|default:array()|count}
        {if $slotCount == 0}
            {continue}{*days without slots do not affect the time range*}
        {/if}
        {if $min === null}
            {assign var=min value=$slots[$ts][0]->BeginDate()->TimeStamp()}
        {/if}
        {assign var=max value=$slots[$ts][$slotCount-1]->EndDate()->TimeStamp()}
    {/foreach}
    {if $min !== null}
        <table class="reservations" border="1" cellpadding="0" style="width:auto;" data-min="{$min}" data-max="{$max}">
            <thead>
            <tr>
                <td rowspan="2">&nbsp;</td>
                {foreach from=$BoundDates item=date}
                    {assign var=class value=""}
                    {assign var=ts value=$date->Timestamp()}
                    {if $periods[$ts]|default:array()|count == 0}
                        {continue}{*dont show if there are no slots*}
                    {/if}
                    {if $date->DateEquals($TodaysDate)}
                        {assign var=class value="today"}
                    {/if}
                    <td class="resdate {$class}"
                        colspan="{$periods[$ts]|default:array()|count}">{formatdate date=$date key="schedule_daily"}</td>
                {/foreach}
            </tr>
            <tr>
                {foreach from=$BoundDates item=date}
                    {assign var=ts value=$date->Timestamp()}
                    {assign var=datePeriods value=$periods[$ts]}
                    {foreach from=$datePeriods item=period}
                        <td class="reslabel" colspan="{$period->Span()}">{$period->Label($date)|escape:'html':'UTF-8':false}</td>
                    {/foreach}
                {/foreach}
            </tr>
            </thead>
            <tbody>

            {foreach from=$Resources item=resource name=resource_loop}
                {assign var=resourceId value=$resource->Id}
                {assign var=canBook value=($resource->CanBook || ($resource->CanAccess && $GuestViewBookable))}
                {assign var=href value="{$CreateReservationPage}?rid={$resource->Id}&sid={$ScheduleId}"}
                <tr class="slots">
                    <td class="resourcename"
                        {if $resource->HasColor()}style="background-color:{$resource->GetColor()|escape:'html'} !important"{/if}>
                        {if $canBook}
                            <a href="{$href|escape:'html'}" resourceId="{$resource->Id}"
                               class="resourceNameSelector"
                               {if $resource->HasColor()}style="color:{$resource->GetTextColor()|escape:'html'} !important"{/if}>{$resource->Name|escape:'html':'UTF-8':false}</a>
                        {else}
                            <span resourceId="{$resourceId}" class="resourceNameSelector"
                                  {if $resource->HasColor()}style="color:{$resource->GetTextColor()|escape:'html'} !important"{/if}>{$resource->Name|escape:'html':'UTF-8':false}</span>
                        {/if}
                    </td>
                    {foreach from=$BoundDates item=date}
                        {assign var=ts value=$date->Timestamp()}
                        {foreach from=$slots.$ts item=Slot}
                            {assign var=href value="{$CreateReservationPage}?rid={$resource->Id}&sid={$ScheduleId}&rd={formatdate date=$date key=url}"}
                            {assign var=slotRef value="{$Slot->BeginDate()->Format('YmdHis')}{$resourceId}"}
                            {displaySlot Slot=$Slot Href="$href" AccessAllowed=$canBook SlotRef=$slotRef ResourceId=$resourceId}
                        {/foreach}
                    {/foreach}
                </tr>
            {/foreach}
            </tbody>
        </table>
    {/if}
{/block}

{block name="scripts-before"}

{/block}
