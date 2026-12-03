<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');

class PasswordTest extends TestBase
{
    public function setUp(): void
    {
        parent::setUp();

        Password::$_Random = null;
    }

    public function tearDown(): void
    {
        Password::$_Random = null;

        parent::tearDown();
    }

    public function testGeneratedPasswordUsesOnlyTheAllowedCharacters(): void
    {
        $password = Password::GenerateRandom();

        $this->assertSame(Password::RANDOM_LENGTH, strlen($password));
        $this->assertSame(
            Password::RANDOM_LENGTH,
            strspn($password, Password::RANDOM_CHARACTERS),
            'Generated password contains a character outside the allowed set'
        );
    }

    public function testGeneratedPasswordsDiffer(): void
    {
        $this->assertNotSame(Password::GenerateRandom(), Password::GenerateRandom());
    }

    public function testGeneratedPasswordCanBeFixedForTests(): void
    {
        Password::$_Random = 'fixed';

        $this->assertSame('fixed', Password::GenerateRandom());
    }
}
