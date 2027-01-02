<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Admin/ManageConfigurationPresenter.php');

use PHPUnit\Framework\Attributes\DataProvider;

class ManageConfigurationPresenterTest extends TestBase
{
    /**
     * @var ManageConfigurationPresenter
     */
    private $presenter;

    /**
     * @var FakeManageConfigurationPage
     */
    private $page;

    private IConfigurationSettings&PHPUnit\Framework\MockObject\Stub $configSettings;

    /**
     * @var string
     */
    private $configFilePath;

    public function setUp(): void
    {
        parent::setup();

        $this->page = new FakeManageConfigurationPage();
        $this->configSettings = $this->createStub('IConfigurationSettings');

        $this->configFilePath = ROOT_DIR . 'config/config.php';

        $this->presenter = $this->CreatePresenter();
        $this->fakeConfig->SetKey(ConfigKeys::PAGES_CONFIGURATION_ENABLED, 'true');
    }

    private function CreatePresenter(?IConfigurationSettings $configSettings = null): ManageConfigurationPresenter
    {
        return new ManageConfigurationPresenter(
            page: $this->page,
            settings: $configSettings ?? $this->configSettings,
        );
    }

    public function testDoesNothingIfPageIsNotEnabled()
    {
        $this->fakeConfig->SetKey(ConfigKeys::PAGES_CONFIGURATION_ENABLED, 'false');

        $this->presenter->PageLoad();

        $this->assertFalse($this->page->_PageEnabled);
    }

    public function testDoesNothingIfCannotOverwriteFile()
    {
        $configSettings = $this->createMock('IConfigurationSettings');
        $configSettings->expects($this->once())
                ->method('CanOverwriteFile')
                ->with($this->equalTo($this->configFilePath))
                ->willReturn(false);

        $this->CreatePresenter(configSettings: $configSettings)->PageLoad();

        $this->assertFalse($this->page->_ConfigFileWritable);
    }

    public function testPopulatesPageFromExistingValues()
    {
        $configSettings = $this->createMock('IConfigurationSettings');
        $configSettings->expects($this->once())
                ->method('CanOverwriteFile')
                ->with($this->equalTo($this->configFilePath))
                ->willReturn(true);

        $configValues = $this->getDefaultConfigValues();

        $configSettings->expects($this->once())
                ->method('GetSettings')
                ->with($this->equalTo($this->configFilePath))
                ->willReturn($configValues);

        $this->CreatePresenter(configSettings: $configSettings)->PageLoad();

        $this->assertSettingMatchesConfig(configValues: $configValues, configDefinition: ConfigKeys::ADMIN_EMAIL);
        $this->assertSettingMatchesConfig(
            configValues: $configValues,
            configDefinition: ConfigKeys::PRIVACY_HIDE_RESERVATION_DETAILS,
        );
        $this->assertSettingMatchesConfig(configValues: $configValues, configDefinition: ConfigKeys::PLUGIN_AUTHENTICATION);

        $this->assertSettingMissing(ConfigKeys::INSTALL_PASSWORD);
        $this->assertSettingMissing(ConfigKeys::PAGES_CONFIGURATION_ENABLED);
        $this->assertSettingMissing(ConfigKeys::DATABASE_PASSWORD);
        $this->assertSettingMissing(ConfigKeys::DATABASE_USER);
        $this->assertSettingMissing(ConfigKeys::DATABASE_HOSTSPEC);
        $this->assertSettingMissing(ConfigKeys::DATABASE_NAME);
        $this->assertSettingMissing(ConfigKeys::DATABASE_TYPE);
    }

    public function testDescribesTheRequirementsOfASetting()
    {
        $this->configSettings->method('CanOverwriteFile')->willReturn(true);
        $this->configSettings->method('GetSettings')->willReturn($this->getDefaultConfigValues());

        $this->presenter->PageLoad();

        $this->assertSame(
            [
                ['key' => 'phpmailer.smtp.auth', 'value' => true, 'label' => 'SMTP Authentication'],
                ['key' => 'phpmailer.mailer', 'value' => 'smtp', 'label' => 'PHPMailer Mailer'],
                ['key' => 'email.enabled', 'value' => true, 'label' => 'Enable Email'],
            ],
            $this->findSetting(ConfigKeys::PHPMAILER_SMTP_USERNAME)->Requires
        );
    }

    public function testUsesQualifiedPluginKeysForSettingsAndRequirements(): void
    {
        require_once(ROOT_DIR . 'plugins/Authentication/CAS/CASConfigKeys.php');
        $configKeys = new class () extends CASConfigKeys {
            public const CAS_PORT = ['requires' => ['CAS.DEBUG.ENABLED' => true]] + parent::CAS_PORT;
        };
        // Select the plugin definitions without creating a plugin config file.
        (new ReflectionProperty(ManageConfigurationPresenter::class, 'configKeyClass'))->setValue(
            objectOrValue: $this->presenter,
            value: $configKeys::class,
        );
        $addSetting = new ReflectionMethod(ManageConfigurationPresenter::class, 'AddSettingFromMeta');
        $addSetting->invoke($this->presenter, 'cas.port', 'cas', '443');
        $addSetting->invoke($this->presenter, 'cas.debug.enabled', 'cas', true);

        $port = $this->findSetting(CASConfigKeys::CAS_PORT);
        $debug = $this->findSetting(CASConfigKeys::CAS_DEBUG_ENABLED);
        $this->assertSame('port|cas', $port->Name);
        $this->assertSame('cas.port', $port->CanonicalLookupKey);
        $this->assertSame('cas.debug.enabled', $debug->CanonicalLookupKey);
        $this->assertSame(
            [['key' => $debug->CanonicalLookupKey, 'value' => true, 'label' => 'Enable CAS Debug']],
            $port->Requires
        );
    }

    public function testShowsTheValueOfAnEnvironmentVariable()
    {
        putenv('LB_EMAIL_ENABLED=false');
        putenv('LB_ADMIN_EMAIL= env@example.com ');
        putenv('LB_PHPMAILER_SMTP_PORT=025');
        $this->configSettings->method('CanOverwriteFile')->willReturn(true);
        $this->configSettings->method('GetSettings')->willReturn($this->getDefaultConfigValues());

        try {
            $this->presenter->PageLoad();
        } finally {
            putenv('LB_EMAIL_ENABLED');
            putenv('LB_ADMIN_EMAIL');
            putenv('LB_PHPMAILER_SMTP_PORT');
        }

        // Converted by type, as Configuration::GetKey() does.
        $this->assertSame('', $this->findSetting(ConfigKeys::EMAIL_ENABLED)->Value);
        $this->assertSame('env@example.com', $this->findSetting(ConfigKeys::ADMIN_EMAIL)->Value);
        $this->assertSame('25', $this->findSetting(ConfigKeys::PHPMAILER_SMTP_PORT)->Value);
    }

    public function testShowsTheValueFromADotEnvFile()
    {
        // Dotenv fills $_ENV, not getenv().
        $_ENV['LB_EMAIL_ENABLED'] = 'false';
        $this->configSettings->method('CanOverwriteFile')->willReturn(true);
        $this->configSettings->method('GetSettings')->willReturn($this->getDefaultConfigValues());

        try {
            $this->presenter->PageLoad();
        } finally {
            unset($_ENV['LB_EMAIL_ENABLED']);
        }

        $setting = $this->findSetting(ConfigKeys::EMAIL_ENABLED);
        $this->assertSame('', $setting->Value);
        $this->assertTrue($setting->hasEnv);
    }

    public function testAnEmptyEnvironmentVariableDoesNotOverrideTheFile()
    {
        putenv('LB_ADMIN_EMAIL=');
        $configValues = $this->getDefaultConfigValues();
        $this->configSettings->method('CanOverwriteFile')->willReturn(true);
        $this->configSettings->method('GetSettings')->willReturn($configValues);

        try {
            $this->presenter->PageLoad();
        } finally {
            putenv('LB_ADMIN_EMAIL');
        }

        $setting = $this->findSetting(ConfigKeys::ADMIN_EMAIL);
        $this->assertSame($configValues['admin.email'], $setting->Value);
        $this->assertFalse($setting->hasEnv);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function privateSettingProvider(): array
    {
        return [
            'SMTP password' => [ConfigKeys::PHPMAILER_SMTP_PASSWORD],
            'Google client secret' => [ConfigKeys::AUTHENTICATION_GOOGLE_CLIENT_SECRET],
        ];
    }

    /**
     * @param array<string, mixed> $configKey
     */
    #[DataProvider('privateSettingProvider')]
    public function testDoesNotShowTheValueOfAnEnvironmentVariableForAPrivateSetting(array $configKey)
    {
        $envKey = ConfigKeysMeta::envKeyForConfig(config: $configKey);
        putenv("{$envKey}=from-env");
        $this->configSettings->method('CanOverwriteFile')->willReturn(true);
        $this->configSettings->method('GetSettings')->willReturn($this->getDefaultConfigValues());

        try {
            $this->presenter->PageLoad();
        } finally {
            putenv($envKey);
        }

        $this->assertNotSame('from-env', $this->findSetting($configKey)->Value);
    }

    public function testDoesNotShowTheValueOfAnEnvironmentVariableForAProtectedPluginSetting()
    {
        require_once(ROOT_DIR . 'plugins/Authentication/Ldap/LdapConfigKeys.php');
        $envKey = ConfigKeysMeta::envKeyForConfig(config: LdapConfigKeys::BINDPW);
        putenv("{$envKey}=from-env");
        // As if the LDAP plugin file was selected; selecting it for real
        // would create the plugin's config file.
        (new ReflectionProperty(ManageConfigurationPresenter::class, 'configKeyClass'))->setValue($this->presenter, LdapConfigKeys::class);

        try {
            (new ReflectionMethod(ManageConfigurationPresenter::class, 'AddSettingFromMeta'))
                ->invoke($this->presenter, 'ldap.bindpw', 'ldap', 'from-file');
        } finally {
            putenv($envKey);
        }

        $this->assertSame('from-file', $this->page->_SectionSettings['ldap'][0]->Value);
    }

    /**
     * @param array<string, mixed> $configKey
     */
    private function findSetting(array $configKey): ConfigSetting
    {
        $settings = isset($configKey['section']) ? $this->page->_SectionSettings[$configKey['section']] : $this->page->_Settings;
        $key = isset($configKey['section']) ? str_replace(search: "{$configKey['section']}.", replace: '', subject: $configKey['key']) : $configKey['key'];
        foreach ($settings as $setting) {
            if ($setting->Key === $key) {
                return $setting;
            }
        }
        $this->fail("Missing {$configKey['key']}");
    }

    public function testUpdatesConfigFileWithSettings()
    {
        $setting1 = ConfigSetting::ParseForm('key1|', 'true');
        $setting2 = ConfigSetting::ParseForm('key2|section1', '10');
        $setting3 = ConfigSetting::ParseForm('key3|section1', 'some string');

        $newSettings['key1'] = 'true';
        $newSettings['section1']['key2'] = '10';
        $newSettings['section1']['key3'] = 'some string';

        $existingValues['oldKey1'] = 'old1';
        $existingValues['section2']['oldKey2'] = 'old2';

        $expectedMergedSettings['key1'] = 'true';
        $expectedMergedSettings['section1']['key2'] = '10';
        $expectedMergedSettings['section1']['key3'] = 'some string';
        $expectedMergedSettings['oldKey1'] = 'old1';
        $expectedMergedSettings['section2']['oldKey2'] = 'old2';

        $this->page->_SubmittedSettings = [$setting1, $setting2, $setting3];

        $configSettings = $this->createMock('IConfigurationSettings');
        $configSettings->expects($this->once())
                ->method('GetSettings')
                ->with($this->equalTo($this->configFilePath))
                ->willReturn($existingValues);

        // Expect BuildConfig to be called with the right parameters
        $configSettings->expects($this->once())
                ->method('BuildConfig')
                ->with(
                    $this->equalTo($existingValues),
                    $this->equalTo($newSettings),
                    $this->equalTo(true)
                )
                ->willReturn($expectedMergedSettings);

        $configSettings->expects($this->once())
                ->method('WriteSettings')
                ->with($this->equalTo($this->configFilePath), $this->equalTo($expectedMergedSettings));

        $this->CreatePresenter(configSettings: $configSettings)->Update();
    }

    public function testGeneratesIcsSubscriptionKeyWhenEnablingIcsWithoutExistingKey()
    {
        $this->page->_SubmittedSettings = [ConfigSetting::ParseForm('enabled|ics', 'true')];

        $configSettings = $this->createMock('IConfigurationSettings');
        $configSettings->method('GetSettings')->willReturn([]);
        $configSettings->method('BuildConfig')->willReturn([
            'ics' => ['enabled' => 'true', 'subscription.key' => ''],
        ]);

        $writtenSettings = null;
        $configSettings->expects($this->once())
                ->method('WriteSettings')
                ->with(
                    $this->equalTo($this->configFilePath),
                    $this->callback(function ($settings) use (&$writtenSettings) {
                        $writtenSettings = $settings;
                        return true;
                    })
                );

        $this->CreatePresenter(configSettings: $configSettings)->Update();

        $this->assertNotEmpty($writtenSettings['ics']['subscription.key']);
    }

    public function testDoesNotOverwriteExistingIcsSubscriptionKeyWhenEnablingIcs()
    {
        $this->page->_SubmittedSettings = [ConfigSetting::ParseForm('enabled|ics', 'true')];

        $configSettings = $this->createMock('IConfigurationSettings');
        $configSettings->method('GetSettings')->willReturn([]);
        $configSettings->method('BuildConfig')->willReturn([
            'ics' => ['enabled' => 'true', 'subscription.key' => 'already-set-key'],
        ]);

        $writtenSettings = null;
        $configSettings->expects($this->once())
                ->method('WriteSettings')
                ->with(
                    $this->equalTo($this->configFilePath),
                    $this->callback(function ($settings) use (&$writtenSettings) {
                        $writtenSettings = $settings;
                        return true;
                    })
                );

        $this->CreatePresenter(configSettings: $configSettings)->Update();

        $this->assertSame('already-set-key', $writtenSettings['ics']['subscription.key']);
    }

    public function testDoesNotGenerateIcsSubscriptionKeyWhenIcsRemainsDisabled()
    {
        $this->page->_SubmittedSettings = [ConfigSetting::ParseForm('enabled|ics', 'false')];

        $configSettings = $this->createMock('IConfigurationSettings');
        $configSettings->method('GetSettings')->willReturn([]);
        $configSettings->method('BuildConfig')->willReturn([
            'ics' => ['enabled' => 'false', 'subscription.key' => ''],
        ]);

        $writtenSettings = null;
        $configSettings->expects($this->once())
                ->method('WriteSettings')
                ->with(
                    $this->equalTo($this->configFilePath),
                    $this->callback(function ($settings) use (&$writtenSettings) {
                        $writtenSettings = $settings;
                        return true;
                    })
                );

        $this->CreatePresenter(configSettings: $configSettings)->Update();

        $this->assertSame('', $writtenSettings['ics']['subscription.key']);
    }

    private function getDefaultConfigValues()
    {
        $configFile = realpath(ROOT_DIR . 'config/config.dist.php');
        $config = @require $configFile;

        if (isset($config['settings'])) {
            return $config['settings'];
        }
        return $config[Configuration::SETTINGS] ?? $config;
    }

    /**
     * Checks the displayed value against the config file and the displayed
     * metadata against the raw setting definition.
     *
     * @param array<string, mixed> $configValues
     * @param array<string, mixed> $configDefinition
     */
    private function assertSettingMatchesConfig(array $configValues, array $configDefinition): void
    {
        $setting = $this->findSetting($configDefinition);
        $section = $configDefinition['section'] ?? null;
        $expectedValue = $section === null ? $configValues[$setting->Key] : $configValues[$section][$setting->Key];

        $this->assertSame($section ?? '', $setting->Section);
        $this->assertSame((string)$expectedValue, $setting->Value);
        $this->assertSame($configDefinition['type'], $setting->Type);
        $this->assertSame($configDefinition['choices'] ?? '', $setting->Choices);
        $this->assertSame($configDefinition['label'] ?? '', $setting->Label);
        $this->assertSame($configDefinition['description'] ?? '', $setting->Description);
        $this->assertSame($configDefinition['is_private'] ?? false, $setting->IsPrivate);
        $this->assertSame($configDefinition['allow_custom'] ?? false, $setting->AllowCustom);
        $this->assertSame($configDefinition['key'], $setting->CanonicalLookupKey);
    }

    private function assertSettingMissing($key, $section = null)
    {
        foreach ($this->page->_Settings as $setting) {
            if ($setting->Key == $key && $setting->Section == $section) {
                $this->fail("Config Settings should not contain key: $key and section: $section");
            }
        }
    }
}

class FakeManageConfigurationPage extends FakeActionPageBase implements IManageConfigurationPage
{
    /**
     * @var bool
     */
    public $_PageEnabled;

    /**
     * @var bool
     */
    public $_ConfigFileWritable;

    /**
     * @var array|ConfigSetting[]
     */
    public $_Settings = [];

    /**
     * @var array<string, ConfigSetting[]>
     */
    public $_SectionSettings = [];

    /**
     * @var array|ConfigSetting[]
     */
    public $_SubmittedSettings = [];

    public function SetIsPageEnabled($isPageEnabled)
    {
        $this->_PageEnabled = $isPageEnabled;
    }

    /**
     * @param bool $isFileWritable
     */
    public function SetIsConfigFileWritable($isFileWritable)
    {
        $this->_ConfigFileWritable = $isFileWritable;
    }

    /**
     * @param ConfigSetting $configSetting
     */
    public function AddSectionSetting(ConfigSetting $configSetting)
    {
        $this->_SectionSettings[$configSetting->Section][] = $configSetting;
    }

    /**
     * @param ConfigSetting $configSetting
     */
    public function AddSetting(ConfigSetting $configSetting)
    {
        $this->_Settings[] = $configSetting;
    }

    /**
     * @return array|ConfigSetting[]
     */
    public function GetSubmittedSettings()
    {
        return $this->_SubmittedSettings;
    }

    /**
     * @param ConfigFileOption[] $configFiles
     */
    public function SetConfigFileOptions($configFiles)
    {
        // TODO: Implement SetConfigFileOptions() method.
    }

    /**
     * @return string
     */
    public function GetConfigFileToEdit()
    {
        return '';
    }

    /**
     * @param string $configFileName
     */
    public function SetSelectedConfigFile($configFileName)
    {
        // TODO: Implement SetSelectedConfigFile() method.
    }

    /**
     * @param string[] $homepageValues
     * @param string[] $homepageOutput
     */
    public function SetHomepages($homepageValues, $homepageOutput)
    {
        // TODO: Implement SetHomepages() method.
    }

    /**
     * @param string $currentScriptUrl
     * @param string $suggestedScriptUrl
     */
    public function ShowScriptUrlWarning($currentScriptUrl, $suggestedScriptUrl)
    {
        // TODO: Implement ShowScriptUrlWarning() method.
    }

    /**
     * @param string[] $values
     */
    public function SetAuthenticationPluginValues($values)
    {
        // TODO: Implement SetAuthenticationPluginValues() method.
    }

    /**
     * @param string[] $values
     */
    public function SetAuthorizationPluginValues($values)
    {
        // TODO: Implement SetAuthorizationPluginValues() method.
    }

    /**
     * @param string[] $values
     */
    public function SetPermissionPluginValues($values)
    {
        // TODO: Implement SetPermissionPluginValues() method.
    }

    /**
     * @param string[] $values
     */
    public function SetPostRegistrationPluginValues($values)
    {
        // TODO: Implement SetPostRegistrationPluginValues() method.
    }

    /**
     * @param string[] $values
     */
    public function SetPreReservationPluginValues($values)
    {
        // TODO: Implement SetPreReservationPluginValues() method.
    }

    /**
     * @param string[] $values
     */
    public function SetPostReservationPluginValues($values)
    {
        // TODO: Implement SetPostReservationPluginValues() method.
    }

    /**
     * @param string[] $values
     */
    public function SetStylingPluginValues($values)
    {
        // TODO: Implement SetStylingPluginValues() method.
    }

    /**
     * @param string[] $values
     */
    public function SetExportPluginValues($values)
    {
        // TODO: Implement SetExportPluginValues() method.
    }

    public function GetHomePageId(): ?int
    {
        return 0;
    }
}
