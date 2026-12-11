<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once(__DIR__ . '/DatabaseTestCase.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/ReservationHandler.php');
require_once(ROOT_DIR . 'Pages/Ajax/IReservationSaveResultsView.php');

class ReservationCreditDatabaseTest extends DatabaseTestCase
{
    private const string TIMEZONE = 'UTC';
    private const int SCHEDULE_ID = 1;
    private const string FIRST = '2099-03-02';
    private const string SECOND = '2099-03-09';
    private const string THIRD = '2099-03-16';

    private Database $database;
    private ReservationRepository $reservations;
    private BookableResource $resource;
    private UserSession $owner;
    private IScheduleLayout $layout;
    private ReservationHandler $handler;
    /** @var int[] */
    private array $userIds = [];
    private ?int $blackoutId = null;
    private ?int $resourceId = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->requireLoadedSchema();
        $this->database = $this->realDatabase();
        ServiceLocator::SetDatabase($this->database);
        $this->fakeConfig->SetKey(configDef: ConfigKeys::CREDITS_ENABLED, value: true);
        $this->reservations = new ReservationRepository();

        $this->resource = BookableResource::CreateNew(resourceName: 'Credit test resource', scheduleId: self::SCHEDULE_ID);
        $this->resourceId = (new ResourceRepository())->Add($this->resource);
        $this->resource->SetCreditsPerSlot(1);
        $this->owner = $this->createUser();

        $this->layout = $this->createStub(IScheduleLayout::class);
        $this->layout->method('Timezone')->willReturn(self::TIMEZONE);
        $this->layout->method('GetSlotCount')->willReturn(new SlotCount(offPeak: 1, peak: 0));
        $schedules = $this->createStub(IScheduleRepository::class);
        $schedules->method('GetLayout')->willReturn($this->layout);

        $conflicts = new ReservationConflictIdentifier(new ResourceAvailability(new ReservationViewRepository()));
        $this->handler = new ReservationHandler(
            persistenceService: new UpdateReservationPersistenceService($this->reservations),
            validationService: new ReservationValidationRuleProcessor([
                new ExistingResourceAvailabilityRule(conflictIdentifier: $conflicts, timezone: self::TIMEZONE),
                new CreditsRule(userRepository: new UserRepository(), user: $this->owner),
            ]),
            notificationService: $this->createStub(IReservationNotificationService::class),
            retryOptions: new ReservationRetryOptions(conflictIdentifier: $conflicts, scheduleRepository: $schedules)
        );
    }

    public function tearDown(): void
    {
        if ($this->blackoutId !== null) {
            $this->database->Execute(new AdHocCommand('DELETE FROM blackout_series WHERE blackout_series_id = ' . $this->blackoutId));
        }
        foreach ($this->userIds as $userId) {
            $this->database->Execute(new AdHocCommand('DELETE FROM credit_log WHERE user_id = ' . $userId));
            $this->database->Execute(new AdHocCommand('DELETE FROM users WHERE user_id = ' . $userId));
        }
        if ($this->resourceId !== null) {
            $this->database->Execute(new AdHocCommand('DELETE FROM resources WHERE resource_id = ' . $this->resourceId));
        }
        ServiceLocator::SetDatabase(new FakeDatabase());
        parent::tearDown();
    }

    /** @return array<string, array{string, float, float}> */
    public static function transferScopes(): array
    {
        return [
            'all instances' => [SeriesUpdateScope::FullSeries, 10.0, 8.0],
            'future instances' => [SeriesUpdateScope::FutureInstances, 9.0, 9.0],
        ];
    }

    #[DataProvider('transferScopes')]
    public function testTransferWithASkippedOccurrenceReconcilesBothOwners(string $scope, float $oldBalance, float $newBalance): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $newOwner = $this->createUser();
        $conflictOwner = $this->createUser();
        $this->book(owner: $conflictOwner, duration: $this->slot(day: self::THIRD, hour: 17), repeat: new RepeatNone());
        $edit = $this->edit(reference: $second, scope: $scope, hour: 17);
        $this->transferTo(series: $edit, owner: $newOwner);

        $this->assertTrue($this->handler->Handle(reservationSeries: $edit, view: $this->skipConflicts()));
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
        $expectedFirstOwner = $scope === SeriesUpdateScope::FullSeries ? $newOwner : $this->owner;
        $this->assertInstanceOwner(reference: $first, owner: $expectedFirstOwner);
        $this->assertInstanceOwner(reference: $second, owner: $newOwner);
        $remaining = $this->reservations->LoadByReferenceNumber($second);
        $this->assertBalance(owner: $this->owner, balance: $oldBalance, adjustments: $scope === SeriesUpdateScope::FullSeries ? 2 : 3);
        $this->assertBalance(owner: $newOwner, balance: $newBalance, adjustments: 1);
        $this->assertBalance(owner: $conflictOwner, balance: 9.0, adjustments: 1);

        $remaining->ApplyChangesTo(SeriesUpdateScope::FullSeries);
        $remaining->Delete($newOwner);
        $this->reservations->Delete($remaining);
        $this->assertBalance(owner: $newOwner, balance: 10.0, adjustments: 2);
        $this->assertBalance(owner: $this->owner, balance: $oldBalance, adjustments: $scope === SeriesUpdateScope::FullSeries ? 2 : 3);
    }

    public function testTransferValidationChecksTheNewOwnersFullDebit(): void
    {
        [, $second] = $this->bookWeekly();
        $newOwner = $this->createUser();
        $this->database->Execute(new AdjustUserCreditsCommand(
            userId: $newOwner->UserId,
            creditsToDeduct: 10,
            note: 'Spend available credits for the new owner'
        ));
        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FullSeries, hour: 16);
        $this->transferTo(series: $edit, owner: $newOwner);
        $this->owner->IsAdmin = false;
        $rule = new CreditsRule(userRepository: new UserRepository(), user: $this->owner);

        $this->assertFalse($rule->Validate(reservationSeries: $edit, retryParameters: [])->IsValid());
        $this->assertFalse($edit->RequiresSufficientCredits());

        $this->database->Execute(new AdjustUserCreditsCommand(
            userId: $this->owner->UserId,
            creditsToDeduct: 7,
            note: 'Spend remaining credits for the original owner'
        ));
        $this->database->Execute(new AdjustUserCreditsCommand(
            userId: $newOwner->UserId,
            creditsToDeduct: -3,
            note: 'Give the new owner enough credits for the transfer'
        ));
        $rule = new CreditsRule(userRepository: new UserRepository(), user: $this->owner);
        $this->assertTrue($rule->Validate(reservationSeries: $edit, retryParameters: [])->IsValid());
        $this->assertTrue($edit->RequiresSufficientCredits());

        $this->reservations->Update($edit);
        $this->assertBalance(owner: $this->owner, balance: 3.0, adjustments: 3);
        $this->assertBalance(owner: $newOwner, balance: 0.0, adjustments: 3);
    }

    public function testOwnerOnlyTransferAndCancellationRefundTheAccountThatPaid(): void
    {
        $series = $this->book(owner: $this->owner, duration: $this->slot(day: self::FIRST, hour: 12), repeat: new RepeatNone());
        $reference = $series->CurrentInstance()->ReferenceNumber();
        $newOwner = $this->createUser();
        $edit = $this->reservations->LoadByReferenceNumber($reference);
        $edit->ApplyChangesTo(SeriesUpdateScope::FullSeries);
        $this->transferTo(series: $edit, owner: $newOwner);
        $this->reservations->Update($edit);
        $this->assertBalance(owner: $this->owner, balance: 10.0, adjustments: 2);
        $this->assertBalance(owner: $newOwner, balance: 9.0, adjustments: 1);

        $remaining = $this->reservations->LoadByReferenceNumber($reference);
        $remaining->ApplyChangesTo(SeriesUpdateScope::FullSeries);
        $remaining->Delete($newOwner);
        $this->reservations->Delete($remaining);
        $this->assertBalance(owner: $newOwner, balance: 10.0, adjustments: 2);
    }

    public function testFailedTransferDebitRollsBackTheOriginalOwnersRefund(): void
    {
        [, $second] = $this->bookWeekly();
        $newOwner = $this->createUser();
        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FutureInstances, hour: 17);
        $this->transferTo(series: $edit, owner: $newOwner);
        $originalSeriesId = $edit->SeriesId();
        $database = new class ($this->database->Connection) extends Database {
            private int $adjustments = 0;

            public function Execute(ISqlCommand $command)
            {
                if ($command instanceof AdjustUserCreditsCommand && ++$this->adjustments === 2) {
                    throw new RuntimeException('Injected transfer debit failure');
                }
                parent::Execute($command);
            }
        };
        ServiceLocator::SetDatabase($database);
        try {
            $this->reservations->Update($edit);
            $this->fail('Expected the second ledger write to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Injected transfer debit failure', $exception->getMessage());
        } finally {
            ServiceLocator::SetDatabase($this->database);
        }

        $this->assertSame($originalSeriesId, $edit->SeriesId());
        $this->assertEquals($this->owner->UserId, $this->reservations->LoadByReferenceNumber($second)->UserId());
        $this->assertBalance(owner: $this->owner, balance: 7.0, adjustments: 1);
        $this->assertBalance(owner: $newOwner, balance: 10.0, adjustments: 0);
        $this->reservations->Update($edit);
        $this->assertEquals($newOwner->UserId, $this->reservations->LoadByReferenceNumber($second)->UserId());
        $this->assertBalance(owner: $this->owner, balance: 9.0, adjustments: 2);
        $this->assertBalance(owner: $newOwner, balance: 8.0, adjustments: 1);
    }

    public function testStaleTransferCannotRefundThePreviousOwnerAgain(): void
    {
        [$first] = $this->bookWeekly();
        $newOwner = $this->createUser();
        $otherOwner = $this->createUser();
        $edit = $this->reservations->LoadByReferenceNumber($first);
        $stale = $this->reservations->LoadByReferenceNumber($first);
        $edit->ApplyChangesTo(SeriesUpdateScope::FullSeries);
        $stale->ApplyChangesTo(SeriesUpdateScope::FullSeries);
        $this->transferTo(series: $edit, owner: $newOwner);
        $this->transferTo(series: $stale, owner: $otherOwner);

        $this->reservations->Update($edit);
        try {
            $this->reservations->Update($stale);
            $this->fail('Expected the stale ownership transfer to be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Reservation series changed', $exception->getMessage());
        }
        $this->assertEquals($newOwner->UserId, $this->reservations->LoadByReferenceNumber($first)->UserId());
        $this->assertBalance(owner: $this->owner, balance: 10.0, adjustments: 2);
        $this->assertBalance(owner: $newOwner, balance: 7.0, adjustments: 1);
        $this->assertBalance(owner: $otherOwner, balance: 10.0, adjustments: 0);
    }

    public function testFutureTransferFromFirstOccurrenceChargesTheNewOwner(): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $newOwner = $this->createUser();
        $edit = $this->reservations->LoadByReferenceNumber($first);
        $edit->ApplyChangesTo(SeriesUpdateScope::FutureInstances);
        $this->transferTo(series: $edit, owner: $newOwner);

        $this->reservations->Update($edit);
        foreach ([$first, $second, $third] as $reference) {
            $this->assertEquals($newOwner->UserId, $this->reservations->LoadByReferenceNumber($reference)->UserId());
        }
        $this->assertBalance(owner: $this->owner, balance: 10.0, adjustments: 2);
        $this->assertBalance(owner: $newOwner, balance: 7.0, adjustments: 1);
    }

    /** @return array<string, array{string, ?string}> */
    public static function updateCases(): array
    {
        return [
            'future instances, blackout' => [SeriesUpdateScope::FutureInstances, 'blackout'],
            'all instances, blackout' => [SeriesUpdateScope::FullSeries, 'blackout'],
            'future instances, another booking' => [SeriesUpdateScope::FutureInstances, 'booking'],
            'all instances, another booking' => [SeriesUpdateScope::FullSeries, 'booking'],
            'ordinary future update' => [SeriesUpdateScope::FutureInstances, null],
            'ordinary full update' => [SeriesUpdateScope::FullSeries, null],
        ];
    }

    #[DataProvider('updateCases')]
    public function testCreditBalanceAfterEditingWeeklyReservations(string $scope, ?string $conflict): void
    {
        $owner = $this->owner;
        [$first, $second, $third] = $this->bookWeekly();
        $this->assertBalance(owner: $owner, balance: 7.0, adjustments: 1);

        $other = null;
        $otherReference = null;
        if ($conflict !== null) {
            $other = $this->createUser();
            $blockedSlot = $this->slot(day: self::THIRD, hour: 17);
            if ($conflict === 'blackout') {
                $blackout = BlackoutSeries::Create(userId: $other->UserId, title: 'Test closure', blackoutDate: $blockedSlot);
                $blackout->AddResourceId($this->resourceId);
                $this->blackoutId = (new BlackoutRepository())->Add($blackout);
            } else {
                $otherReference = $this->book(owner: $other, duration: $blockedSlot, repeat: new RepeatNone())->CurrentInstance()->ReferenceNumber();
            }

            $view = $this->createMock(IReservationSaveResultsView::class);
            $view->expects($this->once())->method('SetCanBeRetried')->with(true);
            $this->assertFalse($this->handler->Handle(reservationSeries: $this->edit(reference: $second, scope: $scope, hour: 17), view: $view));
            $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16));
            $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 16));
            $this->assertSlot(reference: $third, slot: $this->slot(day: self::THIRD, hour: 16));
            $this->assertBalance(owner: $owner, balance: 7.0, adjustments: 1);
        }

        $retry = $this->createStub(IReservationSaveResultsView::class);
        $retry->method('GetRetryParameters')->willReturn($conflict === null
            ? []
            : [new ReservationRetryParameter(name: ReservationRetryParameter::$SKIP_CONFLICTS, value: true)]);
        // Load a second copy before saving to exercise a retry with stale instances.
        $staleEdit = $conflict !== null && $scope === SeriesUpdateScope::FutureInstances
            ? $this->edit(reference: $second, scope: $scope, hour: 17)
            : null;
        $this->assertTrue($this->handler->Handle(reservationSeries: $this->edit(reference: $second, scope: $scope, hour: 17), view: $retry));
        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: $scope === SeriesUpdateScope::FutureInstances ? 16 : 17));
        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 17));
        if ($conflict === null) {
            $this->assertSlot(reference: $third, slot: $this->slot(day: self::THIRD, hour: 17));
            $this->assertBalance(owner: $owner, balance: 7.0, adjustments: 1);
        } else {
            $this->assertNull($this->reservations->LoadByReferenceNumber($third));
            $this->assertBalance(owner: $owner, balance: 8.0, adjustments: 2);
            if ($otherReference !== null) {
                $this->assertSlot(reference: $otherReference, slot: $blockedSlot);
                $this->assertBalance(owner: $other, balance: 9.0, adjustments: 1);
            }
        }

        if ($staleEdit !== null) {
            $this->assertStaleEditRejected(edit: $staleEdit, retry: $retry);
        }

        $followUp = $this->edit(reference: $second, scope: $scope, hour: 18);
        $view = $this->createStub(IReservationSaveResultsView::class);
        $view->method('GetRetryParameters')->willReturn([]);
        $this->assertTrue($this->handler->Handle(reservationSeries: $followUp, view: $view));
        $this->assertBalance(owner: $owner, balance: $conflict === null ? 7.0 : 8.0, adjustments: $conflict === null ? 1 : 2);

        $remaining = $this->reservations->LoadByReferenceNumber($second);
        $remaining->ApplyChangesTo($scope);
        $remaining->Delete($owner);
        $this->reservations->Delete($remaining);
        $this->assertNull($this->reservations->LoadByReferenceNumber($second));
        $this->assertBalance(owner: $owner, balance: $scope === SeriesUpdateScope::FutureInstances ? 9.0 : 10.0, adjustments: $conflict === null ? 2 : 3);
    }

    public function testSkippingTheSelectedOccurrenceRefundsItOnce(): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $other = $this->createUser();
        $this->book(owner: $other, duration: $this->slot(day: self::SECOND, hour: 17), repeat: new RepeatNone());
        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FutureInstances, hour: 17);
        $stale = $this->edit(reference: $second, scope: SeriesUpdateScope::FutureInstances, hour: 17);
        $retry = $this->skipConflicts();

        $this->assertTrue($this->handler->Handle(reservationSeries: $edit, view: $retry));
        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16));
        $this->assertNull($this->reservations->LoadByReferenceNumber($second));
        $this->assertSlot(reference: $third, slot: $this->slot(day: self::THIRD, hour: 17));
        $this->assertBalance(owner: $this->owner, balance: 8.0, adjustments: 2);

        $this->assertStaleEditRejected(edit: $stale, retry: $retry);
    }

    public function testEditingFromAnEndedOccurrenceCanRefundALaterConflict(): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $other = $this->createUser();
        $this->book(owner: $other, duration: $this->slot(day: self::THIRD, hour: 17), repeat: new RepeatNone());
        Date::_SetNow(Date::Parse(dateString: '2099-03-03', timezone: self::TIMEZONE));
        $this->owner->IsAdmin = true;

        $edit = $this->edit(reference: $first, scope: SeriesUpdateScope::FutureInstances, hour: 17, day: self::FIRST);
        $this->assertTrue($this->handler->Handle(reservationSeries: $edit, view: $this->skipConflicts()));
        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 17), credits: 0);
        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 17));
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
        $this->assertBalance(owner: $this->owner, balance: 8.0, adjustments: 2);
    }

    public function testMovingAnEndedOccurrenceChargesItWhenALaterOccurrenceIsSkipped(): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $other = $this->createUser();
        $movedSecond = '2099-03-10';
        $movedThird = '2099-03-17';
        $this->book(owner: $other, duration: $this->slot(day: $movedThird, hour: 17), repeat: new RepeatNone());
        Date::_SetNow(Date::Parse(dateString: $movedSecond, timezone: self::TIMEZONE));
        $this->owner->IsAdmin = true;

        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FutureInstances, hour: 17, day: $movedSecond);
        $this->assertTrue($this->handler->Handle(reservationSeries: $edit, view: $this->skipConflicts()));

        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16), credits: 0);
        $this->assertSlot(reference: $second, slot: $this->slot(day: $movedSecond, hour: 17));
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
        $this->assertBalance(owner: $this->owner, balance: 7.0, adjustments: 3);
    }

    public function testStaleCreditReductionWithoutRemovalsCannotRefundASkippedOccurrence(): void
    {
        $this->resource->SetCreditsPerSlot(2);
        [$first, $second, $third] = $this->bookWeekly();
        $other = $this->createUser();
        $this->book(owner: $other, duration: $this->slot(day: self::THIRD, hour: 17), repeat: new RepeatNone());
        $this->resource->SetCreditsPerSlot(1);
        $stale = $this->edit(reference: $first, scope: SeriesUpdateScope::FullSeries, hour: 18, day: self::FIRST);
        $this->resource->SetCreditsPerSlot(2);
        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FutureInstances, hour: 17);
        $this->assertTrue($this->handler->Handle(reservationSeries: $edit, view: $this->skipConflicts()));
        $this->assertBalance(owner: $this->owner, balance: 6.0, adjustments: 2);

        $save = $this->createStub(IReservationSaveResultsView::class);
        $save->method('GetRetryParameters')->willReturn([]);
        $this->assertStaleEditRejected(edit: $stale, retry: $save, balance: 6.0);
        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16), credits: 2);
        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 17), credits: 2);
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
    }

    public function testCreditOnlyEditPersistsTheNewRefundAmount(): void
    {
        $this->resource->SetCreditsPerSlot(2);
        [$first, $second, $third] = $this->bookWeekly();
        $this->resource->SetCreditsPerSlot(1);
        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FullSeries, hour: 16);
        $this->reservations->Update($edit);
        $this->assertBalance(owner: $this->owner, balance: 7.0, adjustments: 2);
        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16));
        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 16));
        $this->assertSlot(reference: $third, slot: $this->slot(day: self::THIRD, hour: 16));

        $delete = $this->reservations->LoadByReferenceNumber($second);
        $delete->ApplyChangesTo(SeriesUpdateScope::FullSeries);
        $delete->Delete($this->owner);
        $this->reservations->Delete($delete);
        $this->assertBalance(owner: $this->owner, balance: 10.0, adjustments: 3);
    }

    public function testRepricingDoesNotHideAConflictWithTheRetainedBooking(): void
    {
        $duration = DateRange::Create(
            beginString: self::FIRST . ' 16:00',
            endString: '2099-03-03 17:00',
            timezoneString: self::TIMEZONE
        );
        $booked = $this->book(owner: $this->owner, duration: $duration, repeat: new RepeatNone());
        $reference = $booked->CurrentInstance()->ReferenceNumber();
        $this->resource->SetCreditsPerSlot(2);
        $edit = $this->reservations->LoadByReferenceNumber($reference);
        $edit->ApplyChangesTo(SeriesUpdateScope::FullSeries);
        $edit->Update(
            userId: $this->owner->UserId,
            resource: $this->resource,
            title: $edit->Title(),
            description: $edit->Description(),
            updatedBy: $this->owner
        );
        $edit->Repeats(new RepeatDaily(interval: 1, terminationDate: $duration->GetEnd()));
        $edit->CalculateCredits($this->layout);

        $view = $this->createStub(IReservationSaveResultsView::class);
        $view->method('GetRetryParameters')->willReturn([]);
        $this->assertFalse($this->handler->Handle(reservationSeries: $edit, view: $view));
        $this->assertSlot(reference: $reference, slot: $duration, credits: 2);
        $this->assertBalance(owner: $this->owner, balance: 8.0, adjustments: 1);
    }

    public function testRepricedSeriesCanAddANewOccurrenceWithAParticipant(): void
    {
        $booked = $this->book(owner: $this->owner, duration: $this->slot(day: self::SECOND, hour: 16), repeat: new RepeatNone());
        $participant = $this->createUser();
        $reference = $booked->CurrentInstance()->ReferenceNumber();
        $nextDay = '2099-03-10';
        $this->resource->SetCreditsPerSlot(2);
        $edit = $this->edit(reference: $reference, scope: SeriesUpdateScope::FullSeries, hour: 16);
        $edit->Repeats(new RepeatDaily(interval: 1, terminationDate: Date::Parse(dateString: $nextDay, timezone: self::TIMEZONE)));
        $edit->ChangeParticipants([$participant->UserId]);
        $edit->CalculateCredits($this->layout);
        [, $newInstance] = array_values($edit->SortedInstances());

        $this->reservations->Update($edit);

        $newReference = $newInstance->ReferenceNumber();
        $this->assertSlot(reference: $reference, slot: $this->slot(day: self::SECOND, hour: 16), credits: 2);
        $this->assertSlot(reference: $newReference, slot: $this->slot(day: $nextDay, hour: 16), credits: 2);
        $saved = $this->reservations->LoadByReferenceNumber($newReference);
        $this->assertEquals([$participant->UserId], $saved->CurrentInstance()->Participants());
        $this->assertBalance(owner: $this->owner, balance: 6.0, adjustments: 2);
    }

    public function testCreditOnlyEditStillChargesAnOccurrenceThatStartsDuringTheLockWait(): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::RESERVATION_START_TIME_CONSTRAINT, value: ReservationStartTimeConstraint::FUTURE);
        [, $second, $third] = $this->bookWeekly();
        Date::_SetNow(Date::Parse(dateString: self::SECOND . ' 15:59:59', timezone: self::TIMEZONE));
        $this->resource->SetCreditsPerSlot(2);
        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FullSeries, hour: 16);
        $start = $this->slot(day: self::SECOND, hour: 16)->GetBegin();

        ServiceLocator::SetDatabase($this->databaseAdvancingClockOnOwnerLock($start->AddMinutes(1)));
        try {
            $this->reservations->Update($edit);
        } finally {
            ServiceLocator::SetDatabase($this->database);
        }

        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 16), credits: 2);
        $this->assertSlot(reference: $third, slot: $this->slot(day: self::THIRD, hour: 16), credits: 2);
        $this->assertBalance(owner: $this->owner, balance: 5.0, adjustments: 2);
    }

    public function testUnchangedBookingEndingDuringTheWriteKeepsItsCharge(): void
    {
        [, $second, $third] = $this->bookWeekly();
        $end = $this->slot(day: self::SECOND, hour: 16)->GetEnd();
        Date::_SetNow(Date::Parse(dateString: self::SECOND . ' 16:59:59', timezone: self::TIMEZONE));
        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FutureInstances, hour: 16);
        $database = new class (connection: $this->database->Connection, end: $end) extends Database {
            public function __construct(IDbConnection $connection, private readonly Date $end)
            {
                parent::__construct($connection);
            }

            public function ExecuteInsert(ISqlCommand $command)
            {
                $id = parent::ExecuteInsert($command);
                if ($command instanceof AddReservationSeriesCommand) {
                    Date::_SetNow($this->end);
                }
                return $id;
            }
        };
        ServiceLocator::SetDatabase($database);
        try {
            $this->reservations->Update($edit);
        } finally {
            ServiceLocator::SetDatabase($this->database);
        }

        $this->assertEquals(1, $this->reservations->LoadByReferenceNumber($second)->CurrentInstance()->GetStoredCreditsConsumed());
        $this->assertSlot(reference: $third, slot: $this->slot(day: self::THIRD, hour: 16));
        $this->assertBalance(owner: $this->owner, balance: 7.0, adjustments: 1);
    }

    /** @return array<string, array{bool}> */
    public static function expiryBeforeSave(): array
    {
        return ['before validation' => [false], 'during the lock wait' => [true]];
    }

    #[DataProvider('expiryBeforeSave')]
    public function testCannotReuseSpentCreditsWhenMovingABooking(bool $duringLockWait): void
    {
        $this->fakeConfig->SetKey(configDef: ConfigKeys::RESERVATION_START_TIME_CONSTRAINT, value: ReservationStartTimeConstraint::NONE);
        $booked = $this->book(owner: $this->owner, duration: $this->slot(day: self::SECOND, hour: 16), repeat: new RepeatNone());
        $reference = $booked->CurrentInstance()->ReferenceNumber();
        $this->database->Execute(new AdjustUserCreditsCommand(userId: $this->owner->UserId, creditsToDeduct: 9, note: 'Spend remaining credits'));
        $end = $this->slot(day: self::SECOND, hour: 16)->GetEnd();
        $now = $duringLockWait ? Date::Parse(dateString: self::SECOND . ' 16:59:59', timezone: self::TIMEZONE) : $end;
        Date::_SetNow($now);
        $edit = $this->edit(reference: $reference, scope: SeriesUpdateScope::ThisInstance, hour: 16, day: self::THIRD);
        $view = $this->createMock(IReservationSaveResultsView::class);
        $view->expects($this->once())->method('SetErrors')->with($this->callback(
            static fn (array $errors): bool => str_contains(haystack: $errors[0], needle: 'CreditsRule')
        ));
        if ($duringLockWait) {
            ServiceLocator::SetDatabase($this->databaseAdvancingClockOnOwnerLock($end));
        }
        try {
            $this->assertFalse($this->handler->Handle(reservationSeries: $edit, view: $view));
        } finally {
            ServiceLocator::SetDatabase($this->database);
        }
        $this->assertSlot(reference: $reference, slot: $this->slot(day: self::SECOND, hour: 16), credits: 0);
        $this->assertBalance(owner: $this->owner, balance: 0.0, adjustments: 2);
    }

    /** @return array<string, array{string, string}> */
    public static function crossScopeSaves(): array
    {
        return [
            'future instances then all instances' => [SeriesUpdateScope::FutureInstances, SeriesUpdateScope::FullSeries],
            'all instances then future instances' => [SeriesUpdateScope::FullSeries, SeriesUpdateScope::FutureInstances],
        ];
    }

    #[DataProvider('crossScopeSaves')]
    public function testStaleEditsAcrossScopesCannotRefundTheSameBooking(string $firstScope, string $staleScope): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $other = $this->createUser();
        $this->book(owner: $other, duration: $this->slot(day: self::THIRD, hour: 17), repeat: new RepeatNone());
        $stale = $this->edit(reference: $second, scope: $staleScope, hour: 17);
        $edit = $this->edit(reference: $second, scope: $firstScope, hour: 17);
        $retry = $this->skipConflicts();

        $this->assertTrue($this->handler->Handle(reservationSeries: $edit, view: $retry));
        $this->assertBalance(owner: $this->owner, balance: 8.0, adjustments: 2);
        $this->assertStaleEditRejected(edit: $stale, retry: $retry);
        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: $firstScope === SeriesUpdateScope::FullSeries ? 17 : 16));
        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 17));
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
    }

    /** @return array<string, array{string, string, float, int}> */
    public static function movedConflictDates(): array
    {
        return [
            'paid future booked slot moved into the past' => ['2099-03-08', self::FIRST, 8.0, 2],
            'ended booked slot moved into the future' => ['2099-03-10', self::THIRD, 7.0, 1],
        ];
    }

    #[DataProvider('movedConflictDates')]
    public function testSkippedBookingUsesItsSavedEndDateForRefundEligibility(string $now, string $proposedDay, float $balance, int $adjustments): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $other = $this->createUser();
        $this->book(owner: $other, duration: $this->slot(day: $proposedDay, hour: 17), repeat: new RepeatNone());
        Date::_SetNow(Date::Parse(dateString: $now, timezone: self::TIMEZONE));
        $this->owner->IsAdmin = true;

        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FutureInstances, hour: 17, day: $proposedDay);
        $this->assertTrue($this->handler->Handle(reservationSeries: $edit, view: $this->skipConflicts()));
        $this->assertNull($this->reservations->LoadByReferenceNumber($second));
        $this->assertNotNull($this->reservations->LoadByReferenceNumber($first));
        $this->assertNotNull($this->reservations->LoadByReferenceNumber($third));
        $this->assertBalance(owner: $this->owner, balance: $balance, adjustments: $adjustments);
    }

    /** @return array<string, array{string}> */
    public static function cancellationScopes(): array
    {
        return [
            'single occurrence' => [SeriesUpdateScope::ThisInstance],
            'whole series' => [SeriesUpdateScope::FullSeries],
        ];
    }

    #[DataProvider('cancellationScopes')]
    public function testCancellationRefundUsesTheTimeAfterAcquiringTheOwnerLock(string $scope): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $this->owner->IsAdmin = true;
        $end = $this->slot(day: self::SECOND, hour: 16)->GetEnd();
        Date::_SetNow(Date::Parse(dateString: self::SECOND . ' 16:59:59', timezone: self::TIMEZONE));
        $cancellation = $this->reservations->LoadByReferenceNumber($second);
        $cancellation->ApplyChangesTo($scope);
        $cancellation->Delete($this->owner);

        ServiceLocator::SetDatabase($this->databaseAdvancingClockOnOwnerLock($end));
        try {
            $this->reservations->Delete($cancellation);
        } finally {
            ServiceLocator::SetDatabase($this->database);
        }

        $this->assertNull($this->reservations->LoadByReferenceNumber($second));
        if ($scope === SeriesUpdateScope::FullSeries) {
            $this->assertNull($this->reservations->LoadByReferenceNumber($first));
            $this->assertNull($this->reservations->LoadByReferenceNumber($third));
            $this->assertBalance(owner: $this->owner, balance: 8.0, adjustments: 2);
        } else {
            $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16), credits: 0);
            $this->assertSlot(reference: $third, slot: $this->slot(day: self::THIRD, hour: 16));
            $this->assertBalance(owner: $this->owner, balance: 7.0, adjustments: 1);
        }
    }

    #[DataProvider('cancellationScopes')]
    public function testStaleCancellationDoesNotRefundASkippedOccurrenceAgain(string $scope): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $other = $this->createUser();
        $this->book(owner: $other, duration: $this->slot(day: self::THIRD, hour: 17), repeat: new RepeatNone());
        $cancellation = $this->reservations->LoadByReferenceNumber($third);
        $cancellation->ApplyChangesTo($scope);
        $cancellation->Delete($this->owner);

        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FutureInstances, hour: 17);
        $this->assertTrue($this->handler->Handle(reservationSeries: $edit, view: $this->skipConflicts()));

        $error = null;
        try {
            $this->reservations->Delete($cancellation);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
        $this->assertBalance(owner: $this->owner, balance: 8.0, adjustments: 2);
        $this->assertNotNull($error, 'Expected the stale cancellation to be rejected');
        $this->assertStringContainsString('Reservation series changed', $error);
        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16));
        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 17));
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
    }

    #[DataProvider('cancellationScopes')]
    public function testStaleEditDoesNotRefundACancelledOccurrenceAgain(string $scope): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $other = $this->createUser();
        $this->book(owner: $other, duration: $this->slot(day: self::THIRD, hour: 17), repeat: new RepeatNone());
        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FutureInstances, hour: 17);
        $cancellation = $this->reservations->LoadByReferenceNumber($third);
        $cancellation->ApplyChangesTo($scope);
        $cancellation->Delete($this->owner);
        $this->reservations->Delete($cancellation);

        $wholeSeries = $scope === SeriesUpdateScope::FullSeries;
        $this->assertStaleEditRejected(edit: $edit, retry: $this->skipConflicts(), balance: $wholeSeries ? 10.0 : 8.0);
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
        if ($wholeSeries) {
            $this->assertNull($this->reservations->LoadByReferenceNumber($first));
            $this->assertNull($this->reservations->LoadByReferenceNumber($second));
        } else {
            $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16));
            $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 16));
        }
    }

    #[DataProvider('cancellationScopes')]
    public function testRefundFailureRollsBackCancellationAndAllowsRetry(string $scope): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $cancellation = $this->reservations->LoadByReferenceNumber($third);
        $cancellation->ApplyChangesTo($scope);
        $cancellation->Delete($this->owner);

        $this->useOversizedCreditNote('ReservationDeletedLog');
        $error = null;
        try {
            $this->reservations->Delete($cancellation);
        } catch (Exception $exception) {
            $error = $exception->getMessage();
        } finally {
            Resources::SetInstance($this->fakeResources);
        }

        $this->assertNotNull($error, 'Expected the oversized credit note to fail');
        $this->assertStringContainsString('credit_note', $error);
        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16));
        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 16));
        $this->assertSlot(reference: $third, slot: $this->slot(day: self::THIRD, hour: 16));
        $this->assertBalance(owner: $this->owner, balance: 7.0, adjustments: 1);

        $this->reservations->Delete($cancellation);
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
        $wholeSeries = $scope === SeriesUpdateScope::FullSeries;
        if ($wholeSeries) {
            $this->assertNull($this->reservations->LoadByReferenceNumber($first));
            $this->assertNull($this->reservations->LoadByReferenceNumber($second));
        } else {
            $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16));
            $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 16));
        }

        $error = null;
        try {
            $this->reservations->Delete($cancellation);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
        $this->assertNotNull($error, 'Expected the repeated cancellation to be rejected');
        $this->assertStringContainsString('Reservation series changed', $error);
        $this->assertBalance(owner: $this->owner, balance: $wholeSeries ? 10.0 : 8.0, adjustments: 2);
    }

    /** @return array<string, array{string, string}> */
    public static function ledgerFailures(): array
    {
        return [
            'failed future-instances charge' => [SeriesUpdateScope::FutureInstances, 'ReservationCreatedLog'],
            'failed future-instances refund' => [SeriesUpdateScope::FutureInstances, 'ReservationUpdatedLog'],
            'failed all-instances adjustment' => [SeriesUpdateScope::FullSeries, 'ReservationUpdatedLog'],
        ];
    }

    #[DataProvider('ledgerFailures')]
    public function testLedgerFailureLeavesTheSeriesReadyForRetry(string $scope, string $failedCreditNote): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $other = $this->createUser();
        $this->book(owner: $other, duration: $this->slot(day: self::THIRD, hour: 17), repeat: new RepeatNone());
        $this->resource->SetCreditsPerSlot(2);
        $retry = $this->skipConflicts();
        $fileSystem = new FakeFileSystem();
        ServiceLocator::SetFileSystem($fileSystem);
        $edit = $this->edit(reference: $second, scope: $scope, hour: 17);
        $attachment = ReservationAttachment::Create(
            fileName: 'review.txt',
            fileType: 'text/plain',
            fileSize: 4,
            fileContent: 'test',
            fileExtension: 'txt',
            seriesId: $edit->SeriesId()
        );
        $edit->AddAttachment($attachment);
        $this->useOversizedCreditNote($failedCreditNote);
        try {
            $this->handler->Handle(reservationSeries: $edit, view: $retry);
            $this->fail('Expected the oversized credit note to fail');
        } catch (Exception $exception) {
            $this->assertStringContainsString('credit_note', $exception->getMessage());
        } finally {
            Resources::SetInstance($this->fakeResources);
        }

        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16));
        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 16));
        $this->assertSlot(reference: $third, slot: $this->slot(day: self::THIRD, hour: 16));
        $this->assertBalance(owner: $this->owner, balance: 7.0, adjustments: 1);
        $this->assertNull($fileSystem->_AddedFileName);

        $retryEdit = $this->edit(reference: $second, scope: $scope, hour: 17);
        $retryEdit->AddAttachment($attachment);
        $this->assertTrue($this->handler->Handle(reservationSeries: $retryEdit, view: $retry));
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 17), credits: 2);
        if ($scope === SeriesUpdateScope::FullSeries) {
            $this->assertBalance(owner: $this->owner, balance: 6.0, adjustments: 2);
        } else {
            $this->assertBalance(owner: $this->owner, balance: 7.0, adjustments: 3);
        }
        $this->assertSame('test', $fileSystem->_AddedFileContents);
    }

    public function testAllInstancesRemovalFailureRollsBackTheCreditRefund(): void
    {
        [$first, $second, $third] = $this->bookWeekly();
        $other = $this->createUser();
        $this->book(owner: $other, duration: $this->slot(day: self::THIRD, hour: 17), repeat: new RepeatNone());
        $edit = $this->edit(reference: $second, scope: SeriesUpdateScope::FullSeries, hour: 17);
        $retry = $this->skipConflicts();

        $failingDatabase = new class ($this->database->Connection) extends Database {
            public bool $wroteCreditAdjustment = false;

            public function Execute(ISqlCommand $command)
            {
                parent::Execute($command);
                if ($command instanceof AdjustUserCreditsCommand) {
                    $this->wroteCreditAdjustment = true;
                }
            }

            public function ExecuteAffectedRows(ISqlCommand $command): int
            {
                $affected = parent::ExecuteAffectedRows($command);
                if ($command instanceof RemoveReservationByIdCommand && $affected === 1) {
                    throw new RuntimeException('Injected failure after removing an occurrence.');
                }
                return $affected;
            }
        };
        ServiceLocator::SetDatabase($failingDatabase);
        $error = null;
        try {
            $this->handler->Handle(reservationSeries: $edit, view: $retry);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        } finally {
            ServiceLocator::SetDatabase($this->database);
        }

        $this->assertTrue($failingDatabase->wroteCreditAdjustment);
        $this->assertSame('Injected failure after removing an occurrence.', $error);
        $this->assertSlot(reference: $first, slot: $this->slot(day: self::FIRST, hour: 16));
        $this->assertSlot(reference: $second, slot: $this->slot(day: self::SECOND, hour: 16));
        $this->assertSlot(reference: $third, slot: $this->slot(day: self::THIRD, hour: 16));
        $this->assertBalance(owner: $this->owner, balance: 7.0, adjustments: 1);

        $freshEdit = $this->edit(reference: $second, scope: SeriesUpdateScope::FullSeries, hour: 17);
        $this->assertTrue($this->handler->Handle(reservationSeries: $freshEdit, view: $retry));
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
        $this->assertBalance(owner: $this->owner, balance: 8.0, adjustments: 2);
    }

    /** @return array<string, array{string, bool}> */
    public static function transactionalRefunds(): array
    {
        return [
            'cancel one booking' => [SeriesUpdateScope::ThisInstance, true],
            'cancel the whole series' => [SeriesUpdateScope::FullSeries, true],
            'skip a future conflict' => [SeriesUpdateScope::FutureInstances, false],
            'skip a conflict with all instances' => [SeriesUpdateScope::FullSeries, false],
        ];
    }

    #[DataProvider('transactionalRefunds')]
    public function testCreditOwnerIsLockedBeforeReservationRows(string $scope, bool $cancel): void
    {
        [, $second, $third] = $this->bookWeekly();
        if (!$cancel) {
            $other = $this->createUser();
            $this->book(owner: $other, duration: $this->slot(day: self::THIRD, hour: 17), repeat: new RepeatNone());
        }

        $database = new class (
            connection: $this->database->Connection,
            observer: $this->realDatabase(),
            ownerId: (int)$this->owner->UserId
        ) extends Database {
            public ?int $unlockedOwnerRows = null;

            public function __construct(IDbConnection $connection, private readonly Database $observer, private readonly int $ownerId)
            {
                parent::__construct($connection);
            }

            public function Query(ISqlCommand $command)
            {
                if ($command instanceof LockReservationInstancesCommand) {
                    $this->observer->Transaction(function (): void {
                        $reader = $this->observer->Query(new AdHocCommand(
                            "SELECT user_id FROM users WHERE user_id = {$this->ownerId} FOR UPDATE SKIP LOCKED"
                        ));
                        $this->unlockedOwnerRows = $reader->NumRows();
                        $reader->Free();
                    });
                }
                return parent::Query($command);
            }
        };

        ServiceLocator::SetDatabase($database);
        try {
            if ($cancel) {
                $series = $this->reservations->LoadByReferenceNumber($third);
                $series->ApplyChangesTo($scope);
                $series->Delete($this->owner);
                $this->reservations->Delete($series);
            } else {
                $series = $this->edit(reference: $second, scope: $scope, hour: 17);
                $this->assertTrue($this->handler->Handle(reservationSeries: $series, view: $this->skipConflicts()));
            }
        } finally {
            ServiceLocator::SetDatabase($this->database);
        }

        $this->assertSame(0, $database->unlockedOwnerRows, 'The other connection must skip the locked credit owner');
        $this->assertNull($this->reservations->LoadByReferenceNumber($third));
        $this->assertBalance(
            owner: $this->owner,
            balance: $cancel && $scope === SeriesUpdateScope::FullSeries ? 10.0 : 8.0,
            adjustments: 2
        );
    }

    private function databaseAdvancingClockOnOwnerLock(Date $now): Database
    {
        return new class (connection: $this->database->Connection, now: $now) extends Database {
            public function __construct(IDbConnection $connection, private readonly Date $now)
            {
                parent::__construct($connection);
            }

            public function Query(ISqlCommand $command)
            {
                $reader = parent::Query($command);
                if ($command instanceof LockCreditOwnersCommand) {
                    Date::_SetNow($this->now);
                }
                return $reader;
            }
        };
    }

    private function useOversizedCreditNote(string $failedCreditNote): void
    {
        Resources::SetInstance(new class ($failedCreditNote) extends FakeResources {
            public function __construct(private readonly string $failedCreditNote)
            {
                parent::__construct();
            }

            /**
             * @param string|null $key
             * @param array<array-key, mixed>|string $args
             */
            public function GetString($key, $args = []): string
            {
                return $key === $this->failedCreditNote ? str_repeat(string: 'x', times: 1001) : parent::GetString(key: $key, args: $args);
            }
        });
    }

    /** @return list<string> */
    private function bookWeekly(): array
    {
        $repeat = new RepeatWeekly(
            interval: 1,
            terminationDate: Date::Parse(dateString: self::THIRD, timezone: self::TIMEZONE)->AddDays(1),
            daysOfWeek: []
        );
        $series = $this->book(owner: $this->owner, duration: $this->slot(day: self::FIRST, hour: 16), repeat: $repeat);
        return array_map(
            callback: static fn (Reservation $instance) => $instance->ReferenceNumber(),
            array: array_values($series->SortedInstances())
        );
    }

    private function skipConflicts(): IReservationSaveResultsView
    {
        $view = $this->createStub(IReservationSaveResultsView::class);
        $view->method('GetRetryParameters')->willReturn([new ReservationRetryParameter(name: ReservationRetryParameter::$SKIP_CONFLICTS, value: true)]);
        return $view;
    }

    private function assertStaleEditRejected(ExistingReservationSeries $edit, IReservationSaveResultsView $retry, float $balance = 8.0): void
    {
        $error = null;
        try {
            $this->handler->Handle(reservationSeries: $edit, view: $retry);
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
        $this->assertBalance(owner: $this->owner, balance: $balance, adjustments: 2);
        $this->assertNotNull($error, 'Expected the stale series edit to be rejected');
        $this->assertStringContainsString('Reservation series changed', $error);
    }

    private function createUser(): UserSession
    {
        $id = $this->database->ExecuteInsert(new AdHocCommand(
            "INSERT INTO users (email, password, salt, timezone, language, date_created, status_id, credit_count)
             VALUES ('credit-test@example.invalid', '', '', 'UTC', 'en_us', NOW(), 1, 10)"
        ));
        $this->userIds[] = $id;
        $session = new UserSession($id);
        $session->Timezone = self::TIMEZONE;
        return $session;
    }

    private function book(UserSession $owner, DateRange $duration, IRepeatOptions $repeat): ReservationSeries
    {
        $series = ReservationSeries::Create(
            userId: $owner->UserId,
            resource: $this->resource,
            title: 'Credit test reservation',
            description: '',
            reservationDate: $duration,
            repeatOptions: $repeat,
            bookedBy: $owner
        );
        $series->CalculateCredits($this->layout);
        $this->reservations->Add($series);
        return $series;
    }

    private function edit(string $reference, string $scope, int $hour, string $day = self::SECOND): ExistingReservationSeries
    {
        $series = $this->reservations->LoadByReferenceNumber($reference);
        $series->ApplyChangesTo($scope);
        $series->Update(
            userId: $this->owner->UserId,
            resource: $this->resource,
            title: $series->Title(),
            description: $series->Description(),
            updatedBy: $this->owner
        );
        $series->UpdateDuration($this->slot(day: $day, hour: $hour));
        $series->CalculateCredits($this->layout);
        return $series;
    }

    private function transferTo(ExistingReservationSeries $series, UserSession $owner): void
    {
        $this->owner->IsAdmin = true;
        $series->Update(
            userId: $owner->UserId,
            resource: $this->resource,
            title: $series->Title(),
            description: $series->Description(),
            updatedBy: $this->owner
        );
        $series->CalculateCredits($this->layout);
    }

    private function slot(string $day, int $hour): DateRange
    {
        return DateRange::Create(beginString: "$day $hour:00", endString: "$day " . ($hour + 1) . ':00', timezoneString: self::TIMEZONE);
    }

    private function assertSlot(string $reference, DateRange $slot, int $credits = 1): void
    {
        $instance = $this->reservations->LoadByReferenceNumber($reference)?->CurrentInstance();
        $this->assertNotNull($instance);
        $this->assertTrue($slot->Equals($instance->Duration()));
        $this->assertEquals($credits, $instance->GetCreditsConsumed());
    }

    private function assertInstanceOwner(string $reference, UserSession $owner): void
    {
        $series = $this->reservations->LoadByReferenceNumber($reference);
        $this->assertNotNull($series);
        $this->assertEquals($owner->UserId, $series->UserId());
        $instanceId = (int)$series->CurrentInstance()->ReservationId();
        $owners = $this->database->Query(new AdHocCommand(
            'SELECT user_id FROM reservation_users WHERE reservation_instance_id = ' . $instanceId
            . ' AND reservation_user_level = ' . ReservationUserLevel::OWNER
        ));
        $this->assertSame(1, $owners->NumRows());
        $this->assertEquals($owner->UserId, $owners->GetRow()['user_id']);
    }

    private function assertBalance(UserSession $owner, float $balance, int $adjustments): void
    {
        $userId = (int)$owner->UserId;
        $user = $this->database->Query(new AdHocCommand('SELECT credit_count FROM users WHERE user_id = ' . $userId))->GetRow();
        $log = $this->database->Query(new AdHocCommand(
            'SELECT COUNT(*) AS adjustments, SUM(credit_count - original_credit_count) AS change_total
             FROM credit_log WHERE user_id = ' . $userId
        ))->GetRow();
        $this->assertSame($balance, (float)$user['credit_count']);
        $this->assertSame($adjustments, (int)$log['adjustments']);
        $this->assertSame($balance - 10, (float)$log['change_total']);
    }
}
