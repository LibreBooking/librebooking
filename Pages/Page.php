<?php

require_once(ROOT_DIR . 'lib/ComposerDependenciesGuard.php');
EnsureComposerDependenciesInstalledForRequest();

require_once(ROOT_DIR . 'Pages/IPage.php');
require_once(ROOT_DIR . 'Pages/Pages.php');
require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'lib/Server/namespace.php');
require_once(ROOT_DIR . 'lib/Config/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Admin/ImageUploadDirectory.php');

use Detection\MobileDetect;
use LibreBooking\Application\Admin\AdminCheck;
use LibreBooking\Application\Admin\DatabaseSchemaCheck;
use LibreBooking\Application\Admin\EmailConfigurationCheck;
use LibreBooking\Common\Templating\EngineSelector;
use LibreBooking\Common\Templating\TemplateComparison;
use LibreBooking\Common\Templating\TemplateEngine;
use LibreBooking\Common\Templating\TemplateEngineOverride;
use LibreBooking\Common\Templating\TemplateRenderer;
use LibreBooking\Common\CssTheme;
use LibreBooking\Common\ThemedFavicon;

abstract class Page implements IPage
{
    private static ?string $displayVersion = null;

    private const DEFAULT_LOGO = 'img/librebooking.svg';

    private const DEFAULT_FAVICON = 'favicon.svg';

    private const MAINTENANCE_TEMPLATE = 'maintenance.tpl';

    private const JSON_TEMPLATE = 'json_data.tpl';

    /**
     * Stylesheet for each css.font choice, relative to Web/. 'none' loads no
     * bundled font. Keys must match ConfigKeys::CSS_FONT['choices'].
     */
    public const FONT_STYLESHEETS = [
        'inter' => 'assets/fonts/inter/v20/inter.css',
        'montserrat' => 'assets/fonts/montserrat/v31/montserrat.css',
        'nunito' => 'assets/fonts/nunito/v32/nunito.css',
        'merriweather' => 'assets/fonts/merriweather/v33/merriweather.css',
        'atkinson-hyperlegible' => 'assets/fonts/atkinson-hyperlegible/v12/atkinson-hyperlegible.css',
        'none' => '',
    ];

    /**
     * Renders the page's templates. It wraps $smarty, so both hold the same
     * template variables and validators.
     */
    protected TemplateRenderer $renderer;

    /**
     * @var SmartyPage
     */
    protected $smarty = null;

    /**
     * @var Server
     */
    protected $server = null;
    protected $path;

    protected $IsMobile = false;
    protected $IsTablet = false;
    protected $IsDesktop = true;

    protected function __construct($titleKey = '', $pageDepth = 0)
    {
        ExceptionHandler::SetExceptionHandler(new WebExceptionHandler([$this, 'RedirectToError']));

        $this->SetSecurityHeaders();

        $this->path = str_repeat('../', $pageDepth);
        $this->server = ServiceLocator::GetServer();
        TemplateEngineOverride::persistRequestedEngine();
        TemplateComparison::persistRequest();
        $resources = Resources::GetInstance();

        $smartyRenderer = new SmartyRenderer(resources: $resources, rootPath: $this->path);
        $this->renderer = $smartyRenderer;
        // The pages still call SmartyPage directly
        $this->smarty = $smartyRenderer->smarty();

        $userSession = ServiceLocator::GetServer()->GetUserSession();
        $this->smarty->assign('Timezone', $userSession->Timezone);
        $this->smarty->assign('Charset', $resources->Charset);
        $this->smarty->assign('CurrentLanguage', $resources->CurrentLanguage);
        $this->smarty->assign('AvailableLanguages', $resources->AvailableLanguages);
        $this->smarty->assign('HtmlLang', $resources->HtmlLang);
        $this->smarty->assign('HtmlTextDirection', $resources->TextDirection);
        $appTitle = Configuration::Instance()->GetKey(ConfigKeys::APP_TITLE);
        $pageTile = $resources->GetString($titleKey);
        $this->smarty->assign('Title', (empty($appTitle) ? 'LibreBooking' : $appTitle) . (empty($pageTile) ? '' : ' - ' . $pageTile));
        $this->smarty->assign('AppTitle', (empty($appTitle) ? 'LibreBooking' : $appTitle));
        $companyName = Configuration::Instance()->GetKey(ConfigKeys::COMPANY_NAME);
        $companyUrl = Configuration::Instance()->GetKey(ConfigKeys::COMPANY_URL);
        $this->smarty->assign('CompanyName', (empty($companyName) ? '' : $companyName));
        $this->smarty->assign('CompanyUrl', (empty($companyUrl) ? '' : $companyUrl));
        $this->smarty->assign('CalendarJSFile', $resources->CalendarLanguageFile);

        $this->smarty->assign('LoggedIn', $userSession->IsLoggedIn());
        $this->smarty->assign('CSRFToken', $userSession->CSRFToken);
        $this->smarty->assign('Version', Configuration::VERSION);
        $this->smarty->assign('DisplayVersion', $this->GetDisplayVersion());
        $this->smarty->assign('Path', $this->path);
        $scriptUrl = Configuration::Instance()->GetScriptUrl();
        $this->smarty->assign('ScriptUrl', $scriptUrl);
        $this->smarty->assign('ScriptUrlMissingWebSuffix', $scriptUrl !== '' && !str_ends_with(rtrim($scriptUrl, '/'), '/Web'));
        // Only administrators can act on these problems, so only they are told.
        // globalheader.tpl runs the checks, so requests that do not render it
        // (Ajax, JSON) run none.
        $this->smarty->assign(tpl_var: 'AdminChecks', value: $userSession->IsAdmin ? $this->AdminChecks() : []);
        $this->smarty->assign('UserName', !is_null($userSession) ? $userSession->FirstName : '');
        $this->smarty->assign('DisplayWelcome', $this->DisplayWelcome());
        $this->smarty->assign('UserId', $userSession->UserId);
        $this->smarty->assign('CanViewAdmin', $userSession->IsAdmin);
        $this->smarty->assign('CanViewGroupAdmin', $userSession->IsGroupAdmin);
        $this->smarty->assign('CanViewResourceAdmin', $userSession->IsResourceAdmin);
        $this->smarty->assign('CanViewScheduleAdmin', $userSession->IsScheduleAdmin);
        $this->smarty->assign('CanViewResponsibilities', !$userSession->IsAdmin && ($userSession->IsGroupAdmin || $userSession->IsResourceAdmin || $userSession->IsScheduleAdmin));
        $impersonator = $this->server->GetSession(name: SessionKeys::IMPERSONATOR_SESSION);
        $isImpersonating = $userSession->IsLoggedIn() && $impersonator instanceof UserSession;
        $this->smarty->assign(tpl_var: 'IsImpersonating', value: $isImpersonating);
        if ($isImpersonating) {
            // Not {translate args=}: it splits args on commas and doesn't HTML-escape.
            $name = htmlspecialchars(string: (string) $userSession->FullName());
            $bannerText = sprintf($resources->GetString(key: 'ImpersonationBannerText'), $name);
            $this->smarty->assign(tpl_var: 'ImpersonationBannerText', value: $bannerText);
        }
        $allowAllUsersToReports = Configuration::Instance()->GetKey(ConfigKeys::REPORTS_ALLOW_ALL_USERS, new BooleanConverter());
        $this->smarty->assign('CanViewReports', ($allowAllUsersToReports || $userSession->IsAdmin || $userSession->IsGroupAdmin || $userSession->IsResourceAdmin || $userSession->IsScheduleAdmin));

        $timeout = Configuration::Instance()->GetKey(ConfigKeys::INACTIVITY_TIMEOUT);
        if (!empty($timeout)) {
            $this->smarty->assign('SessionTimeoutSeconds', max($timeout, 1) * 60);
        }
        $this->smarty->assign('ShouldLogout', $this->GetShouldAutoLogout());
        $this->smarty->assign('CssExtensionFile', Configuration::Instance()->GetKey(ConfigKeys::CSS_EXTENSION_FILE));
        $this->smarty->assign('UseLocalJquery', Configuration::Instance()->GetKey(ConfigKeys::USE_LOCAL_JS_LIBS, new BooleanConverter()));
        $font = Configuration::Instance()->GetKey(configDef: ConfigKeys::CSS_FONT);
        if ($font === null || $font === '') {
            $font = ConfigKeys::CSS_FONT['default'];
        }
        // LB_CSS_FONT bypasses the config file's choice validation.
        if (!isset(self::FONT_STYLESHEETS[$font])) {
            error_log(message: '[CONFIG] Invalid css.font or LB_CSS_FONT value; using the default font.');
            $font = ConfigKeys::CSS_FONT['default'];
        }
        $this->smarty->assign(tpl_var: 'CssFont', value: $font);
        $this->smarty->assign(tpl_var: 'CssFontStylesheet', value: self::FONT_STYLESHEETS[$font]);
        $this->smarty->assign('EnableConfigurationPage', Configuration::Instance()->GetKey(ConfigKeys::PAGES_CONFIGURATION_ENABLED, new BooleanConverter()));
        $this->smarty->assign('ShowParticipation', !Configuration::Instance()->GetKey(ConfigKeys::RESERVATION_PREVENT_PARTICIPATION, new BooleanConverter()));
        $this->smarty->assign('CreditsEnabled', Configuration::Instance()->GetKey(ConfigKeys::CREDITS_ENABLED, new BooleanConverter()));
        $this->smarty->assign('PaymentsEnabled', Configuration::Instance()->GetKey(ConfigKeys::CREDITS_ALLOW_PURCHASE, new BooleanConverter()));
        $this->smarty->assign('EmailEnabled', Configuration::Instance()->GetKey(ConfigKeys::EMAIL_ENABLED, new BooleanConverter()));

        $this->smarty->assign('checkinAdminOnly', Configuration::Instance()->GetKey(ConfigKeys::RESERVATION_CHECKIN_ADMIN_ONLY, new BooleanConverter()));
        $this->smarty->assign('checkoutAdminOnly', Configuration::Instance()->GetKey(ConfigKeys::RESERVATION_CHECKOUT_ADMIN_ONLY, new BooleanConverter()));

        $cssTheme = CssTheme::resolve(
            theme: (string) Configuration::Instance()->GetKey(ConfigKeys::CSS_THEME),
            defaultTheme: ConfigKeys::CSS_THEME['default'],
        );
        $this->smarty->assign(tpl_var: 'cssTheme', value: $cssTheme);

        $imageUploadDirectory = new ImageUploadDirectory();
        $uploadUrl = Configuration::Instance()->GetKey(ConfigKeys::UPLOAD_IMAGE_URL);
        $customFileLocations = [
            ['dir' => $imageUploadDirectory->GetDirectory(), 'url' => $uploadUrl],
            ['dir' => ROOT_DIR . 'Web/img', 'url' => 'img'],
        ];

        $logoUrl = self::findCustomFile(
            baseName: 'custom-logo',
            extensions: ['png', 'gif', 'jpg'],
            locations: $customFileLocations,
        ) ?? self::DEFAULT_LOGO;
        $this->smarty->assign(tpl_var: 'LogoUrl', value: $logoUrl);
        // Only the shipped logo is inlined, so CSS can recolour it from the theme. Custom
        // logos stay in <img>.
        $logoSvg = false;
        if ($logoUrl === self::DEFAULT_LOGO) {
            $logoSvg = file_get_contents(filename: ROOT_DIR . 'Web/' . self::DEFAULT_LOGO);
        }
        $this->smarty->assign(tpl_var: 'LogoSvg', value: $logoSvg === false ? null : $logoSvg);

        $this->smarty->assign('CssUrl', 'null-style.css');
        if (file_exists($this->path . 'css/custom-style.css')) {
            $this->smarty->assign('CssUrl', 'custom-style.css');
        }

        $stylingFactory = PluginManager::Instance()->LoadStyling();
        if (!empty($stylingFactory->AdditionalCSS($userSession))) {
            $this->smarty->assign('CssStylingFile', 'styling-plugin.php');
        }

        $faviconLocations = [
            ['dir' => $imageUploadDirectory->GetDirectory(), 'url' => $uploadUrl],
            ['dir' => ROOT_DIR . 'Web', 'url' => ''],
        ];
        $faviconUrl = self::findCustomFile(
            baseName: 'custom-favicon',
            extensions: ['png', 'gif', 'jpg', 'ico'],
            locations: $faviconLocations,
        );
        // Only the shipped favicon follows the theme. Custom favicons are used as uploaded.
        $faviconIsShipped = $faviconUrl === null;
        if ($faviconIsShipped) {
            $faviconUrl = ThemedFavicon::urlFor(
                theme: $cssTheme,
                webDir: ROOT_DIR . 'Web',
            ) ?? self::DEFAULT_FAVICON;
        }
        $this->smarty->assign(tpl_var: 'FaviconUrl', value: $faviconUrl);
        $this->smarty->assign(tpl_var: 'FaviconIsShipped', value: $faviconIsShipped);

        $homeUrl = Configuration::Instance()->GetKey(ConfigKeys::HOME_URL);
        if (empty($homeUrl)) {
            $homeUrl = $this->path . Pages::UrlFromId($userSession->HomepageId);
        }
        $this->smarty->assign('HomeUrl', $homeUrl);

        $loadMobileViews = Configuration::Instance()->GetKey(ConfigKeys::SCHEDULE_LOAD_MOBILE_VIEWS, new BooleanConverter()) ?? true;

        if ($loadMobileViews) {
            $detect = new MobileDetect();
            $this->IsMobile = $detect->isMobile();
            $this->IsTablet = $detect->isTablet();
        }

        $this->IsDesktop = !$this->IsMobile && !$this->IsTablet;
        $this->Set('IsMobile', (bool) $this->IsMobile);
        $this->Set('IsTablet', (bool) $this->IsTablet);
        $this->Set('IsDesktop', (bool) $this->IsDesktop);
        $this->Set('GoogleAnalyticsTrackingId', Configuration::Instance()->GetKey(ConfigKeys::GOOGLE_ANALYTICS_TRACKING_ID));
        $this->Set('ShowNewVersion', $this->ShouldShowNewVersion());

        $this->Set('AutoScrollToday', Configuration::Instance()->GetKey(ConfigKeys::SCHEDULE_AUTO_SCROLL_TODAY, new BooleanConverter()) ?? true);
    }

    /**
     * Search for a custom file across multiple locations, returning the URL-relative path if found.
     *
     * Locations are checked in order (first match wins). Within each location,
     * later extensions overwrite earlier ones.
     *
     * @param string $baseName File name without extension (e.g. 'custom-logo')
     * @param string[] $extensions File extensions to check (e.g. ['png', 'gif', 'jpg'])
     * @param array<array{dir: string, url: string}> $locations Directories to search,
     *        each with 'dir' (filesystem path) and 'url' (URL-relative prefix)
     * @return string|null URL-relative path to the file, or null if not found
     */
    public static function findCustomFile(string $baseName, array $extensions, array $locations): ?string
    {
        foreach ($locations as $location) {
            $result = null;
            foreach ($extensions as $ext) {
                if (file_exists($location['dir'] . '/' . $baseName . '.' . $ext)) {
                    $prefix = $location['url'] !== '' ? rtrim($location['url'], '/') . '/' : '';
                    $result = $prefix . $baseName . '.' . $ext;
                }
            }
            if ($result !== null) {
                return $result;
            }
        }

        return null;
    }

    protected function SetTitle($title)
    {
        $this->smarty->assign('Title', $title);
    }

    public function Redirect($url)
    {
        $url = $this->SanitizeRedirectUrl($url);
        header("Location: $url");
        die();
    }

    public function RedirectResume($url)
    {
        $url = $this->SanitizeRedirectUrl($url);
        header("Location: $url");
        die();
    }

    private function SanitizeRedirectUrl(string $url): string
    {
        return RedirectUrlSanitizer::Sanitize(
            url: $url,
            path: $this->path,
            scriptUrl: Configuration::Instance()->GetScriptUrl(),
            fallback: Pages::UrlFromId(Pages::DEFAULT_HOMEPAGE_ID)
        );
    }

    public function RedirectToError($errorMessageId = ErrorMessages::UNKNOWN_ERROR, $lastPage = '')
    {
        $errorMessageKey = ErrorMessages::Instance()->GetResourceKey($errorMessageId);
        $this->Set('ErrorMessage', $errorMessageKey);
        $this->Set('TitleKey', 'Error');
        $this->Display('error.tpl');
        die();
    }

    public function GetLastPage($defaultPage = '')
    {
        $referer = filter_var(getenv('HTTP_REFERER'), FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        if (empty($referer)) {
            return empty($defaultPage) ? Pages::LOGIN : $defaultPage;
        }

        $scriptUrl = Configuration::Instance()->GetScriptUrl();
        $page = str_ireplace($scriptUrl, '', $referer);
        return ltrim($page, '/');
    }

    /**
     * The checks whose warnings administrators see at the top of every page.
     *
     * @return list<AdminCheck>
     */
    protected function AdminChecks(): array
    {
        return [
            new DatabaseSchemaCheck(database: ServiceLocator::GetDatabase()),
            new EmailConfigurationCheck(config: Configuration::Instance()),
        ];
    }

    public function DisplayWelcome()
    {
        return true;
    }

    /**
     * Returns whether or not the user has been authenticated
     *
     * @return bool
     */
    public function IsAuthenticated()
    {
        return !is_null($this->server->GetUserSession()) && $this->server->GetUserSession()->IsLoggedIn();
    }

    /**
     * Returns whether or not the page is currently posting back to itself
     *
     * @return bool
     */
    public function IsPostBack()
    {
        return !empty($_POST);
    }

    /**
     * Registers a Validator with the page
     *
     * @param int|string $validatorId
     * @param IValidator $validator
     */
    public function RegisterValidator($validatorId, $validator)
    {
        $this->smarty->Validators->Register($validatorId, $validator);
    }

    /**
     * Whether or not the current page is valid when checked against all registered validators
     *
     * @return bool
     */
    public function IsValid()
    {
        return $this->smarty->IsValid();
    }

    public function Set(string $var, mixed $value): void
    {
        $this->smarty->assign($var, $value);
    }

    /**
     * Assigns a value as JSON to print inside an inline script. `<`, `>`, `&` and both quotes are
     * hex-escaped, so text in the data such as `</script>` or `<!--` cannot end the script block or
     * change how the browser parses it.
     */
    protected function SetScriptJson(string $var, mixed $value): void
    {
        $this->Set(
            var: $var,
            value: json_encode(
                value: $value,
                flags: JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE
                    | JSON_THROW_ON_ERROR
            )
        );
    }

    public function EnforceCSRFCheck()
    {
        if (!$this->HasValidCSRFToken()) {
            $session = $this->server->GetUserSession();
            $token = $this->GetForm(FormKeys::CSRF_TOKEN);
            $problem = empty($token) ? 'missing' : 'mismatched';
            Log::Error('Possible CSRF attack: %s CSRF token for user %s', $problem, $session->UserId);
            http_response_code(500);
            die('Insecure request');
        }
    }

    /**
     * Checked for every request method: actions are dispatched from the query
     * string, so limiting the check to POST would let a GET bypass it.
     */
    public function HasValidCSRFToken(): bool
    {
        $session = $this->server->GetUserSession();
        if (!$session->IsLoggedIn()) {
            return true;
        }

        $token = $this->GetForm(FormKeys::CSRF_TOKEN);

        return is_string($token) && $token !== '' && hash_equals((string)$session->CSRFToken, $token);
    }

    public function GetSortField()
    {
        return $this->GetQuerystring(QueryStringKeys::SORT_FIELD);
    }

    public function GetSortDirection()
    {
        return $this->GetQuerystring(QueryStringKeys::SORT_DIRECTION);
    }

    /**
     * @param string $var
     * @return string
     */
    protected function GetVar($var)
    {
        return $this->smarty->getTemplateVars($var);
    }

    protected function GetForm(string $var): string|array|null
    {
        return $this->server->GetForm($var);
    }

    protected function GetCheckbox(string $var): bool
    {
        $val = $this->server->GetForm($var);
        return !empty($val);
    }

    protected function GetRawForm(string $var): string|array|null
    {
        return $this->server->GetRawForm($var);
    }

    protected function GetQuerystring(string $key, bool $forceArray = false): string|array|null
    {
        $val = $this->server->GetQuerystring($key);
        if (!$forceArray) {
            return $val;
        }

        if (empty($val)) {
            return [];
        }
        if (!is_array($val)) {
            return [$val];
        }

        return $val;
    }

    /**
     * Reads a query string value that must be a non-negative integer ID.
     *
     * @return int|null null when the value is missing, empty, not made up
     *                  only of digits, larger than PHP_INT_MAX, or submitted
     *                  as an array
     */
    protected function GetQuerystringInt(string $key): ?int
    {
        return self::ParseInt(value: $this->GetQuerystring($key), allowNegative: false);
    }

    /**
     * Reads a form value that must be an integer. Negative values are kept,
     * because several forms use -1 to mean "unchanged" or "none".
     *
     * @return int|null null when the value is missing, empty, not an integer,
     *                  outside the int range, or submitted as an array
     */
    protected function GetFormInt(string $key): ?int
    {
        return self::ParseInt(value: $this->GetForm($key), allowNegative: true);
    }

    /**
     * Reads a form value that must be a number, such as a decimal credit amount.
     *
     * @return float|null null when the value is missing, empty, not numeric,
     *                    not finite, or submitted as an array
     */
    protected function GetFormFloat(string $key): ?float
    {
        $value = $this->GetForm($key);
        if (!is_string($value) || !is_numeric($value)) {
            return null;
        }

        $floatValue = (float)$value;

        return is_finite($floatValue) ? $floatValue : null;
    }

    /**
     * Reads a form field that may be submitted once or as name[] and returns
     * its integer values. Values that are not integers are dropped.
     *
     * @return int[]
     */
    protected function GetFormIntList(string $key): array
    {
        $value = $this->GetForm($key);
        $values = is_array($value) ? $value : [$value];

        $ints = [];
        foreach ($values as $item) {
            $intValue = self::ParseInt(value: $item, allowNegative: true);
            if ($intValue !== null) {
                $ints[] = $intValue;
            }
        }

        return $ints;
    }

    /**
     * Reads a query string field that may be submitted once or as name[] and
     * returns its non-negative integer IDs. Other values are dropped.
     *
     * @return int[]
     */
    protected function GetQuerystringIntList(string $key): array
    {
        $value = $this->GetQuerystring(key: $key);
        $values = is_array($value) ? $value : [$value];

        $ints = [];
        foreach ($values as $item) {
            $intValue = self::ParseInt(value: $item, allowNegative: false);
            if ($intValue !== null) {
                $ints[] = $intValue;
            }
        }

        return $ints;
    }

    /**
     * Reads a form value that must be a single string.
     *
     * @return string|null null when the value is missing or submitted as an
     *                     array
     */
    protected function GetFormString(string $key): ?string
    {
        $value = $this->GetForm(var: $key);

        return is_string($value) ? $value : null;
    }

    /**
     * Reads a form value that is normally a single string but that some
     * inline editors (such as a checkbox attribute) submit as name[]. For a
     * list, the first item is used.
     *
     * @return string|null null when the value is missing, an empty list, or
     *                     its first item is not a string
     */
    protected function GetFormFirstString(string $key): ?string
    {
        $value = $this->GetForm(var: $key);
        if (is_array($value)) {
            $value = reset($value);
        }

        return is_string($value) ? $value : null;
    }

    /**
     * Reads a query string value that must be a single string.
     *
     * @return string|null null when the value is missing or submitted as an
     *                     array
     */
    protected function GetQuerystringString(string $key): ?string
    {
        $value = $this->GetQuerystring(key: $key);

        return is_string($value) ? $value : null;
    }

    /**
     * Reads a form field that may be submitted once or as name[] and returns
     * its string values. Array keys are kept, because some forms submit
     * name[id]. Values that are not strings, such as nested arrays, are
     * dropped.
     *
     * @return array<array-key, string> empty when the value is missing or an
     *                                  empty string
     */
    protected function GetFormStringList(string $key): array
    {
        $value = $this->GetForm(var: $key);
        if (is_string($value)) {
            return $value === '' ? [] : [$value];
        }

        if (!is_array($value)) {
            return [];
        }

        return array_filter(array: $value, callback: is_string(...));
    }

    /**
     * @param mixed $value raw request value
     */
    private static function ParseInt(mixed $value, bool $allowNegative): ?int
    {
        if (!is_string($value)) {
            return null;
        }

        $negative = $allowNegative && str_starts_with($value, '-');
        $unsigned = $negative ? substr($value, 1) : $value;
        if (!ctype_digit($unsigned)) {
            return null;
        }

        // Leading zeros are accepted; compare without them so the round trip
        // detects values that (int) would clamp to PHP_INT_MAX or PHP_INT_MIN.
        $digits = ltrim($unsigned, '0');
        if ($digits === '') {
            return 0;
        }

        $signedDigits = $negative ? '-' . $digits : $digits;
        $intValue = (int)$signedDigits;

        return (string)$intValue === $signedDigits ? $intValue : null;
    }

    /**
     * @param string $key
     * @return null|UploadedFile
     */
    protected function GetFile($key)
    {
        return $this->server->GetFile($key);
    }

    /**
     * @param mixed $objectToSerialize
     * @param string[]|null $error the error messages
     * @param int|null $httpResponseCode
     * @return void
     */
    protected function SetJson($objectToSerialize, ?array $error = null, $httpResponseCode = 200)
    {
        header('Content-type: application/json');
        http_response_code(empty($httpResponseCode) ? 200 : $httpResponseCode);

        if (empty($error)) {
            $this->Set('data', json_encode($objectToSerialize));
        } else {
            $this->Set('error', json_encode(['response' => $objectToSerialize, 'errors' => $error]));
        }
        $this->displayWithSelectedEngine(self::JSON_TEMPLATE);
    }

    /**
     * @param string $objectToSerialize
     * @return void
     */
    protected function SetJsonError($objectToSerialize)
    {
        header('Content-type: application/json');
        header('HTTP/1.1 500 Internal Server Error');

        $this->Set('data', json_encode($objectToSerialize));

        $this->displayWithSelectedEngine(self::JSON_TEMPLATE);
    }

    /**
     * A template file to be displayed
     * @param string $templateName
     */
    protected function Display($templateName)
    {
        if ($this->comparesEngines()) {
            $this->displayWithComparison($templateName);
            return;
        }

        $this->displayWithSelectedEngine($this->templateToDisplay($templateName));
    }

    /**
     * Whether Display() renders with both engines. The maintenance page is
     * not compared.
     */
    private function comparesEngines(): bool
    {
        return TemplateComparison::isEnabled() && !$this->InMaintenanceMode();
    }

    /**
     * Displays a template with Smarty, whatever engine is selected, and
     * compares the result with the one of Twig.
     */
    private function displayWithComparison(string $templateName): void
    {
        // Before the variables are copied, so that both footers have the same name
        $this->nameTheEngine(
            engine: TemplateEngine::SMARTY,
            footerNote: ' (forced by ' . QueryStringKeys::TEMPLATE_COMPARE . '=1)'
        );

        TemplateComparison::display(
            templateName: $templateName,
            displaySmarty: function () use ($templateName): void {
                $this->smarty->display($templateName);
            },
            prepareTwig: function () use ($templateName): ?Closure {
                $twigName = $this->existingTwigTemplate($templateName);
                if ($twigName === null) {
                    return null;
                }
                $twig = $this->createTwigRenderer();

                return static function () use ($twig, $twigName): void {
                    $twig->display(templateName: $twigName);
                };
            }
        );
    }

    /**
     * The maintenance page replaces every template in maintenance mode.
     */
    private function templateToDisplay(string $templateName): string
    {
        return $this->InMaintenanceMode() ? self::MAINTENANCE_TEMPLATE : $templateName;
    }

    /**
     * Displays a template, also in maintenance mode, with the engine that is
     * selected for it: see twigTemplateFor().
     */
    private function displayWithSelectedEngine(string $templateName): void
    {
        $twigName = $this->twigTemplateFor(templateName: $templateName);
        if ($twigName === null) {
            $this->nameTheEngine(TemplateEngine::SMARTY);
            $this->smarty->display($templateName);
            return;
        }

        $this->nameTheEngine(TemplateEngine::TWIG);
        $this->createTwigRenderer()->display(templateName: $twigName);
    }

    /**
     * Names the engine in a response header and, through a template
     * variable, in the footer. Only in debug mode.
     */
    private function nameTheEngine(TemplateEngine $engine, string $footerNote = ''): void
    {
        TemplateEngineOverride::sendEngineHeader($engine);
        $this->smarty->assign(
            tpl_var: 'TemplateEngineName',
            value: TemplateEngineOverride::isEnabled() ? $engine->value . $footerNote : ''
        );
    }

    /**
     * The Twig template to display in place of a template, or null when
     * Smarty displays it: Twig is not the selected engine, or the template
     * has not been migrated yet.
     */
    private function twigTemplateFor(string $templateName): ?string
    {
        if (TemplateEngineOverride::selectedEngine() !== TemplateEngine::TWIG) {
            return null;
        }

        return $this->existingTwigTemplate($templateName);
    }

    /**
     * The Twig template that replaces a template, whatever engine is
     * selected, or null when the template has not been migrated yet.
     */
    private function existingTwigTemplate(string $templateName): ?string
    {
        return EngineSelector::existingTwigName(
            templateName: $templateName,
            directories: $this->templateDirectories()
        );
    }

    /**
     * A Twig renderer with everything the page has given to Smarty so far:
     * the template directories, the variables and the validators.
     */
    private function createTwigRenderer(): TwigRenderer
    {
        // The same directories in the same order, so that Twig renders the
        // template that was found
        $twig = new TwigRenderer(
            resources: Resources::GetInstance(),
            rootPath: $this->path,
            templateDirectories: $this->templateDirectories()
        );

        foreach ($this->smarty->getTemplateVars() as $name => $value) {
            $twig->assign(name: $name, value: $value);
        }

        $twig->shareValidators(validators: $this->smarty->Validators);

        return $twig;
    }

    /**
     * The directories in which Smarty looks for the templates of the page,
     * in the order they are searched.
     *
     * @return string[]
     */
    private function templateDirectories(): array
    {
        return (array) $this->smarty->getTemplateDir();
    }

    protected function DisplayCsv($templateName, $fileName)
    {
        header('Pragma: public');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Cache-Control: private', false);
        header('Content-Type: application/octet-stream');
        header("Content-Disposition: attachment; filename=$fileName;");
        header('Content-Transfer-Encoding: binary');
        // Display() does this too, but after the output below it may be too
        // late for a header
        $usesSmarty = $this->comparesEngines()
            || $this->twigTemplateFor(templateName: $this->templateToDisplay($templateName)) === null;
        $this->nameTheEngine($usesSmarty ? TemplateEngine::SMARTY : TemplateEngine::TWIG);
        echo chr(239) . chr(187) . chr(191);

        $this->Display($templateName);
    }

    /**
     * @param string $templateName
     */
    protected function DisplayLocalized($templateName)
    {
        $languageCode = $this->GetVar('CurrentLanguage');
        $localizedPath = ROOT_DIR . 'lang/' . $languageCode;
        $defaultPath = ROOT_DIR . 'lang/en_us/';

        if (file_exists($localizedPath . '/' . $templateName)) {
            $this->smarty->AddTemplateDirectory($localizedPath);
        } else {
            $this->smarty->AddTemplateDirectory($defaultPath);
        }

        $this->Display($templateName);
    }

    protected function GetShouldAutoLogout()
    {
        $timeout = $this->GetVar('SessionTimeoutSeconds');

        return !empty($timeout);
    }

    protected function InMaintenanceMode(): bool
    {
        return is_file(ROOT_DIR . 'maint.txt');
    }

    private function SetSecurityHeaders()
    {
        $config = Configuration::Instance();
        if ($config->GetKey(ConfigKeys::SECURITY_HEADERS, new BooleanConverter())) {
            header('Strict-Transport-Security: ' . $config->GetKey(ConfigKeys::SECURITY_STRICT_TRANSPORT));
            header('X-Frame-Options: ' . $config->GetKey(ConfigKeys::SECURITY_X_FRAME));
            header('X-Content-Type-Options: ' . $config->GetKey(ConfigKeys::SECURITY_X_CONTENT_TYPE));
            header('Content-Security-Policy: ' . $config->GetKey(ConfigKeys::SECURITY_CONTENT_SECURITY_POLICY));
        }
    }

    protected function IsPost()
    {
        return $_SERVER['REQUEST_METHOD'] == 'POST';
    }

    private function ShouldShowNewVersion()
    {
        if (!$this->server->GetUserSession()->IsAdmin) {
            return false;
        }

        // $newVersion = $this->server->GetCookie('new_version');
        // if (empty($newVersion)) {
        //     $cookie = sprintf('v=%s,fs=%s', Configuration::VERSION, Date::Now()->Timestamp());
        //     $this->server->SetCookie(new Cookie('new_version', $cookie));
        //     return true;
        // }

        // $parts = explode(',', $newVersion);
        // $versionParts = explode('=', $parts[0]);
        // $firstShownParts = explode('=', $parts[1]);

        // if ($versionParts[1] != Configuration::VERSION)
        // {
        //     $cookie = sprintf('v=%s,fs=%s', Configuration::VERSION, Date::Now()->Timestamp());
        //     $this->server->SetCookie(new Cookie('new_version', $cookie));
        //     return true;
        // }

        // if (Date::Now()->AddDays(-3)->Timestamp() > $firstShownParts[1])
        // {
        //     return false;
        // }

        // TODO Actually check for new versions on git / save install date to DB.
        // The old Method doesn't work when deleting cookies and confuses the users.
        return false;
    }

    private function GetDisplayVersion(): string
    {
        if (self::$displayVersion !== null) {
            return self::$displayVersion;
        }

        $resolver = new VersionDisplayResolver();
        self::$displayVersion = $resolver->GetDisplayVersion(Configuration::VERSION);
        return self::$displayVersion;
    }
}
