<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');

class ReservationPreconditionServiceTest extends TestBase
{
    private FakeReservationVisibility $reservationVisibility;

    private FakePrivacyFilter $privacyFilter;

    private FakeExistingReservationPage $page;

    private ReservationView $reservation;

    private DuplicateReservationPreconditionService $service;

    public function setUp(): void
    {
        parent::setUp();

        $this->reservationVisibility = new FakeReservationVisibility();
        $this->privacyFilter = new FakePrivacyFilter();
        $this->page = new FakeExistingReservationPage();

        $this->reservation = new ReservationView();
        $this->reservation->ReferenceNumber = 'abc';

        $this->service = new DuplicateReservationPreconditionService(
            reservationVisibility: $this->reservationVisibility,
            privacyFilter: $this->privacyFilter
        );
    }

    public function testAReservationTheUserMaySeeInFullCanBeDuplicated(): void
    {
        $this->service->CheckAll(page: $this->page, user: $this->fakeUser, reservationView: $this->reservation);

        $this->assertNull($this->page->_RedirectedToError);
        $this->assertSame($this->reservation, $this->reservationVisibility->_LastReservation);
        $this->assertSame($this->fakeUser, $this->reservationVisibility->_LastUser);
        $this->assertSame($this->reservation, $this->privacyFilter->_LastViewDetailsReservation);
        $this->assertSame($this->reservation, $this->privacyFilter->_LastViewUserReservation);
    }

    /**
     * @return array<string, array{0: bool, 1: bool, 2: bool}>
     *         may view the reservation, its details, its people
     */
    public static function deniedCases(): array
    {
        return [
            'no permission on the reservation' => [false, true, true],
            'details hidden by the privacy settings' => [true, false, true],
            'people hidden by the privacy settings' => [true, true, false],
        ];
    }

    #[DataProvider('deniedCases')]
    public function testAReservationTheUserMayNotSeeInFullIsReportedAsNotFound(
        bool $canView,
        bool $canViewDetails,
        bool $canViewUser
    ): void {
        // the form for a new reservation would show the copied title,
        // description and people
        $this->reservationVisibility->_CanView = $canView;
        $this->privacyFilter->_CanViewDetails = $canViewDetails;
        $this->privacyFilter->_CanViewUser = $canViewUser;

        $this->service->CheckAll(page: $this->page, user: $this->fakeUser, reservationView: $this->reservation);

        $this->assertSame(ErrorMessages::RESERVATION_NOT_FOUND, $this->page->_RedirectedToError);
    }

    public function testEditingAReservationIsNotStoppedByTheDuplicateRule(): void
    {
        // the read-only page hides what the user may not see by itself
        $this->reservationVisibility->_CanView = false;

        $service = new EditReservationPreconditionService();
        $service->CheckAll(page: $this->page, user: $this->fakeUser, reservationView: $this->reservation);

        $this->assertNull($this->page->_RedirectedToError);
    }
}
