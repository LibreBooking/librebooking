{include file='globalheader.tpl'}

<div id="page-external-auth-login-error">
    <div id="externalLoginError" class="alert alert-danger">
        {foreach from=$Errors item=error}
            <div>{$error|escape:'html'}</div>
        {/foreach}
    </div>

    <a href="{$ScriptUrl|escape:'html'}" class="btn btn-outline-secondary col-12">{translate key=Login}</a>
</div>

{include file="javascript-includes.tpl"}
{include file='globalfooter.tpl'}