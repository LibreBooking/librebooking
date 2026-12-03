<?php

interface IPassword
{
    /**
     * @abstract
     * @param $salt string
     * @return bool
     */
    public function Validate($salt);

    /**
     * @abstract
     * @param $userid int
     * @return void
     */
    public function Migrate($userid);
}

class PasswordMigration
{
    /**
     * @param $plaintext
     * @param $oldpassword
     * @param $newpassword
     * @return IPassword
     */
    public function Create($plaintext, $oldpassword, $newpassword)
    {
        if (!empty($newpassword)) {
            return new Password($plaintext, $newpassword);
        }
        return new OldPassword($plaintext, $oldpassword);
    }
}

class Password implements IPassword
{
    public const RANDOM_LENGTH = 10;
    public const RANDOM_CHARACTERS = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ@#$%';

    /**
     * @internal
     * @var null|string
     */
    public static $_Random = null;

    /**
     * @var \PasswordEncryption
     */
    public $Encryption;

    /**
     * @var string
     */
    protected $plaintext;

    /**
     * @var string
     */
    protected $encrypted;

    /**
     * @param $plaintext string
     * @param $encrypted string
     */
    public function __construct($plaintext, $encrypted)
    {
        $this->plaintext = $plaintext;
        $this->encrypted = $encrypted;

        $this->Encryption = new PasswordEncryption();
    }

    /**
     * @return string
     */
    public function PlainText()
    {
        return $this->plaintext;
    }

    /**
     * @return string
     */
    public function Encrypted()
    {
        return $this->encrypted;
    }

    public function Validate($salt)
    {
        $encrypted = $this->Encryption->Encrypt($this->plaintext, $salt);

        return $this->encrypted == $encrypted;
    }

    public function Migrate($userid)
    {
        // noop
    }

    /**
     * Generated passwords are live credentials, so the characters come from
     * the cryptographically secure generator.
     */
    public static function GenerateRandom(): string
    {
        if (self::$_Random != null) {
            return self::$_Random;
        }

        $password = '';
        $max = strlen(string: self::RANDOM_CHARACTERS) - 1;

        for ($i = 0; $i < self::RANDOM_LENGTH; $i++) {
            $password .= self::RANDOM_CHARACTERS[random_int(min: 0, max: $max)];
        }

        return $password;
    }
}

class OldPassword extends Password
{
    public $RetiredPasswordEncryption;

    public function __construct($plaintext, $encrypted)
    {
        $this->RetiredPasswordEncryption = new RetiredPasswordEncryption();
        parent::__construct($plaintext, $encrypted);
    }

    public function Validate($salt)
    {
        return $this->encrypted == $this->RetiredPasswordEncryption->Encrypt($this->plaintext);
    }

    public function Migrate($userid)
    {
        $salt = $this->Encryption->Salt();
        $encrypted = $this->Encryption->Encrypt($this->plaintext, $salt);
        ServiceLocator::GetDatabase()->Execute(new MigratePasswordCommand($userid, $encrypted, $salt));
        ServiceLocator::GetDatabase()->Execute(new RemoveLegacyPasswordCommand($userid));
    }
}
