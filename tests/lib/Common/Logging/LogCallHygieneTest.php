<?php

declare(strict_types=1);

/**
 * Guards every Log:: call in the application code:
 *  - the format string is a literal, so a '%' in user input cannot change it
 *  - no argument passes a credential (token, password, secret, key) or a raw payment
 *    payload; usernames and email addresses are not secrets, administrators see them anyway
 * Parsed with PHP's tokenizer, so multi-line calls and string contents are handled exactly.
 */
class LogCallHygieneTest extends TestBase
{
    private const SCANNED = ['Controls', 'Domain', 'Jobs', 'lib', 'Pages', 'plugins', 'Presenters', 'src', 'Web', 'WebServices'];
    private const SKIPPED = ['lib/external/', 'plugins/Authentication/CAS/CAS-'];
    private const LOG_METHODS = ['Debug', 'Info', 'Warning', 'Error', 'Sql'];

    /** Variables whose value must never be logged. */
    private const SECRET_VARIABLES = '/^\$(token|sessionToken|csrfToken|password|newPassword|currentPassword|secret|apiKey|providedKey)$/i';
    /** Properties or methods whose value must never be logged, matched case-insensitively. */
    private const SECRET_MEMBERS = ['sessiontoken', 'csrftoken', 'password'];
    /** Raw API payloads (payer data) must not be serialized into the log. */
    private const PAYLOAD_VARIABLES = ['$response', '$charge', '$refund', '$body'];

    public function testLogCallsUseLiteralFormats(): void
    {
        $this->assertNoViolations(check: $this->formatProblems(...));
    }

    public function testLogCallsPassNoSecrets(): void
    {
        $this->assertNoViolations(check: $this->secretProblems(...));
    }

    /** @return array<string, array{string}> */
    public static function secretForms(): array
    {
        return [
            'lower-case member' => ['$request->password'],
            'nullsafe member' => ['$session?->SessionToken'],
            'payload' => ['json_encode($response->body)'],
            'fully qualified json_encode' => ['\\json_encode($response->body)'],
            'named json_encode argument' => ['json_encode(flags: 0, value: $charge)'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('secretForms')]
    public function testSecretsAreFoundInEveryForm(string $argument): void
    {
        $calls = iterator_to_array($this->logCalls(source: "<?php Log::Debug('%s', {$argument});"), preserve_keys: false);

        $this->assertCount(1, $calls);
        $this->assertNotSame([], $this->secretProblems(args: $calls[0][1]), $argument);
    }

    public function testUsernamesAndEmailAddressesMayBeLogged(): void
    {
        $calls = iterator_to_array($this->logCalls(source: "<?php Log::Debug('%s %s %s', \$username, \$email, \$user->EmailAddress());"), preserve_keys: false);

        $this->assertSame([], $this->secretProblems(args: $calls[0][1]));
    }

    /**
     * @param Closure(list<list<array|string>>): list<string> $check returns the problems of one call's arguments
     */
    private function assertNoViolations(Closure $check): void
    {
        $violations = [];
        foreach ($this->files() as $file) {
            foreach ($this->logCalls(source: (string) file_get_contents($file)) as [$line, $args]) {
                foreach ($check($args) as $problem) {
                    $violations[] = sprintf('%s:%d %s', substr($file, strlen(ROOT_DIR)), $line, $problem);
                }
            }
        }

        $this->assertSame([], $violations, "Log calls that need fixing:\n" . implode("\n", $violations));
    }

    /** @return iterable<string> */
    private function files(): iterable
    {
        foreach (self::SCANNED as $dir) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT_DIR . $dir, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                $relative = substr($file->getPathname(), strlen(ROOT_DIR));
                if ($file->getExtension() !== 'php' || array_filter(self::SKIPPED, fn (string $skip) => str_starts_with($relative, $skip))) {
                    continue;
                }
                yield $file->getPathname();
            }
        }
    }

    /**
     * @return iterable<array{int, list<list<array|string>>}> line and top-level argument token lists of each Log:: call
     */
    private function logCalls(string $source): iterable
    {
        $tokens = array_values(array_filter(
            token_get_all($source),
            static fn ($t) => !is_array($t) || !in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
        ));
        $count = count($tokens);
        for ($i = 0; $i + 3 < $count; $i++) {
            if (!$this->isLogClass($tokens[$i]) || !$this->isToken($tokens[$i + 1], T_DOUBLE_COLON)
                || !is_array($tokens[$i + 2]) || !in_array($tokens[$i + 2][1], self::LOG_METHODS, true) || $tokens[$i + 3] !== '(') {
                continue;
            }
            $args = [[]];
            $depth = 0;
            for ($j = $i + 4; $j < $count; $j++) {
                $t = $tokens[$j];
                if (in_array($t, ['(', '[', '{'], true) || $this->isToken($t, T_CURLY_OPEN)) {
                    $depth++;
                } elseif (in_array($t, [')', ']', '}'], true)) {
                    if ($depth-- === 0) {
                        break;
                    }
                } elseif ($t === ',' && $depth === 0) {
                    $args[] = [];
                    continue;
                }
                $args[count($args) - 1][] = $t;
            }
            yield [$tokens[$i][2], array_values(array_filter($args))];
        }
    }

    /**
     * @param list<list<array|string>> $args
     * @return list<string>
     */
    private function formatProblems(array $args): array
    {
        if ($args === []) {
            return ['has no message'];
        }
        $format = $args[0];
        if (count($format) >= 2 && $this->isToken($format[0], T_STRING, 'message') && $format[1] === ':') {
            $format = array_slice($format, 2);
        }
        if (count($format) !== 1 || !$this->isToken($format[0], T_CONSTANT_ENCAPSED_STRING)) {
            return ['format string is not a literal'];
        }

        return [];
    }

    /**
     * @param list<list<array|string>> $args
     * @return list<string>
     */
    private function secretProblems(array $args): array
    {
        $problems = [];
        foreach (array_slice($args, 1) as $arg) {
            foreach ($arg as $k => $t) {
                if ($this->isToken($t, T_VARIABLE) && preg_match(self::SECRET_VARIABLES, $t[1])) {
                    $problems[] = "logs {$t[1]}";
                }
                $isMemberAccess = $this->isToken(token: $t, id: T_OBJECT_OPERATOR) || $this->isToken(token: $t, id: T_NULLSAFE_OBJECT_OPERATOR);
                if ($isMemberAccess && isset($arg[$k + 1]) && is_array($arg[$k + 1])
                    && in_array(strtolower($arg[$k + 1][1]), self::SECRET_MEMBERS, true)) {
                    $problems[] = "logs ->{$arg[$k + 1][1]}";
                }
                $payload = $this->isJsonEncode(token: $t) ? $this->payloadIn(tokens: array_slice($arg, $k + 1)) : null;
                if ($payload !== null) {
                    $problems[] = "logs json_encode({$payload})";
                }
            }
        }

        return $problems;
    }

    private function isJsonEncode(array|string $token): bool
    {
        return $this->isToken(token: $token, id: T_STRING, text: 'json_encode')
            || $this->isToken(token: $token, id: T_NAME_FULLY_QUALIFIED, text: '\\json_encode');
    }

    /**
     * The payload variable anywhere in the parenthesised arguments that start $tokens, whatever
     * their order or names, or null.
     *
     * @param list<array|string> $tokens
     */
    private function payloadIn(array $tokens): ?string
    {
        $depth = 0;
        foreach ($tokens as $t) {
            if ($t === '(') {
                $depth++;
            } elseif ($t === ')' && --$depth === 0) {
                return null;
            } elseif ($depth > 0 && $this->isToken(token: $t, id: T_VARIABLE) && in_array($t[1], self::PAYLOAD_VARIABLES, true)) {
                return $t[1];
            }
        }

        return null;
    }

    /** Log:: and, as namespaced code under src/ writes it, \Log:: */
    private function isLogClass(array|string $token): bool
    {
        return $this->isToken(token: $token, id: T_STRING, text: 'Log')
            || $this->isToken(token: $token, id: T_NAME_FULLY_QUALIFIED, text: '\\Log');
    }

    private function isToken(array|string $token, int $id, ?string $text = null): bool
    {
        return is_array($token) && $token[0] === $id && ($text === null || $token[1] === $text);
    }
}
