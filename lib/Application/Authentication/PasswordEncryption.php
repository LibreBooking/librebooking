<?php

class PasswordEncryption
{
    public const SALT_BYTE_LENGTH = 16;

    /**
     * @internal only for testing, use EncryptPassword
     * @param $password
     * @param $salt
     * @return string
     */
    public function Encrypt($password, $salt)
    {
        return sha1($password . $salt);
    }

    /**
     * @param $plainTextPassword string
     * @return EncryptedPassword
     */
    public function EncryptPassword($plainTextPassword)
    {
        $salt = $this->Salt();

        $encrypted = $this->Encrypt($plainTextPassword, $salt);
        return new EncryptedPassword($encrypted, $salt);
    }

    /**
     * A salt must not be predictable, so it comes from the cryptographically
     * secure generator. It is hex encoded, so the salt is twice this many
     * characters.
     *
     * @return string
     */
    public function Salt()
    {
        return bin2hex(string: random_bytes(length: self::SALT_BYTE_LENGTH));
    }
}

class RetiredPasswordEncryption
{
    public function Encrypt($password)
    {
        return md5($password);
    }
}

class EncryptedPassword
{
    /**
     * @var string
     */
    private $encryptedPassword;

    /**
     * @var string
     */
    private $salt;

    /**
     * @param $encryptedPassword string
     * @param $salt string
     */
    public function __construct($encryptedPassword, $salt)
    {
        $this->encryptedPassword = $encryptedPassword;
        $this->salt = $salt;
    }

    /**
     * @return string
     */
    public function EncryptedPassword()
    {
        return $this->encryptedPassword;
    }

    /**
     * @return string
     */
    public function Salt()
    {
        return $this->salt;
    }
}
