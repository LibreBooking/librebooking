<?php


if (file_exists(ROOT_DIR . 'vendor/autoload.php')) {
    require_once ROOT_DIR . 'vendor/autoload.php';
}
require_once(ROOT_DIR . 'lib/Server/namespace.php');
require_once(ROOT_DIR . 'lib/Common/Validators/namespace.php');
require_once(ROOT_DIR . 'lib/Common/Converters/namespace.php');
require_once(ROOT_DIR . 'lib/Common/Helpers/namespace.php');
require_once(ROOT_DIR . 'lib/Common/SmartyControls/namespace.php');

use League\Uri\QueryString;
use League\Uri\Uri;
use Smarty\Smarty;
use Smarty\Template;

class SmartyPage extends Smarty
{
    /**
     * @var PageValidators
     */
    public $Validators;

    /**
     * @var Resources
     */
    protected $Resources = null;

    /**
     * @var bool
     */
    private $IsValid = true;

    /**
     *
     * @param Resources $resources
     * @param string $RootPath
     */

    public $plugins_dir;

    public function __construct(
        protected ?Resources $resources = null,
        protected $RootPath = null
    ) {
        parent::__construct();

        $base = __DIR__ . '/../../';

        // The debug console lists every template variable, so only offer it in debug mode
        $this->debugging = isset($_GET['debug']) &&
            Configuration::Instance()->GetKey(ConfigKeys::APP_DEBUG, new BooleanConverter());
        $this->AddTemplateDirectory($base . 'tpl');
        $this->setCompileDir($base . 'tpl_c');
        $this->setConfigDir($base . 'configs');
        $this->setCacheDir($base . 'cache');
        $this->plugins_dir = $base . 'vendor/smarty/smarty/libs/plugins';
        //$this->error_reporting = E_ALL & ~E_NOTICE;
        $this->muteUndefinedOrNullWarnings();

        $cacheTemplates = Configuration::Instance()->GetKey(ConfigKeys::CACHE_TEMPLATES, new BooleanConverter());

        $this->caching = Smarty::CACHING_OFF;
        $this->compile_check = $cacheTemplates ? Smarty::COMPILECHECK_OFF : Smarty::COMPILECHECK_ON;
        $this->force_compile = !$cacheTemplates;

        if (is_null($resources)) {
            $resources = Resources::GetInstance();
        }

        $this->Resources = &$resources;

        $this->AddTemplateDirectory($base . 'lang/' . $this->Resources->CurrentLanguage);

        $this->RegisterFunctions();
        $this->RegisterClasses();
    }

    public function AddTemplateDirectory($templateDirectory)
    {
        $this->addTemplateDir($templateDirectory);
    }

    /**
     * Fetches template in a specific language. A custom template file might override the default template.
     * In case the template is not available in the target language it will fall back to en_us.
     * @param string $templateName
     * @param string $languageCode Will be set to template var CurrentLanguage if null
     * @param bool $enforceCustomTemplate if true uses custom language from default language
     * if custom template of the target language is not available.
     * @return string
     */
    public function FetchLocalized($templateName, bool $enforceCustomTemplate, ?string $languageCode = null)
    {
        if ($languageCode == null) {
            $languageCode = $this->getTemplateVars('CurrentLanguage');
        }
        $langPath = ROOT_DIR . 'lang/';
        $localizedPath = $langPath . $languageCode;
        $customTemplateName = str_replace('.tpl', '-custom.tpl', $templateName);
        $hasCustomTemplate = file_exists($localizedPath . '/' . $customTemplateName);

        if ($enforceCustomTemplate && !$hasCustomTemplate) {
            $defaultLanguageCode = Configuration::Instance()->GetKey(ConfigKeys::DEFAULT_LANGUAGE);
            $defaultLocalizedPath = $langPath . $defaultLanguageCode;
            $hasCustomDefaultTemplate = file_exists($defaultLocalizedPath . '/' . $customTemplateName);
            if ($languageCode != $defaultLanguageCode && $hasCustomDefaultTemplate) {
                $hasCustomTemplate = true;
                $localizedPath = $defaultLocalizedPath;
            }
        }

        if (file_exists($localizedPath . '/' . $templateName) || $hasCustomTemplate) {
            $path = $localizedPath;
            $this->AddTemplateDirectory($localizedPath);
        } else {
            // Fallback path
            $path = ROOT_DIR . 'lang/en_us/';
            $this->AddTemplateDirectory($path);
        }

        if (file_exists($path . '/' . $customTemplateName)) {
            $templateName = $customTemplateName;
        }

        return $this->fetch($templateName);
    }

    protected function RegisterClasses()
    {
        // Classes that should be registered
        $classesToRegister = [
            'Actions',
            'AutoCompleteType',
            'CalendarActions',
            'CalendarTypes',
            'CannedReport',
            'ColumnNames',
            'ConfigActions',
            'ConfigKeys',
            'ConfigSettingType',
            'CookieKeys',
            'CustomAttributeCategory',
            'CustomAttributeTypes',
            'Date',
            'DayOfWeek',
            'EmailTemplatesActions',
            'FormKeys',
            'InvitationAction',
            'ManageAccessoriesActions',
            'ManageAnnouncementsActions',
            'ManageAttributesActions',
            'ManageBlackoutsActions',
            'ManageGroupsActions',
            'ManageQuotasActions',
            'ManageReservationsActions',
            'ManageResourcesActions',
            'ManageSchedules',
            'ManageUsersActions',
            'Pages',
            'ProfileActions',
            'QueryStringKeys',
            'QuotaDuration',
            'QuotaScope',
            'QuotaUnit',
            'RegisterActions',
            'RepeatMonthlyType',
            'ReportActions',
            'Report_GroupBy',
            'Report_Range',
            'Report_ResultSelection',
            'Report_Usage',
            'ReservationAction',
            'ReservationConflictResolution',
            'ReservationEvent',
            'ReservationReminderInterval',
            'ReservationStatus',
            'ResourcePermissionType',
            'ResourceStatus',
            'Resources',
            'Schedule',
            'ScheduleLayout',
            'ScheduleStyle',
            'SeriesUpdateScope',
            'TermsOfService',
            'UserAttribute',

        ];

        foreach ($classesToRegister as $className) {
            try {
                if (class_exists($className)) {
                    $this->registerClass($className, $className);
                }
            } catch (Exception $ex) {
                error_log("Error registering $className : " . $ex->getMessage());
            }
        }
    }

    protected function RegisterFunctions()
    {
        $this->registerPlugin('function', 'translate', $this->SmartyTranslate(...));
        $this->registerPlugin('function', 'formatdate', $this->FormatDate(...));
        $this->registerPlugin('function', 'format_date', $this->FormatDate(...));
        $this->registerPlugin('function', 'html_link', $this->PrintLink(...));
        $this->registerPlugin('function', 'control', $this->DisplayControl(...));
        $this->registerPlugin('function', 'validator', $this->Validator(...));
        $this->registerPlugin('function', 'textbox', $this->Textbox(...));
        $this->registerPlugin('function', 'object_html_options', $this->ObjectHtmlOptions(...));
        $this->registerPlugin('block', 'validation_group', $this->ValidationGroup(...));
        $this->registerPlugin('function', 'setfocus', $this->SetFocus(...));
        $this->registerPlugin('function', 'formname', $this->GetFormName(...));
        $this->registerPlugin('modifier', 'url2link', $this->CreateUrl(...));
        $this->registerPlugin('function', 'js_array', $this->CreateJavascriptArray(...));
        $this->registerPlugin('function', 'async_validator', $this->AsyncValidator(...));
        $this->registerPlugin('function', 'fullname', $this->DisplayFullName(...));
        $this->registerPlugin('function', 'add_querystring', $this->AddQueryString(...));
        $this->registerPlugin('function', 'resource_image', $this->GetResourceImage(...));
        $this->registerPlugin('modifier', 'escapequotes', $this->EscapeQuotes(...));
        $this->registerPlugin('modifier', 'escape_csv', $this->EscapeCsv(...));
        $this->registerPlugin('modifier', 'sanitize_rich_text', $this->SanitizeRichText(...));
        $this->registerPlugin('function', 'flush', $this->Flush(...));
        $this->registerPlugin('function', 'jsfile', $this->IncludeJavascriptFile(...));
        $this->registerPlugin('function', 'cssfile', $this->IncludeCssFile(...));
        $this->registerPlugin('function', 'vendor_js', $this->IncludeVendorJavascriptFile(...));
        $this->registerPlugin('function', 'vendor_css', $this->IncludeVendorCssFile(...));
        $this->registerPlugin('function', 'indicator', $this->DisplayIndicator(...));
        $this->registerPlugin('function', 'read_only_attribute', $this->ReadOnlyAttribute(...));
        $this->registerPlugin('function', 'csrf_token', $this->CSRFToken(...));
        $this->registerPlugin('function', 'cancel_button', $this->CancelButton(...));
        $this->registerPlugin('function', 'update_button', $this->UpdateButton(...));
        $this->registerPlugin('function', 'add_button', $this->AddButton(...));
        $this->registerPlugin('function', 'delete_button', $this->DeleteButton(...));
        $this->registerPlugin('function', 'reset_button', $this->ResetButton(...));
        $this->registerPlugin('function', 'filter_button', $this->FilterButton(...));
        $this->registerPlugin('function', 'ok_button', $this->OkButton(...));
        $this->registerPlugin('function', 'showhide_icon', $this->ShowHideIcon(...));
        $this->registerPlugin('function', 'sort_column', $this->SortColumn(...));
        $this->registerPlugin('function', 'formatcurrency', $this->FormatCurrency(...));
        $this->registerPlugin('function', 'linebreak', $this->LineBreak(...));
        $this->registerPlugin('modifier', 'urlencode', $this->UrlEncode(...));
        $this->registerPlugin('modifier', 'html_entity_decode', $this->HtmlEntityDecode(...));
        $this->registerPlugin('modifier', 'intval', $this->Intval(...));
        $this->registerPlugin('modifier', 'strtolower', $this->Strtolower(...));
        $this->registerPlugin('function', 'datatable', $this->CreateDataTable(...));
        $this->registerPlugin('function', 'datatablefilter', $this->CreateDataTableFilter(...));
        $this->registerPlugin('function', 'pagination', $this->CreatePagination(...));
        $this->registerPlugin('modifier', 'microtime', $this->Microtime(...));
        $this->registerPlugin('modifier', 'array_key_exists', $this->ArrayKeyExists(...));
        $this->registerPlugin('modifier', 'count', $this->Count(...));

        /**
         * PageValidators
         */
        $this->Validators = new PageValidators();
    }

    public function IsValid()
    {
        try {
            $this->Validate();
            $this->IsValid = $this->Validators->AreAllValid();
            return $this->IsValid;
        } catch (Exception $ex) {
            Log::Error('Error during page validation', $ex);
            return false;
        }
    }

    public function Validate()
    {
        $this->Validators->Validate();
    }

    private function AppendAttributes(array $params, array $knownAttributes): string
    {
        $extraKeys = array_diff(array_keys($params), $knownAttributes);

        $attributes = new StringBuilder();
        foreach ($extraKeys as $key) {
            $value = $this->EscapeHtml($params[$key]);
            $attributes->Append("$key=\"$value\" ");
        }

        return $attributes->ToString();
    }

    private function EscapeHtml(mixed $value): string
    {
        // Stored values can contain legacy HTML entities. Preserve those entities.
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }

    public function PrintLink(array $params, Template $template): string
    {
        $string = $this->Resources->GetString($params['key']);
        if (!isset($params['title'])) {
            $title = $string;
        } else {
            $title = $this->Resources->GetString($params['title']);
        }

        if (BookedStringHelper::StartsWith($params['href'], '/')) {
            $href = $params['href'];
        } else {
            $href = $this->RootPath . $params['href'];
        }

        $knownAttributes = ['key', 'title', 'href'];
        $attributes = $this->AppendAttributes($params, $knownAttributes);

        $href = $this->EscapeHtml($href);
        $title = $this->EscapeHtml($title);
        $string = $this->EscapeHtml($string);

        return "<a href=\"$href\" class=\"link-primary\" title=\"$title\" $attributes><i class=\"bi bi-people-fill me-1\"></i>$string</a>";
    }

    public function SmartyTranslate(array $params, Template $template): string
    {
        if (!isset($params['args'])) {
            return $this->Resources->GetString($params['key'], '');
        }
        return $this->Resources->GetString($params['key'], explode(',', $params['args']));
    }

    public function FormatDate(array $params, Template $template): string
    {
        if (!isset($params['date']) || empty($params['date'])) {
            return '';
        }

        $date = is_string($params['date']) ? Date::Parse($params['date']) : $params['date'];

        /** @var Date $date */
        $date = isset($params['timezone']) ? $date->ToTimezone($params['timezone']) : $date;

        if (isset($params['format'])) {
            return $date->Format($params['format']);
        }

        $key = 'general_date';
        if (isset($params['key'])) {
            $key = $params['key'];
        }
        $format = $this->Resources->GetDateFormat($key);

        $formatted = $date->Format($format);

        if (str_contains((string) $format, 'l')) {
            // correct english day name to translated day name
            $english_days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            $days = $this->Resources->GetDays('full');
            $formatted = str_replace($english_days[$date->Weekday()], $days[$date->Weekday()], $formatted);
        }
        return $formatted;
    }

    public function DisplayControl(array $params, Template $template): void
    {
        $type = $params['type'];
        require_once(ROOT_DIR . "Controls/$type.php");

        // The control renders with this page, so that it finds the same templates
        /** @var Control $control */
        $control = new $type(new SmartyRenderer(resources: $this->Resources, page: $this));

        foreach ($params as $key => $val) {
            if ($key != 'type') {
                $control->Set($key, $val);
            }
        }

        $control->PageLoad();
    }

    public function ValidationGroup(array $params, ?string $content, Template $template, bool &$repeat): string
    {
        $class = 'error';

        if (isset($params['class'])) {
            $class = $params['class'];
        }

        if (!$repeat) {
            $actualContent = trim((string) $content);

            return empty($actualContent) ? '' :
                '<div class="' . $class . ' d-flex align-items-center">
                    <i class="bi bi-exclamation-triangle-fill fs-2 me-3"></i>
                    <div class="error-list">
                        <ul class="list-unstyled">' . $actualContent . '</ul>
                    </div>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>';
        }
        return '';
    }

    public function Validator(array $params, Template $template): string
    {
        $validator = $this->Validators->Get($params['id']);
        if (!$validator->IsValid()) {
            if (isset($params['key']) && !empty($params['key'])) {
                return '<li>' . $this->SmartyTranslate(['key' => $params['key']], $template) . '</li>';
            }

            $messages = $validator->Messages();
            if (!empty($messages)) {
                $errors = '';
                foreach ($messages as $message) {
                    $errors .= sprintf('<li id="%s">%s</li>', $params['id'], $message);
                }

                return $errors;
            }
        }
        return '';
    }

    public function AsyncValidator(array $params, Template $template): string
    {
        $message = '';
        if (isset($params['key']) && !empty($params['key'])) {
            $message = $this->SmartyTranslate(['key' => $params['key']], $template);
        }
        return sprintf('<li class="asyncValidation" id="%s">%s</li>', $params['id'], $message);
    }

    public function Textbox(array $params, Template $template): string
    {
        $class = null;
        $value = null;
        $size = null;
        $tabindex = null;
        $type = null;

        if (isset($params['class'])) {
            $params['class'] = $params['class'] . ' form-control form-control-sm';
        } else {
            $params['class'] = 'form-control form-control-sm';
        }

        if (isset($params['value'])) {
            $value = $params['value'];
        }

        if (isset($params['size'])) {
            $size = $params['size'];
        }

        if (isset($params['tabindex'])) {
            $tabindex = $params['tabindex'];
        }

        if (isset($params['type'])) {
            $type = strtolower($params['type']);
        } else {
            $type = 'text';
        }
        if (isset($params['required']) && $params['required'] == true) {
            $required = true;
        } else {
            $required = false;
        }

        $id = null;
        if (isset($params['id'])) {
            $id = $params['id'];
        }

        if (isset($params['placeholderkey'])) {
            $params['placeholder'] = $this->Resources->GetString($params['placeholderkey']);
        }

        $knownAttributes = ['value', 'type', 'name', 'id', 'placeholderkey', 'required'];
        $attributes = $this->AppendAttributes($params, $knownAttributes);

        if ($type == 'password') {
            $textbox = new SmartyPasswordbox($params['name'], 'password', $id, $value, $attributes, $required, $template);
        } else {
            $textbox = new SmartyTextbox($params['name'], $type, $id, $value, $attributes, $required, $template);
        }

        return $textbox->Html();
    }

    public function ObjectHtmlOptions(array $params, Template $template): string
    {
        $key = $params['key'];
        $label = $params['label'];
        $options = $params['options'];
        $type = $params['type'] ?? 'array';
        $usemethod = $params['usemethod'] ?? true;
        $selected = $params['selected'] ?? '';

        $builder = new StringBuilder();
        foreach ($options as $option) {
            $_key = ($usemethod) ? $option->$key() : $option->$key;
            $_label = ($usemethod) ? $option->$label() : $option->$label;
            $isselected = ($_key == $selected) ? ' selected="selected"' : '';
            $builder->Append(sprintf(
                '<option label="%s" value="%s"%s>%s</option>',
                $this->EscapeHtml($_label),
                $this->EscapeHtml($_key),
                $isselected,
                $this->EscapeHtml($_label)
            ));
        }

        return $builder->ToString();
    }

    public function SetFocus(array $params, Template $template): string
    {
        $id = isset($params['key']) ? FormKeys::Evaluate($params['key']) : $params['id'];
        return "<script type=\"text/javascript\">document.getElementById('$id').focus();</script>";
    }

    public function GetFormName(array $params, Template $template): string
    {
        $append = '';

        if (isset($params['multi'])) {
            $append = '[]';
        }
        return 'name=\'' . FormKeys::Evaluate($params['key']) . $append . '\'';
    }

    public function CreateUrl(mixed $url): string
    {
        // credit to WordPress wp-includes/formatting.php
        $make_url_clickable = function ($matches) {
            $ret = '';
            $url = $matches[2];

            if (empty($url)) {
                return $matches[0];
            }
            // removed trailing [.,;:] from URL
            if (in_array(substr((string) $url, -1), ['.', ',', ';', ':']) === true) {
                $ret = substr((string) $url, -1);
                $url = substr((string) $url, 0, strlen((string) $url) - 1);
            }

            // Only linkify safe http(s) URLs. Without this, url2link would wrap
            // text such as javascript://%0Aalert%281%29 in a live <a href>, which
            // bypasses any later sanitizer allowlist.
            if (!self::IsSafeLinkifyUrl((string) $url)) {
                return $matches[0];
            }

            $text = $url;
            if (strlen($text) > 30) {
                $text = substr($text, 0, 30) . '...';
            }

            return $matches[1] . "<a href=\"$url\" target=\"_blank\" rel=\"noopener noreferrer nofollow\">$text</a>" . $ret;
        };

        $make_web_ftp_clickable_cb = function ($matches) {
            $ret = '';
            $dest = $matches[2];
            $dest = 'http://' . $dest;

            // removed trailing [,;:] from URL
            if (in_array(substr($dest, -1), ['.', ',', ';', ':']) === true) {
                $ret = substr($dest, -1);
                $dest = substr($dest, 0, strlen($dest) - 1);
            }

            $text = $dest;
            if (strlen($text) > 30) {
                $text = substr($text, 0, 30) . '...';
            }

            return $matches[1] . "<a href=\"$dest\" rel=\"noopener noreferrer nofollow\">$text</a>" . $ret;
        };

        $make_email_clickable_cb = function ($matches) {
            $email = $matches[2] . '@' . $matches[3];
            if (!self::IsValidEmailAddress($email)) {
                return $matches[0];
            }
            return $matches[1] . "<a href=\"mailto:$email\">$email</a>";
        };

        $url = ' ' . $url;
        $url = preg_replace_callback(
            '#([\s>])([\w]+?://[\w\\x80-\\xff\#$%&~/.\-;:=,?@\[\]+]*)#is',
            $make_url_clickable,
            $url
        );
        $url = preg_replace_callback(
            '#([\s>])((www|ftp)\.[\w\\x80-\\xff\#$%&~/.\-;:=,?@\[\]+]*)#is',
            $make_web_ftp_clickable_cb,
            (string) $url
        );
        $url = preg_replace_callback(
            '#([\s>])([.0-9a-z_+-]+)@(([0-9a-z-]+\.)+[0-9a-z]{2,})#i',
            $make_email_clickable_cb,
            (string) $url
        );
        $url = preg_replace('#(<a( [^>]+?>|>))<a [^>]+?>([^>]+?)</a></a>#i', '$1$3</a>', (string) $url);
        $url = trim((string) $url);
        return $url;
    }

    private static function IsSafeLinkifyUrl(string $url): bool
    {
        try {
            $scheme = \League\Uri\Uri::new($url)->getScheme();
        } catch (\Throwable $e) {
            return false;
        }

        return in_array(strtolower((string) $scheme), ['http', 'https'], true);
    }

    private static function IsValidEmailAddress(string $email): bool
    {
        static $validator = null;
        static $rule = null;
        $validator ??= new \Egulias\EmailValidator\EmailValidator();
        $rule ??= new \Egulias\EmailValidator\Validation\RFCValidation();

        return $validator->isValid($email, $rule);
    }

    private function GetDefaultDataTablePageSize(): int
    {
        $defaultPageSize = intval(Configuration::Instance()->GetKey(ConfigKeys::DEFAULT_PAGE_SIZE));

        return $defaultPageSize > 0 ? $defaultPageSize : 50;
    }

    private function BuildDataTableLengthMenu(string $allText): string
    {
        $defaultPageSize = $this->GetDefaultDataTablePageSize();

        $pageSizes = [25, 50, 75, 100];
        if (!in_array($defaultPageSize, $pageSizes, true)) {
            $pageSizes[] = $defaultPageSize;
            sort($pageSizes);
        }

        $lengthValues = array_merge($pageSizes, [-1]);
        $lengthLabels = array_map('strval', $pageSizes);
        $lengthLabels[] = $allText;

        return sprintf(
            '[%s, %s]',
            json_encode($lengthValues),
            json_encode($lengthLabels, JSON_UNESCAPED_UNICODE)
        );
    }

    public function CreateDataTable(array $params, Template $template): string
    {
        $tableId = $params['tableId'];
        // responsive=true needs the Responsive library: include globalheader.tpl and
        // javascript-includes.tpl with Responsive=true.
        // The listHiddenNodes renderer moves the real cell nodes into the expanded child
        // row. The default renderer (listHidden) rebuilds them from the HTML captured when
        // the table was created, so inline editors (x-editable, popover editor, flatpickr)
        // lose their values, event handlers and state, and their ids get duplicated.
        // A header with the class dtr-no-title passes it to the child row item, whose
        // label datatable-responsive.js then hides.
        $responsive = !empty($params['responsive'])
            ? '"responsive": { details: { renderer: DataTable.Responsive.renderer.listHiddenNodes() } },
                "columnDefs": [{ targets: "dtr-no-title", className: "dtr-no-title" }],'
            : '';
        $searchText = $this->Resources->GetString('Filter');
        $NoResultsFoundText = $this->Resources->GetString('NoResultsFound');
        $copyText = $this->Resources->GetString('Copy');
        $exportText = $this->Resources->GetString('Export');
        $printText = $this->Resources->GetString('Print');
        $showHideText = $this->Resources->GetString('ShowHide');
        $infoText = $this->Resources->GetString('Info');
        $lengthMenuText = $this->Resources->GetString('LengthMenu');

        if ($tableId == 'report-results') {
            $pagination = '"paging": false,
                "lengthChange": false,
                "searching": false,
                "info": false,
                "ordering": false,';
        } else {
            $pagination = '"paging": false, "info": false,';
        }

        return sprintf(
            '<script>
           var table =  new DataTable("#' . $tableId . '", {
                "searching": false,
                "dom": \'<"d-flex justify-content-center flex-wrap"B><"d-flex justify-content-between flex-wrap mt-2"fil>rt<"d-flex justify-content-center"i><"d-flex justify-content-center"p><"clear">\',
                ' . $pagination . '
                ' . $responsive . '
                "language": {
                    search: "' . $searchText . '",
                    info: "' . $infoText . '",
                    infoEmpty: "' . $NoResultsFoundText . '",
                    infoFiltered: "",
                    lengthMenu: "' . $lengthMenuText . '",
                    zeroRecords: "' . $NoResultsFoundText . '",
                },
                "buttons": [
                    {
                        extend: "copyHtml5",
                        text: "<i class=\"bi bi-copy me-1\"></i><div class=\"d-none d-sm-inline-block\">' . $copyText . '</div>",
                    },
                    {
                        extend: "excelHtml5",
                        text: "<i class=\"bi bi-file-earmark-spreadsheet me-1\"></i><div class=\"d-none d-sm-inline-block\">' . $exportText . ' Excel</div>",
                    },
                    {
                        extend: "pdfHtml5",
                        text: "<i class=\"bi bi-filetype-pdf me-1\"></i><div class=\"d-none d-sm-inline-block\">' . $exportText . ' PDF</div>",
                    },
                    {
                        extend: "print",
                        text: "<i class=\"bi bi-printer me-1\"></i><div class=\"d-none d-sm-inline-block\">' . $printText . '</div>",
                    },
                    {
                        extend: "colvis",
                        text: "<i class=\"bi bi-list-check me-1\"></i><div class=\"d-none d-sm-inline-block\">' . $showHideText . '</div>",
                    }
                ],
                "initComplete": function(settings, json) {
                    $(".dt-buttons .btn-secondary").removeClass("btn-secondary").addClass("btn-primary");
                    $(".dt-buttons").addClass("btn-group-sm");
                    $(".buttons-collection").addClass("btn-sm");
                },
                "drawCallback": function (settings) {
                    if (typeof setUpEditables !== "undefined") {
                        setUpEditables();
                    }
                }
            });
        </script>
        '
        );
    }
    public function CreateDataTableFilter(array $params, Template $template): string
    {
        $tableId = $params['tableId'];
        $searchText = $this->Resources->GetString('Filter');
        $viewAllText = $this->Resources->GetString('All');
        $NoResultsFoundText = $this->Resources->GetString('NoResultsFound');
        $infoText = $this->Resources->GetString('Info');
        $lengthMenuText = $this->Resources->GetString('LengthMenu');
        $defaultPageSize = $this->GetDefaultDataTablePageSize();
        $lengthMenu = $this->BuildDataTableLengthMenu($viewAllText);

        return sprintf(
            '<script>
           const tableFilter =  new DataTable("#' . $tableId . '", {
                "dom": \'<"d-flex justify-content-between my-1"fl><t>t<"d-flex justify-content-center"i><"d-flex justify-content-center"p><"clear">\',
                "pageLength": ' . $defaultPageSize . ',
                "lengthMenu": ' . $lengthMenu . ',
                language: {
                    search: "' . $searchText . '",
                    info: "' . $searchText . '",
                    infoEmpty: "' . $infoText . '",
                    infoFiltered: "",
                    lengthMenu: "' . $lengthMenuText . '",
                    zeroRecords: "' . $NoResultsFoundText .
                '"
                },
                "drawCallback": function (settings) {
                    if (typeof setUpEditables !== "undefined") {
                        setUpEditables();
                    }
                }
            });
        </script>
        '
        );
    }

    /**
     * Create pagination links
     * @param array $params Contains 'pageInfo' (PageInfo object)
     * @param Template $template
     * @return string HTML pagination markup
     */
    public function CreatePagination(array $params, Template $template): string
    {
        /** @var PageInfo $pageInfo */
        $pageInfo = $params['pageInfo'];
        $hideCount = isset($params['showCount']) && $params['showCount'] == false;

        if (empty($pageInfo->Total)) {
            return '';
        }

        $sb = new StringBuilder();

        $viewAllText = $this->Resources->GetString('ViewAll');
        if (!$hideCount) {
            $sb->Append('<div class="pagination-rows text-center mt-2">');
            $sb->Append($this->Resources->GetString('Rows'));
            $sb->Append(": {$pageInfo->ResultsStart} - {$pageInfo->ResultsEnd} ({$pageInfo->Total})");
            $sb->Append('<span>&nbsp;</span>');
            if ($pageInfo->TotalPages != 1) {
                $sb->Append($this->CreatePageLink(['class' => 'link-primary', 'page' => 1, 'size' => -1, 'text' => $viewAllText], $template));
            }
            $sb->Append('</div>');
        }
        $size = $pageInfo->PageSize;
        $currentPage = $pageInfo->CurrentPage;

        $sb->Append('<ul class="pagination justify-content-center flex-wrap">');
        $sb->Append('<li class="page-item">');
        $sb->Append($this->CreatePageLink(
            ['page' => max(1, $currentPage - 1), 'size' => $size, 'text' => '&laquo;', 'class' => 'page-link'],
            $template
        ));
        $sb->Append('</li>');

        for ($i = 1; $i <= $pageInfo->TotalPages; $i++) {
            $isCurrent = ($i == $currentPage);
            if ($isCurrent) {
                $sb->Append('<li class="active page-item">');
            } else {
                $sb->Append('<li class="page-item">');
            }
            $sb->Append($this->CreatePageLink(['page' => $i, 'size' => $size], $template));
            $sb->Append('</li>');
        }
        $sb->Append('<li class="page-item">');
        $sb->Append($this->CreatePageLink(
            ['page' => min($pageInfo->TotalPages, $currentPage + 1), 'size' => $size, 'text' => '&raquo;'],
            $template
        ));
        $sb->Append('</li>');
        $sb->Append('</ul>');

        return $sb->ToString();
    }

    /**
     * Create a single pagination link
     * @param array $params Contains 'page', 'size', optional 'text'
     * @param Template $template
     * @return string HTML link
     */
    private function CreatePageLink(array $params, Template $template): string
    {
        $url = ServiceLocator::GetServer()->GetUrl();
        $page = $params['page'];
        $pageSize = $params['size'];
        $text = isset($params['text']) ? $params['text'] : $page;

        $newUrl = $this->ReplaceQueryString($url, QueryStringKeys::PAGE, $page);
        $newUrl = $this->ReplaceQueryString($newUrl, QueryStringKeys::PAGE_SIZE, $pageSize);

        $href = htmlspecialchars($newUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $class = isset($params['class']) ? $params['class'] : 'page-link';

        return sprintf('<a class="%s" href="%s" data-page="%s" data-page-size="%s">%s</a>', $class, $href, $page, $pageSize, $text);
    }

    /**
     * Sets $key to $value in the query string of a raw (not HTML-escaped) URL.
     * The query is parsed and rebuilt form-style (spaces as "+"), matching
     * Server::GetUrl(). The result is a raw URL and must be escaped before
     * being placed in HTML.
     */
    public function ReplaceQueryString(string $url, string $key, string|int $value): string
    {
        $uri = Uri::new($url);
        $pairs = [];
        $replaced = false;
        foreach (QueryString::parse($uri->getQuery(), '&', PHP_QUERY_RFC1738) as [$name, $pairValue]) {
            if ($name === '' && $pairValue === null) {
                // Skip empty segments such as a bare "?" or "&&".
                continue;
            }

            if ($name !== $key) {
                $pairs[] = [$name, $pairValue];
            } elseif (!$replaced) {
                $pairs[] = [$key, (string) $value];
                $replaced = true;
            }
        }

        if (!$replaced) {
            $pairs[] = [$key, (string) $value];
        }

        return $uri->withQuery(QueryString::build($pairs, '&', PHP_QUERY_RFC1738))->toString();
    }

    public function CreateJavascriptArray(array $params, Template $template): string
    {
        // Keep the existing string-array contract, including for keyed input arrays.
        $values = array_map(static fn ($value): string => (string) $value, array_values($params['array']));

        return json_encode(
            $values,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
        );
    }

    /**
     * Pass csv=true to escape the name for a double-quoted CSV field instead of HTML.
     */
    public function DisplayFullName(array $params, Template $template): string
    {
        $config = Configuration::Instance();
        $ignorePrivacy = filter_var($params['ignorePrivacy'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $csv = filter_var($params['csv'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if (
            !$ignorePrivacy && $config->GetKey(
                ConfigKeys::PRIVACY_HIDE_USER_DETAILS,
                new BooleanConverter()
            ) && !ServiceLocator::GetServer()->GetUserSession()->IsAdmin
        ) {
            $private = $this->Resources->GetString('Private');
            return $csv ? $this->EscapeCsv($private) : $private;
        }

        $fullName = new FullName($params['first'], $params['last']);

        if ($csv) {
            return $this->EscapeCsv($fullName->__toString());
        }

        // Names are stored either HTML-encoded or raw, so do not encode existing entities
        return htmlspecialchars($fullName->__toString(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
    }

    public function AddQueryString(array $params, Template $template): string
    {
        $url = new Url(ServiceLocator::GetServer()->GetUrl());
        $name = constant(sprintf('QueryStringKeys::%s', $params['key']));
        $url->AddQueryString($name, $params['value']);

        return $url->ToString();
    }

    public function GetResourceImage(array $params, Template $template): string
    {
        $imageUrl = Configuration::Instance()->GetKey(ConfigKeys::UPLOAD_IMAGE_URL);

        if (!str_contains((string) $imageUrl, 'http://')) {
            $imageUrl = Configuration::Instance()->GetScriptUrl() . "/$imageUrl";
        }

        return "$imageUrl/{$params['image']}";
    }

    public function EscapeQuotes(mixed $var): string|array
    {
        $str = str_replace('\'', '&#39;', $var);
        return str_replace('"', '&quot;', $str);
    }

    /**
     * Escapes a value for use inside a double-quoted CSV field (RFC 4180) by
     * doubling embedded double quotes. The template supplies the enclosing quotes.
     */
    public function EscapeCsv(mixed $value): string
    {
        return str_replace(search: '"', replace: '""', subject: (string)$value);
    }

    public function SanitizeRichText(?string $html): string
    {
        return RichTextHtmlSanitizer::Sanitize($html);
    }

    public function Flush(array $params, Template $template): void
    {
        echo '<!-- flushing -->';
        flush();
    }

    public function IncludeJavascriptFile(array $params, Template $template): string
    {
        $versionNumber = Configuration::VERSION;
        $async = isset($params['async']) ? ' async' : '';
        return "<script type=\"text/javascript\" src=\"{$this->RootPath}scripts/{$params['src']}?v=$versionNumber\"{$async}></script>";
    }

    public function IncludeCssFile(array $params, Template $template): string
    {
        $versionNumber = Configuration::VERSION;
        $src = $params['src'];
        if (!BookedStringHelper::Contains($src, '/')) {
            $src = "css/{$src}";
        }
        return "<link rel='stylesheet' type='text/css' href='{$this->RootPath}{$src}?v=$versionNumber'/>";
    }

    public function IncludeVendorJavascriptFile(array $params, Template $template): string
    {
        $versionNumber = Configuration::VERSION;
        $async = isset($params['async']) ? ' async' : '';
        return "<script type=\"text/javascript\" src=\"{$this->RootPath}assets/vendor/{$params['src']}?v=$versionNumber\"{$async}></script>";
    }

    public function IncludeVendorCssFile(array $params, Template $template): string
    {
        $versionNumber = Configuration::VERSION;
        $src = $params['src'];
        return "<link rel='stylesheet' type='text/css' href='{$this->RootPath}assets/vendor/{$src}?v=$versionNumber'/>";
    }

    public function DisplayIndicator(array $params, Template $template): string
    {
        $id = $params['id'] ?? '';
        $size = isset($params['size']) ? "spinner-border-{$params['size']}" : 'spinner-border-sm';
        $show = isset($params['show']) ? '' : 'd-none';
        $class = $params['class'] ?? 'indicator';

        return "<span id=\"$id\" class=\"spinner-border $size $class $show\"></span>";
    }

    public function ReadOnlyAttribute(array $params, Template $template): string
    {
        $attrVal = $params['value'];
        $attribute = $params['attribute'];
        if ($attribute->Type() == CustomAttributeTypes::CHECKBOX) {
            if ($attrVal == 1) {
                return Resources::GetInstance()->GetString('Yes');
            } else {
                return Resources::GetInstance()->GetString('No');
            }
        } else {
            return (string) $attrVal;
        }
    }

    public function CSRFToken(array $params, Template $template): string
    {
        return '<input type="hidden" id="csrf_token" name="' . FormKeys::CSRF_TOKEN . '" value="' .
            ServiceLocator::GetServer()->GetUserSession()->CSRFToken . '"/>';
    }

    private function GetButtonAttributes(array $params): string
    {
        $knownAttributes = ['key', 'class'];
        return $this->AppendAttributes($params, $knownAttributes);
    }

    public function CancelButton(array $params, Template $template): string
    {
        $key = $params['key'] ?? 'Cancel';
        $class = $params['class'] ?? '';
        return '<button type="button" class="btn btn-outline-secondary btn-sm cancel ' . $class . '" data-bs-dismiss="modal" ' . $this->GetButtonAttributes($params) . '>' .
            Resources::GetInstance()->GetString($key) . '</button>';
    }

    public function UpdateButton(array $params, Template $template): string
    {
        $key = $params['key'] ?? 'Update';
        $class = isset($params['class']) ? ' ' . $params['class'] . ' ' : '';
        $type = isset($params['submit']) ? 'submit' : 'button';
        $save = $type == 'submit' ? '' : ' save ';

        return '<button type="' . $type . '" class="btn btn-primary btn-sm' . $save . $class . '" ' . $this->GetButtonAttributes($params) . '><i class="bi bi-check2-circle"></i> ' . Resources::GetInstance()
            ->GetString($key) . '</button>';
    }

    public function AddButton(array $params, Template $template): string
    {
        $key = $params['key'] ?? 'Add';
        $class = $params['class'] ?? '';
        $submit = $params['submit'] ?? false;
        $type = 'button';
        if ($submit) {
            $type = 'submit';
        }

        return '<button type="' . $type . '" class="btn btn-primary btn-sm save ' . $class . '" ' . $this->GetButtonAttributes($params) . '><i class="bi bi-check2-circle"></i> ' . Resources::GetInstance()
            ->GetString($key) . '</button>';
    }

    public function DeleteButton(array $params, Template $template): string
    {
        $key = $params['key'] ?? 'Delete';
        $class = $params['class'] ?? '';
        $submit = $params['submit'] ?? false;
        $type = 'button';
        if ($submit) {
            $type = 'submit';
        }
        return '<button type="' . $type . '" class="btn btn-danger btn-sm save ' . $class . '" ' . $this->GetButtonAttributes($params) . '><i class="bi bi-trash3-fill"></i> ' . Resources::GetInstance()
            ->GetString($key) . '</button>';
    }

    public function ResetButton(array $params, Template $template): string
    {
        $key = $params['key'] ?? 'Reset';
        $class = $params['class'] ?? '';
        return '<button type="reset" class="btn btn-outline-secondary btn-sm ' . $class . '" ' . $this->GetButtonAttributes($params) . '><i class="bi bi-arrow-counterclockwise me-1"></i>' . Resources::GetInstance()
            ->GetString($key) . '</button>';
    }

    public function FilterButton(array $params, Template $template): string
    {
        $key = $params['key'] ?? 'Filter';
        $class = $params['class'] ?? '';
        return '<button type="submit" class="btn btn-primary btn-sm ' . $class . '" ' . $this->GetButtonAttributes($params) . '><i class="bi bi-search"></i> ' . Resources::GetInstance()
            ->GetString($key) . '</button>';
    }

    public function OkButton(array $params, Template $template): string
    {
        $key = $params['key'] ?? 'OK';
        $class = $params['class'] ?? '';
        return '<button type="button" class="btn btn-primary btn-sm ' . $class . '" ' . $this->GetButtonAttributes($params) . '><i class="bi bi-check2-circle"></i> ' . Resources::GetInstance()
            ->GetString($key) . '</button>';
    }

    public function ShowHideIcon(array $params, Template $template): string
    {
        $class = $params['class'] ?? '';
        return '<a class="link-primary" href="#"><i class="show-hide bi ' . $class . '"></i><span class="visually-hidden">Show/Hide</span></a>';
    }

    public function SortColumn(array $params, Template $template): string
    {
        $server = ServiceLocator::GetServer();
        $url = $server->GetRequestUri();

        $sortField = $params['field'];
        $sortDirection = 'asc';
        $currentDirection = $server->GetQuerystring(QueryStringKeys::SORT_DIRECTION);
        $currentField = $server->GetQuerystring(QueryStringKeys::SORT_FIELD);

        $hasQueryString = BookedStringHelper::Contains($url, '?');
        $sd = QueryStringKeys::SORT_DIRECTION;
        $sf = QueryStringKeys::SORT_FIELD;

        $indicator = '';
        if ($sortField == $currentField) {
            $sortDirection = $currentDirection == 'asc' ? 'desc' : 'asc';
            $indicator = '<i class="bi bi-caret-down-fill"></i>';
            if ($currentDirection == 'asc') {
                $indicator = '<i class="bi bi-caret-up-fill"></i>';
            }
        }

        if (BookedStringHelper::Contains($url, $sd)) {
            $url = preg_replace("/$sd=(asc|desc)&?/", "$sd=$sortDirection&", (string) $url);
        } else {
            $url = $url . ($hasQueryString ? '&' : '?') . "$sd=$sortDirection";
        }

        if (BookedStringHelper::Contains($url, $sf)) {
            $url = preg_replace("/$sf=[a-zA-Z0-9_\\-]+&?/", "$sf=$sortField&", $url);
        } else {
            $url = "$url&$sf=$sortField";
        }

        return '<a href="' . $url . '">' . $this->Resources->GetString($params['key']) . ' ' . $indicator . '</a>';
    }

    public function FormatCurrency(array $params, Template $template): string
    {
        $amount = isset($params['amount']) && is_numeric($params['amount']) ? floatval($params['amount']) : 0.0;
        $currency = $params['currency'] ?? 'USD';

        if (!class_exists('NumberFormatter')) {
            if ($currency == 'USD') {
                return '$' . number_format($amount, 2) . ' USD';
            } else {
                return 'We cannot format this currency. <a href="http://php.net/manual/en/book.intl.php">You must enable internationalization</a>.';
            }
        } else {
            $fmt = new NumberFormatter($this->Resources->CurrentLanguage, NumberFormatter::CURRENCY);
            return (string) $fmt->formatCurrency($amount, $currency);
        }
    }

    public function LineBreak(array $params, Template $template): string
    {
        return "\n";
    }

    public function UrlEncode(mixed $url): string
    {
        return urlencode((string) $url);
    }

    public function Microtime(bool $as_float = false): string|float
    {
        return microtime($as_float);
    }

    public function ArrayKeyExists(string|int|float|bool|null $key, array $array): bool
    {
        return array_key_exists($key ?? '', $array);
    }

    /**
     * @param 0|1 $mode COUNT_NORMAL or COUNT_RECURSIVE
     */
    public function Count(Countable|array $value, int $mode = COUNT_NORMAL): int
    {
        return count($value, $mode);
    }

    public function HtmlEntityDecode(mixed $string): string
    {
        return html_entity_decode((string) $string);
    }

    public function Intval(mixed $string): int
    {
        return intval($string);
    }

    public function Strtolower(mixed $string): string
    {
        return strtolower((string) $string);
    }
}
