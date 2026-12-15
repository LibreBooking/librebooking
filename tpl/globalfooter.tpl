    </div><!-- close main-->
    <div id="button-up" class="bg-primary rounded-circle text-white">
        <i class="bi bi-chevron-double-up" aria-hidden="true"></i>
    </div>
    <footer class="bg-light border-top text-center py-1" role="contentinfo">
        {if $CompanyName neq ''}
            <div class="mb-2"><a class="link-primary" href="{$CompanyUrl}">{$CompanyName}</a></div>
        {/if}
        <div><a class="link-primary" href="https://github.com/LibreBooking/librebooking">LibreBooking - GPLv3 -
                {$DisplayVersion}</a></div>
        {if !empty($TemplateEngineName)}
            <div id="template-engine" class="small text-muted">Template engine: {$TemplateEngineName}</div>
        {/if}
    </footer>

    <div class="toast-container position-fixed bottom-0 end-0 p-3">
        <div id="clipboardCopyToast" class="toast align-items-center bg-primary text-white border-0 d-none" role="alert"
            aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    <i class="bi bi-check-circle-fill me-2"></i>{translate key=UrlCopiedToClipboard}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"
                    aria-label="{translate key=Close}"></button>
            </div>
        </div>
        <div id="defaultSetToast" class="toast align-items-center bg-primary text-white border-0 d-none" role="alert"
            aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    <i class="bi bi-check-circle-fill me-2"></i>{translate key=DefaultScheduleSet}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"
                    aria-label="{translate key=Close}"></button>
            </div>
        </div>
        {* Messages shared by every PopoverEditControl editor of the page (popover-edit.js) *}
        <div id="popoverEditMessages" hidden
            {foreach ['required' => 'PopoverRequiredError', 'invalid-integer' => 'PopoverInvalidIntegerError',
                'invalid-number' => 'PopoverInvalidNumberError', 'save-error' => 'PopoverSaveError',
                'connection-error' => 'PopoverConnectionError', 'clear' => 'PopoverClear',
                'rich-text-unavailable' => 'PopoverRichTextUnavailable',
                'suggestion-required' => 'PopoverSuggestionRequired',
                'suggestions-hint' => 'PopoverSuggestionsHint',
                'accept' => 'Accept', 'cancel' => 'Cancel'] as $name => $key}
                {capture assign=popoverMessage}{translate key=$key}{/capture}
                data-{$name}="{$popoverMessage|escape:'html'}"
            {/foreach}></div>
        <div id="inlineEditSavedToast" class="toast align-items-center bg-primary text-white border-0 d-none" role="alert"
            aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    <i class="bi bi-check-circle-fill me-2"></i>{translate key=PopoverSaved}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"
                    aria-label="{translate key=Close}"></button>
            </div>
        </div>
    </div>

    <script type="text/javascript">
        init();

        {if !empty($IsImpersonating)}
            $('#switch-back-link').on('click', function(e) {
                e.preventDefault();
                $.post('{$Path|escape:'javascript'}switch_back.php', {
                    '{FormKeys::CSRF_TOKEN}': '{$CSRFToken|escape:'javascript'}'
                }, null, 'json').done(function(data) {
                    if (data && data.success) {
                        window.location.href = '{$Path|escape:'javascript'}' + data.redirect;
                    } else {
                        console.error('Switch back failed', data);
                    }
                }).fail(function(jqXHR, textStatus, errorThrown) {
                    console.error('Switch back request failed', textStatus, errorThrown);
                });
            });
        {/if}

        {if isset($LoggedIn) && $LoggedIn && count($AvailableLanguages) > 1}
            $('#languageDropdownMenu').on('click', 'a[data-lang-code]', function(e) {
                e.preventDefault();
                var langCode = $(this).data('lang-code');
                var csrfToken = '{$CSRFToken|escape:'javascript'}';
                $.post('{$Path|escape:'javascript'}ajax/change_language.php', {
                    '{FormKeys::LANGUAGE}': langCode,
                    '{FormKeys::CSRF_TOKEN}': csrfToken
                }, 'json').done(function(data) {
                    if (data && data.success) {
                        window.location.reload();
                    } else {
                        console.error('Language change failed', data);
                    }
                }).fail(function(jqXHR, textStatus, errorThrown) {
                    console.error('Language change request failed', textStatus, errorThrown);
                });
            });
        {/if}
    </script>

    {if !empty($GoogleAnalyticsTrackingId)}
        <!-- Google tag (gtag.js) - Google Analytics -->
        <script async src="https://www.googletagmanager.com/gtag/js?id={$GoogleAnalyticsTrackingId}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            {literal}function gtag(){dataLayer.push(arguments);}{/literal}
            gtag('js', new Date());
            gtag('config', '{$GoogleAnalyticsTrackingId}');
        </script>
    {/if}

    </body>

</html>
