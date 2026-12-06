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

    public function testExceptionIsLoggedWithItsStackTrace(): void
    {
        Log::Error('Save failed: %s', new RuntimeException('disk full'));

        $log = $this->readLog();
        $this->assertStringContainsString('Save failed: RuntimeException: disk full [File=', $log);
        $this->assertStringContainsString('"exception":"[object] (RuntimeException(code: 0): disk full at ' . __FILE__ . ':', $log);
        $this->assertStringContainsString('[stacktrace]', $log);
        $this->assertStringContainsString(__FUNCTION__, $log);
    }

    public function testExceptionIsLoggedWithoutPlaceholder(): void
    {
        Log::Error('Save failed', new RuntimeException('disk full'));

        $log = $this->readLog();
        $this->assertStringContainsString('Save failed [File=', $log);
        $this->assertStringContainsString('RuntimeException(code: 0): disk full', $log);
    }

    public function testPreviousExceptionIsLogged(): void
    {
        Log::Error('Save failed: %s', new RuntimeException('disk full', 0, new LogicException('quota exceeded')));

        $this->assertStringContainsString('[previous exception] [object] (LogicException(code: 0): quota exceeded', $this->readLog());
    }

    // a line break in an exception message must not start a new, forged log line
    public function testRecordWithExceptionStaysOnOneLine(): void
    {
        Log::Error('Save failed: %s', new RuntimeException("disk full\n[2026-01-01] app.ERROR: forged"));

        $this->assertSame(1, substr_count($this->readLog(), "\n"));
    }

    public function testDebugLogsExceptionWithItsStackTrace(): void
    {
        $this->fakeConfig->SetKey(ConfigKeys::LOGGING_LEVEL, 'debug');
        $this->resetLog();

        Log::Debug('Retrying after %s', new RuntimeException('timeout'));

        $log = $this->readLog();
        $this->assertStringContainsString('Retrying after RuntimeException: timeout', $log);
        $this->assertStringContainsString('[stacktrace]', $log);
    }

    public function testMessageWithoutExceptionHasNoContext(): void
    {
        Log::Error('Save failed for %s', 'room 1');

        $this->assertStringContainsString('Save failed for room 1 [File=' . __FILE__ . ',Line=' . (__LINE__ - 2) . '] [] ', $this->readLog());
    }

    private function readLog(): string
    {
        return (string) file_get_contents(filename: $this->dir . '/app.log');
    }

    private function resetLog(): void
    {
        (new ReflectionProperty(class: Log::class, property: '_instance'))->setValue(objectOrValue: null, value: null);
    }
}
