{* $OpeningsByResource is grouped by resource and day in the presenter (ResourceOpenings[]) *}
{* availability-search.js moves .availability-announcement into the page's status region, so that screen readers announce it *}
{if $OpeningsByResource|default:array()|count == 0}
    <div class="availability-announcement card bg-warning-subtle text-warning-emphasis border-warning-subtle shadow">
        <div class="card-body d-flex justify-content-center align-items-center py-4">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            {translate key=NoAvailableMatchingTimes}
        </div>
    </div>
{else}
    <p class="availability-announcement visually-hidden">{translate key=AvailableTimesFound args=$OpeningCount}</p>
    <div class="card shadow">
        <div class="card-body py-4">
            <ul class="list-group list-group-flush">
                {foreach from=$OpeningsByResource item=resourceOpenings}
                    {$resource = $resourceOpenings->resource()}
                    <li class="list-group-item py-3">
                        {* Each slot names only its times, so it points at its resource and day as its description *}
                        <h2 class="fs-6 mb-3" id="availability-resource-{$resource->Id}">
                            <span class="resourceName badge rounded-pill fs-6 text-wrap text-break text-start mw-100"
                                data-resourceId="{$resource->Id}" {if $resource->HasColor()}
                                style="background-color: {$resource->Color|escape};color:{$resource->TextColor|escape};" {/if}>
                                <i class="bi bi-info-circle-fill pe-1"></i>{$resource->Name|escape:'html':'UTF-8':false}
                            </span>
                        </h2>

                        <dl class="availability-days mb-0">
                            {foreach from=$resourceOpenings->days() item=day}
                                <div class="{if !$day@last}mb-2 border-bottom pb-2{/if}">
                                    <dt class="fw-semibold mb-1 mb-md-0" id="availability-day-{$resource->Id}-{$day@index}">{format_date date=$day->date() key=schedule_daily}</dt>
                                    <dd class="d-flex flex-wrap gap-2 mb-0">
                                        {foreach from=$day->openings() item=opening}
                                            {assign var=key value=short_reservation_date}
                                            {if $opening->SameDate()}
                                                {assign var=key value=period_time}
                                            {/if}

                                            <button type="button"
                                                class="badge rounded-pill bg-success-subtle text-success-emphasis border border-success-subtle py-2 px-2 opening"
                                                aria-describedby="availability-resource-{$resource->Id} availability-day-{$resource->Id}-{$day@index}"
                                                data-resourceid="{$resource->Id}"
                                                data-startdate="{format_date date=$opening->Start() key=system_datetime}"
                                                data-enddate="{format_date date=$opening->End() key=system_datetime}">
                                                {format_date date=$opening->Start() key=period_time} -
                                                {format_date date=$opening->End() key=$key}
                                            </button>
                                        {/foreach}
                                    </dd>
                                </div>
                            {/foreach}
                        </dl>
                    </li>
                {/foreach}
            </ul>
        </div>
    </div>
{/if}
