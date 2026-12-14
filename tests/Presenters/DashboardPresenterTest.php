<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/DashboardPage.php');

class DashboardPresenterTest extends TestBase
{
    private const ITEMS_FOR_EVERY_USER = [
        AnnouncementsControl::class,
        PastReservations::class,
        UpcomingReservations::class,
        ResourceAvailabilityControl::class,
    ];

    public function testAUserWithoutAdminRolesGetsTheBasicItems(): void
    {
        $this->setRoles(isAdmin: false, isResourceAdmin: false, isScheduleAdmin: false);

        $this->assertSame(self::ITEMS_FOR_EVERY_USER, $this->initializedItems());
    }

    public function testAUserWithEveryAdminRoleGetsAllItems(): void
    {
        $this->setRoles(isAdmin: true, isResourceAdmin: true, isScheduleAdmin: true);

        $this->assertSame(
            [
                ...self::ITEMS_FOR_EVERY_USER,
                AllUpcomingReservations::class,
                GroupUpcomingReservations::class,
                PendingApprovalReservations::class,
                MissingCheckInOutReservations::class,
            ],
            $this->initializedItems()
        );
    }

    private function setRoles(bool $isAdmin, bool $isResourceAdmin, bool $isScheduleAdmin): void
    {
        $this->fakeUser->IsAdmin = $isAdmin;
        $this->fakeUser->IsResourceAdmin = $isResourceAdmin;
        $this->fakeUser->IsScheduleAdmin = $isScheduleAdmin;
    }

    /**
     * @return list<class-string<DashboardItem>> the classes of the items the
     * presenter added to the page, in the order it added them
     */
    private function initializedItems(): array
    {
        $added = [];
        $page = $this->createMock(IDashboardPage::class);
        $page->method('AddItem')->willReturnCallback(
            function (DashboardItem $item) use (&$added): void {
                $added[] = $item::class;
            }
        );

        (new DashboardPresenter($page))->Initialize();

        return $added;
    }
}
