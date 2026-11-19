<!DOCTYPE html>
<html lang="{$HtmlLang}" dir="{$HtmlTextDirection}" data-bs-theme="{if $cssColorMode eq 'dark'}dark{else}light{/if}"
    data-lb-color-mode="{$cssColorMode}">

<head>
    <title>{if isset($TitleKey) && $TitleKey neq ''}{translate key=$TitleKey args=$TitleArgs}{else}{$Title}{/if}</title>
    <meta http-equiv="Content-Type" content="text/html; charset={$Charset}" />
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex" />
    <meta name="color-scheme" content="{if $cssColorMode eq 'auto'}light dark{else}{$cssColorMode}{/if}" />
    {* Loaded before any CSS so pages don't flash light before switching to dark. *}
    {jsfile src="color-mode.js"}
    {if isset($ShouldLogout) && $ShouldLogout}
        <meta http-equiv="REFRESH"
            content="{$SessionTimeoutSeconds};URL={$Path}logout.php?{QueryStringKeys::REDIRECT}={$smarty.server.REQUEST_URI|urlencode}" />
    {/if}
    {if !empty($FaviconIsShipped)}
        {* PNG for browsers without SVG favicons; its `sizes` attribute keeps Chrome on the SVG *}
        <link rel="icon" href="{$Path}favicon.png" sizes="62x75" type="image/png" />
        {* The version makes browsers load the icon again when a release changes it *}
        <link rel="icon" href="{$Path}{$FaviconUrl}?v={$Version}" type="image/svg+xml" />
    {else}
        <link rel="icon" href="{$Path}{$FaviconUrl}" />
    {/if}
    <!-- JavaScript -->
    {if isset($UseLocalJquery) && $UseLocalJquery}
        {vendor_js src="jquery/3.3.1/jquery-3.3.1.min.js"}
        {vendor_js src="jquery-migrate/3.6.0/jquery-migrate-3.6.0.min.js"}
        {vendor_js src="jquery-ui/1.14.2/js/jquery-ui.1.14.2.min.js"}
        {vendor_js src="bootstrap/5.3.3/js/bootstrap.bundle.min.js"}
    {else}
        <script src="https://code.jquery.com/jquery-3.3.1.min.js"
            integrity="sha256-FgpCb/KJQlLNfOu91ta32o/NMZxltwRo8QtmkMRdAu8=" crossorigin="anonymous"></script>
        <script src="https://code.jquery.com/jquery-migrate-3.6.0.min.js"
            integrity="sha256-LWwll4H5AAC/20gH21NFgk4rYMvZhvc1KD0c5iG7QvM=" crossorigin="anonymous"></script>
        <script src="https://code.jquery.com/ui/1.14.2/jquery-ui.min.js"
            integrity="sha256-mblSWfbYzaq/f+4akyMhE6XELCou4jbkgPv+JQPER2M=" crossorigin="anonymous"></script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
            integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous">
        </script>
    {/if}

    <!-- End JavaScript -->

    <!-- CSS -->
    {if isset($UseLocalJquery) && $UseLocalJquery}
        {vendor_css src="jquery-ui/1.14.2/css/jquery-ui.1.14.2.min.css"}
        {vendor_css src="bootstrap-icons/1.11.3/css/bootstrap-icons.min.css"}
        {vendor_css src="bootstrap/5.3.3/css/bootstrap.css"}
        {vendor_css src="flatpickr/4.6.13/css/flatpickr.min.css"}
        {if isset($Trumbowyg) && $Trumbowyg}
            {vendor_css src="trumbowyg/2.27.3/css/trumbowyg.min.css"}
        {/if}
        {if isset($DataTable) && $DataTable}
            {vendor_css src="datatables/3.0.1/css/dataTables.bootstrap5.min.css"}
            {if isset($Responsive) && $Responsive}
                {vendor_css src="datatables-responsive/4.0.1/css/responsive.bootstrap5.min.css"}
            {/if}
            {vendor_css src="datatables-buttons/4.0.1/css/buttons.bootstrap5.min.css"}
        {/if}
    {else}
        <link rel="stylesheet" href="https://code.jquery.com/ui/1.14.2/themes/smoothness/jquery-ui.css" type="text/css" />
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"
            integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css"
            integrity="sha384-RkASv+6KfBMW9eknReJIJ6b3UnjKOKC5bOUaNgIY778NFbQ8MtWq9Lr/khUgqtTt" crossorigin="anonymous">
        {if isset($Trumbowyg) && $Trumbowyg}
            <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/Trumbowyg/2.27.3/ui/trumbowyg.min.css"
                type="text/css" />
        {/if}
        {if isset($DataTable) && $DataTable}
            <link href="https://cdn.datatables.net/3.0.1/css/dataTables.bootstrap5.min.css" rel="stylesheet" integrity="sha384-OlHQFPrLwnmeXJfLPQ4jqFbOgPdCIW0hRoNKjPLyIZv7FxVwt3dythZstNHJQRtV" crossorigin="anonymous">
            {if isset($Responsive) && $Responsive}
                <link href="https://cdn.datatables.net/responsive/4.0.1/css/responsive.bootstrap5.min.css" rel="stylesheet" integrity="sha384-IccFVZxMebKzou2YAT+5kHCpRTtvbJKtU1WS6PmGGeO3LvfGhMNgmeDE5k59j9Qk" crossorigin="anonymous">
            {/if}
            <link href="https://cdn.datatables.net/buttons/4.0.1/css/buttons.bootstrap5.min.css" rel="stylesheet" integrity="sha384-bYPwNBWmi1WFXmRpFZBo/GIeUEOJhbZ+Lcavx5JEeGMZVFxBtV7+FXUtsJZd/+yD" crossorigin="anonymous">
        {/if}
    {/if}
    {if isset($Select2) && $Select2}
        {if isset($UseLocalJquery) && $UseLocalJquery}
            {vendor_css src="select2/4.1.0/css/select2.min.css"}
        {else}
            <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0/dist/css/select2.min.css" rel="stylesheet" />
        {/if}
    {/if}

    {if isset($CssFontStylesheet) && $CssFontStylesheet neq ''}
        {cssfile src=$CssFontStylesheet}
    {/if}
    {cssfile src="librebooking.css"}
    {if isset($cssFiles) && $cssFiles neq ''}
        {assign var='CssFileList' value=$cssFiles|split:','}
        {foreach from=$CssFileList item=cssFile}
            {cssfile src=$cssFile}
        {/foreach}
    {/if}
    {if isset($CssUrl) && $CssUrl neq ''}
        {cssfile src=$CssUrl}
    {/if}
    {if isset($CssStylingFile) && $CssStylingFile neq ''}
        {cssfile src='styling-plugin.php'}
    {/if}
    {if isset($CssExtensionFile) && $CssExtensionFile neq ''}
        {cssfile src=$CssExtensionFile}
    {/if}

    {if isset($printCssFiles) && $printCssFiles neq ''}
        {assign var='PrintCssFileList' value=$printCssFiles|split:','}
        {foreach from=$PrintCssFileList item=cssFile}
            <link rel='stylesheet' type='text/css' href='{$Path}{$cssFile}' media='print' />
        {/foreach}
    {/if}

    <!-- End CSS -->
</head>

<body data-lb-theme='{$cssTheme}' data-font='{$CssFont|escape}'>

    <noscript>
        <div class="alert alert-warning text-center m-2" role="alert">
            {translate key="JavascriptRequired"}
        </div>
    </noscript>

    {* Alert everyone if `script.url` is unset or missing the required `/Web` suffix, as either will cause issues. *}
    {if !isset($ScriptUrl) || $ScriptUrl eq ''}
        <div id="script-url-warning" class="alert alert-danger text-center m-2" role="alert">
            {translate key="ScriptUrlNotConfigured"}
        </div>
    {elseif !empty($ScriptUrlMissingWebSuffix)}
        <div id="script-url-web-suffix-warning" class="alert alert-danger text-center m-2" role="alert">
            {translate key="ScriptUrlMissingWebSuffix"}
        </div>
    {/if}

    {if !empty($IsImpersonating)}
        <div class="alert alert-warning text-center m-2" role="alert" id="impersonation-banner">
            {$ImpersonationBannerText}
            <a href="#" id="switch-back-link" class="alert-link fw-bold ms-2">{translate key="SwitchBackToMyAccount"}</a>
        </div>
    {/if}

    {if !isset($HideNavBar) || $HideNavBar == false}
        <div class="d-flex align-items-center gap-2 m-2">
            <a class="navbar-brand" href="{$HomeUrl}">
                {if !empty($LogoSvg)}
                    <span class="logo logo-svg" role="img" aria-label="{$Title}">{$LogoSvg nofilter}</span>
                {else}
                    <img src="{$Path}{$LogoUrl}?{$Version}" alt="{$Title}" class="logo">
                {/if}
            </a>
            <div class="border-start ps-2 d-flex flex-column">
                {if $CompanyName neq ''}
                    <h5 class="mb-0"><a class="link-primary" href="{$CompanyUrl}">{$CompanyName}</a></h5>
                {/if}
                <h5 class="mb-0"><a class="link-primary" href="{$HomeUrl}">{$AppTitle}</a></h5>
            </div>
        </div>
        <nav class="navbar navbar-expand-lg bg-body-tertiary shadow-sm py-2 sticky-top">
            <div class="container-fluid">
                <button type="button" class="navbar-toggler" data-bs-toggle="collapse"
                    data-bs-target="#librebooking-navigation" aria-controls="librebooking-navigation" aria-expanded="false"
                    aria-label="{translate key=ShowHideNavigation}">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="librebooking-navigation">
                    <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                        {if isset($LoggedIn) && $LoggedIn}
                            <li class="nav-item" id="navDashboard"><a class="nav-link link-primary"
                                    href="{$Path}{Pages::DASHBOARD}">{translate key="Dashboard"}</a></li>
                            <li class="nav-item dropdown" id="navMyAccountDropdown">
                                <a href="#" class="nav-link  link-primary dropdown-toggle" role="button"
                                    data-bs-toggle="dropdown">{translate key="MyAccount"}</a>
                                <ul class="dropdown-menu">
                                    <li id="navProfile"><a class="dropdown-item"
                                            href="{$Path}{Pages::PROFILE}">{translate key="Profile"}</a></li>
                                    <li id="navPassword"><a class="dropdown-item"
                                            href="{$Path}{Pages::PASSWORD}">{translate key="ChangePassword"}</a></li>
                                    <li id="navNotification">
                                        <a class="dropdown-item"
                                            href="{$Path}{Pages::NOTIFICATION_PREFERENCES}">{translate key="NotificationPreferences"}</a>
                                    </li>
                                    {if isset($ShowParticipation) && $ShowParticipation}
                                        <li id="navInvitations">
                                            <a class="dropdown-item"
                                                href="{$Path}{Pages::PARTICIPATION}">{translate key="OpenInvitations"}</a>
                                        </li>
                                    {/if}
                                    {if isset($CreditsEnabled) && $CreditsEnabled}
                                        <li id="navUserCredits">
                                            <a class="dropdown-item" href="{$Path}{Pages::CREDITS}">{translate key="Credits"}</a>
                                        </li>
                                    {/if}
                                </ul>
                            </li>
                            <li class="nav-item dropdown" id="navScheduleDropdown">
                                <a href="#" class="nav-link link-primary dropdown-toggle" role="button"
                                    data-bs-toggle="dropdown">{translate key="Schedule"}</a>
                                <ul class="dropdown-menu">
                                    <li id="navBookings"><a class="dropdown-item"
                                            href="{$Path}{Pages::SCHEDULE}">{translate key="Bookings"}</a>
                                    </li>
                                    <li>
                                        <hr class="dropdown-divider">
                                    </li>
                                    <li id="navMyCalendar"><a class="dropdown-item"
                                            href="{$Path}{Pages::MY_CALENDAR}">{translate key="MyCalendar"}</a></li>
                                    <li id="navResourceCalendar"><a class="dropdown-item"
                                            href="{$Path}{Pages::CALENDAR}">{translate key="ResourceCalendar"}</a></li>
                                    <!--<li class="menuitem"><a href="#">{translate key="Current Status"}</a></li>-->
                                    <li>
                                        <hr class="dropdown-divider">
                                    </li>
                                    <li id="navFindATime"><a class="dropdown-item"
                                            href="{$Path}{Pages::OPENINGS}">{translate key="FindATime"}</a>
                                    </li>
                                    <li id="navFindATime"><a class="dropdown-item"
                                            href="{$Path}{Pages::SEARCH_RESERVATIONS}">{translate key="SearchReservations"}</a>
                                    </li>
                                </ul>
                            </li>
                            <li class="nav-item dropdown" id="navReportsDropdown">
                                <a href="#" class="nav-link link-primary dropdown-toggle" role="button"
                                    data-bs-toggle="dropdown">{translate key="Check"}</a>
                                <ul class="dropdown-menu">
                                    <li id="CheckResources"><a class="dropdown-item"
                                            href="{$Path}view_resources.php">{translate key=Resources}</a>
                                    </li>
                                    <li id="CheckSchedules"><a class="dropdown-item"
                                            href="{$Path}view_schedules.php">{translate key=Schedules}</a>
                                    </li>
                                </ul>
                            </li>
                            {if isset($CanViewAdmin) && $CanViewAdmin}
                                <li class="nav-item dropdown" id="navApplicationManagementDropdown">
                                    <a href="#" class="nav-link link-primary dropdown-toggle" role="button"
                                        data-bs-toggle="dropdown">{translate key="ApplicationManagement"}</a>
                                    <ul class="dropdown-menu">
                                        <li id="navManageReservations"><a class="dropdown-item"
                                                href="{$Path}admin/manage_reservations.php">{translate key="ManageReservations"}</a>
                                        </li>
                                        <li id="navManageBlackouts"><a class="dropdown-item"
                                                href="{$Path}admin/manage_blackouts.php">{translate key="ManageBlackouts"}</a>
                                        </li>
                                        <li id="navManageQuotas"><a class="dropdown-item"
                                                href="{$Path}admin/manage_quotas.php">{translate key="ManageQuotas"}</a>
                                        </li>
                                        <li>
                                            <hr class="dropdown-divider">
                                        </li>
                                        <li id="navManageSchedules"><a class="dropdown-item"
                                                href="{$Path}admin/manage_schedules.php">{translate key="ManageSchedules"}</a>
                                        <li id="navManageResources"><a class="dropdown-item"
                                                href="{$Path}admin/manage_resources.php">{translate key="ManageResources"}</a>
                                        </li>
                                        <li id="navManageAccessories"><a class="dropdown-item"
                                                href="{$Path}admin/manage_accessories.php">{translate key="ManageAccessories"}</a>
                                        </li>

                                        <li>
                                            <hr class="dropdown-divider">
                                        </li>
                                        <li id="navManageUsers"><a class="dropdown-item"
                                                href="{$Path}admin/manage_users.php">{translate key="ManageUsers"}</a>
                                        </li>
                                        <li id="navManageGroups"><a class="dropdown-item"
                                                href="{$Path}admin/manage_groups.php">{translate key="ManageGroups"}</a>
                                        </li>

                                        <li id="navManageAnnouncements"><a class="dropdown-item"
                                                href="{$Path}admin/manage_announcements.php">{translate key="ManageAnnouncements"}</a>
                                        </li>
                                        <li class="divider"></li>
                                        {if isset($PaymentsEnabled) && $PaymentsEnabled}
                                            <li id="navManagePayments"><a class="dropdown-item"
                                                    href="{$Path}admin/manage_payments.php">{translate key="ManagePayments"}</a>
                                            </li>
                                        {/if}
                                        <li id="navManageAttributes"><a class="dropdown-item"
                                                href="{$Path}admin/manage_attributes.php">{translate key="CustomAttributes"}</a>
                                        </li>
                                    </ul>
                                </li>
                            {/if}
                            {if isset($CanViewResponsibilities) && $CanViewResponsibilities}
                                <li class="nav-item dropdown" id="navResponsibilitiesDropdown">
                                    <a href="#" class="nav-link link-primary dropdown-toggle" role="button"
                                        data-bs-toggle="dropdown">{translate key="Responsibilities"}</a>
                                    <ul class="dropdown-menu">
                                        {if isset($CanViewGroupAdmin) && $CanViewGroupAdmin}
                                            <li id="navResponsibilitiesGAUsers"><a class="dropdown-item"
                                                    href="{$Path}admin/manage_group_users.php">{translate key="ManageUsers"}</a>
                                            </li>
                                            <li id="navResponsibilitiesGAReservations"><a class="dropdown-item"
                                                    href="{$Path}admin/manage_group_reservations.php">{translate key="GroupReservations"}</a>
                                            </li>
                                            <li id="navResponsibilitiesGAGroups"><a class="dropdown-item"
                                                    href="{$Path}admin/manage_admin_groups.php">{translate key="ManageGroups"}</a>
                                            </li>
                                        {/if}
                                        {if (isset($CanViewResourceAdmin) && $CanViewResourceAdmin) || (isset($CanViewScheduleAdmin) && $CanViewScheduleAdmin)}
                                            <li id="navResponsibilitiesRAResources"><a class="dropdown-item"
                                                    href="{$Path}admin/manage_admin_resources.php">{translate key="ManageResources"}</a>
                                            </li>
                                            <li id="navResponsibilitiesRABlackouts"><a class="dropdown-item"
                                                    href="{$Path}admin/manage_blackouts.php">{translate key="ManageBlackouts"}</a>
                                            </li>
                                        {/if}
                                        {if isset($CanViewResourceAdmin) && $CanViewResourceAdmin}
                                            <li id="navResponsibilitiesRAReservations">
                                                <a class="dropdown-item"
                                                    href="{$Path}admin/manage_resource_reservations.php">{translate key="ResourceReservations"}</a>
                                            </li>
                                        {/if}
                                        {if isset($CanViewScheduleAdmin) && $CanViewScheduleAdmin}
                                            <li id="navResponsibilitiesSASchedules">
                                                <a class="dropdown-item"
                                                    href="{$Path}admin/manage_admin_schedules.php">{translate key="ManageSchedules"}</a>
                                            </li>
                                            <li id="navResponsibilitiesSAReservations">
                                                <a class="dropdown-item"
                                                    href="{$Path}admin/manage_schedule_reservations.php">{translate key="ScheduleReservations"}</a>
                                            </li>
                                        {/if}
                                        <li id="navResponsibilitiesAnnouncements">
                                            <a class="dropdown-item"
                                                href="{$Path}admin/manage_announcements.php">{translate key="ManageAnnouncements"}</a>
                                        </li>
                                    </ul>
                                </li>
                            {/if}
                            {if isset($CanViewReports) && $CanViewReports}
                                <li class="nav-item dropdown" id="navReportsDropdown">
                                    <a href="#" class="nav-link link-primary dropdown-toggle" role="button"
                                        data-bs-toggle="dropdown">{translate key="Reports"}</a>
                                    <ul class="dropdown-menu">
                                        <li id="navGenerateReport">
                                            <a class="dropdown-item"
                                                href="{$Path}reports/{Pages::REPORTS_GENERATE}">{translate key=GenerateReport}</a>
                                        </li>
                                        <li id="navSavedReports">
                                            <a class="dropdown-item"
                                                href="{$Path}reports/{Pages::REPORTS_SAVED}">{translate key=MySavedReports}</a>
                                        </li>
                                        <li id="navCommonReports">
                                            <a class="dropdown-item"
                                                href="{$Path}reports/{Pages::REPORTS_COMMON}">{translate key=CommonReports}</a>
                                        </li>
                                    </ul>
                                </li>
                            {/if}
                        {/if}

                    </ul>
                    <ul class="navbar-nav navbar-right">
                        {if isset($ShowScheduleLink) && $ShowScheduleLink}
                            <li class="nav-item dropdown" id="navScheduleDropdown">
                                <a href="#" class="nav-link link-primary dropdown-toggle" role="button"
                                    data-bs-toggle="dropdown">{translate key="Schedule"}</a>
                                <ul class="dropdown-menu">
                                    <li id="navViewSchedule"><a class="dropdown-item"
                                            href="view-schedule.php">{translate key='ViewSchedule'}</a>
                                    </li>
                                    <li id="navViewCalendar"><a class="dropdown-item"
                                            href="view-calendar.php">{translate key='ViewCalendar'}</a>
                                    </li>
                                </ul>
                            </li>
                        {/if}
                        {if isset($CanViewAdmin) && $CanViewAdmin}
                            <li class="nav-item dropdown" id="navHelpDropdown">
                                <a href="#" class="nav-link link-primary dropdown-toggle" role="button"
                                    data-bs-toggle="dropdown">
                                    <span class="visually-hidden">Configuration</span>
                                    <i class="bi bi-gear-fill"></i>
                                    {if isset($ShowNewVersion) && $ShowNewVersion}<span
                                            class="badge badge-new-version new-version"
                                        id="newVersionBadge">{translate key=NewVersion}</span>{/if}
                                </a>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    {if isset($EnableConfigurationPage) && $EnableConfigurationPage}
                                        <li id="navManageConfiguration"><a class="dropdown-item"
                                                href="{$Path}admin/manage_configuration.php">{translate key="ManageConfiguration"}</a>
                                        </li>
                                    {/if}
                                    <li id="navEmailTemplates"><a class="dropdown-item"
                                            href="{$Path}admin/manage_email_templates.php">{translate key="ManageEmailTemplates"}</a>
                                    </li>
                                    <li id="navLookAndFeel"><a class="dropdown-item"
                                            href="{$Path}admin/manage_theme.php">{translate key="LookAndFeel"}</a>
                                    </li>
                                    <li id="navImport"><a class="dropdown-item"
                                            href="{$Path}admin/ics_import.php">{translate key="Import"}</a>
                                    </li>
                                    <li id="navServerSettings"><a class="dropdown-item"
                                            href="{$Path}admin/server_settings.php">{translate key="ServerSettings"}</a>
                                    </li>
                                    <li id="navDataCleanup"><a class="dropdown-item"
                                            href="{$Path}admin/data_cleanup.php">{translate key="DataCleanup"}</a>
                                    </li>
                                    {if isset($ShowNewVersion) && $ShowNewVersion}
                                        <li>
                                            <hr class="dropdown-divider">
                                        </li>
                                        <li id="navNewVersion" class="new-version">
                                            <a class="dropdown-item"
                                                href="https://github.com/LibreBooking/librebooking/releases">{translate key=WhatsNew}</a>
                                        </li>
                                    {/if}
                                </ul>
                            </li>
                        {/if}
                        {if isset($LoggedIn) && $LoggedIn && count($AvailableLanguages) > 1}
                            <li class="nav-item dropdown" id="navLanguageDropdown">
                                <a href="#" class="nav-link link-primary dropdown-toggle" role="button"
                                    data-bs-toggle="dropdown" aria-label="{translate key=ChangeLanguage}"
                                    title="{translate key=ChangeLanguage}">
                                    <span class="visually-hidden">{translate key=ChangeLanguage}</span>
                                    <i class="bi bi-globe-americas" aria-hidden="true"></i>
                                </a>
                                <ul class="dropdown-menu dropdown-menu-end" id="languageDropdownMenu"
                                    style="max-height: 70vh; overflow-y: auto; min-width: 14rem;">
                                    {foreach from=$AvailableLanguages item=lang}
                                        <li>
                                            <a class="dropdown-item {if $CurrentLanguage == $lang->GetLanguageCode()}active{/if}"
                                                href="#" data-lang-code="{$lang->GetLanguageCode()}">
                                                {$lang->GetDisplayName()}
                                            </a>
                                        </li>
                                    {/foreach}
                                </ul>
                            </li>
                        {/if}
                        <li class="nav-item dropdown" id="navColorModeDropdown">
                            <a href="#" class="nav-link link-primary dropdown-toggle" role="button"
                                data-bs-toggle="dropdown" aria-label="{translate key=ColorMode}"
                                title="{translate key=ColorMode}">
                                <span class="visually-hidden">{translate key=ColorMode}</span>
                                <i class="bi bi-circle-half" id="colorModeIcon" aria-hidden="true"></i>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end" id="colorModeDropdownMenu">
                                <li>
                                    <button type="button" class="dropdown-item" data-lb-color-mode-value="light"
                                        aria-pressed="false">
                                        <i class="bi bi-sun-fill me-2" aria-hidden="true"></i>{translate key=ColorModeLight}
                                    </button>
                                </li>
                                <li>
                                    <button type="button" class="dropdown-item" data-lb-color-mode-value="dark"
                                        aria-pressed="false">
                                        <i class="bi bi-moon-stars-fill me-2" aria-hidden="true"></i>{translate key=ColorModeDark}
                                    </button>
                                </li>
                                <li>
                                    <button type="button" class="dropdown-item" data-lb-color-mode-value="auto"
                                        aria-pressed="false">
                                        <i class="bi bi-circle-half me-2" aria-hidden="true"></i>{translate key=ColorModeAuto}
                                    </button>
                                </li>
                            </ul>
                        </li>
                        <li class="nav-item dropdown" id="navHelpDropdown">
                            <a href="#" class="nav-link link-primary dropdown-toggle" role="button"
                                data-bs-toggle="dropdown">{translate key="Help"}</a>
                            <ul class="dropdown-menu  dropdown-menu-end">
                                <li id="navHelp"><a class="dropdown-item"
                                        href="https://librebooking.readthedocs.io/en/latest/">{translate key=Help}</a>
                                </li>
                                {if isset($CanViewAdmin) && $CanViewAdmin}
                                    <li id="navHelpAdmin"><a class="dropdown-item"
                                            href="https://librebooking.readthedocs.io/en/latest/ADMINISTRATION.html">{translate key=Administration}</a>
                                    </li>
                                {/if}
                                <li id="navAbout"><a class="dropdown-item"
                                        href="{$Path}help.php?ht=about">{translate key=About}</a></li>
                            </ul>
                        </li>
                        {if isset($LoggedIn) && $LoggedIn}
                            <li class="nav-item" id="navSignOut"><a class="nav-link link-primary"
                                    href="{$Path}logout.php">{translate key="SignOut"}</a></li>
                        {else}
                            <li class="nav-item" id="navLogIn"><a class="nav-link  link-primary"
                                    href="{$Path}index.php">{translate key="LogIn"}</a></li>
                        {/if}
                    </ul>
                </div>
            </div>
        </nav>
    {/if}

<div id="main" class="container-fluid my-3" role="main">
