<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use InvalidArgumentException;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $this->assertFalse($access->canEdit(context: $owner));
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

    public function testWithLevelsChangesOnlyTheSubmittedLevels(): void
    {
        $access = new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin);

        $this->assertEquals(new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: AttributeAccessLevel::Admin), $access->withLevels(viewLevel: 'everyone', editLevel: null));
        $this->assertEquals($access, $access->withLevels(viewLevel: null, editLevel: null));
    }

    /**
     * @return array<string, array{mixed, mixed, string}>
     */
    public static function invalidLevels(): array
    {
        return [
            'an unknown view level' => ['nobody', null, 'Unknown view level'],
            'an edit level that is not text' => [null, ['admin'], 'Unknown edit level'],
            'a pair that is not allowed' => ['admin', 'owner', 'Edit level owner is not allowed with view level admin'],
        ];
    }

    #[DataProvider('invalidLevels')]
    public function testWithLevelsRejectsInvalidLevels(mixed $viewLevel, mixed $editLevel, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        (new AttributeAccess())->withLevels(viewLevel: $viewLevel, editLevel: $editLevel);
    }
}
