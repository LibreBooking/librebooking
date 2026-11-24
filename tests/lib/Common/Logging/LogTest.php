<?php

declare(strict_types=1);

class LogTest extends TestBase
{
    private string $dir;

    /** @var array<string, mixed> */
    private array $server;

    public function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/lb-log-test-' . bin2hex(string: random_bytes(length: 6));
        mkdir(directory: $this->dir);
        $this->fakeConfig->SetKey(ConfigKeys::LOGGING_FOLDER, $this->dir);
        $this->fakeConfig->SetKey(ConfigKeys::LOGGING_LEVEL, 'error');
        $this->server = $_SERVER;
        $this->resetLog();
    }

    public function teardown(): void
    {
        $_SERVER = $this->server;
        $this->resetLog();
        array_map(callback: unlink(...), array: glob(pattern: $this->dir . '/*') ?: []);
        rmdir(directory: $this->dir);
        parent::teardown();
    }

    // the url and referrer are logged without their query string, which can carry credentials such as icskey
    public function testUrlAndReferrerAreLoggedWithoutQueryString(): void
    {
        $_SERVER['REQUEST_URI'] = '/Web/ical.php?icskey=s3cretkey&sid=1';
        $_SERVER['HTTP_REFERER'] = 'https://booking.example.com/Web/activate.php?ac=s3cretcode';

        Log::Error('Subscription failed');

        $log = (string) file_get_contents(filename: $this->dir . '/app.log');
        $this->assertStringContainsString('"url":"/Web/ical.php"', $log);
        $this->assertStringContainsString('"referrer":"https://booking.example.com/Web/activate.php"', $log);
        $this->assertStringNotContainsString('s3cret', $log);
    }

    private function resetLog(): void
    {
        (new ReflectionProperty(class: Log::class, property: '_instance'))->setValue(objectOrValue: null, value: null);
    }
}
