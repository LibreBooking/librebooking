<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;

require_once(ROOT_DIR . 'Pages/GuestParticipationPage.php');

class GuestParticipationPresenterTest extends TestBase
{
    private const REFERENCE_NUMBER = 'abc123';
    private const INVITED_EMAIL = 'invited@example.com';
    private const OTHER_EMAIL = 'someone.else@example.com';
    private const USER_ID = 7;

    private IGuestParticipationPage&MockObject $page;

    private IReservationRepository&MockObject $reservationRepository;

    private IParticipationNotification&MockObject $notification;

    private FakeUserRepository $userRepository;

    private GuestParticipationPresenter $presenter;

    private TestReservation $instance;

    private ExistingReservationSeries $series;

    public function setUp(): void
    {
        parent::setUp();

        $this->page = $this->createMock(IGuestParticipationPage::class);
        $this->reservationRepository = $this->createMock(IReservationRepository::class);
        $this->notification = $this->createMock(IParticipationNotification::class);
        $this->userRepository = new FakeUserRepository();

        $this->fakeConfig->SetKey(configDef: ConfigKeys::RESERVATION_PREVENT_PARTICIPATION, value: 'false');
        $this->fakeConfig->SetKey(configDef: ConfigKeys::RESERVATION_ALLOW_GUEST_PARTICIPATION, value: 'true');

        $this->instance = new TestReservation();
        $this->instance->WithInvitedGuest(self::INVITED_EMAIL);
        $this->instance->SetReservationId(100);
        $builder = new ExistingReservationSeriesBuilder();
        $builder->WithInstance($this->instance);
        $this->series = $builder->Build();

        $this->presenter = new GuestParticipationPresenter(
            $this->page,
            $this->reservationRepository,
            $this->userRepository,
            $this->notification
        );
    }

    public function testInvitedGuestAccepts(): void
    {
        $this->Request(email: self::INVITED_EMAIL, action: InvitationAction::Accept);
        $this->ExpectSaved();
        $this->page->expects($this->once())->method('SetAccepted');
        $this->page->expects($this->once())->method('SetIsGuest');

        $this->presenter->PageLoad();

        $this->assertContains(self::INVITED_EMAIL, $this->instance->ParticipatingGuests());
    }

    public function testInvitedGuestWithAnAccountBecomesAParticipant(): void
    {
        $this->userRepository->_UserByEmail[self::INVITED_EMAIL] = new FakeUser(self::USER_ID, self::INVITED_EMAIL);
        $this->Request(email: self::INVITED_EMAIL, action: InvitationAction::Accept);
        $this->ExpectSaved();
        $this->page->expects($this->once())->method('SetAccepted');
        $this->page->expects($this->never())->method('SetIsGuest');

        $this->presenter->PageLoad();

        $this->assertContains(self::USER_ID, $this->instance->Participants());
    }

    public function testAccountWhoseUsernameIsTheInvitedAddressIsNotAdded(): void
    {
        // The username-or-email lookup would return this account, whose
        // e-mail address is not the invited one.
        $this->userRepository->_User = new FakeUser(self::USER_ID, self::OTHER_EMAIL);
        $this->Request(email: self::INVITED_EMAIL, action: InvitationAction::Accept);
        $this->ExpectSaved();
        $this->page->expects($this->once())->method('SetIsGuest');

        $this->presenter->PageLoad();

        $this->assertNotContains(self::USER_ID, $this->instance->Participants());
        $this->assertNotContains(self::USER_ID, $this->instance->AddedParticipants());
        $this->assertContains(self::INVITED_EMAIL, $this->instance->ParticipatingGuests());
    }

    public function testInvitedGuestDeclines(): void
    {
        $this->Request(email: self::INVITED_EMAIL, action: InvitationAction::Decline);
        $this->ExpectSaved();
        $this->page->expects($this->once())->method('SetDeclined');

        $this->presenter->PageLoad();

        $this->assertContains(self::INVITED_EMAIL, $this->instance->RemovedInvitedGuests());
    }

    public function testRegisteredUserWhoWasNotInvitedIsNotAdded(): void
    {
        $this->userRepository->_UserByEmail[self::OTHER_EMAIL] = new FakeUser(self::USER_ID, self::OTHER_EMAIL);
        $this->Request(email: self::OTHER_EMAIL, action: InvitationAction::Accept);
        $this->ExpectNothingSaved();

        $this->presenter->PageLoad();

        $this->assertNotContains(self::USER_ID, $this->instance->Participants());
        $this->assertSame([self::INVITED_EMAIL], $this->instance->InvitedGuests());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function respondingActions(): array
    {
        return [
            'accept' => [InvitationAction::Accept],
            'decline' => [InvitationAction::Decline],
        ];
    }

    #[DataProvider('respondingActions')]
    public function testAddressThatWasNotInvitedChangesNothing(string $action): void
    {
        $this->Request(email: self::OTHER_EMAIL, action: $action);
        $this->ExpectNothingSaved();

        $this->presenter->PageLoad();

        $this->assertSame([], $this->instance->ParticipatingGuests());
        $this->assertSame([self::INVITED_EMAIL], $this->instance->InvitedGuests());
    }

    public function testUnknownActionChangesNothing(): void
    {
        $this->Request(email: self::INVITED_EMAIL, action: InvitationAction::Join);
        $this->ExpectNothingSaved();

        $this->presenter->PageLoad();

        $this->assertSame([self::INVITED_EMAIL], $this->instance->InvitedGuests());
    }

    public function testUnknownReferenceNumberIsReportedAsMissingInformation(): void
    {
        $this->Request(email: self::INVITED_EMAIL, action: InvitationAction::Accept, seriesFound: false);
        $this->ExpectNothingSaved();

        $this->presenter->PageLoad();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
     */
    public static function disablingSettings(): array
    {
        return [
            'guest participation off, accept' => [
                ConfigKeys::RESERVATION_ALLOW_GUEST_PARTICIPATION,
                'false',
                InvitationAction::Accept,
            ],
            'guest participation off, decline' => [
                ConfigKeys::RESERVATION_ALLOW_GUEST_PARTICIPATION,
                'false',
                InvitationAction::Decline,
            ],
            'participation prevented, accept' => [
                ConfigKeys::RESERVATION_PREVENT_PARTICIPATION,
                'true',
                InvitationAction::Accept,
            ],
            'participation prevented, decline' => [
                ConfigKeys::RESERVATION_PREVENT_PARTICIPATION,
                'true',
                InvitationAction::Decline,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $configDef
     */
    #[DataProvider('disablingSettings')]
    public function testInvitedGuestChangesNothingWhenGuestParticipationIsDisabled(
        array $configDef,
        string $value,
        string $action
    ): void {
        $this->fakeConfig->SetKey(configDef: $configDef, value: $value);
        $this->Request(email: self::INVITED_EMAIL, action: $action);
        $this->reservationRepository->expects($this->never())->method('LoadByReferenceNumber');
        $this->ExpectNothingSaved();

        $this->presenter->PageLoad();

        $this->assertSame([], $this->instance->ParticipatingGuests());
        $this->assertSame([self::INVITED_EMAIL], $this->instance->InvitedGuests());
    }

    private function Request(string $email, string $action, bool $seriesFound = true): void
    {
        $this->page->method('GetEmail')->willReturn($email);
        $this->page->method('GetInvitationAction')->willReturn($action);
        $this->page->method('GetInvitationReferenceNumber')->willReturn(self::REFERENCE_NUMBER);
        $this->page->expects($this->once())->method('DisplayParticipation');

        $this->reservationRepository->method('LoadByReferenceNumber')
            ->with($this->equalTo(self::REFERENCE_NUMBER))
            ->willReturn($seriesFound ? $this->series : null);
    }

    private function ExpectSaved(): void
    {
        $this->reservationRepository->expects($this->once())->method('Update')->with($this->identicalTo($this->series));
        $this->notification->expects($this->once())->method('NotifyGuest');
        $this->page->expects($this->never())->method('SetMissingInformation');
    }

    private function ExpectNothingSaved(): void
    {
        $this->reservationRepository->expects($this->never())->method('Update');
        $this->notification->expects($this->never())->method('NotifyGuest');
        $this->page->expects($this->once())->method('SetMissingInformation');
        $this->page->expects($this->never())->method('SetAccepted');
        $this->page->expects($this->never())->method('SetDeclined');
    }
}
