{* ALTCHA: the widget fetches a challenge, solves it when the page has loaded
   and posts the solution in the captcha field. *}
<script type="module" src="{$Path}assets/vendor/altcha/3.9.0/js/altcha.i18n.min.js?v={$Version}"></script>
{capture name=widget}
    <altcha-widget id="altcha" {formname key=CAPTCHA} challenge="{$Path}Services/Authentication/altcha-challenge.php"
        configuration="{$AltchaConfiguration|escape}"></altcha-widget>
{/capture}
{if $inputGroup}
    {* On the login form the captcha is a field like the ones above it. *}
    <div class="input-group">
        <span class="input-group-text"><i class="bi bi-shield-check"></i></span>
        {$smarty.capture.widget nofilter}
    </div>
{else}
    {$smarty.capture.widget nofilter}
{/if}
<script>
    // A challenge is valid for ten minutes; a form left open longer gets a new
    // one. At most one a minute: with a clock far ahead of the server every new
    // challenge has expired at once, and the widget then stays expired.
    (function () {
        var refreshedAt = 0;
        document.getElementById('altcha').addEventListener('expired', function () {
            if (Date.now() - refreshedAt < 60000) {
                return;
            }
            refreshedAt = Date.now();
            this.reset();
            this.verify();
        });
    })();
</script>
