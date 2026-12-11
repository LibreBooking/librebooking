{if empty($ReferenceNumber)}
    {include file="Ajax/reservation/save_successful.tpl" divId="reservation-updated" messageKey="ReservationUpdateAllSkipped" removalsOnly=true}
{else}
    {include file="Ajax/reservation/save_successful.tpl" divId="reservation-updated" messageKey="ReservationUpdated"}
{/if}
