<?php

declare(strict_types=1);

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\SolveChallengeOptions;

require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');

class AltchaCaptchaServiceTest extends TestBase
{
    private AltchaCaptchaService $captcha;

    public function setUp(): void
    {
        parent::setUp();

        // A low cost keeps solving in the test fast.
        $this->captcha = new AltchaCaptchaService(server: $this->fakeServer, cost: 1, maxCounter: 50);
    }

    public function testASolvedChallengeIsAccepted(): void
    {
        $this->assertTrue($this->captcha->IsCorrect($this->Solve(challenge: $this->captcha->CreateChallenge())));
    }

    public function testASolutionIsAcceptedOnlyOnce(): void
    {
        $payload = $this->Solve(challenge: $this->captcha->CreateChallenge());

        $this->assertTrue($this->captcha->IsCorrect($payload));
        $this->assertFalse($this->captcha->IsCorrect($payload));
    }

    public function testAChallengeFromAnotherSessionIsRefused(): void
    {
        $payload = $this->Solve(challenge: $this->captcha->CreateChallenge());

        $otherSession = new AltchaCaptchaService(server: new FakeServer(), cost: 1, maxCounter: 50);

        $this->assertFalse($otherSession->IsCorrect($payload));
    }

    public function testAWrongSolutionIsRefused(): void
    {
        $challenge = $this->captcha->CreateChallenge();
        $solved = json_decode(base64_decode($this->Solve(challenge: $challenge)), true);
        $solved['solution']['derivedKey'] = str_repeat('0', strlen($solved['solution']['derivedKey']));

        $this->assertFalse($this->captcha->IsCorrect(base64_encode(json_encode($solved))));
    }

    public function testAChangedChallengeIsRefused(): void
    {
        $challenge = $this->captcha->CreateChallenge();
        $solved = json_decode(base64_decode($this->Solve(challenge: $challenge)), true);
        $solved['challenge']['parameters']['cost'] = 2;

        $this->assertFalse($this->captcha->IsCorrect(base64_encode(json_encode($solved))));
    }

    public function testAnExpiredChallengeIsRefused(): void
    {
        $captcha = new AltchaCaptchaService(server: $this->fakeServer, cost: 1, maxCounter: 50, lifetimeSeconds: -1);

        $this->assertFalse($captcha->IsCorrect($this->Solve(challenge: $captcha->CreateChallenge())));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidValues(): array
    {
        return [
            'empty' => [''],
            'null' => [null],
            'array' => [['payload']],
            'not base64' => ['%%%'],
            'not JSON' => [base64_encode('not json')],
            'JSON without a challenge' => [base64_encode('{"solution":{}}')],
            'wrong types' => [base64_encode('{"challenge":{"parameters":"x"},"solution":[]}')],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidValues')]
    public function testInvalidValuesAreRefused(mixed $value): void
    {
        $this->captcha->CreateChallenge();

        $this->assertFalse($this->captcha->IsCorrect($value));
    }

    public function testOnlyTheNewestChallengesArePending(): void
    {
        $oldest = $this->captcha->CreateChallenge();
        for ($i = 0; $i < 5; $i++) {
            $newest = $this->captcha->CreateChallenge();
        }

        $this->assertFalse($this->captcha->IsCorrect($this->Solve(challenge: $oldest)));
        $this->assertTrue($this->captcha->IsCorrect($this->Solve(challenge: $newest)));
    }

    public function testCreatesTheServiceWhenACaptchaIsEnabled(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::REGISTRATION_CAPTCHA_ENABLED, value: true);

        $this->assertInstanceOf(AltchaCaptchaService::class, CaptchaService::Create());
    }

    public function testReCaptchaStillTakesPrecedence(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::REGISTRATION_CAPTCHA_ENABLED, value: true);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::RECAPTCHA_ENABLED, value: true);

        $this->assertInstanceOf(ReCaptchaService::class, CaptchaService::Create());
    }

    /**
     * Solves a challenge as the widget does and returns what it posts.
     *
     * @param array<string, mixed> $challenge
     */
    private function Solve(array $challenge): string
    {
        $challenge = Challenge::fromArray($challenge);
        $solution = (new Altcha())->solveChallenge(new SolveChallengeOptions(algorithm: new Pbkdf2(), challenge: $challenge));
        $this->assertNotNull($solution);

        return (new Payload(challenge: $challenge, solution: $solution))->toBase64();
    }
}
