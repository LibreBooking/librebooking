<?php

declare(strict_types=1);

namespace LibreBooking\Application\Authentication;

/**
 * Binds an OAuth authorization request to the browser session.
 *
 * The random `state` (RFC 6749 section 10.12) accepts a callback only for a login
 * started in this browser, so nobody can log someone else in with their own
 * authorization code (login CSRF). The PKCE verifier (RFC 7636) ties the code to
 * this request. The URL to resume after login is kept here, not in `state`.
 */
class OAuthLoginState
{
    private const SESSION_KEY = 'oauth_login';
    private const TOKEN_BYTES = 32;
    /**
     * Most pending logins kept. Every login page view starts one per provider, so
     * other tabs or a prefetch must not drop the login in progress.
     */
    private const MAX_PENDING = 10;
    /** A pending login older than this is rejected; providers' authorization codes expire sooner. */
    private const MAX_AGE_SECONDS = 600;

    public function __construct(private readonly \Server $server)
    {
    }

    /**
     * Starts a login with the provider. Expired pending logins are dropped, and the
     * oldest ones beyond MAX_PENDING.
     *
     * @return array{state: string, code_challenge: string, code_challenge_method: string}
     *         parameters to add to the authorization URL
     */
    public function Begin(string $provider, ?string $resumeUrl): array
    {
        $state = $this->RandomToken();
        $verifier = $this->RandomToken();

        $pending = array_values(array: array_filter(array: $this->Pending(), callback: fn (array $login): bool => !$this->IsExpired(login: $login)));
        $pending[] = ['provider' => $provider, 'state' => $state, 'verifier' => $verifier, 'resumeUrl' => $resumeUrl, 'started' => \Date::Now()->Timestamp()];
        $this->server->SetSession(name: self::SESSION_KEY, value: array_slice(array: $pending, offset: -self::MAX_PENDING));

        return [
            'state' => $state,
            'code_challenge' => $this->Base64Url(bytes: hash(algo: 'sha256', data: $verifier, binary: true)),
            'code_challenge_method' => 'S256',
        ];
    }

    /**
     * Checks the state the provider returned. A pending login can be completed only
     * once and only within MAX_AGE_SECONDS; a state that matches none leaves the
     * pending logins as they are.
     *
     * @return array{verifier: string, resumeUrl: ?string}|null null when no unexpired
     *         pending login of the provider has this state
     */
    public function Complete(string $provider, ?string $state): ?array
    {
        if ($state === null) {
            return null;
        }

        $pending = $this->Pending();
        foreach ($pending as $index => $login) {
            if ($login['provider'] === $provider && hash_equals(known_string: $login['state'], user_string: $state)) {
                unset($pending[$index]);
                $this->server->SetSession(name: self::SESSION_KEY, value: array_values(array: $pending));

                return $this->IsExpired(login: $login) ? null : ['verifier' => $login['verifier'], 'resumeUrl' => $login['resumeUrl']];
            }
        }

        return null;
    }

    /**
     * @return list<array{provider: string, state: string, verifier: string, resumeUrl: ?string, started: int}>
     */
    private function Pending(): array
    {
        $pending = $this->server->GetSession(name: self::SESSION_KEY);

        return is_array(value: $pending) ? array_values(array: $pending) : [];
    }

    /**
     * @param array{started: int} $login
     */
    private function IsExpired(array $login): bool
    {
        return \Date::Now()->Timestamp() - $login['started'] > self::MAX_AGE_SECONDS;
    }

    private function RandomToken(): string
    {
        return $this->Base64Url(bytes: random_bytes(length: self::TOKEN_BYTES));
    }

    private function Base64Url(string $bytes): string
    {
        return rtrim(string: strtr(string: base64_encode(string: $bytes), from: '+/', to: '-_'), characters: '=');
    }
}
