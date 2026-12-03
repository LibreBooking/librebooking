<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');

class PasswordEncryptionTest extends TestBase
{
    public function testGeneratesSaltAndHashesPassword()
    {
        $password = 'mypassword';

        $encryption = new PasswordEncryption();
        $salt = $encryption->Salt();
        $actualEncryptedPassword = $encryption->Encrypt($password, $salt);

        $expectedEncryptedPassword = sha1($password . $salt);

        $this->assertEquals($expectedEncryptedPassword, $actualEncryptedPassword, 'Password was not encrypted correctly');
    }

    public function testSaltIsRandomHexOfTheConfiguredLength(): void
    {
        $encryption = new PasswordEncryption();
        $hexCharacters = PasswordEncryption::SALT_BYTE_LENGTH * 2;

        $salt = $encryption->Salt();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{' . $hexCharacters . '}$/', $salt);
        $this->assertNotSame($salt, $encryption->Salt());
    }

    public function testSaltFitsTheDatabaseColumn(): void
    {
        $saltColumnLength = 85;

        $this->assertLessThanOrEqual($saltColumnLength, strlen((new PasswordEncryption())->Salt()));
    }
}
