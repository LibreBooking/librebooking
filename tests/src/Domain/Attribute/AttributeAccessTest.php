<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use InvalidArgumentException;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use TestBase;

class AttributeAccessTest extends TestBase
{
    /**
     * @return array<string, array{AttributeAccessLevel, AccessContext, bool}>
     */
    public static function levelsAndContexts(): array
    {
        $nobody = AccessContext::nobody();
        $owner = AccessContext::owner();
        $admin = AccessContext::admin();
        $adminAndOwner = new AccessContext(isOwner: true, isAdmin: true);

        return [
            'everyone allows anyone' => [AttributeAccessLevel::Everyone, $nobody, true],
            'everyone allows the owner' => [AttributeAccessLevel::Everyone, $owner, true],
            'everyone allows an admin' => [AttributeAccessLevel::Everyone, $admin, true],
            'owner refuses anyone else' => [AttributeAccessLevel::Owner, $nobody, false],
            'owner allows the owner' => [AttributeAccessLevel::Owner, $owner, true],
            'owner allows an admin' => [AttributeAccessLevel::Owner, $admin, true],
            'admin refuses anyone else' => [AttributeAccessLevel::Admin, $nobody, false],
            'admin refuses the owner' => [AttributeAccessLevel::Admin, $owner, false],
            'admin allows an admin' => [AttributeAccessLevel::Admin, $admin, true],
            'admin allows an admin who is the owner' => [AttributeAccessLevel::Admin, $adminAndOwner, true],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('levelsAndContexts')]
    public function testALevelAllowsTheContextsItNames(AttributeAccessLevel $level, AccessContext $context, bool $allowed): void
    {
        $this->assertSame($allowed, $level->allows(context: $context));
    }

    public function testViewAndEditAreDecidedIndependently(): void
    {
        $access = new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: AttributeAccessLevel::Admin);
        $owner = AccessContext::owner();

        $this->assertTrue($access->canView(context: $owner));
        $this->assertFalse($access->editLevel->allows(context: $owner));
    }

    public function testByDefaultEveryoneSeesItAndTheOwnerChangesIt(): void
    {
        $access = new AttributeAccess();

        $this->assertSame(AttributeAccessLevel::Everyone, $access->viewLevel);
        $this->assertSame(AttributeAccessLevel::Owner, $access->editLevel);
    }

    /**
     * @return array<string, array{AttributeAccessLevel, AttributeAccessLevel}>
     */
    public static function invalidPairs(): array
    {
        return [
            'edit less strict than view' => [AttributeAccessLevel::Admin, AttributeAccessLevel::Owner],
            'edit by everyone' => [AttributeAccessLevel::Everyone, AttributeAccessLevel::Everyone],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidPairs')]
    public function testRejectsAnEditLevelLessStrictThanTheViewLevel(AttributeAccessLevel $view, AttributeAccessLevel $edit): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AttributeAccess(viewLevel: $view, editLevel: $edit);
    }
}
