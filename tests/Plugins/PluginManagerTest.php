<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Common/namespace.php');

class PluginManagerTest extends TestBase
{
    public function setUp(): void
    {
        parent::setup();

        PluginManager::SetInstance(null);
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    public function testCanLoadAuthPluginThatExists()
    {
        $this->fakeConfig->SetKey(ConfigKeys::PLUGIN_AUTHENTICATION, 'ActiveDirectory');

        $auth = PluginManager::Instance()->LoadAuthentication();

        $this->assertEquals('ActiveDirectory', get_class($auth));
    }

    public function testLogsThatADeprecatedAuthPluginIsLoaded()
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PLUGIN_AUTHENTICATION, value: 'Apache');

        $log = $this->captureLog(function (): void {
            PluginManager::Instance()->LoadAuthentication();
            PluginManager::Instance()->LoadAuthentication();
        });

        $this->assertSame(1, substr_count($log, 'The authentication plugin Apache is deprecated'));
    }

    public function testDoesNotLogASupportedAuthPluginAsDeprecated()
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::PLUGIN_AUTHENTICATION, value: 'ActiveDirectory');

        $log = $this->captureLog(fn () => PluginManager::Instance()->LoadAuthentication());

        $this->assertStringNotContainsString('deprecated', $log);
    }

    public function testLoadsDefaultIfNoPluginConfigured()
    {
        $auth = PluginManager::Instance()->LoadAuthentication();

        $this->assertEquals('Authentication', get_class($auth));
    }

    public function testLoadsDefaultPluginNotFound()
    {
        $this->fakeConfig->SetKey(ConfigKeys::PLUGIN_AUTHENTICATION, 'foo');
        $auth = PluginManager::Instance()->LoadAuthentication();

        $this->assertEquals('Authentication', get_class($auth));
    }

    public function testPreReservationPlugin()
    {
        $this->fakeConfig->SetKey(ConfigKeys::PLUGIN_PRERESERVATION, 'foo');

        $plugin = PluginManager::Instance()->LoadPreReservation();

        $this->assertEquals('PreReservationFactory', get_class($plugin));
    }

    public function testPostReservationPlugin()
    {
        $this->fakeConfig->SetKey(ConfigKeys::PLUGIN_POSTRESERVATION, 'foo');

        $plugin = PluginManager::Instance()->LoadPostReservation();

        $this->assertEquals('PostReservationFactory', get_class($plugin));
    }

    public function testPostRegistrationPlugin()
    {
        $this->fakeConfig->SetKey(ConfigKeys::PLUGIN_POSTREGISTRATION, 'foo');

        $plugin = PluginManager::Instance()->LoadPostRegistration();

        $this->assertEquals('PostRegistration', get_class($plugin));
    }

    /**
     * Runs $action with error logging into a temporary folder and returns what was logged.
     */
    private function captureLog(callable $action): string
    {
        $folder = sys_get_temp_dir() . '/librebooking_log_' . uniqid();
        mkdir(directory: $folder);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::LOGGING_LEVEL, value: 'error');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::LOGGING_FOLDER, value: $folder);
        // Log keeps its handlers in a singleton; reset it so they pick up the folder.
        $instance = new ReflectionProperty(class: Log::class, property: '_instance');
        $instance->setValue(null, null);

        try {
            $action();
            $file = $folder . '/app.log';
            return file_exists($file) ? (string) file_get_contents($file) : '';
        } finally {
            $instance->setValue(null, null);
            array_map('unlink', glob($folder . '/*') ?: []);
            rmdir(directory: $folder);
        }
    }
}
