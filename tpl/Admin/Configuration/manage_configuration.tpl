{include file='globalheader.tpl'}

<div id="page-manage-configuration" class="admin-page">

    <h1 class="border-bottom mb-3">{translate key=ManageConfiguration}</h1>

    {if $ShowScriptUrlWarning}
        <div class="alert alert-danger">
            {translate key=ScriptUrlWarning args="$CurrentScriptUrl,$SuggestedScriptUrl"}
        </div>
    {/if}

    {if $IsEnvPresent}
        <div class="alert alert-warning">
            {translate key=ConfigurationEnvWarning}
        </div>
    {/if}

    <form id="frmConfigFile" method="GET" action="{$SCRIPT_NAME}" role="form">
        <div class="form-group mb-2">
            <label for="cf" class="fw-bold">{translate key=File}</label>
            {capture assign=unsavedConfirm}{translate key=ConfigUnsavedChangesSwitchFile}{/capture}
            <select name="cf" id="cf" class="form-select form-select-sm"
                data-unsaved-confirm="{$unsavedConfirm|escape:'html'}">
                {foreach from=$ConfigFiles item=file}
                    {assign var=selected value=""}
                    {if $file->Location eq $SelectedFile}{assign var=selected value="selected='selected'"}{/if}
                    <option value="{$file->Location}" {$selected}>{$file->Name}</option>
                {/foreach}
            </select>
        </div>
    </form>

    {function name="list_settings"}
        <div class="row gy-4 mb-3">
            {foreach from=$settings item=setting}
                {assign value='col-sm-6' var=rowCss}
                {assign var="name" value=$setting->Name}
                {assign var="disabled" value=$setting->hasEnv ? 'disabled' : ''}
                <div class="{$rowCss}" data-config-key="{$setting->CanonicalLookupKey|escape}"
                    {if !empty($setting->Requires)}data-requires="{$setting->Requires|json_encode|escape}"{/if}>
                    <div class="form-group">
                        <label for="{$name}" class="fw-bold">{$setting->Label} <span
                                class="fw-normal text-muted">({$setting->CanonicalLookupKey|escape})</span></label>
                        {if $setting->Description}
                            <div class="form-text config-description mt-0 mb-1">{$setting->Description|escape}</div>
                        {/if}
                        {if $setting->Key == $DefaultTimezoneKey}
                            <select id="{$name}" name="{$name}" {$disabled} class="form-select form-select-sm">
                                {html_options values=$TimezoneValues output=$TimezoneOutput selected=$setting->Value}
                            </select>
                        {elseif $setting->Key == $DefaultLanguageKey}
                            <select id="{$name}" name="{$name}" {$disabled} class="form-select form-select-sm">
                                {object_html_options options=$Languages key='GetLanguageCode' label='GetDisplayName' selected=$setting->Value|strtolower}
                            </select>
                        {elseif $setting->Key == $DefaultHomepageKey}
                            <select id="default__homepage|" name="{$name}" {$disabled} class="form-select form-select-sm">
                                {html_options options=$setting->Choices  selected=$setting->Value}
                            </select> <a href="#" id="applyHomepage" class="link-primary">{translate key=ApplyToCurrentUsers}</a>
                        {elseif $setting->IsPrivate}
                            <input id="{$name}" type="password" size="50" name="{$name}" {$disabled}
                                value="{$setting->Value|escape}" class="form-control form-control-sm" />
                        {elseif $setting->AllowCustom && is_array($setting->Choices)}
                            <input type="text" id="{$name}" name="{$name}" {$disabled}
                                   class="form-control form-control-sm"
                                   value="{$setting->Value|escape}"
                                   list="{$name}-list" />
                            <datalist id="{$name}-list">
                                {foreach $setting->Choices as $choiceKey => $choiceLabel}
                                    {if $choiceKey !== ''}
                                        <option value="{$choiceKey|escape}" label="{$choiceLabel|escape}"></option>
                                    {/if}
                                {/foreach}
                            </datalist>
                        {elseif is_array($setting->Choices)}
                            <select id="{$name}" name="{$name}" {$disabled} class="form-select form-select-sm">
                                {html_options options=$setting->Choices  selected=$setting->Value}
                            </select>
                        {elseif $setting->Type == ConfigSettingType::String}
                            <input id="{$name}" type="text" size="50" name="{$name}" {$disabled} value="{$setting->Value|escape}"
                                class="form-control form-control-sm" />
                        {elseif $setting->Type == ConfigSettingType::Integer}
                            <input id="{$name}" type="number" size="50" name="{$name}" {$disabled} value="{$setting->Value|escape}"
                                class="form-control form-control-sm" />
                        {else}
                            <div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" id="radio{$name}t" type="radio" value="true" name="{$name}"
                                        {$disabled} {if $setting->Value} checked="checked" {/if} />
                                    <label class="form-check-label" for="radio{$name}t">{translate key="True"}</label>
                                </div>
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" id="radio{$name}f" type="radio" value="false" name="{$name}"
                                        {$disabled} {if !$setting->Value} checked="checked" {/if} />
                                    <label class="form-check-label" for="radio{$name}f">{translate key="False"}</label>
                                </div>
                            </div>
                        {/if}
                        {if !empty($setting->Requires)}
                            <div class="form-text config-requires-hint" hidden>
                                {translate key=ConfigSettingRequires}
                                {foreach from=$setting->Requires item=requirement name=requirements}
                                    <span class="fw-bold">{$requirement.label|escape}</span>:
                                    {if $requirement.value === true}{translate key="True"}{elseif $requirement.value === false}{translate key="False"}{else}{$requirement.value|escape}{/if}{if !$smarty.foreach.requirements.last},{/if}
                                {/foreach}
                            </div>
                        {/if}
                    </div>
                </div>
            {/foreach}
        </div>
    {/function}


    {if !$IsPageEnabled}
        <div class="alert alert-danger">
            {translate key=ConfigurationUiNotEnabled}
        </div>
    {/if}

    {if !$IsConfigFileWritable}
        <div class="alert alert-danger">
            {translate key=ConfigurationFileNotWritable}
        </div>
    {/if}

    {if $IsPageEnabled && $IsConfigFileWritable}
        <div class="card shadow">
            <div class="card-body">
                {assign var=HelpUrl value="https://librebooking.readthedocs.io/en/latest/ADMINISTRATION.html"}
                <p class="text-muted mb-3">{translate key=ConfigurationUpdateHelp args=$HelpUrl}</p>
                <div id="updatedMessage" class="alert alert-success" style="display:none;">
                    {translate key=ConfigurationUpdated}
                </div>
                <div id="configSettings">
                    <form id="frmConfigSettings" method="post" ajaxAction="{ConfigActions::Update}"
                        action="{$smarty.server.SCRIPT_NAME}">
                        <div class="row my-3">
                            <div class="col-md-3 mb-3">
                                <div class="config-nav">
                                    <input type="search" id="configSearch" class="form-control form-control-sm mb-2"
                                        placeholder="{translate key=Search}" aria-label="{translate key=Search}" />
                                    <div class="nav nav-pills flex-column" id="configNav" role="tablist" aria-orientation="vertical">
                                        {if !empty($Settings)}
                                            <button type="button" class="nav-link active text-start text-capitalize"
                                                id="config-tab-general" data-bs-toggle="pill" data-bs-target="#config-general"
                                                role="tab" aria-controls="config-general" aria-selected="true">{translate key=GeneralConfigSettings}</button>
                                        {/if}
                                        {foreach from=$SectionSettings key=section item=settings name=sections}
                                            {assign var=parent value=$section|regex_replace:'/\.[^.]*$/':''}
                                            {assign var=isSub value=($parent != $section && isset($SectionSettings[$parent]))}
                                            {assign var=isActive value=(empty($Settings) && $smarty.foreach.sections.first)}
                                            <button type="button"
                                                class="nav-link text-start text-capitalize{if $isSub} ms-3{/if}{if $isActive} active{/if}"
                                                id="config-tab-section-{$section}" data-bs-toggle="pill" data-bs-target="#config-section-{$section}"
                                                role="tab" aria-controls="config-section-{$section}"
                                                aria-selected="{if $isActive}true{else}false{/if}">{if $isSub}{$section|regex_replace:'/^.*\./':''}{else}{$section}{/if}</button>
                                        {/foreach}
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-9">
                                <div class="tab-content">
                                    {if !empty($Settings)}
                                        <div id="config-general" class="tab-pane show active"
                                            role="tabpanel" aria-labelledby="config-tab-general">
                                            <fieldset>
                                                <div class="no-style config-settings">
                                                    {list_settings settings=$Settings}
                                                </div>
                                            </fieldset>
                                        </div>
                                    {/if}
                                    <div id="configNoResults" class="alert alert-info" hidden>{translate key=NoResultsFound}</div>
                                    {foreach from=$SectionSettings key=section item=settings name=sections}
                                        <div id="config-section-{$section}"
                                            class="tab-pane{if empty($Settings) && $smarty.foreach.sections.first} show active{/if}"
                                            role="tabpanel" aria-labelledby="config-tab-section-{$section}">
                                            <fieldset>
                                                <div class="no-style config-settings">
                                                    {list_settings settings=$settings}
                                                </div>
                                            </fieldset>
                                        </div>
                                    {/foreach}
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="setting_names" value="{$SettingNames}" />
                    </form>

                    <div class="sticky-bottom bg-body border-top py-2 d-flex gap-2">
                        <input type="button" value="{translate key=Update}" class='btn btn-primary save flex-grow-1' />
                        <input type="button" id="revertButton" value="{translate key=ConfigRevert}"
                            class="btn btn-secondary" disabled />
                    </div>
                </div>

                <form id="updateHomepageForm" method="post" ajaxAction="{ConfigActions::SetHomepage}"
                    action="{$smarty.server.SCRIPT_NAME}">
                    <input type="hidden" name="homepage_id" id="homepage_id" />
                </form>

                {csrf_token}
            </div>
        </div>

        {include file="javascript-includes.tpl"}

        {jsfile src="ajax-helpers.js"}
        {jsfile src="admin/configuration.js"}
        <script type="text/javascript">
            $(document).ready(function() {
                var config = new Configuration();
                config.init();
            });
        </script>
        <div class="modal" id="waitModal" tabindex="-1" role="dialog" aria-labelledby="waitModalLabel"
            data-bs-backdrop="static" aria-hidden="true">
            {include file="wait-box.tpl" translateKey='Working'}
        </div>
    {/if}
</div>
{include file='globalfooter.tpl'}
