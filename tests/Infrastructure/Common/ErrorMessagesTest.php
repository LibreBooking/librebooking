<?php

declare(strict_types=1);

class ErrorMessagesTest extends TestBase
{
    public function testGetsTheResourceKeyOfAKnownMessage(): void
    {
        $key = ErrorMessages::Instance()->GetResourceKey(ErrorMessages::INSUFFICIENT_PERMISSIONS);

        $this->assertSame('InsufficientPermissionsError', $key);
    }

    public function testFallsBackToUnknownErrorWithoutAMessageId(): void
    {
        $this->assertSame('UnknownError', ErrorMessages::Instance()->GetResourceKey(null));
    }
}
