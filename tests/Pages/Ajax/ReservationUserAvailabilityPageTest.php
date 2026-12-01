<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'Pages/Ajax/ReservationUserAvailabilityPage.php');

class ReservationUserAvailabilityPageTest extends TestBase
{
    /**
     * @return array<string, array{mixed, int[]}>
     */
    public static function submittedIds(): array
    {
        return [
            'nothing submitted' => [null, []],
            'a single id' => ['4', [4]],
            'a list of ids' => [['4', '7'], [4, 7]],
            // A nested list (rid[][]=5) must not be cast to an id.
            'a nested list next to an id' => [[['5'], '7'], [7]],
            // The repositories treat an id of zero as all users or resources.
            'zero next to an id' => [['0', '7'], [7]],
            'not a number next to an id' => [['abc', '7', '-2', '3x'], [7]],
        ];
    }

    /**
     * @param int[] $expected
     */
    #[DataProvider('submittedIds')]
    public function testIdListsKeepOnlyPositiveIntegers(mixed $submitted, array $expected): void
    {
        $this->fakeServer->SetQuerystring(QueryStringKeys::RESOURCE_ID, $submitted);
        $this->fakeServer->SetQuerystring(QueryStringKeys::PARTICIPANT_ID, $submitted);
        $this->fakeServer->SetQuerystring(QueryStringKeys::INVITEE_ID, $submitted);
        $page = $this->CreatePage();

        $this->assertSame($expected, $page->GetResourceIds());
        $this->assertSame($expected, $page->GetParticipantIds());
        $this->assertSame($expected, $page->GetInviteeIds());
    }

    private function CreatePage(): ReservationUserAvailabilityPage
    {
        return new class () extends ReservationUserAvailabilityPage {
            public function __construct()
            {
                $this->server = ServiceLocator::GetServer();
            }
        };
    }
}
