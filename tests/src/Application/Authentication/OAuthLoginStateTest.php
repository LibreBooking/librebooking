<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Application\Authentication;

use LibreBooking\Application\Authentication\OAuthLoginState;
use TestBase;

class OAuthLoginStateTest extends TestBase
{
    /** 32 random bytes, base64url encoded */
    private const MIN_STATE_LENGTH = 43;
    /** Mirrors the private OAuthLoginState::MAX_PENDING. */
    private const MAX_PENDING = 10;
    /** OAuthLoginState::MAX_AGE_SECONDS is 10 minutes. */
    private const MINUTES_PAST_MAX_AGE = 11;
    private const MINUTES_BEFORE_MAX_AGE = 9;

    private OAuthLoginState $loginState;

    public function setUp(): void
    {
        parent::setUp();
        $this->loginState = new OAuthLoginState(server: $this->fakeServer);
    }

    public function testCompletesPendingLoginWithItsState(): void
    {
        $params = $this->loginState->Begin(provider: 'keycloak', resumeUrl: '/Web/schedule.php');

        $login = $this->loginState->Complete(provider: 'keycloak', state: $params['state']);

        $this->assertSame('/Web/schedule.php', $login['resumeUrl']);
        $this->assertSame('S256', $params['code_challenge_method']);
        $this->assertSame(
            rtrim(
                string: strtr(string: base64_encode(string: hash(algo: 'sha256', data: $login['verifier'], binary: true)), from: '+/', to: '-_'),
                characters: '='
            ),
            $params['code_challenge']
        );
    }

    public function testEachLoginGetsAnUnguessableState(): void
    {
        $first = $this->loginState->Begin(provider: 'keycloak', resumeUrl: null)['state'];
        $second = $this->loginState->Begin(provider: 'keycloak', resumeUrl: null)['state'];

        $this->assertNotSame($first, $second);
        $this->assertGreaterThanOrEqual(self::MIN_STATE_LENGTH, strlen(string: $first));
    }

    public function testRejectsStateOfAnotherLogin(): void
    {
        $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);

        $this->assertNull($this->loginState->Complete(provider: 'keycloak', state: 'state-from-another-browser'));
    }

    public function testRejectsCallbackWithoutPendingLogin(): void
    {
        $this->assertNull($this->loginState->Complete(provider: 'keycloak', state: 'any'));
    }

    public function testRejectsStateOfAnotherProvider(): void
    {
        $params = $this->loginState->Begin(provider: 'google', resumeUrl: null);

        $this->assertNull($this->loginState->Complete(provider: 'keycloak', state: $params['state']));
    }

    public function testCompletesALoginOnlyOnce(): void
    {
        $params = $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);
        $this->loginState->Complete(provider: 'keycloak', state: $params['state']);

        $this->assertNull($this->loginState->Complete(provider: 'keycloak', state: $params['state']));
    }

    public function testWrongStateKeepsThePendingLogin(): void
    {
        $params = $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);
        $this->loginState->Complete(provider: 'keycloak', state: 'wrong');

        $this->assertNotNull($this->loginState->Complete(provider: 'keycloak', state: $params['state']));
    }

    public function testLaterLoginPageViewsKeepALoginInProgress(): void
    {
        $first = $this->loginState->Begin(provider: 'keycloak', resumeUrl: '/Web/first.php');
        $second = $this->loginState->Begin(provider: 'keycloak', resumeUrl: '/Web/second.php');

        $this->assertSame('/Web/first.php', $this->loginState->Complete(provider: 'keycloak', state: $first['state'])['resumeUrl']);
        $this->assertSame('/Web/second.php', $this->loginState->Complete(provider: 'keycloak', state: $second['state'])['resumeUrl']);
    }

    public function testDropsTheOldestPendingLogins(): void
    {
        $oldest = $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);
        for ($i = 0; $i < self::MAX_PENDING; $i++) {
            $latest = $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);
        }

        $this->assertNull($this->loginState->Complete(provider: 'keycloak', state: $oldest['state']));
        $this->assertNotNull($this->loginState->Complete(provider: 'keycloak', state: $latest['state']));
    }

    public function testKeepsOnePendingLoginPerProvider(): void
    {
        $google = $this->loginState->Begin(provider: 'google', resumeUrl: null);
        $keycloak = $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);

        $this->assertNotNull($this->loginState->Complete(provider: 'google', state: $google['state']));
        $this->assertNotNull($this->loginState->Complete(provider: 'keycloak', state: $keycloak['state']));
    }

    public function testRejectsAnExpiredLoginAndUsesItUp(): void
    {
        $params = $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);
        \Date::_SetNow(\Date::Now()->AddMinutes(minutes: self::MINUTES_PAST_MAX_AGE));

        $this->assertNull($this->loginState->Complete(provider: 'keycloak', state: $params['state']));

        \Date::_SetNow(\Date::Now()->AddMinutes(minutes: -self::MINUTES_PAST_MAX_AGE));
        $this->assertNull($this->loginState->Complete(provider: 'keycloak', state: $params['state']));
    }

    public function testCompletesALoginJustBeforeItExpires(): void
    {
        $params = $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);
        \Date::_SetNow(\Date::Now()->AddMinutes(minutes: self::MINUTES_BEFORE_MAX_AGE));

        $this->assertNotNull($this->loginState->Complete(provider: 'keycloak', state: $params['state']));
    }

    public function testStartingALoginDropsExpiredOnes(): void
    {
        $expired = $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);
        \Date::_SetNow(\Date::Now()->AddMinutes(minutes: self::MINUTES_PAST_MAX_AGE));
        $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);

        $this->assertCount(1, $this->fakeServer->GetSession(name: 'oauth_login'));
        $this->assertNull($this->loginState->Complete(provider: 'keycloak', state: $expired['state']));
    }

    public function testRejectsMissingState(): void
    {
        $this->loginState->Begin(provider: 'keycloak', resumeUrl: null);

        $this->assertNull($this->loginState->Complete(provider: 'keycloak', state: null));
    }
}
