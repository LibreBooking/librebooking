<?php

declare(strict_types=1);

use LibreBooking\Calendar\IcsMethod;
use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'Pages/Export/CalendarExportPage.php');
require_once(ROOT_DIR . 'Presenters/CalendarExportPresenter.php');

class CalendarExportPresenterTest extends TestBase
{
    private const OWNER_ID = 999;
    private const PARTICIPANT_ID = 10;
    private const RESOURCE_ID = 5;
    private const ATTRIBUTE_ID = 1;
    private const REMINDER_MINUTES = 15;

    private IReservationViewRepository&\PHPUnit\Framework\MockObject\Stub $repo;

    private ICalendarExportPage&\PHPUnit\Framework\MockObject\Stub $page;

    /**
     * @var CalendarExportPresenter
     */
    private $presenter;

    private ICalendarExportValidator&\PHPUnit\Framework\MockObject\Stub $validator;

    /**
     * @var FakePrivacyFilter
     */
    private $privacyFilter;

    private FakeReservationVisibility $reservationVisibility;

    public function setUp(): void
    {
        parent::setup();

        $this->repo = $this->createStub(IReservationViewRepository::class);
        $this->page = $this->createStub(ICalendarExportPage::class);
        $this->validator = $this->createStub(ICalendarExportValidator::class);
        $this->privacyFilter = new FakePrivacyFilter();
        $this->reservationVisibility = new FakeReservationVisibility();

        $this->presenter = $this->CreatePresenter();
    }

    private function CreatePresenter(
        ?ICalendarExportPage $page = null,
        ?IReservationViewRepository $repo = null,
        ?ICalendarExportValidator $validator = null,
    ): CalendarExportPresenter {
        return new CalendarExportPresenter(
            page: $page ?? $this->page,
            reservationViewRepository: $repo ?? $this->repo,
            validator: $validator ?? $this->validator,
            privacyFilter: $this->privacyFilter,
            reservationVisibility: $this->reservationVisibility,
        );
    }

    public function testAnUnknownReferenceNumberGivesACalendarWithoutAnEvent(): void
    {
        $page = $this->createMock(ICalendarExportPage::class);
        $this->validator->method('IsValid')->willReturn(true);
        $page->method('GetReferenceNumber')->willReturn('unknown');
        $this->repo->method('GetReservationForEditing')->willReturn(NullReservationView::Instance());
        $page->expects($this->once())->method('SetReservations')->with($this->identicalTo([]));

        $this->CreatePresenter(page: $page)->PageLoad(currentUser: $this->fakeUser);

        $this->assertNull($this->reservationVisibility->_LastReservation);
    }

    /**
     * @return iCalendarReservationView[] what the presenter gives the page for one reservation
     */
    private function ExportReservation(ReservationView $reservation): array
    {
        $exported = [];
        $this->validator->method('IsValid')->willReturn(true);
        $this->page->method('GetReferenceNumber')->willReturn($reservation->ReferenceNumber);
        $this->repo->method('GetReservationForEditing')->willReturn($reservation);
        $this->page->method('SetReservations')->willReturnCallback(
            function (array $reservations) use (&$exported): void {
                $exported = $reservations;
            }
        );

        $this->presenter->PageLoad(currentUser: $this->fakeUser);

        return $exported;
    }

    private function SecretReservation(): ReservationView
    {
        $reservation = new ReservationView();
        $reservation->ReferenceNumber = 'ref';
        $reservation->Title = 'Secret title';
        $reservation->Description = 'Secret description';
        $reservation->OwnerFirstName = 'Olivia';
        $reservation->OwnerLastName = 'Owner';
        $reservation->OwnerEmailAddress = 'owner@example.com';
        $reservation->OwnerId = self::OWNER_ID;
        $reservation->ResourceId = self::RESOURCE_ID;
        $reservation->ResourceName = 'Conference Room';
        $reservation->StartDate = Date::Now();
        $reservation->EndDate = Date::Now()->AddHours(hours: 1);
        $reservation->StartReminder = new ReservationReminderView(minutes: self::REMINDER_MINUTES);
        $reservation->EndReminder = new ReservationReminderView(minutes: self::REMINDER_MINUTES);
        $reservation->Participants = [
            new ReservationUserView(
                userId: self::PARTICIPANT_ID,
                firstName: 'Paula',
                lastName: 'Participant',
                email: 'paula@example.com',
                levelId: ReservationUserLevel::PARTICIPANT
            ),
        ];
        $reservation->AddAttribute(
            attribute: new AttributeValue(attributeId: self::ATTRIBUTE_ID, value: 'secret value')
        );

        return $reservation;
    }

    public function testExportHidesTheReservationFromAUserWhoMayNotViewIt(): void
    {
        $this->SetDefaultFrom(address: 'bookings@example.com', name: 'Example Bookings');
        $this->reservationVisibility->_CanView = false;
        // the privacy settings alone would show everything
        $this->privacyFilter->_CanViewDetails = true;
        $this->privacyFilter->_CanViewUser = true;
        $reservation = $this->SecretReservation();

        $exported = $this->ExportReservation(reservation: $reservation);

        $this->assertSame($reservation, $this->reservationVisibility->_LastReservation);
        $this->assertSame($this->fakeUser, $this->reservationVisibility->_LastUser);
        $this->assertCount(1, $exported);
        $this->assertSame('Private', $exported[0]->Summary);
        $this->assertSame('Private', $exported[0]->Description);
        $this->assertSame('Private', $exported[0]->Organizer);
        $this->assertSame('bookings@example.com', $exported[0]->OrganizerEmail);

        // the event keeps what a calendar client needs
        $this->assertSame('ref', $exported[0]->ReferenceNumber);
        $this->assertSame($reservation->StartDate, $exported[0]->DateStart);
        $this->assertSame($reservation->EndDate, $exported[0]->DateEnd);
        $this->assertSame('Conference Room', $exported[0]->Location);

        // and nothing else of the reservation, not even for an export plugin
        $this->assertNull($exported[0]->StartReminder);
        $this->assertNull($exported[0]->EndReminder);
        $item = $exported[0]->ReservationItemView;
        $this->assertNull($item->Title);
        $this->assertNull($item->Description);
        $this->assertNull($item->OwnerId);
        $this->assertNull($item->OwnerFirstName);
        $this->assertNull($item->OwnerEmailAddress);
        $this->assertSame([], $item->ParticipantIds);
        $this->assertFalse($item->Attributes->Contains(id: self::ATTRIBUTE_ID));
    }

    public function testExportShowsTheReservationToAUserWhoMayViewIt(): void
    {
        $this->privacyFilter->_CanViewDetails = true;
        $this->privacyFilter->_CanViewUser = true;

        $exported = $this->ExportReservation(reservation: $this->SecretReservation());

        $this->assertCount(1, $exported);
        $this->assertSame('Secret description', $exported[0]->Description);
        $this->assertSame('Olivia Owner', $exported[0]->Organizer);
        $this->assertSame('owner@example.com', $exported[0]->OrganizerEmail);
        $this->assertSame(self::REMINDER_MINUTES, $exported[0]->StartReminder->MinutesPrior());
        $this->assertSame(self::OWNER_ID, $exported[0]->ReservationItemView->OwnerId);
    }

    public function testSummaryHidesTheOwnerWhenOnlyTheDetailsMayBeViewed(): void
    {
        $this->SetDefaultFrom(address: 'bookings@example.com', name: 'Example Bookings');
        $this->fakeConfig->SetKey(
            configDef: ConfigKeys::RESERVATION_LABELS_ICS_SUMMARY,
            value: '{title}|{name}|{email}|{phone}'
        );
        $this->privacyFilter->_CanViewDetails = true;
        $this->privacyFilter->_CanViewUser = false;
        $reservation = $this->SecretReservation();
        $reservation->OwnerPhone = '555-0100';
        // a participant sees the label without permission on the resource
        $reservation->Participants[0]->UserId = $this->fakeUser->UserId;

        $exported = $this->ExportReservation(reservation: $reservation);

        $this->assertSame('Secret title|Private||', $exported[0]->Summary);
        $this->assertSame('Private', $exported[0]->Organizer);
    }

    private function SetDefaultFrom(string $address, string $name): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_DEFAULT_FROM_ADDRESS, value: $address);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_DEFAULT_FROM_NAME, value: $name);
    }

    public function testLoadsReservationByReferenceNumber()
    {
        $referenceNumber = 'ref';
        $reservationResult = new ReservationView();
        // a reservation that was found has its reference number
        $reservationResult->ReferenceNumber = $referenceNumber;

        $validator = $this->createMock(ICalendarExportValidator::class);
        $page = $this->createMock(ICalendarExportPage::class);
        $repo = $this->createMock(IReservationViewRepository::class);

        $validator->expects($this->atLeastOnce())
                ->method('IsValid')
                ->willReturn(true);

        $page->expects($this->once())
                ->method('GetReferenceNumber')
                ->willReturn($referenceNumber);

        $repo->expects($this->once())
                ->method('GetReservationForEditing')
                ->with($this->equalTo($referenceNumber))
                ->willReturn($reservationResult);

        $page->expects($this->once())
                ->method('SetReservations')
                ->with($this->arrayHasKey(0));

        $this->CreatePresenter(page: $page, repo: $repo, validator: $validator)->PageLoad($this->fakeUser);
    }

    public function testCannotSeeReservationDetailsIfConfiguredOff()
    {
        $referenceNumber = 'ref';
        $reservationResult = new ReservationView();
        // a reservation that was found has its reference number
        $reservationResult->ReferenceNumber = $referenceNumber;

        $validator = $this->createMock(ICalendarExportValidator::class);
        $page = $this->createMock(ICalendarExportPage::class);
        $repo = $this->createMock(IReservationViewRepository::class);

        $validator->expects($this->atLeastOnce())
                ->method('IsValid')
                ->willReturn(true);

        $page->expects($this->once())
                ->method('GetReferenceNumber')
                ->willReturn($referenceNumber);

        $repo->expects($this->once())
                ->method('GetReservationForEditing')
                ->with($this->equalTo($referenceNumber))
                ->willReturn($reservationResult);

        $page->expects($this->once())
                ->method('SetReservations')
                ->with($this->arrayHasKey(0));

        $this->CreatePresenter(page: $page, repo: $repo, validator: $validator)->PageLoad($this->fakeUser);
    }

    public function testOrganizerIsTheReservationOwnerWithSentByAsTheConfiguredDefaultAddress()
    {
        // ORGANIZER is the owner; SENT-BY is the site's default address.
        $this->SetDefaultFrom(address: 'bookings@example.com', name: 'Example Bookings');

        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->OwnerId = $user->UserId;
        $res->OwnerFirstName = 'f';
        $res->OwnerLastName = 'l';
        $res->OwnerEmailAddress = 'e@m.com';

        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter);
        $this->assertEquals('e@m.com', $reservationView->OrganizerEmail);
        $this->assertEquals('f l', $reservationView->Organizer);
        $this->assertEquals('bookings@example.com', $reservationView->OrganizerSentBy);
    }

    public function testOrganizerFallsBackToTheDefaultAddressWithNoSentByWhenPrivacyHidesTheOwner()
    {
        $this->SetDefaultFrom(address: 'bookings@example.com', name: 'Example Bookings');

        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->OwnerId = $user->UserId;
        $res->OwnerFirstName = 'f';
        $res->OwnerLastName = 'l';
        $res->OwnerEmailAddress = 'e@m.com';

        $this->privacyFilter->_CanViewUser = false;
        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter);

        $this->assertEquals('bookings@example.com', $reservationView->OrganizerEmail);
        $this->assertEquals('Private', $reservationView->Organizer);
        // no real identity, so nothing to send on behalf of
        $this->assertNull($reservationView->OrganizerSentBy);
    }

    public function testOrganizerIsOmittedFromRenderedOutputWhenOwnerHasNoEmailOnFile()
    {
        // an owner without an email gets no ORGANIZER rather than an empty "mailto:"
        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(hours: 1);

        $reservationView = new iCalendarReservationView(
            res: $res,
            currentUser: $user,
            privacyFilter: $this->privacyFilter,
        );
        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';
        $display = new CalendarExportDisplay();
        $ics = $display->Render(reservations: [$reservationView]);

        // the event itself must still be rendered
        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringNotContainsString('ORGANIZER', $ics);
    }

    public function testOrganizerRendersWithSentByAndNoAttendeeIsAdded()
    {
        // the owner is only ever ORGANIZER, never ATTENDEE
        $this->fakeConfig->SetKey(
            configDef: ConfigKeys::EMAIL_DEFAULT_FROM_ADDRESS,
            value: 'bookings@example.com',
        );

        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->OwnerId = $user->UserId;
        $res->OwnerFirstName = 'f';
        $res->OwnerLastName = 'l';
        $res->OwnerEmailAddress = 'e@m.com';
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(hours: 1);

        $this->privacyFilter->_CanViewDetails = true;
        $reservationView = new iCalendarReservationView(
            res: $res,
            currentUser: $user,
            privacyFilter: $this->privacyFilter,
        );

        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';
        $display = new CalendarExportDisplay();
        $ics = $display->Render(reservations: [$reservationView]);
        $unfolded = str_replace(search: "\r\n ", replace: '', subject: $ics);

        $this->assertMatchesRegularExpression('/ORGANIZER;CN=f l;SENT-BY="mailto:bookings@example\.com":mailto:e@m\.com/', $unfolded);
        $this->assertStringNotContainsString('ATTENDEE', $ics);
    }

    public function testViewHidesDetailsWhenNoAccess()
    {
        $user = new FakeUserSession();
        $res = new ReservationItemView();

        $this->privacyFilter->_CanViewDetails = false;
        $this->privacyFilter->_CanViewUser = false;
        $this->fakeConfig->SetKey(ConfigKeys::EMAIL_DEFAULT_FROM_ADDRESS, 'noreply@example.com');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_DEFAULT_FROM_NAME, value: 'LB');

        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter);

        $this->assertEquals($user, $this->privacyFilter->_LastViewDetailsUserSession);
        $this->assertEquals($user, $this->privacyFilter->_LastViewUserUserSession);

        $this->assertEquals($res, $this->privacyFilter->_LastViewDetailsReservation);
        $this->assertEquals($res, $this->privacyFilter->_LastViewUserReservation);

        // hidden owner: ORGANIZER is the default address, without SENT-BY
        $this->assertEquals('Private', $reservationView->Organizer);
        $this->assertEquals('noreply@example.com', $reservationView->OrganizerEmail);
        $this->assertNull($reservationView->OrganizerSentBy);
        $this->assertEquals('Private', $reservationView->Summary);
        $this->assertEquals('Private', $reservationView->Description);
    }

    public function testViewShowsFormattedSummaryWhenDetailsVisible()
    {
        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->UserId = $user->UserId;
        $res->UserLevelId = ReservationUserLevel::OWNER;
        $res->Title = 'My Booking Title';
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(1);
        $res->OwnerFirstName = 'Test';
        $res->OwnerLastName = 'User';
        $res->OwnerEmailAddress = 'test@example.com';

        $this->privacyFilter->_CanViewDetails = true;

        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter, '{title}');

        $this->assertEquals('My Booking Title', $reservationView->Summary);
    }

    public function testViewShowsDescriptionFromReservationNotesWhenDetailsVisible()
    {
        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->Description = 'Booking notes';
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(1);

        $this->privacyFilter->_CanViewDetails = true;

        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter);

        $this->assertEquals('Booking notes', $reservationView->Description);
    }

    public function testAnonymousUserSeesPrivateWhenPublicReservationViewingIsDisabled()
    {
        $user = new NullUserSession();
        $res = new ReservationItemView();
        $res->OwnerId = 42;
        $res->OwnerFirstName = 'Alice';
        $res->OwnerLastName = 'Smith';
        $res->OwnerEmailAddress = 'alice@example.com';
        $res->Title = 'Secret title';
        $res->Description = 'Secret notes';
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(1);

        // privacy.view.reservations=false (default) means anonymous users must not see any details
        $this->fakeConfig->SetKey(ConfigKeys::PRIVACY_VIEW_RESERVATIONS, false);
        $this->fakeConfig->SetKey(ConfigKeys::EMAIL_DEFAULT_FROM_ADDRESS, 'noreply@example.com');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::EMAIL_DEFAULT_FROM_NAME, value: 'LB');
        $this->privacyFilter->_CanViewDetails = true;
        $this->privacyFilter->_CanViewUser = true;

        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter);

        $this->assertEquals('Private', $reservationView->Summary);
        $this->assertEquals('Private', $reservationView->Description);
        // anonymous viewers also lose the owner, as in the hidden-owner case
        $this->assertEquals('Private', $reservationView->Organizer);
        $this->assertEquals('noreply@example.com', $reservationView->OrganizerEmail);
        $this->assertNull($reservationView->OrganizerSentBy);
    }

    public function testViewStoresRawTextInSummaryAndDescription()
    {
        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->UserId = $user->UserId;
        $res->UserLevelId = ReservationUserLevel::OWNER;
        $res->Title = "First line\r\nSecond line\nThird line";
        $res->Description = "Alpha\r\nBeta\nGamma";
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(1);

        $this->privacyFilter->_CanViewDetails = true;

        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter, '{title}');

        // View stores raw values; RFC 5545 escaping is handled by Sabre at serialization time.
        $this->assertEquals("First line\r\nSecond line\nThird line", $reservationView->Summary);
        $this->assertEquals("Alpha\r\nBeta\nGamma", $reservationView->Description);
    }

    public function testViewStoresRawSpecialCharactersInSummaryAndDescription()
    {
        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->UserId = $user->UserId;
        $res->UserLevelId = ReservationUserLevel::OWNER;
        $res->Title = 'x\\y;z,w';
        $res->Description = 'a\\b;c,d';
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(1);

        $this->privacyFilter->_CanViewDetails = true;

        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter, '{title}');

        // View stores raw values; Sabre escapes backslash, semicolon, and comma during serialization.
        $this->assertEquals('x\\y;z,w', $reservationView->Summary);
        $this->assertEquals('a\\b;c,d', $reservationView->Description);
    }

    public function testSerializedOutputEscapesRFC5545ReservedCharactersInDescriptionAndSummary()
    {
        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->UserId = $user->UserId;
        $res->UserLevelId = ReservationUserLevel::OWNER;
        $res->Title = 'Title; with, reserved\\ chars';
        $res->Description = 'Desc; with, reserved\\ chars';
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(1);
        $res->OwnerId = $user->UserId + 1;
        $res->OwnerEmailAddress = 'owner@example.com';

        $this->privacyFilter->_CanViewDetails = true;

        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter, '{title}');
        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';
        $display = new CalendarExportDisplay();
        $ics = $display->Render([$reservationView]);

        // RFC 5545 §3.3.11: backslash, comma, semicolon are reserved in TEXT values.
        $this->assertStringContainsString('SUMMARY:Title\; with\, reserved\\\\ chars', $ics);
        $this->assertStringContainsString('DESCRIPTION:Desc\; with\, reserved\\\\ chars', $ics);
    }

    public function testCalendarExportProdIdUsesApplicationVersionInsteadOfConfigValue()
    {
        $this->fakeConfig->SetKey('version', '9.9.9-user-config');
        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';

        $display = new CalendarExportDisplay();
        $calendar = $display->Render([]);

        $this->assertStringContainsString(
            'PRODID:-//LibreBooking//NONSGML ' . Configuration::VERSION . '//EN',
            $calendar
        );
        $this->assertStringNotContainsString('9.9.9-user-config', $calendar);
    }

    public function testCalendarNameIsRenderedAsNameAndXWrCalname()
    {
        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';

        $display = new CalendarExportDisplay();
        $calendar = $display->Render([], 'Engineering Schedule');

        // NAME: is checked with line boundaries since X-WR-CALNAME: also contains "NAME:" as a substring.
        $this->assertStringContainsString("\r\nNAME:Engineering Schedule\r\n", $calendar);
        $this->assertStringContainsString('X-WR-CALNAME:Engineering Schedule', $calendar);
    }

    public function testCalendarNameIsOmittedWhenNotProvided()
    {
        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';

        $display = new CalendarExportDisplay();
        $calendar = $display->Render([]);

        $this->assertStringNotContainsString('NAME:', $calendar);
        $this->assertStringNotContainsString('X-WR-CALNAME:', $calendar);
    }

    public function testFeedsArePublishedUnlessAMethodIsGiven()
    {
        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';

        $calendar = (new CalendarExportDisplay())->Render([]);

        $this->assertStringContainsString("\r\nMETHOD:PUBLISH\r\n", $calendar);
    }

    public function testExtraIcalLinesPreservesPropertyParametersAndNestedComponents()
    {
        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->UserId = $user->UserId;
        $res->UserLevelId = ReservationUserLevel::OWNER;
        $res->Title = 'Title';
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(1);

        $this->privacyFilter->_CanViewDetails = true;

        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter, '{title}');
        // a parameterised property and a nested VALARM must round-trip
        // through Reader::read() rather than becoming malformed flat text.
        $reservationView->ExtraIcalLines = "CATEGORIES;LANGUAGE=en:Meeting\r\n"
            . "BEGIN:VALARM\r\nACTION:AUDIO\r\nTRIGGER:-PT15M\r\nEND:VALARM";

        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';
        $display = new CalendarExportDisplay();
        $ics = $display->Render([$reservationView]);

        $this->assertStringContainsString('CATEGORIES;LANGUAGE=en:Meeting', $ics);
        $this->assertStringContainsString('BEGIN:VALARM', $ics);
        $this->assertStringContainsString('ACTION:AUDIO', $ics);
    }

    /**
     * @return array<string, array{IcsMethod, bool}>
     */
    public static function pluginAttendeeMethods(): array
    {
        return [
            'feeds keep it' => [IcsMethod::PUBLISH, true],
            'requests drop it' => [IcsMethod::REQUEST, false],
            'cancellations drop it' => [IcsMethod::CANCEL, false],
        ];
    }

    #[DataProvider('pluginAttendeeMethods')]
    public function testExtraIcalLinesAttendeeIsOnlyKeptForFeeds(IcsMethod $method, bool $kept)
    {
        // an email must not reveal another address than its recipient's
        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(hours: 1);

        $reservationView = new iCalendarReservationView(
            res: $res,
            currentUser: $user,
            privacyFilter: $this->privacyFilter,
        );
        $reservationView->ExtraIcalLines = "ATTENDEE;CN=Other:mailto:other@example.com\r\nCATEGORIES:Meeting";

        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';
        $display = new CalendarExportDisplay();
        $ics = $display->Render(reservations: [$reservationView], method: $method);

        $this->assertSame($kept, str_contains(haystack: $ics, needle: 'other@example.com'));
        $this->assertStringContainsString('CATEGORIES:Meeting', $ics);
    }

    public function testExtraIcalLinesSupportsRfc5545FoldedContinuationLines()
    {
        $user = new FakeUserSession();
        $res = new ReservationItemView();
        $res->UserId = $user->UserId;
        $res->UserLevelId = ReservationUserLevel::OWNER;
        $res->Title = 'Title';
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(1);

        $this->privacyFilter->_CanViewDetails = true;

        $reservationView = new iCalendarReservationView($res, $user, $this->privacyFilter, '{title}');
        // RFC 5545 §3.1: a line starting with a single space is a folded continuation
        // of the previous line, joined without the leading space.
        $reservationView->ExtraIcalLines = "X-CUSTOM-FIELD:Hello\r\n World";

        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';
        $display = new CalendarExportDisplay();
        $ics = $display->Render([$reservationView]);

        $this->assertStringContainsString('X-CUSTOM-FIELD:HelloWorld', $ics);
    }

    public function testMalformedExtraIcalLinesIsSkippedWithoutBreakingTheExport()
    {
        $user = new FakeUserSession();

        $goodRes = new ReservationItemView();
        $goodRes->UserId = $user->UserId;
        $goodRes->UserLevelId = ReservationUserLevel::OWNER;
        $goodRes->ReferenceNumber = 'good-ref';
        $goodRes->Title = 'Good reservation';
        $goodRes->StartDate = Date::Now();
        $goodRes->EndDate = Date::Now()->AddHours(1);

        $badRes = new ReservationItemView();
        $badRes->UserId = $user->UserId;
        $badRes->UserLevelId = ReservationUserLevel::OWNER;
        $badRes->ReferenceNumber = 'bad-ref';
        $badRes->Title = 'Bad reservation';
        $badRes->StartDate = Date::Now();
        $badRes->EndDate = Date::Now()->AddHours(1);

        $this->privacyFilter->_CanViewDetails = true;

        $goodView = new iCalendarReservationView($goodRes, $user, $this->privacyFilter, '{title}');
        $badView = new iCalendarReservationView($badRes, $user, $this->privacyFilter, '{title}');
        // Not valid iCalendar syntax: no property name/value separator.
        $badView->ExtraIcalLines = 'this is not a valid ical line';

        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';
        $display = new CalendarExportDisplay();
        $ics = $display->Render([$goodView, $badView]);

        // The malformed fragment on one reservation must not prevent the other
        // reservation (or the rest of the malformed one's own properties) from rendering.
        $this->assertStringContainsString('good-ref', $ics);
        $this->assertStringContainsString('bad-ref', $ics);
    }

    public function testDtstampIsTheCreationDateForFeedsAndTheSendTimeForEmails()
    {
        // without SEQUENCE, clients order iTip messages for one UID by DTSTAMP
        $res = new ReservationItemView();
        $res->DateCreated = Date::Parse(dateString: '2026-01-01 08:00:00', timezone: 'UTC');
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(hours: 1);
        $view = new iCalendarReservationView(
            res: $res,
            currentUser: new FakeUserSession(),
            privacyFilter: $this->privacyFilter,
        );
        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';
        // a server outside UTC must still stamp UTC, as the format ends in Z
        Date::_SetNow(date: Date::Parse(dateString: '2026-03-04 06:06:07', timezone: 'Europe/Berlin'));

        try {
            $display = new CalendarExportDisplay();
            $feed = $display->Render(reservations: [$view]);
            $email = $display->Render(reservations: [$view], method: IcsMethod::CANCEL);
        } finally {
            Date::_ResetNow();
        }

        $this->assertStringContainsString('DTSTAMP:20260101T080000Z', $feed);
        $this->assertStringContainsString('DTSTAMP:20260304T050607Z', $email);
        $this->assertStringNotContainsString('SEQUENCE', $email);
    }

    /**
     * Both privacy settings through the real PrivacyFilter, for every method.
     *
     * @return array<string, array{bool, bool, string, IcsMethod}>
     */
    public static function privacyMatrix(): array
    {
        $rows = [];
        foreach (IcsMethod::cases() as $method) {
            foreach ([[false, false], [true, false], [false, true], [true, true]] as [$hideUser, $hideDetails]) {
                $rows[sprintf('stranger user=%d details=%d %s', $hideUser, $hideDetails, $method->value)] = [$hideUser, $hideDetails, 'stranger', $method];
            }
            foreach (['owner', 'admin'] as $viewer) {
                $rows[sprintf('%s user=1 details=1 %s', $viewer, $method->value)] = [true, true, $viewer, $method];
            }
        }

        return $rows;
    }

    #[DataProvider('privacyMatrix')]
    public function testPrivacySettingsApplyToEveryMethod(bool $hideUser, bool $hideDetails, string $viewer, IcsMethod $method)
    {
        $this->SetDefaultFrom(address: 'bookings@example.com', name: 'Example Bookings');
        $this->fakeConfig->SetKey(
            configDef: ConfigKeys::PRIVACY_HIDE_USER_DETAILS,
            value: $hideUser ? 'true' : 'false',
        );
        $this->fakeConfig->SetKey(
            configDef: ConfigKeys::PRIVACY_HIDE_RESERVATION_DETAILS,
            value: $hideDetails ? 'true' : 'false',
        );
        $this->fakeConfig->_ScriptUrl = 'https://example.com/Web';
        // only the viewer's resource permission lookup returns a row
        ServiceLocator::SetDatabase(database: new class () extends FakeDatabase {
            public function Query(ISqlCommand $command)
            {
                parent::Query(command: $command);
                $isPermissionLookup = $command instanceof GetUserPermissionsCommand;

                return new FakeReader(rows: $isPermissionLookup ? [[ColumnNames::RESOURCE_ID => 1]] : []);
            }
        });

        $ownerId = 1;
        $session = match ($viewer) {
            'owner' => new FakeUserSession(isAdmin: false, timezone: 'UTC', userId: $ownerId),
            'admin' => new FakeUserSession(isAdmin: true, timezone: 'UTC', userId: 3),
            default => new FakeUserSession(isAdmin: false, timezone: 'UTC', userId: 2),
        };

        $res = new ReservationItemView();
        $res->ResourceId = 1;
        $res->UserId = $ownerId;
        $res->UserLevelId = ReservationUserLevel::OWNER;
        $res->OwnerId = $ownerId;
        $res->OwnerFirstName = 'f';
        $res->OwnerLastName = 'l';
        $res->OwnerEmailAddress = 'e@m.com';
        $res->Title = 'Secret Title';
        $res->Description = 'Secret Description';
        $res->StartDate = Date::Now();
        $res->EndDate = Date::Now()->AddHours(hours: 1);

        $view = new iCalendarReservationView(
            res: $res,
            currentUser: $session,
            privacyFilter: new PrivacyFilter(
                reservationAuthorization: $this->createStub(IReservationAuthorization::class),
            ),
            summaryFormat: '{title}',
        );
        $rendered = (new CalendarExportDisplay())->Render(reservations: [$view], method: $method);
        $ics = str_replace(search: "\r\n ", replace: '', subject: $rendered);

        $seesUser = !$hideUser || $viewer !== 'stranger';
        $seesDetails = !$hideDetails || $viewer !== 'stranger';

        $this->assertStringContainsString('METHOD:' . $method->value, $ics);
        $this->assertStringContainsString($method === IcsMethod::CANCEL ? 'STATUS:CANCELLED' : 'STATUS:CONFIRMED', $ics);
        // the method never changes what the viewer sees; emails set their own organizer and attendee
        $this->assertStringNotContainsString('ATTENDEE', $ics);
        if ($seesUser) {
            $this->assertStringContainsString('ORGANIZER;CN=f l;SENT-BY="mailto:bookings@example.com":mailto:e@m.com', $ics);
        } else {
            $this->assertStringContainsString('ORGANIZER;CN=Private:mailto:bookings@example.com', $ics);
            $this->assertStringNotContainsString('e@m.com', $ics);
        }
        if ($seesDetails) {
            $this->assertStringContainsString('SUMMARY:Secret Title', $ics);
            $this->assertStringContainsString('DESCRIPTION:Secret Description', $ics);
        } else {
            $this->assertStringContainsString('SUMMARY:Private', $ics);
            $this->assertStringContainsString('DESCRIPTION:Private', $ics);
            $this->assertStringNotContainsString('Secret', $ics);
        }
    }
}
