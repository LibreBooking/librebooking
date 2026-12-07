<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Config/namespace.php');
require_once(ROOT_DIR . 'tests/data/test_plugin_configclass.php');
require_once(ROOT_DIR . 'tests/data/test_plugin_configclass_collision.php');

class ConfigTest extends TestBase
{
    private const CONFIG_ID = 'test';

    /** @var array{getenv: string|false, env: ?string, server: ?string} */
    private array $originalCssFontEnv = ['getenv' => false, 'env' => null, 'server' => null];

    public function setup(): void
    {
        parent::setup();

        $this->originalCssFontEnv = [
            'getenv' => getenv(name: 'LB_CSS_FONT'),
            'env' => $_ENV['LB_CSS_FONT'] ?? null,
            'server' => $_SERVER['LB_CSS_FONT'] ?? null,
        ];

        $this->clearCssFontEnv();

        Configuration::SetInstance(null);
    }

    public function tearDown(): void
    {
        $this->clearCssFontEnv();

        if ($this->originalCssFontEnv['getenv'] !== false) {
            putenv(assignment: 'LB_CSS_FONT=' . $this->originalCssFontEnv['getenv']);
        }
        if ($this->originalCssFontEnv['env'] !== null) {
            $_ENV['LB_CSS_FONT'] = $this->originalCssFontEnv['env'];
        }
        if ($this->originalCssFontEnv['server'] !== null) {
            $_SERVER['LB_CSS_FONT'] = $this->originalCssFontEnv['server'];
        }

        parent::tearDown();
    }

    public function testConfigLoadsAllValues()
    {
        Configuration::Instance()->Register(ROOT_DIR . 'tests/data/test_config.php', '', self::CONFIG_ID, true);
        $config = Configuration::Instance()->File(self::CONFIG_ID);

        $this->assertEquals('America/Chicago', $config->GetDefaultTimezone());
        $this->assertEquals(true, $config->GetKey(ConfigKeys::REGISTRATION_ALLOW_SELF, new BooleanConverter()));
        $this->assertEquals('mysql', $config->GetKey(ConfigKeys::DATABASE_TYPE));
        $this->assertEquals('ActiveDirectory', $config->GetKey(ConfigKeys::PLUGIN_AUTHENTICATION));
    }

    public function testFontConfigurationDefaultsAndAcceptsASelection(): void
    {
        $defaultConfig = $this->createConfigurationFileFromContents(
            contents: <<<'PHP'
<?php
return ['settings' => []];
PHP
        );
        $selectedConfig = $this->createConfigurationFileFromContents(
            contents: <<<'PHP'
<?php
return ['settings' => ['css.font' => 'nunito']];
PHP
        );

        $this->assertSame('inter', $defaultConfig->GetKey(ConfigKeys::CSS_FONT));
        $this->assertSame('nunito', $selectedConfig->GetKey(ConfigKeys::CSS_FONT));
    }

    public function testInvalidFontConfigurationIsLoggedAndUsesDefault(): void
    {
        $errorLogs = $this->captureErrorLog(testFunction: function () {
            $config = $this->createConfigurationFileFromContents(
                contents: <<<'PHP'
<?php
return ['settings' => ['css.font' => 'invalid-font']];
PHP
            );

            $this->assertSame('inter', $config->GetKey(ConfigKeys::CSS_FONT));
        });

        $this->assertLogMessage(
            logs: $errorLogs,
            expectedPattern: "Invalid value 'invalid-font' for 'css.font'",
            description: 'invalid font configuration'
        );
    }

    public function testFontConfigurationAcceptsBootstrapDefault(): void
    {
        $config = $this->createConfigurationFileFromContents(
            contents: <<<'PHP'
<?php
return ['settings' => ['css.font' => 'none']];
PHP
        );

        $this->assertSame('none', $config->GetKey(ConfigKeys::CSS_FONT));
    }

    public function testFontEnvironmentOverrideTakesPrecedenceOverConfigFile(): void
    {
        $this->setCssFontEnv(value: 'montserrat');

        $config = $this->createConfigurationFileFromContents(
            contents: <<<'PHP'
<?php
return ['settings' => ['css.font' => 'nunito']];
PHP
        );

        $this->assertSame('montserrat', $config->GetKey(ConfigKeys::CSS_FONT));
    }

    public function testLegacyConfigLoadsAllValues()
    {
        $errorLogs = $this->captureErrorLog(function () {
            Configuration::Instance()->Register(ROOT_DIR . 'tests/data/test_legacy_config.php', '', self::CONFIG_ID, true);
            $config = Configuration::Instance()->File(self::CONFIG_ID);

            $this->assertEquals('America/Chicago', $config->GetDefaultTimezone());
            $this->assertEquals(true, $config->GetKey(ConfigKeys::REGISTRATION_ALLOW_SELF, new BooleanConverter()));
            $this->assertEquals('mysql', $config->GetKey(ConfigKeys::DATABASE_TYPE));
            $this->assertEquals('legacy/images', $config->GetKey(ConfigKeys::UPLOAD_IMAGE_DIRECTORY));
            $this->assertEquals('ActiveDirectory', $config->GetKey(ConfigKeys::PLUGIN_AUTHENTICATION));
        });

        $this->assertLogMessage($errorLogs, 'Legacy config format detected', 'legacy config format detection');
        $this->assertLogMessage($errorLogs, "Deprecated config key 'allow.self.registration'", 'deprecated allow.self.registration key');
        $this->assertLogMessage($errorLogs, "Deprecated config key 'image.upload.directory'", 'deprecated image.upload.directory key');
    }

    public function testHistoricalLegacyConfigDevelParsesCorrectly(): void
    {
        $errorLogs = $this->captureErrorLog(function () {
            Configuration::Instance()->Register(
                ROOT_DIR . 'tests/data/test_legacy_config_devel.php',
                '',
                self::CONFIG_ID,
                true
            );
            $config = Configuration::Instance()->File(self::CONFIG_ID);

            $this->assertEquals('UTC', $config->GetDefaultTimezone());
            $this->assertEquals(true, $config->GetKey(ConfigKeys::REGISTRATION_ALLOW_SELF, new BooleanConverter()));
            $this->assertEquals('mysql', $config->GetKey(ConfigKeys::DATABASE_TYPE));
            $this->assertEquals(true, $config->GetKey(ConfigKeys::EMAIL_ENABLED, new BooleanConverter()));
            $this->assertEquals('Web/uploads/images', $config->GetKey(ConfigKeys::UPLOAD_IMAGE_DIRECTORY));
            $this->assertEquals(3, $config->GetKey(ConfigKeys::CLEANUP_YEARS_OLD_DATA, new IntConverter()));
            $this->assertEquals('slack_token', $config->GetKey(ConfigKeys::SLACK_TOKEN));
            $this->assertEquals('tracking_id', $config->GetKey(ConfigKeys::GOOGLE_ANALYTICS_TRACKING_ID));
            $this->assertArrayNotHasKey('', $config->GetValues());
        });

        $this->assertLogMessage($errorLogs, 'Legacy config format detected', 'legacy config.devel format detection');
        $this->assertLogMessage($errorLogs, "Deprecated config key 'delete.old.data.years.old.data'", 'deprecated cleanup legacy key');

        foreach ($errorLogs as $log) {
            $this->assertFalse(
                str_contains($log, 'Unknown config key:'),
                'historical legacy config.devel should not produce unknown key logs'
            );
        }
    }

    public function testMixedCaseSectionNamesResolveCorrectly()
    {
        Configuration::Instance()->Register(
            ROOT_DIR . 'tests/data/test_mixed_case_sections_config.php',
            '',
            self::CONFIG_ID,
            true
        );
        $config = Configuration::Instance()->File(self::CONFIG_ID);

        $this->assertEquals('America/Chicago', $config->GetDefaultTimezone());
        $this->assertEquals('pgsql', $config->GetKey(ConfigKeys::DATABASE_TYPE));
        $this->assertEquals('mixed-case/images', $config->GetKey(ConfigKeys::UPLOAD_IMAGE_DIRECTORY));
    }

    public function testMixedCaseSectionNamesNewFormatResolveCorrectly()
    {
        Configuration::Instance()->Register(
            ROOT_DIR . 'tests/data/test_mixed_case_new_format_config.php',
            '',
            self::CONFIG_ID,
            true
        );
        $config = Configuration::Instance()->File(self::CONFIG_ID);

        $this->assertEquals('America/Chicago', $config->GetDefaultTimezone());
        $this->assertEquals('pgsql', $config->GetKey(ConfigKeys::DATABASE_TYPE));
        $this->assertEquals('mixed-case/images', $config->GetKey(ConfigKeys::UPLOAD_IMAGE_DIRECTORY));
    }

    public function testLegacySectionRenamesDoNotProduceFlattenedMergedKeys(): void
    {
        $config = $this->createConfigurationFileFromContents(
            contents: <<<'PHP'
<?php
$conf['settings']['delete.old.data']['years.old.data'] = 7;
$conf['settings']['delete.old.data']['delete.old.announcements'] = true;
$conf['settings']['delete.old.data']['delete.old.blackouts'] = true;
$conf['settings']['delete.old.data']['delete.old.reservations'] = true;
PHP
        );

        $values = $config->GetValues();

        $this->assertArrayNotHasKey('cleanup.years.old.data', $values);
        $this->assertArrayNotHasKey('cleanup.delete.old.announcements', $values);
        $this->assertArrayNotHasKey('cleanup.delete.old.blackouts', $values);
        $this->assertArrayNotHasKey('cleanup.delete.old.reservations', $values);

        $this->assertSame(7, $values['cleanup']['years.old.data']);
        $this->assertTrue($values['cleanup']['delete.old.announcements']);
        $this->assertTrue($values['cleanup']['delete.old.blackouts']);
        $this->assertTrue($values['cleanup']['delete.old.reservations']);
    }

    public function testLegacyImageUploadKeysRewriteToUploadsSection(): void
    {
        $config = $this->createConfigurationFileFromContents(
            contents: <<<'PHP'
<?php
$conf['settings']['image.upload']['directory'] = '/custom/path';
$conf['settings']['image.upload']['url'] = '/custom/url';
PHP
        );

        $values = $config->GetValues();

        $this->assertArrayNotHasKey('uploads.image.upload.directory', $values);
        $this->assertArrayNotHasKey('uploads.image.upload.url', $values);

        $this->assertSame('/custom/path', $values['uploads']['image.upload.directory']);
        $this->assertSame('/custom/url', $values['uploads']['image.upload.url']);
    }

    public function testTopLevelLegacyKeyCanRewriteIntoCanonicalSection(): void
    {
        $config = $this->createConfigurationFileFromContents(
            contents: <<<'PHP'
<?php
$conf['settings']['enable.email'] = true;
PHP
        );

        $values = $config->GetValues();

        $this->assertArrayNotHasKey('email.enabled', $values);
        $this->assertTrue($values['email']['enabled']);
    }

    public function testLaterKeyWinsWhenLegacyAndCanonicalFormsAreBothPresent(): void
    {
        $config = $this->createConfigurationFileFromContents(
            contents: <<<'PHP'
<?php
$conf['settings']['delete.old.data']['years.old.data'] = 7;
$conf['settings']['cleanup']['years.old.data'] = 3;
PHP
        );

        $this->assertSame(3, $config->GetValues()['cleanup']['years.old.data']);
    }

    public function testNestedLegacyKeysDoNotCreateEmptyTopLevelBucket(): void
    {
        $config = $this->createConfigurationFileFromContents(
            contents: <<<'PHP'
<?php
$conf['settings']['google.analytics']['tracking.id'] = 'G-TEST123';
$conf['settings']['slack']['token'] = 'xoxb-test-token';
PHP
        );

        $values = $config->GetValues();

        $this->assertArrayNotHasKey('', $values);
        $this->assertSame('G-TEST123', $values['google.analytics.tracking.id']);
        $this->assertSame('xoxb-test-token', $values['slack.token']);
    }

    public function testGetKeyRetrievesUnsectionedKeysWithEmptySection(): void
    {
        $config = $this->createConfigurationFileFromContents(
            contents: <<<'PHP'
<?php
$conf['settings']['google.analytics']['tracking.id'] = 'G-TEST123';
$conf['settings']['slack']['token'] = 'xoxb-test-token';
PHP
        );

        $this->assertSame('G-TEST123', $config->GetKey(ConfigKeys::GOOGLE_ANALYTICS_TRACKING_ID));
        $this->assertSame('xoxb-test-token', $config->GetKey(ConfigKeys::SLACK_TOKEN));
    }

    public function testMainConfigValidation()
    {
        $errorLogs = $this->captureErrorLog(function () {
            Configuration::Instance()->Register(
                ROOT_DIR . 'tests/data/test_invalid_config.php',
                '',
                self::CONFIG_ID,
                true
            );

            $config = Configuration::Instance()->File(self::CONFIG_ID);

            $appDebug = $config->GetKey(ConfigKeys::APP_DEBUG, new BooleanConverter());
            $this->assertFalse($appDebug, 'Invalid boolean should be replaced with default');

            $timeout = $config->GetKey(ConfigKeys::INACTIVITY_TIMEOUT, new IntConverter());
            $this->assertEquals(30, $timeout, 'Invalid integer should be replaced with default');

            $loggingLevel = $config->GetKey(ConfigKeys::LOGGING_LEVEL);
            $this->assertEquals('error', $loggingLevel, 'Invalid choice should be replaced with default');

            $minimumLength = $config->GetKey(ConfigKeys::PASSWORD_MINIMUM_LENGTH, new IntConverter());
            $this->assertEquals(8, $minimumLength, 'Type conversion should return integer');
        });

        $this->assertLogMessage($errorLogs, "Invalid type for 'app.debug'. Should be 'boolean'", 'app.debug type validation error');
        $this->assertLogMessage($errorLogs, "Invalid type for 'app.title'. Should be 'string'", 'app.title type validation error');
        $this->assertLogMessage($errorLogs, "Invalid value 'super-verbose' for 'logging.level'", 'logging.level value validation error');
        $this->assertLogMessage($errorLogs, "Invalid type for 'inactivity.timeout'. Should be 'integer'", 'inactivity.timeout type validation error');
        $this->assertLogMessage($errorLogs, "Invalid type for 'password.minimum.length'. Should be 'integer'", 'password.minimum.letters type validation error');
    }

    public function testChoicesMatchCaseInsensitivelyAndAreStoredCanonically(): void
    {
        $configFile = sys_get_temp_dir() . '/lb-choice-config-' . bin2hex(string: random_bytes(length: 6)) . '.php';
        file_put_contents(
            filename: $configFile,
            data: '<?php return ' . var_export(value: ['settings' => ['logging' => ['level' => 'DEBUG']]], return: true) . ';'
        );

        try {
            $errorLogs = $this->captureErrorLog(testFunction: function () use ($configFile) {
                Configuration::Instance()->Register(
                    configFile: $configFile,
                    envFile: '',
                    configId: self::CONFIG_ID,
                    overwrite: true
                );
                $config = Configuration::Instance()->File(configId: self::CONFIG_ID);

                $this->assertSame(
                    'debug',
                    $config->GetKey(configDef: ConfigKeys::LOGGING_LEVEL),
                    'Upper-case choice is stored in its canonical case'
                );
            });
        } finally {
            unlink(filename: $configFile);
        }

        $this->assertSame(
            [],
            array_values(array: preg_grep(pattern: '/logging\.level/', array: $errorLogs)),
            'No validation warning for a differently cased choice'
        );
    }

    public function testRegistersPluginConfigFiles()
    {
        Configuration::Instance()->Register(ROOT_DIR . 'tests/data/test_config.php', '', self::CONFIG_ID, true);
        Configuration::Instance()->Register(ROOT_DIR . 'tests/data/test_plugin_config.php', '', TestPluginConfigKeys::CONFIG_ID, false, TestPluginConfigKeys::class);
        $config = Configuration::Instance()->File(self::CONFIG_ID);
        $pluginConfig = Configuration::Instance()->File(TestPluginConfigKeys::CONFIG_ID);

        $this->assertEquals('America/Chicago', $config->GetDefaultTimezone());
        $this->assertEquals('value1', $pluginConfig->GetKey(TestPluginConfigKeys::KEY1));
        $this->assertEquals('value2', $pluginConfig->GetKey(TestPluginConfigKeys::SERVER1_KEY));
        $this->assertEquals('value3', $pluginConfig->GetKey(TestPluginConfigKeys::SERVER2_KEY));
    }


    public function testMixedCasePluginConfigResolveCorrectly()
    {
        Configuration::Instance()->Register(
            ROOT_DIR . 'tests/data/test_mixed_case_plugin_config.php',
            '',
            TestPluginConfigKeys::CONFIG_ID,
            false,
            TestPluginConfigKeys::class
        );
        $pluginConfig = Configuration::Instance()->File(TestPluginConfigKeys::CONFIG_ID);

        $this->assertEquals('value1', $pluginConfig->GetKey(TestPluginConfigKeys::KEY1));
        $this->assertEquals('value2', $pluginConfig->GetKey(TestPluginConfigKeys::SERVER1_KEY));
        $this->assertEquals('value3', $pluginConfig->GetKey(TestPluginConfigKeys::SERVER2_KEY));
    }

    public function testPluginConfigRejectsCaseInsensitiveKeyCollisions()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            sprintf(
                'Case-insensitive config key collision detected in %s',
                TestPluginConfigKeysCollision::class
            )
        );

        TestPluginConfigKeysCollision::findByKey('server1.key');
    }

    public function testPluginConfigRejectsCaseInsensitiveKeyCollisionsWhenEntriesShareTheSameKeyName()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            sprintf(
                'Case-insensitive config key collision detected in %s',
                TestPluginConfigKeysCollisionSameKey::class
            )
        );

        TestPluginConfigKeysCollisionSameKey::findByKey('server1.key');
    }

    public function testPluginConfigAllowsTheSameKeyNameInDifferentSections()
    {
        $server1 = TestPluginConfigKeysNoCollisionSameKeyDifferentSections::findByKey('server1.key');
        $this->assertNotNull($server1);
        $this->assertSame('key', $server1->key);
        $this->assertSame('server1', $server1->section);

        $server2 = TestPluginConfigKeysNoCollisionSameKeyDifferentSections::findByKey('server2.key');
        $this->assertNotNull($server2);
        $this->assertSame('key', $server2->key);
        $this->assertSame('server2', $server2->section);
    }

    public function testPluginConfigRejectsCaseInsensitiveLegacyToCanonicalCollisions()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            sprintf(
                'Case-insensitive config key collision detected in %s',
                TestPluginConfigKeysCollisionLegacyVsCanonical::class
            )
        );

        TestPluginConfigKeysCollisionLegacyVsCanonical::findByKey('server1.key');
    }

    public function testPluginConfigRejectsCaseInsensitiveLegacyToLegacyCollisions()
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage(
            sprintf(
                'Case-insensitive config key collision detected in %s',
                TestPluginConfigKeysCollisionLegacyVsLegacy::class
            )
        );

        TestPluginConfigKeysCollisionLegacyVsLegacy::findByKey('server1.key1');
    }

    public function testPluginConfigValidation()
    {
        $errorLogs = $this->captureErrorLog(function () {
            Configuration::Instance()->Register(ROOT_DIR . 'tests/data/test_invalid_plugin_config.php', '', TestPluginConfigKeys::CONFIG_ID, false, TestPluginConfigKeys::class);
            $pluginConfig = Configuration::Instance()->File(TestPluginConfigKeys::CONFIG_ID);

            $this->assertEquals('default1', $pluginConfig->GetKey(TestPluginConfigKeys::KEY1));
            $this->assertEquals('default2', $pluginConfig->GetKey(TestPluginConfigKeys::SERVER1_KEY));
            $this->assertEquals('option1', $pluginConfig->GetKey(TestPluginConfigKeys::SERVER2_KEY));
        });

        $this->assertLogMessage($errorLogs, "Invalid type for 'key1'. Should be 'string', using default.", 'key1 type validation error');
        $this->assertLogMessage($errorLogs, "Invalid type for 'server1.key'. Should be 'string', using default.", 'server1.key type validation error');
        $this->assertLogMessage($errorLogs, "Invalid value 'invalid' for 'server2.key'. Should be one of the following options: [value1 => Option 1, value2 => Option 2, value3 => Option 3]", 'server2.key value validation error');
    }

    public function testEnvOverridesConfigWithPutenv()
    {
        // Simulate environment variables
        putenv('DEFAULT_TIMEZONE=Europe/Berlin');

        Configuration::SetInstance(null);
        Configuration::Instance()->Register(ROOT_DIR . 'tests/data/test_config_env.php', 'tests/data/test.env', self::CONFIG_ID, true);
        $config = Configuration::Instance()->File(self::CONFIG_ID);

        $this->assertEquals('UCT', $config->GetDefaultTimezone());
    }

    public function testPluginEnvUsesSectionQualifiedNames(): void
    {
        putenv('LB_SERVER1_KEY=env-section-qualified');
        putenv('LB_KEY=legacy-bare-name');
        putenv('LB_KEY1');

        try {
            Configuration::Instance()->Register(
                ROOT_DIR . 'tests/data/test_plugin_config.php',
                '',
                TestPluginConfigKeys::CONFIG_ID,
                false,
                TestPluginConfigKeys::class
            );
            $pluginConfig = Configuration::Instance()->File(TestPluginConfigKeys::CONFIG_ID);

            $this->assertSame('env-section-qualified', $pluginConfig->GetKey(TestPluginConfigKeys::SERVER1_KEY));
            $this->assertSame('value1', $pluginConfig->GetKey(TestPluginConfigKeys::KEY1));
        } finally {
            putenv('LB_SERVER1_KEY');
            putenv('LB_KEY');
            putenv('LB_KEY1');
        }
    }

    public function testPluginHasEnvUsesSectionQualifiedNames(): void
    {
        putenv('LB_SERVER2_KEY=value-from-env');
        putenv('LB_KEY1');

        try {
            $this->assertTrue(TestPluginConfigKeys::hasEnv(TestPluginConfigKeys::SERVER2_KEY));
            $this->assertFalse(TestPluginConfigKeys::hasEnv(TestPluginConfigKeys::KEY1));
        } finally {
            putenv('LB_SERVER2_KEY');
            putenv('LB_KEY1');
        }
    }

    public function testConfigKeysMetaEnvKeyForConfigUsesCanonicalPluginKey(): void
    {
        $this->assertSame('LB_SERVER1_KEY', ConfigKeysMeta::envKeyForConfig(TestPluginConfigKeys::SERVER1_KEY));
        $this->assertSame('LB_KEY1', ConfigKeysMeta::envKeyForConfig(TestPluginConfigKeys::KEY1));
    }

    // /**
    //  * Test that the actual config.dist.php loads correctly
    //  * and all its nested values are accessible
    //  */
    public function testConfigDistLoadsCorrectly()
    {
        // Load the config.dist.php file
        Configuration::Instance()->Register(ROOT_DIR . 'config/config.dist.php', '', Configuration::DEFAULT_CONFIG_ID, true);
        $config = Configuration::Instance();

        // Define expected values to check (a representative subset)
        $expectedValues = [
            // Top level settings
            'app.title' => env('LB_APP_TITLE', 'LibreBooking'),
            //'default.timezone' => env('LB_DEFAULT_TIMEZONE', 'Europe/London'),
            'default.language' => env('LB_DEFAULT_LANGUAGE', 'en_us'),
            'app.debug' => env('LB_APP_DEBUG', false),  // boolean
            'inactivity.timeout' => env('LB_INACTIVITY_TIMEOUT', 30),  // integer

            // Sections with nested values
            'database' => [
                'type' => env('LB_DATABASE_TYPE', 'mysql'),
                'hostspec' => env('LB_DATABASE_HOSTSPEC', '127.0.0.1'),
                'name' => env('LB_DATABASE_NAME', 'librebooking'),
                'user' => env('LB_DATABASE_USER', 'lb_user'),
                'password' => env('LB_DATABASE_PASSWORD', 'password')
            ],
            'privacy' => [
                'view.schedules' => env('LB_PRIVACY_VIEW_SCHEDULES', true),
                'view.reservations' => env('LB_PRIVACY_VIEW_RESERVATIONS', false),
                'hide.user.details' => env('LB_PRIVACY_HIDE_USER_DETAILS', false),
                'hide.reservation.details' => env('LB_PRIVACY_HIDE_RESERVATION_DETAILS', false)
            ],
            'reservation' => [
                'start.time.constraint' => env('LB_RESERVATION_START_TIME_CONSTRAINT', 'future')
            ]
        ];

        // Verify all expected values
        $this->verifyConfigValues($expectedValues, $config);
    }

    /**
     * Helper method to verify all values in the expected array
     * match what's in the configuration
     *
     * @param array $expected Expected values to check
     * @param Configuration $config Configuration instance
     */
    private function verifyConfigValues($expected, $config)
    {
        foreach ($expected as $key => $value) {
            if (is_array($value)) {
                // This is a section with nested values
                foreach ($value as $sectionKey => $sectionValue) {
                    $fullkey = "$key.$sectionKey";
                    if (is_bool($sectionValue)) {
                        $this->assertEquals(
                            $sectionValue,
                            $config->GetKey($this->findConfigKey($fullkey), new BooleanConverter()),
                            "Boolean value mismatch for key '$fullkey'"
                        );
                    } elseif (is_int($sectionValue)) {
                        $this->assertEquals(
                            $sectionValue,
                            $config->GetKey($this->findConfigKey($fullkey), new IntConverter()),
                            "Integer value mismatch for key '$fullkey'"
                        );
                    } else {
                        $this->assertEquals(
                            $sectionValue,
                            $config->GetKey($this->findConfigKey($fullkey)),
                            "String value mismatch for key '$fullkey'"
                        );
                    }
                }
            } else {
                // This is a top-level key
                if (is_bool($value)) {
                    $this->assertEquals(
                        $value,
                        $config->GetKey($this->findConfigKey($key), new BooleanConverter()),
                        "Boolean value mismatch for key '$key'"
                    );
                } elseif (is_int($value)) {
                    $this->assertEquals(
                        $value,
                        $config->GetKey($this->findConfigKey($key), new IntConverter()),
                        "Integer value mismatch for key '$key'"
                    );
                } else {
                    $this->assertEquals(
                        $value,
                        $config->GetKey($this->findConfigKey($key)),
                        "String value mismatch for key '$key'"
                    );
                }
            }
        }
    }

    private function findConfigKey(string $key): ConfigKey
    {
        $configKey = ConfigKeys::findByKey($key);
        $this->assertNotNull($configKey, "No ConfigKeys definition for '$key'");

        return $configKey;
    }

    private function createConfigurationFileFromContents(string $contents): ConfigurationFile
    {
        $path = tempnam(sys_get_temp_dir(), 'config-rewrite-test-');
        if ($path === false) {
            throw new RuntimeException('Failed to create temporary config file.');
        }

        try {
            if (file_put_contents($path, $contents) === false) {
                throw new RuntimeException('Failed to write temporary config file.');
            }

            /** @var array<string, mixed> $conf */

            $conf = [];
            $loaded = require $path;

            if (is_array($loaded) && isset($loaded['settings'])) {
                return new ConfigurationFile($loaded);
            }

            if (isset($conf['settings'])) {
                return new ConfigurationFile([
                    Configuration::SETTINGS => $conf['settings'],
                ]);
            }

            throw new RuntimeException("Invalid config file: 'settings' section missing");
        } finally {
            if (file_exists($path)) {
                unlink($path);
            }
        }
    }

    private function clearCssFontEnv(): void
    {
        putenv(assignment: 'LB_CSS_FONT');
        unset($_ENV['LB_CSS_FONT'], $_SERVER['LB_CSS_FONT']);
    }

    private function setCssFontEnv(string $value): void
    {
        putenv(assignment: 'LB_CSS_FONT=' . $value);
        $_ENV['LB_CSS_FONT'] = $value;
        $_SERVER['LB_CSS_FONT'] = $value;
    }
}
