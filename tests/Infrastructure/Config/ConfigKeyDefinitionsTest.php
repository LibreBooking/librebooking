<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Config/namespace.php');

/**
 * Guards that every real config definition — core and plugin — is a valid
 * ConfigKey definition by running ConfigKey::fromArray() over all of them.
 *
 * This catches a malformed constant (unknown field, non-boolean flag, invalid
 * type) in CI at its source, rather than letting it surface later when the read
 * boundary (AbstractConfigKeys::all()/findByKey(), Configuration::GetKey())
 * builds the registry.
 *
 * Reflects the raw array constants rather than calling all() so it remains valid
 * regardless of what all() returns as the migration progresses.
 */
class ConfigKeyDefinitionsTest extends TestBase
{
    public function testAllCoreConfigKeysConvertToConfigKey(): void
    {
        $converted = $this->assertAllConstantsConvert(ConfigKeys::class);

        $this->assertGreaterThan(0, $converted, 'Expected ConfigKeys to define config entries');
    }

    public function testAllPluginConfigKeysConvertToConfigKey(): void
    {
        $files = glob(ROOT_DIR . 'plugins/*/*/*ConfigKeys.php');
        $this->assertNotEmpty($files, 'Expected to discover plugin *ConfigKeys.php files');

        foreach ($files as $file) {
            require_once($file);
            $class = basename($file, '.php');
            $this->assertTrue(class_exists($class), "Plugin ConfigKeys class {$class} not found after loading {$file}");

            $this->assertAllConstantsConvert($class);
        }
    }

    /**
     * Each requirement must reference an existing setting and specify a valid
     * value for it: true or false for a boolean setting, or one of the allowed
     * values for a setting with predefined choices. Dependency chains must
     * be acyclic.
     */
    public function testCoreRequirementsNameExistingKeysAndValidValues(): void
    {
        $checked = 0;
        foreach (ConfigKeys::all() as $config) {
            foreach ($config->requires as $requiredKey => $requiredValue) {
                $required = ConfigKeys::findByKey($requiredKey);
                $this->assertNotNull($required, "{$config->key} requires unknown key {$requiredKey}");
                if ($required->type === 'boolean') {
                    $this->assertIsBool($requiredValue, "{$config->key} requires {$requiredKey}, a boolean");
                } else {
                    $this->assertIsArray($required->choices, "{$config->key} requires {$requiredKey}, which has no choices");
                    $this->assertArrayHasKey($requiredValue, $required->choices, "{$config->key} requires an unknown choice of {$requiredKey}");
                }
                $checked++;
            }

            $seen = [];
            $next = array_keys($config->requires);
            while ($next !== []) {
                $key = array_shift($next);
                $this->assertNotSame($config->key, $key, "{$config->key} requires itself through its requirements");
                if (!in_array(needle: $key, haystack: $seen, strict: true)) {
                    $seen[] = $key;
                    $next = [...$next, ...array_keys(ConfigKeys::findByKey($key)->requires)];
                }
            }
        }

        $this->assertGreaterThan(0, $checked);
    }

    /**
     * Convert every array-shaped config constant on the class via fromArray(),
     * failing if any definition is invalid. Returns the number converted.
     *
     * @param class-string $configKeysClass
     */
    private function assertAllConstantsConvert(string $configKeysClass): int
    {
        $constants = (new \ReflectionClass($configKeysClass))->getConstants();

        $converted = 0;
        foreach ($constants as $name => $value) {
            // array_key_exists (not isset) so a malformed 'key' => null definition is
            // still handed to fromArray() and rejected, rather than silently skipped.
            if (!is_array($value) || !array_key_exists('key', $value)) {
                continue;
            }

            try {
                $configKey = ConfigKey::fromArray($value);
            } catch (\InvalidArgumentException $e) {
                $this->fail(sprintf(
                    'Config definition %s::%s did not convert to a ConfigKey: %s',
                    $configKeysClass,
                    $name,
                    $e->getMessage()
                ));
            }

            $this->assertSame(
                $value['key'],
                $configKey->key,
                "ConfigKey built from {$configKeysClass}::{$name} should preserve the 'key'"
            );
            $converted++;
        }

        return $converted;
    }
}
