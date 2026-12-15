<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Common\Templating;

use LibreBooking\Common\Templating\TemplateComparison;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

class TemplateComparisonTest extends \TestBase
{
    private const PAGE = '<!DOCTYPE html><html><body><p class="a">text</p></body></html>';

    /**
     * Stands for a value that a page must not leave in the log.
     */
    private const SECRET = 's3cret';

    /**
     * Random bytes in the name of the log directory, enough to keep the
     * directories of concurrent test runs apart.
     */
    private const UNIQUE_NAME_BYTES = 8;

    private string $logDirectory = '';

    public function setUp(): void
    {
        parent::setUp();
        $this->logDirectory = sys_get_temp_dir() . '/lb-comparison-test-'
            . bin2hex(random_bytes(self::UNIQUE_NAME_BYTES));
        mkdir($this->logDirectory);
        $this->fakeConfig->SetKey(configDef: \ConfigKeys::LOGGING_FOLDER, value: $this->logDirectory);
        $this->fakeConfig->SetKey(configDef: \ConfigKeys::LOGGING_LEVEL, value: 'error');
        $this->resetLog();
    }

    public function tearDown(): void
    {
        $this->resetLog();
        if (is_file($this->logFile())) {
            unlink($this->logFile());
        }
        rmdir($this->logDirectory);
        parent::tearDown();
    }

    #[DataProvider('switches')]
    public function testIsEnabled(bool $debug, mixed $query, mixed $cookie, bool $expected): void
    {
        $this->request(debug: $debug, query: $query, cookie: $cookie);

        $this->assertSame($expected, TemplateComparison::isEnabled());
    }

    /**
     * @return array<string, array{bool, mixed, mixed, bool}>
     */
    public static function switches(): array
    {
        return [
            'nothing is requested' => [true, null, null, false],
            'the query string starts it' => [true, '1', null, true],
            'the cookie keeps it' => [true, null, '1', true],
            'the query string ends it' => [true, '0', '1', false],
            'an unknown value leaves the cookie' => [true, 'yes', '1', true],
            'an unknown value does not start it' => [true, 'yes', null, false],
            'arrays are ignored' => [true, ['1'], ['1'], false],
            'without debug mode the query string is ignored' => [false, '1', null, false],
            'without debug mode the cookie is ignored' => [false, null, '1', false],
        ];
    }

    public function testStartIsKeptInACookie(): void
    {
        $this->request(debug: true, query: '1');

        TemplateComparison::persistRequest();

        $cookie = $this->fakeServer->Cookies[\CookieKeys::TEMPLATE_COMPARE];
        $this->assertSame('1', $cookie->Value);
        $this->assertFalse($cookie->Secure, 'the switch has to work without HTTPS');
        $this->assertTrue($cookie->HttpOnly);
    }

    public function testEndDeletesTheCookie(): void
    {
        $this->request(debug: true, query: '0', cookie: '1');

        TemplateComparison::persistRequest();

        $this->assertSame([], $this->fakeServer->Cookies);
        $this->assertSame(\CookieKeys::TEMPLATE_COMPARE, $this->fakeServer->_DeletedCookie->Name);
    }

    #[DataProvider('requestsThatAreNotKept')]
    public function testCookieIsNotChanged(bool $debug, mixed $query): void
    {
        $this->request(debug: $debug, query: $query);

        TemplateComparison::persistRequest();

        $this->assertSame([], $this->fakeServer->Cookies);
        $this->assertNull($this->fakeServer->_DeletedCookie);
    }

    /**
     * @return array<string, array{bool, mixed}>
     */
    public static function requestsThatAreNotKept(): array
    {
        return [
            'nothing is requested' => [true, null],
            'the value is unknown' => [true, 'yes'],
            'the value is an array' => [true, ['1']],
            'debug mode is off' => [false, '1'],
        ];
    }

    #[DataProvider('results')]
    public function testSmartyOutputIsDisplayedWithEachResult(string $smarty, ?string $twig, string $expected): void
    {
        [$result, $output] = $this->compare(
            smarty: static function () use ($smarty): void {
                echo $smarty;
            },
            twig: $twig === null ? null : static function () use ($twig): void {
                echo $twig;
            }
        );

        $this->assertSame($expected, $result);
        $this->assertSame($smarty, self::withoutBadge($output));
        $this->assertSame($expected !== 'skipped; not-a-page', $output !== $smarty, 'only a page has a badge');
    }

    #[DataProvider('badges')]
    public function testBadgeHasTheResult(string $smarty, ?string $twig, string $color, string $expected): void
    {
        [, $output] = $this->compare(
            smarty: static function () use ($smarty): void {
                echo $smarty;
            },
            twig: $twig === null ? null : static function () use ($twig): void {
                echo $twig;
            }
        );

        $this->assertSame(1, substr_count(haystack: $output, needle: 'id="template-comparison"'));
        $this->assertStringContainsString('class="badge ' . $color . ' ', $output);
        $this->assertStringEndsWith('>Smarty/Twig: ' . $expected, $output);
    }

    /**
     * @return array<string, array{string, string|null, string, string}>
     */
    public static function badges(): array
    {
        $end = '</div></body></html>';
        $other = str_replace(search: 'text', replace: 'other', subject: self::PAGE);
        $script = '<!DOCTYPE html><body><script>"</body>"</script></BODY></html>';

        return [
            'match' => [self::PAGE, self::PAGE, 'text-bg-success', 'match' . $end],
            'mismatch' => [self::PAGE, $other, 'text-bg-danger', 'mismatch, offset 40, tag p' . $end],
            'skipped' => [self::PAGE, null, 'text-bg-secondary', 'skipped; no-twig-template' . $end],
            'the last end of the body is used' => [$script, $script, 'text-bg-success', 'match</div></BODY></html>'],
            'no end of the body' => ['<!DOCTYPE html><p>', '<!DOCTYPE html><p>', 'text-bg-success', 'match</div>'],
        ];
    }

    /**
     * @return array<string, array{string, string|null, string}>
     */
    public static function results(): array
    {
        return [
            'equal' => [self::PAGE, self::PAGE, 'match'],
            'a difference that a browser does not show' => [
                self::PAGE,
                str_replace(search: '"a"', replace: "'a'", subject: self::PAGE),
                'match',
            ],
            'different' => [self::PAGE, str_replace(search: 'text', replace: 'other', subject: self::PAGE), 'mismatch'],
            'Twig prints nothing' => [self::PAGE, '', 'mismatch'],
            'no Twig template' => [self::PAGE, null, 'skipped; no-twig-template'],
            'a fragment' => ['<p>text</p>', '<p>other</p>', 'skipped; not-a-page'],
            'no output' => ['', '', 'skipped; not-a-page'],
            'whitespace before a lowercase doctype' => ["\n <!doctype html><p>", '<!doctype html><p>', 'match'],
        ];
    }

    #[DataProvider('mismatches')]
    public function testMismatchIsReportedWithItsPlace(string $smarty, string $twig, string $place): void
    {
        [, $output] = $this->compare(
            smarty: static function () use ($smarty): void {
                echo $smarty;
            },
            twig: static function () use ($twig): void {
                echo $twig;
            }
        );

        $this->assertStringContainsString('>Smarty/Twig: mismatch, ' . $place . '</div>', $output);
        $log = $this->readLog();
        $this->assertStringContainsString('Template comparison: mismatch, template probe.tpl, ' . $place . ' [', $log);
        $this->assertStringNotContainsString(self::SECRET, $log);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function mismatches(): array
    {
        $page = '<!DOCTYPE html>';
        $secret = self::SECRET;

        return [
            'text' => [$page . "<p>{$secret}</p>", $page . '<p>x</p>', 'offset 18, tag p'],
            'attribute' => [$page . "<input value=\"{$secret}\">", $page . '<input value="x">', 'offset 29, tag input'],
            'end of the shorter page' => [$page . '<p>a', $page . '<p>a<b>', 'offset 19, tag p'],
            'a tag in an attribute is not a tag' => [
                $page . "<a title=\"<{$secret}>\">b</a>",
                $page . "<a title=\"<{$secret}>\">c</a>",
                'offset 35, tag a',
            ],
            'a tag in a script is not a tag' => [
                $page . "<script>'<{$secret}>'; 1</script>",
                $page . "<script>'<{$secret}>'; 2</script>",
                'offset 35, tag script',
            ],
            'a tag in the title is not a tag' => [
                $page . "<title>Rooms <{$secret}></title>",
                $page . "<title>Rooms &lt;{$secret}&gt;</title>",
                'offset 28, tag title',
            ],
            'a value that ends the title' => [
                $page . "<title></title><{$secret}>a</title>",
                $page . "<title></title><{$secret}>b</title>",
                'offset 38, tag unknown',
            ],
            'a value that looks like a tag' => [
                $page . "<p><{$secret}>a</p>",
                $page . "<p><{$secret}>b</p>",
                'offset 26, tag unknown',
            ],
            'before the first tag' => [$page . 'a<p>', $page . 'b<p>', 'offset 15'],
        ];
    }

    /**
     * The message of an exception can quote a value of the page.
     *
     * @param \Closure(): void $twig
     */
    #[DataProvider('failures')]
    public function testFailureOfTwigIsReportedWithoutItsMessage(\Closure $twig, string $detail): void
    {
        [$result, $output] = $this->compare(
            smarty: static function (): void {
                echo self::PAGE;
            },
            twig: $twig
        );

        $this->assertSame('error', $result);
        $this->assertSame(self::PAGE, self::withoutBadge($output));
        $this->assertStringContainsString('text-bg-danger', $output);
        $this->assertStringContainsString('>Smarty/Twig: error, ' . rtrim(string: $detail, characters: ' ['), $output);
        $this->assertStringNotContainsString(self::SECRET, $output);
        $log = $this->readLog();
        $this->assertStringContainsString('Template comparison: error, template probe.tpl, ' . $detail, $log);
        $this->assertStringNotContainsString(self::SECRET, $log);
    }

    /**
     * @return array<string, array{\Closure(): void, string}>
     */
    public static function failures(): array
    {
        $fail = static function (): never {
            throw new \LogicException(self::SECRET);
        };

        return [
            'an exception, with open buffers' => [
                static function () use ($fail): void {
                    echo self::SECRET;
                    ob_start();
                    echo self::SECRET;
                    $fail();
                },
                'LogicException at TemplateComparisonTest.php:',
            ],
            'an error of PHP' => [
                static function (): void {
                    throw new \TypeError(self::SECRET);
                },
                'TypeError at TemplateComparisonTest.php:',
            ],
            'an exception of a function in a template' => [
                static function () use ($fail): void {
                    $twig = new Environment(new ArrayLoader(['probe.twig' => "line 1\n{{ fail() }}"]));
                    $twig->addFunction(new TwigFunction(name: 'fail', callable: $fail));
                    $twig->display(name: 'probe.twig');
                },
                'LogicException at probe.twig:2 [',
            ],
            'a syntax error in a template' => [
                static function (): void {
                    $twig = new Environment(new ArrayLoader(['probe.twig' => "\n\n{{ " . self::SECRET . '() }}']));
                    $twig->display(name: 'probe.twig');
                },
                'Twig\Error\SyntaxError at probe.twig:3 [',
            ],
        ];
    }

    public function testFailureToPrepareTwigIsAnError(): void
    {
        ob_start();
        try {
            $result = TemplateComparison::display(
                templateName: 'probe.tpl',
                displaySmarty: static function (): void {
                    echo self::PAGE;
                },
                prepareTwig: static function (): never {
                    throw new \LogicException(self::SECRET);
                }
            );
        } finally {
            $output = ob_get_clean();
        }

        $this->assertSame('error', $result);
        $this->assertSame(self::PAGE, self::withoutBadge((string) $output));
        $this->assertStringNotContainsString(self::SECRET, (string) $output);
        $this->assertStringNotContainsString(self::SECRET, $this->readLog());
    }

    public function testFailureOfTheNormalizerIsAnError(): void
    {
        $limit = (string) ini_get('pcre.backtrack_limit');
        try {
            [$result, $output] = $this->compare(
                smarty: static function (): void {
                    echo self::PAGE;
                },
                twig: static function (): void {
                    // The normalizer runs after this, and its pattern fails
                    ini_set(option: 'pcre.backtrack_limit', value: '0');
                    echo self::PAGE;
                }
            );
        } finally {
            ini_set(option: 'pcre.backtrack_limit', value: $limit);
        }

        $this->assertSame('error', $result);
        $this->assertSame(self::PAGE, self::withoutBadge($output));
    }

    public function testExceptionOfSmartyReachesTheCaller(): void
    {
        $level = ob_get_level();
        $failure = new \LogicException('failed');
        $caught = null;

        try {
            TemplateComparison::display(
                templateName: 'probe.tpl',
                displaySmarty: static function () use ($failure): void {
                    ob_start();
                    echo self::PAGE;
                    throw $failure;
                },
                prepareTwig: static fn (): ?\Closure => null
            );
        } catch (\LogicException $exception) {
            $caught = $exception;
        }

        $this->assertSame($failure, $caught);
        $this->assertSame($level, ob_get_level());
        $this->expectOutputString('');
    }

    /**
     * @param \Closure(): void $smarty
     * @param (\Closure(): void)|null $twig
     * @return array{string, string} the result and the output
     */
    private function compare(\Closure $smarty, ?\Closure $twig): array
    {
        $level = ob_get_level();
        ob_start();
        try {
            $result = TemplateComparison::display(
                templateName: 'probe.tpl',
                displaySmarty: $smarty,
                prepareTwig: static fn (): ?\Closure => $twig
            );
        } finally {
            $output = (string) ob_get_clean();
        }
        $this->assertSame($level, ob_get_level());

        return [$result, $output];
    }

    private static function withoutBadge(string $output): string
    {
        return (string) preg_replace(
            pattern: '/<div id="template-comparison"[^>]*>[^<]*<\/div>/',
            replacement: '',
            subject: $output
        );
    }

    private function request(bool $debug, mixed $query = null, mixed $cookie = null): void
    {
        $this->fakeConfig->SetKey(configDef: \ConfigKeys::APP_DEBUG, value: $debug);
        $this->fakeServer->SetQuerystring(name: \QueryStringKeys::TEMPLATE_COMPARE, value: $query);
        if ($cookie !== null) {
            $this->fakeServer->SetCookie(new \Cookie(name: \CookieKeys::TEMPLATE_COMPARE, value: $cookie));
        }
    }

    private function logFile(): string
    {
        return $this->logDirectory . '/app.log';
    }

    private function readLog(): string
    {
        return (string) file_get_contents($this->logFile());
    }

    private function resetLog(): void
    {
        $instance = new \ReflectionProperty(class: \Log::class, property: '_instance');
        $instance->setValue(objectOrValue: null, value: null);
    }
}
