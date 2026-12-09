<?php

require_once(ROOT_DIR . 'Pages/Admin/ManageConfigurationPage.php');
require_once(ROOT_DIR . 'Presenters/ActionPresenter.php');
require_once(ROOT_DIR . 'lib/Database/namespace.php');
require_once(ROOT_DIR . 'lib/Database/Commands/namespace.php');

class ConfigActions
{
    public const Update = 'update';
    public const SetHomepage = 'setHomepage';
}

class ManageConfigurationPresenter extends ActionPresenter
{
    /**
     * @var IManageConfigurationPage
     */
    private $page;

    /**
     * @var IConfigurationSettings
     */
    private $configSettings;

    /**
     * @var string
     */
    private $configFilePath;

    /**
     * @var string
     */
    private $configKeyClass;

    /**
     * @var string
     */
    private $configKeyClassPath;
    /**
     * @var string[]|array[]
     */
    private $deletedSettings = [
        'version',
        'password.pattern',
        'use.local.jquery',
        'authentification.allow.social.login',
        'ics.require.login',
        'ics.import',
        'ics.import.key',
        'reservation.maximum.resources'
    ];

    /**
     * @var string
     */
    private $configFilePathDist;

    public function __construct(IManageConfigurationPage $page, IConfigurationSettings $settings)
    {
        parent::__construct($page);
        $this->page = $page;
        $this->configSettings = $settings;
        $this->configFilePath = ROOT_DIR . 'config/config.php';
        $this->configFilePathDist = ROOT_DIR . 'config/config.dist.php';

        $this->AddAction(ConfigActions::Update, 'Update');
        $this->AddAction(ConfigActions::SetHomepage, 'SetHomepage');
    }

    public function PageLoad()
    {
        $shouldShowConfig = Configuration::Instance()->GetKey(
            ConfigKeys::PAGES_CONFIGURATION_ENABLED,
            new BooleanConverter()
        );
        $this->page->SetIsPageEnabled($shouldShowConfig);

        if (!$shouldShowConfig) {
            Log::Debug('Show configuration UI is turned off. Not displaying the config values');
            return;
        }

        $this->CheckIfScriptUrlMayBeWrong();

        $configFiles = $this->GetConfigFiles();
        $this->page->SetConfigFileOptions($configFiles);

        $this->HandleSelectedConfigFile($configFiles);

        $isFileWritable = $this->configSettings->CanOverwriteFile($this->configFilePath);
        $this->page->SetIsConfigFileWritable($isFileWritable);

        if (!$isFileWritable) {
            Log::Debug('Config file is not writable');
            return;
        }

        if (empty($this->configKeyClassPath) || !file_exists($this->configKeyClassPath)) {
            $this->configKeyClass = ConfigKeys::class;
        } else {
            include_once($this->configKeyClassPath);
        }

        Log::Debug(
            'Loading and displaying config file for editing by %s',
            ServiceLocator::GetServer()->GetUserSession()->Email
        );

        $this->BringConfigFileUpToDate();

        $settings = $this->configSettings->GetSettings($this->configFilePath);

        // Check if this is a plugin config file
        $isPluginConfig = $this->IsPluginConfigFile($this->configFilePath);
        $pluginId = $isPluginConfig ? $this->GetPluginIdFromPath($this->configFilePath) : null;

        foreach ($settings as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $subKey => $subValue) {
                    $fullKey = "$key.$subKey";
                    $this->AddSettingFromMeta($fullKey, $key, $subValue);
                }
            } else {
                // For plugin configs, add settings under the plugin section
                if ($isPluginConfig && $pluginId) {
                    $fullKey = "$pluginId.$key";
                    $this->AddSettingFromMeta($fullKey, $pluginId, $value);
                } else {
                    $this->AddSettingFromMeta($key, null, $value);
                }
            }
        }
    }

    private function AddSettingFromMeta($key, $section, $value)
    {
        // For plugin configs, the key might not include the section prefix
        // Check both the full key and the section.key format
        $meta = call_user_func([$this->configKeyClass, 'findByKey'], $key);

        // If not found and we have a section, try without section prefix
        if (!isset($meta) && $section) {
            $keyWithoutSection = str_replace("$section.", '', $key);
            $meta = call_user_func([$this->configKeyClass, 'findByKey'], $keyWithoutSection);
        }

        if (!isset($meta) || $this->ShouldBeSkipped($key, $meta)) {
            return;
        }

        $isPrivate = call_user_func([$this->configKeyClass, 'isPrivate'], $meta) ?? false;
        $hasEnv = call_user_func([$this->configKeyClass, 'hasEnv'], $meta) ?? false;

        // An environment variable overrides the file, so show the value in
        // effect. Not for private settings: the page must not carry a secret
        // that is only in the environment.
        if ($hasEnv && !$isPrivate) {
            $value = call_user_func([$this->configKeyClass, 'envValue'], $meta);
            $converter = ConfigurationFile::DefaultConverter(config: $meta);
            if ($converter !== null) {
                $value = $converter->Convert($value);
            }
        }

        // Use the key without section prefix for display
        $displayKey = $section ? str_replace("$section.", '', $key) : $key;

        $setting = new ConfigSetting(
            Key: $displayKey,
            Section: $section ?: null,
            Value: (string)$value,
            Type: $meta->type,
            Choices: $meta->choices ?? '',
            Label: $meta->label ?? '',
            Description: $meta->description ?? '',
            IsPrivate: $isPrivate,
            hasEnv: $hasEnv,
            AllowCustom: $meta->allowCustom,
            FullKey: $meta->key,
            Requires: $this->DescribeRequirements(meta: $meta),
        );

        if ($section) {
            $this->page->AddSectionSetting($setting);
        } else {
            $this->page->AddSetting($setting);
        }
    }

    public function Update()
    {
        $shouldShowConfig = Configuration::Instance()->GetKey(
            ConfigKeys::PAGES_CONFIGURATION_ENABLED,
            new BooleanConverter()
        );

        if (!$shouldShowConfig) {
            Log::Debug('Show configuration UI is turned off. No updates are allowed');
            return;
        }

        $configSettings = $this->page->GetSubmittedSettings();

        $configFiles = $this->GetConfigFiles();
        $this->HandleSelectedConfigFile($configFiles);

        $newSettings = [];

        // Check if this is a plugin config
        $isPluginConfig = $this->IsPluginConfigFile($this->configFilePath);
        $pluginId = $isPluginConfig ? $this->GetPluginIdFromPath($this->configFilePath) : null;

        foreach ($configSettings as $setting) {
            if (!empty($setting->Section)) {
                // For plugin configs, strip the plugin section wrapper if it matches
                if ($isPluginConfig && $pluginId && $setting->Section === $pluginId) {
                    // Flat structure: just use the key
                    $newSettings[$setting->Key] = $setting->Value;
                } else {
                    $newSettings[$setting->Section][$setting->Key] = $setting->Value;
                }
            } else {
                $newSettings[$setting->Key] = $setting->Value;
            }
        }

        $existingSettings = $this->configSettings->GetSettings($this->configFilePath);

        // Use the Configurator's BuildConfig method which handles env vars and private fields
        // Both existingSettings and newSettings are now flat structures for plugins
        $mergedSettings = $this->configSettings->BuildConfig($existingSettings, $newSettings, true);

        foreach ($this->deletedSettings as $deletedSetting) {
            if (array_key_exists($deletedSetting, $mergedSettings)) {
                unset($mergedSettings[$deletedSetting]);
            }
        }

        if (!$isPluginConfig) {
            $mergedSettings = $this->EnableIcsSubscriptionIfNeeded($mergedSettings);
        }

        Log::Debug('Saving %s settings', count($configSettings));

        // WriteSettings will handle the proper nesting based on file type
        $this->configSettings->WriteSettings($this->configFilePath, $mergedSettings);

        Log::Debug('Config file saved by %s', ServiceLocator::GetServer()->GetUserSession()->Email);
    }

    public function SetHomepage()
    {
        $homepageId = $this->page->GetHomePageId();

        Log::Debug('Applying homepage to all users. HomepageId=%s', $homepageId);
        $command = new AdHocCommand('update users set homepageid = @homepageid');
        $command->AddParameter(new Parameter(ParameterNames::HOMEPAGE_ID, $homepageId));
        ServiceLocator::GetDatabase()->Execute($command);
    }

    /**
     * Generates and stores an ICS subscription key when the admin enables ICS
     * through this settings page without setting a key, so subscription links
     * do not remain broken until an unrelated schedule/resource/user toggle
     * triggers key generation.
     *
     * @param array $mergedSettings
     * @return array
     */
    private function EnableIcsSubscriptionIfNeeded(array $mergedSettings): array
    {
        if (!isset($mergedSettings['ics']) || !is_array($mergedSettings['ics'])) {
            return $mergedSettings;
        }

        if (ConfigKeys::hasEnv(ConfigKeys::ICS_SUBSCRIPTION_KEY)) {
            return $mergedSettings;
        }

        $icsEnabled = filter_var(
            $mergedSettings['ics']['enabled'] ?? ConfigKeys::ICS_ENABLED['default'],
            FILTER_VALIDATE_BOOLEAN
        );

        $newKey = ConfigurationFile::GenerateSubscriptionKeyIfNeeded(
            $icsEnabled,
            $mergedSettings['ics']['subscription.key'] ?? ''
        );

        if ($newKey !== null) {
            $mergedSettings['ics']['subscription.key'] = $newKey;
        }

        return $mergedSettings;
    }

    /**
     * The requirements of a setting and, following the chain, those of its
     * requirements, the closest first: SMTP username needs SMTP
     * authentication, which needs the smtp mailer, which needs email.
     *
     * @return list<array{key: string, value: bool|string, label: string}>
     */
    private function DescribeRequirements(ConfigKey $meta): array
    {
        $requirements = [];
        $pending = $meta->requires;
        while ($pending !== []) {
            $key = array_key_first($pending);
            $value = array_shift($pending);
            if (isset($requirements[$key])) {
                continue;
            }
            $required = call_user_func([$this->configKeyClass, 'findByKey'], $key);
            $requirements[$key] = ['key' => $key, 'value' => $value, 'label' => $required->label ?? $key];
            $pending += $required->requires ?? [];
        }

        return array_values($requirements);
    }

    private function ShouldBeSkipped(string $key, ?ConfigKey $meta): bool
    {
        if ($meta === null) {
            Log::Debug("[CONFIG] No metadata found for key '%s'. Not skipped.", $key);
            return false;
        }

        if ($meta->isHidden) {
            Log::Debug("[CONFIG] Skipping hidden config key '%s'.", $key);
            return true;
        }

        if (in_array($key, $this->deletedSettings)) {
            Log::Debug("[CONFIG] Skipping deleted config key '%s'.", $key);
            return true;
        }

        return false;
    }

    private function GetConfigFiles()
    {
        $files = [new ConfigFileOption('config.php', '', ConfigKeys::class, ROOT_DIR . 'lib/Config/ConfigKeys.php')];

        $pluginBaseDir = ROOT_DIR . 'plugins/';
        if ($h = opendir($pluginBaseDir)) {
            while (false !== ($entry = readdir($h))) {
                $pluginDir = $pluginBaseDir . $entry;
                if (is_dir($pluginDir) && $entry != '.' && $entry != '..') {
                    $plugins = scandir($pluginDir);
                    foreach ($plugins as $plugin) {
                        if (is_dir("$pluginDir/$plugin") && $plugin != '.' && $plugin != '..' && strpos($plugin, 'Example') === false) {
                            $configFiles = array_merge(glob("$pluginDir/$plugin/*.config.php"), glob("$pluginDir/$plugin/*.config.dist.php"));
                            if (count($configFiles) > 0) {
                                $configKeysFile = '/' . $plugin . 'ConfigKeys.php';
                                $configKeysClass = $plugin . 'ConfigKeys';
                                $files[] = new ConfigFileOption("$entry-$plugin", "$entry/$plugin", $configKeysClass, $configKeysFile);
                            }
                        }
                    }
                }
            }

            closedir($h);
        }

        return $files;
    }

    private function HandleSelectedConfigFile($configFiles)
    {
        $requestedConfigFile = $this->page->GetConfigFileToEdit();
        if (empty($requestedConfigFile)) {
            return;
        }

        $found = false;
        foreach ($configFiles as $file) {
            if ($file->Location == $requestedConfigFile) {
                $found = true;
                $this->page->SetSelectedConfigFile($requestedConfigFile);
                $this->configKeyClass = $file->ConfigKeysClass;
                $rootDir = ROOT_DIR . 'plugins/' . $requestedConfigFile;

                // Check if directory exists
                if (!is_dir($rootDir)) {
                    Log::Error('Plugin directory not found: %s', $rootDir);
                    return;
                }

                // Handle config file creation if needed
                $distFile = glob("$rootDir/*config.dist.php");
                $configFile = glob("$rootDir/*config.php");

                if (count($distFile) == 1 && count($configFile) == 0) {
                    try {
                        copy($distFile[0], str_replace('.dist', '', $distFile[0]));
                        Log::Debug('Created new config file from dist template: %s', $distFile[0]);
                    } catch (Exception $e) {
                        Log::Error('Failed to create config file: %s', $e->getMessage());
                        return;
                    }
                    $configFile = glob("$rootDir/*config.php");
                }

                if (count($configFile) == 0) {
                    Log::Error('No config file found for plugin: %s', $requestedConfigFile);
                    return;
                }

                $this->configFilePath = $configFile[0];
                $this->configFilePathDist = str_replace('.php', '.dist.php', $configFile[0]);
                $this->configKeyClassPath = $rootDir . $file->ConfigKeysClassLocation;

                break;
            }
        }

        if (!$found) {
            Log::Error('Requested config file not found: %s', $requestedConfigFile);
        }
    }

    private function BringConfigFileUpToDate()
    {
        if (!file_exists($this->configFilePathDist)) {
            return;
        }

        $configurator = new Configurator();
        $configurator->Merge($this->configFilePath, $this->configFilePathDist);
    }

    private function CheckIfScriptUrlMayBeWrong()
    {
        $scriptUrl = Configuration::Instance()->GetScriptUrl();
        $suggestedUrl = ScriptUrlSuggestion::Get($scriptUrl, ServiceLocator::GetServer());

        if ($suggestedUrl !== null) {
            $this->page->ShowScriptUrlWarning($scriptUrl, $suggestedUrl);
        }
    }

    private function IsPluginConfigFile($filePath)
    {
        $basename = basename($filePath);
        return $basename !== 'config.php' && preg_match('/\.config\.php$/', $basename);
    }

    private function GetPluginIdFromPath($filePath)
    {
        $basename = basename($filePath);

        if ($basename === 'config.php') {
            return null;
        }

        if (preg_match('/^([A-Z][a-z]+)\.config\.php$/', $basename, $matches)) {
            return strtolower($matches[1]);
        }

        return null;
    }
}

class ConfigFileOption
{
    public $Name;
    public $Location;
    public $ConfigKeysClass;
    public $ConfigKeysClassLocation;

    public function __construct($name, $location, $configKeysClass, $configKeysClassLocation)
    {
        $this->Name = $name;
        $this->Location = $location;
        $this->ConfigKeysClass = $configKeysClass;
        $this->ConfigKeysClassLocation = $configKeysClassLocation;
    }
}

class ConfigSetting
{
    public string $Name;

    public function __construct(
        public string $Key,
        public ?string $Section,
        public string $Value,
        public string $Type = 'string',
        public array|string $Choices = '',
        public string $Label = '',
        public string $Description = '',
        public bool $IsPrivate = false,
        public bool $hasEnv = false,
        public bool $AllowCustom = false,
        /**
         * The key as defined in the ConfigKeys class, used to match
         * requirements. Plugin keys may share it across sections; no plugin
         * key declares requirements.
         */
        public string $FullKey = '',
        /** @var list<array{key: string, value: bool|string, label: string}> */
        public array $Requires = [],
    ) {
        $this->Key = trim($Key);
        $this->Section = trim($Section ?? '');
        $this->Value = trim($Value);
        $this->Name = $this->encode($this->Key) . '|' . $this->encode($this->Section);
    }

    public static function ParseForm($key, $value)
    {
        $k = self::decode($key);
        $keyAndSection = explode('|', $k);
        return new ConfigSetting($keyAndSection[0], $keyAndSection[1], $value);
    }

    private static function encode($value)
    {
        return str_replace('.', '__', $value);
    }

    private static function decode($value)
    {
        return str_replace('__', '.', $value);
    }
}
