<?php

if (file_exists(ROOT_DIR . 'vendor/autoload.php')) {
    require_once ROOT_DIR . 'vendor/autoload.php';
}

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\Payload;
use AltchaOrg\Altcha\VerifySolutionOptions;

interface ICaptchaService
{
    /**
     * @abstract
     * @param string $captchaValue
     * @return bool
     */
    public function IsCorrect($captchaValue);
}

class NullCaptchaService implements ICaptchaService
{
    /**
     * @param string $captchaValue
     * @return bool
     */
    public function IsCorrect($captchaValue)
    {
        return true;
    }
}

/**
 * Chooses the captcha when a form asks for one: reCAPTCHA when it is
 * enabled, otherwise ALTCHA.
 */
class CaptchaService
{
    private function __construct()
    {
    }

    /**
     * @static
     * @return ICaptchaService
     */
    public static function Create()
    {
        if (
            Configuration::Instance()->GetKey(ConfigKeys::REGISTRATION_CAPTCHA_ENABLED, new BooleanConverter()) ||
            (Configuration::Instance()->GetKey(ConfigKeys::AUTHENTICATION_CAPTCHA_ON_LOGIN, new BooleanConverter()))
        ) {
            if (
                Configuration::Instance()->GetKey(
                    ConfigKeys::RECAPTCHA_ENABLED,
                    new BooleanConverter()
                )
            ) {
                return new ReCaptchaService();
            }
            return new AltchaCaptchaService(server: ServiceLocator::GetServer());
        }

        return new NullCaptchaService();
    }
}

/**
 * ALTCHA proof of work (https://altcha.org/). Each challenge is signed with
 * its own random secret, kept in the session until the challenge is used, so
 * a solution counts once and only in the session that asked for it.
 */
class AltchaCaptchaService implements ICaptchaService
{
    /**
     * PBKDF2 iterations per attempt. With the counter below a browser needs
     * about half a second of one core; raise both to make bots pay more.
     */
    private const COST = 1000;
    private const MIN_COUNTER = 1000;
    private const MAX_COUNTER = 5000;
    private const LIFETIME_SECONDS = 600;
    /** Challenges kept per session, for several open forms. */
    private const MAX_PENDING = 5;

    public function __construct(
        private readonly Server $server,
        private readonly int $cost = self::COST,
        private readonly int $maxCounter = self::MAX_COUNTER,
        private readonly int $lifetimeSeconds = self::LIFETIME_SECONDS,
    ) {
    }

    /**
     * @return array<string, mixed> the challenge for the widget
     */
    public function CreateChallenge(): array
    {
        $secret = bin2hex(random_bytes(32));
        $expiresAt = time() + $this->lifetimeSeconds;
        $challenge = $this->Altcha(secret: $secret)->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2(),
            cost: $this->cost,
            counter: random_int(min: min(self::MIN_COUNTER, $this->maxCounter), max: $this->maxCounter),
            expiresAt: $expiresAt,
        ));

        $pending = $this->PendingChallenges();
        $pending[(string)$challenge->signature] = ['secret' => $secret, 'expiresAt' => $expiresAt];
        $this->server->SetSession(name: SessionKeys::ALTCHA_CHALLENGES, value: array_slice(array: $pending, offset: -self::MAX_PENDING, preserve_keys: true));

        return $challenge->toArray();
    }

    public function IsCorrect($captchaValue)
    {
        if (!is_string($captchaValue) || $captchaValue === '') {
            return false;
        }

        try {
            $payload = Payload::fromBase64($captchaValue);
        } catch (Throwable) {
            Log::Debug('ALTCHA payload could not be read');
            return false;
        }

        $pending = $this->PendingChallenges();
        $signature = (string)$payload->challenge->signature;
        if (!isset($pending[$signature])) {
            Log::Debug('ALTCHA challenge is unknown, used or expired');
            return false;
        }

        // Forget the challenge before checking, so a solution counts once.
        $secret = $pending[$signature]['secret'];
        unset($pending[$signature]);
        $this->server->SetSession(name: SessionKeys::ALTCHA_CHALLENGES, value: $pending);

        try {
            $result = $this->Altcha(secret: $secret)->verifySolution(new VerifySolutionOptions(payload: $payload, algorithm: new Pbkdf2()));
        } catch (Throwable) {
            Log::Debug('ALTCHA payload could not be verified');
            return false;
        }

        Log::Debug('ALTCHA IsValid: %s', $result->verified ? 'TRUE' : 'FALSE');

        return $result->verified;
    }

    private function Altcha(string $secret): Altcha
    {
        return new Altcha(hmacSignatureSecret: $secret, hmacKeySignatureSecret: $secret);
    }

    /**
     * @return array<string, array{secret: string, expiresAt: int}> the unexpired challenges, oldest first
     */
    private function PendingChallenges(): array
    {
        $pending = $this->server->GetSession(SessionKeys::ALTCHA_CHALLENGES);

        return array_filter(
            array: is_array($pending) ? $pending : [],
            callback: static fn (array $challenge): bool => $challenge['expiresAt'] >= time()
        );
    }
}

class ReCaptchaService implements ICaptchaService
{
    /**
     * @param string $captchaValue
     * @return bool
     */
    public function IsCorrect($captchaValue)
    {
        $server = ServiceLocator::GetServer();

        $privatekey = Configuration::Instance()->GetKey(ConfigKeys::RECAPTCHA_PRIVATE_KEY);

        $configuredMethod = Configuration::Instance()->GetKey(ConfigKeys::RECAPTCHA_REQUEST_METHOD);
        $method = new \ReCaptcha\RequestMethod\Post();
        switch ($configuredMethod) {
            case null:
            case '':
            case 'post':
                break;
            case 'socket':
                $method = new \ReCaptcha\RequestMethod\SocketPost();
                break;
            case 'curl':
                $method = new \ReCaptcha\RequestMethod\CurlPost();
                break;
            default:
                Log::Error('Invalid ReCaptcha request method: %s. Fallback to', $configuredMethod);
        }

        $recap = new \ReCaptcha\ReCaptcha($privatekey, $method);
        $resp = $recap->verify($server->GetForm('g-recaptcha-response'), $server->GetRemoteAddress());

        $success = $resp->isSuccess();
        Log::Debug('ReCaptcha IsValid: %s', $success ? 'TRUE' : 'FALSE');
        if (!$success) {
            Log::Debug('ReCaptcha error codes: %s', join(', ', $resp->getErrorCodes()));
        }

        return $success;
    }
}
