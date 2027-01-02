<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/Validation/namespace.php');

class AccessoryAvailabilityRuleTest extends TestBase
{
    public IReservationViewRepository&\PHPUnit\Framework\MockObject\Stub $reservationRepository;

    public IAccessoryRepository&\PHPUnit\Framework\MockObject\Stub $accessoryRepository;

    /**
     * @var AccessoryAvailabilityRule
     */
    public $rule;

    public function setUp(): void
    {
        parent::setup();

        $this->reservationRepository = $this->createStub('IReservationViewRepository');
        $this->accessoryRepository = $this->createStub('IAccessoryRepository');

        $this->rule = $this->createRule();
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    private function createRule(
        ?IReservationViewRepository $reservationRepository = null,
        ?IAccessoryRepository $accessoryRepository = null
    ): AccessoryAvailabilityRule {
        return new AccessoryAvailabilityRule(
            reservationRepository: $reservationRepository ?? $this->reservationRepository,
            accessoryRepository: $accessoryRepository ?? $this->accessoryRepository,
            timezone: 'UTC'
        );
    }

    public function testRuleIsInvalidIfBookedAccessoryDoesNotExist(): void
    {
        $reservation = new TestReservationSeries();
        $reservation->WithAccessory(new ReservationAccessory(999, 1));

        $accessoryRepository = $this->createMock(IAccessoryRepository::class);
        $accessoryRepository->expects($this->once())
            ->method('LoadById')
            ->with($this->equalTo(999))
            ->willReturn(null);
        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $reservationRepository->expects($this->never())->method('GetAccessoriesWithin');

        $rule = $this->createRule(
            reservationRepository: $reservationRepository,
            accessoryRepository: $accessoryRepository
        );
        $result = $rule->Validate(reservationSeries: $reservation, retryParameters: null);

        $this->assertFalse($result->IsValid());
        $this->assertSame('AccessoryNotFoundErrorMessage', $result->ErrorMessage());
    }

    public function testRuleIsValidIfTotalQuantityReservedIsLessThanQuantityAvailable()
    {
        $accessory1 = new ReservationAccessory(1, 5);
        $accessory2 = new ReservationAccessory(2, 5);

        $quantityAvailable = 8;

        $startDate = Date::Parse('2010-04-04', 'UTC');
        $endDate = Date::Parse('2010-04-05', 'UTC');

        $startDate1 = Date::Parse('2010-04-06', 'UTC');
        $endDate1 = Date::Parse('2010-04-07', 'UTC');

        $reservation = new TestReservationSeries();
        $reservation->WithAccessory($accessory1);
        $reservation->WithAccessory($accessory2);

        $dr1 = new DateRange($startDate, $endDate);
        $dr2 = new DateRange($startDate1, $endDate1);
        $reservation->WithDuration($dr1);
        $reservation->WithInstanceOn($dr2);

        $accessoryReservation = new AccessoryReservation(
            referenceNumber: '2',
            startDate: $startDate,
            endDate: $endDate,
            accessoryId: $accessory1->AccessoryId,
            quantityReserved: 3
        );
        $accessoryReservationForOtherResource = new AccessoryReservation(
            referenceNumber: '2',
            startDate: $startDate,
            endDate: $endDate,
            accessoryId: $accessory1->AccessoryId,
            quantityReserved: 3
        );

        $accessoryRepository = $this->createMock(IAccessoryRepository::class);
        $accessoryRepository->expects($this->exactly(2))
            ->method('LoadById')
            ->willReturnMap([
                [$accessory1->AccessoryId, new Accessory($accessory1->AccessoryId, 'name1', $quantityAvailable)],
                [$accessory2->AccessoryId, new Accessory($accessory2->AccessoryId, 'name2', $quantityAvailable)]
            ]);

        /** @var DateRange[] $queriedRanges */
        $queriedRanges = [];

        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $reservationRepository->expects($this->exactly(2))
            ->method('GetAccessoriesWithin')
            ->willReturnCallback(
                // The rule builds its own DateRange, which a return map would never match.
                function (DateRange $range) use (&$queriedRanges, $dr1, $accessoryReservation, $accessoryReservationForOtherResource): array {
                    $queriedRanges[] = $range;

                    return $range->Equals($dr1)
                        ? [$accessoryReservation, $accessoryReservationForOtherResource]
                        : [];
                }
            );

        $rule = $this->createRule(
            reservationRepository: $reservationRepository,
            accessoryRepository: $accessoryRepository
        );
        $result = $rule->Validate(reservationSeries: $reservation, retryParameters: null);

        $this->assertTrue($result->IsValid());
        $this->assertCount(2, $queriedRanges);
        $this->assertTrue($queriedRanges[0]->Equals($dr1), 'the first instance is queried first');
        $this->assertTrue($queriedRanges[1]->Equals($dr2), 'the second instance is queried second');
    }

    public function testGetsConflictingReservationTimes()
    {
        $accessory1 = new ReservationAccessory(1, 5);
        $quantityAvailable = 8;

        $startDate = Date::Parse('2010-04-04', 'UTC');
        $endDate = Date::Parse('2010-04-05', 'UTC');

        $reservation = new TestReservationSeries();
        $reservation->WithAccessory($accessory1);
        $dr1 = new DateRange($startDate, $endDate);
        $reservation->WithDuration($dr1);

        $lowerQuantity1 = new AccessoryReservation(
            referenceNumber: '2',
            startDate: $startDate,
            endDate: $endDate,
            accessoryId: $accessory1->AccessoryId,
            quantityReserved: 2
        );
        $lowerQuantity2 = new AccessoryReservation(
            referenceNumber: '3',
            startDate: $startDate,
            endDate: $endDate,
            accessoryId: $accessory1->AccessoryId,
            quantityReserved: 2
        );
        $notOnReservation = new AccessoryReservation(
            referenceNumber: '4',
            startDate: $startDate,
            endDate: $endDate,
            accessoryId: 100,
            quantityReserved: 1
        );

        $accessoryRepository = $this->createMock(IAccessoryRepository::class);
        $accessoryRepository->expects($this->once())
            ->method('LoadById')
            ->with($accessory1->AccessoryId)
            ->willReturn(new Accessory($accessory1->AccessoryId, 'name1', $quantityAvailable));

        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $reservationRepository->expects($this->once())
            ->method('GetAccessoriesWithin')
            ->with($this->equalTo($dr1))
            ->willReturn([$lowerQuantity1, $lowerQuantity2, $notOnReservation]);

        $rule = $this->createRule(
            reservationRepository: $reservationRepository,
            accessoryRepository: $accessoryRepository
        );
        $result = $rule->Validate(reservationSeries: $reservation, retryParameters: null);

        $this->assertFalse($result->IsValid());
        $this->assertFalse(is_null($result->ErrorMessage()));
    }

    public function testNoConflictsButTooHigh()
    {
        $accessory1 = new ReservationAccessory(1, 5);
        $quantityAvailable = 4;

        $reservation = new TestReservationSeries();
        $dr1 = new TestDateRange();
        $reservation->WithDuration($dr1);
        $reservation->WithAccessory($accessory1);

        $accessoryRepository = $this->createMock(IAccessoryRepository::class);
        $accessoryRepository->expects($this->once())
            ->method('LoadById')
            ->with($accessory1->AccessoryId)
            ->willReturn(new Accessory($accessory1->AccessoryId, 'name1', $quantityAvailable));

        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $reservationRepository->expects($this->once())
            ->method('GetAccessoriesWithin')
            ->with($this->anything())
            ->willReturn([]);

        $rule = $this->createRule(
            reservationRepository: $reservationRepository,
            accessoryRepository: $accessoryRepository
        );
        $result = $rule->Validate(reservationSeries: $reservation, retryParameters: null);

        $this->assertFalse($result->IsValid());
        $this->assertFalse(is_null($result->ErrorMessage()));
    }

    public function testUnlimitedQuantity()
    {
        $accessory1 = new ReservationAccessory(1, 5);
        $quantityAvailable = null;

        $startDate = Date::Parse('2010-04-04', 'UTC');
        $endDate = Date::Parse('2010-04-05', 'UTC');

        $reservation = new TestReservationSeries();
        $reservation->WithAccessory($accessory1);
        $dr1 = new DateRange($startDate, $endDate);
        $reservation->WithDuration($dr1);

        $accessoryRepository = $this->createMock(IAccessoryRepository::class);
        $accessoryRepository->expects($this->once())
            ->method('LoadById')
            ->with($accessory1->AccessoryId)
            ->willReturn(new Accessory($accessory1->AccessoryId, 'name1', $quantityAvailable));

        $rule = $this->createRule(accessoryRepository: $accessoryRepository);
        $result = $rule->Validate(reservationSeries: $reservation, retryParameters: null);

        $this->assertTrue($result->IsValid());
    }

    public function testExistingLongRunningReservation()
    {
        $accessory1 = new ReservationAccessory(1, 5);
        $currentReferenceNumber = '1';

        $quantityAvailable = 6;
        $startDate = Date::Parse('2010-04-04 00:00', 'UTC');
        $endDate = Date::Parse('2010-04-06 00:00', 'UTC');

        $reservation = new TestReservationSeries();
        $reservation->WithAccessory($accessory1);

        $dr1 = new DateRange($startDate, $endDate);
        $reservation->WithCurrentInstance(new TestReservation(referenceNumber: $currentReferenceNumber, reservationDate: $dr1));

        $accessoryReservation = new AccessoryReservation(
            referenceNumber: $currentReferenceNumber,
            startDate: $startDate,
            endDate: $endDate,
            accessoryId: $accessory1->AccessoryId,
            quantityReserved: 5
        );
        $a1 = new AccessoryReservation(
            referenceNumber: '2',
            startDate: Date::Parse('2010-04-04 10:00', 'UTC'),
            endDate: Date::Parse('2010-04-04 12:00', 'UTC'),
            accessoryId: $accessory1->AccessoryId,
            quantityReserved: 1
        );
        $a2 = new AccessoryReservation(
            referenceNumber: '3',
            startDate: Date::Parse('2010-04-04 11:00', 'UTC'),
            endDate: Date::Parse('2010-04-04 15:00', 'UTC'),
            accessoryId: $accessory1->AccessoryId,
            quantityReserved: 1
        );

        $accessoryRepository = $this->createMock(IAccessoryRepository::class);
        $accessoryRepository->expects($this->once())
            ->method('LoadById')
            ->with($accessory1->AccessoryId)
            ->willReturn(new Accessory($accessory1->AccessoryId, 'name1', $quantityAvailable));

        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $reservationRepository->expects($this->atLeast(1))
            ->method('GetAccessoriesWithin')
            ->willReturn([$accessoryReservation, $a1, $a2]);

        $rule = $this->createRule(
            reservationRepository: $reservationRepository,
            accessoryRepository: $accessoryRepository
        );
        $result = $rule->Validate(reservationSeries: $reservation, retryParameters: null);

        $this->assertFalse($result->IsValid());
    }

    public function testMultipleReservationsButNoneOverlapping()
    {
        $accessory = new ReservationAccessory(1, 4);
        $quantityAvailable = 5;

        $startDate = Date::Parse('2010-04-04 05:30', 'UTC');
        $endDate = Date::Parse('2010-04-10 16:30', 'UTC');

        $reservation = new TestReservationSeries();
        $reservation->WithAccessory($accessory);
        $dr1 = new DateRange($startDate, $endDate);
        $reservation->WithDuration($dr1);

        $ar1 = new AccessoryReservation(
            referenceNumber: '2',
            startDate: Date::Parse('2010-04-02', 'UTC'),
            endDate: Date::Parse('2010-04-05', 'UTC'),
            accessoryId: $accessory->AccessoryId,
            quantityReserved: 1
        );
        $ar2 = new AccessoryReservation(
            referenceNumber: '3',
            startDate: Date::Parse('2010-04-05', 'UTC'),
            endDate: Date::Parse('2010-04-06', 'UTC'),
            accessoryId: $accessory->AccessoryId,
            quantityReserved: 1
        );
        $ar3 = new AccessoryReservation(
            referenceNumber: '4',
            startDate: Date::Parse('2010-04-06', 'UTC'),
            endDate: Date::Parse('2010-04-07', 'UTC'),
            accessoryId: $accessory->AccessoryId,
            quantityReserved: 1
        );
        $ar4 = new AccessoryReservation(
            referenceNumber: '5',
            startDate: Date::Parse('2010-04-08', 'UTC'),
            endDate: Date::Parse('2010-04-11', 'UTC'),
            accessoryId: $accessory->AccessoryId,
            quantityReserved: 1
        );

        $accessoryRepository = $this->createMock(IAccessoryRepository::class);
        $accessoryRepository->method('LoadById')
            ->with($accessory->AccessoryId)
            ->willReturn(new Accessory($accessory->AccessoryId, 'name1', $quantityAvailable));

        $this->reservationRepository->method('GetAccessoriesWithin')
            ->willReturn([$ar1, $ar2, $ar3, $ar4]);

        $rule = $this->createRule(accessoryRepository: $accessoryRepository);
        $result = $rule->Validate(reservationSeries: $reservation, retryParameters: null);

        $this->assertTrue($result->IsValid());
    }

    public function testExistingLongRunningReservationWithNonOverlappingReservations(): void
    {
        $accessory1 = new ReservationAccessory(accessoryId: 1, quantityReserved: 5);
        $currentReferenceNumber = '1';

        $quantityAvailable = 6;
        $startDate = Date::Parse('2010-04-04 00:00', 'UTC');
        $endDate = Date::Parse('2010-04-06 00:00', 'UTC');

        $reservation = new TestReservationSeries();
        $reservation->WithAccessory($accessory1);

        $dr1 = new DateRange(begin: $startDate, end: $endDate);
        $reservation->WithCurrentInstance(new TestReservation(referenceNumber: $currentReferenceNumber, reservationDate: $dr1));

        $accessoryReservation = new AccessoryReservation(
            referenceNumber: $currentReferenceNumber,
            startDate: $startDate,
            endDate: $endDate,
            accessoryId: $accessory1->AccessoryId,
            quantityReserved: 5
        );
        $a1 = new AccessoryReservation(
            referenceNumber: '2',
            startDate: Date::Parse('2010-04-04 10:00', 'UTC'),
            endDate: Date::Parse('2010-04-04 12:00', 'UTC'),
            accessoryId: $accessory1->AccessoryId,
            quantityReserved: 1
        );
        $a2 = new AccessoryReservation(
            referenceNumber: '3',
            startDate: Date::Parse('2010-04-04 13:00', 'UTC'),
            endDate: Date::Parse('2010-04-04 15:00', 'UTC'),
            accessoryId: $accessory1->AccessoryId,
            quantityReserved: 1
        );

        $accessoryRepository = $this->createMock(IAccessoryRepository::class);
        $accessoryRepository->expects($this->once())
            ->method('LoadById')
            ->with($accessory1->AccessoryId)
            ->willReturn(new Accessory(id: $accessory1->AccessoryId, name: 'name1', quantityAvailable: $quantityAvailable));

        $reservationRepository = $this->createMock(IReservationViewRepository::class);
        $reservationRepository->expects($this->atLeast(1))
            ->method('GetAccessoriesWithin')
            ->willReturn([$accessoryReservation, $a1, $a2]);

        $rule = $this->createRule(
            reservationRepository: $reservationRepository,
            accessoryRepository: $accessoryRepository
        );
        $result = $rule->Validate(reservationSeries: $reservation, retryParameters: null);

        $this->assertTrue($result->IsValid());
    }

    /**
     * @see https://github.com/LibreBooking/librebooking/issues/2058
     */
    public function testReservationSpanningTwoNonOverlappingReservationsChecksPeakUsage(): void
    {
        $accessory = new ReservationAccessory(accessoryId: 1, quantityReserved: 2);
        $quantityAvailable = 5;

        $reservation = new TestReservationSeries();
        $reservation->WithAccessory($accessory);
        $reservation->WithDuration(new DateRange(
            begin: Date::Parse('2026-11-25 09:00', 'UTC'),
            end: Date::Parse('2026-11-25 10:00', 'UTC')
        ));

        $before = new AccessoryReservation(
            referenceNumber: 'A',
            startDate: Date::Parse('2026-11-25 08:30', 'UTC'),
            endDate: Date::Parse('2026-11-25 09:30', 'UTC'),
            accessoryId: $accessory->AccessoryId,
            quantityReserved: 2
        );
        $after = new AccessoryReservation(
            referenceNumber: 'B',
            startDate: Date::Parse('2026-11-25 09:30', 'UTC'),
            endDate: Date::Parse('2026-11-25 10:30', 'UTC'),
            accessoryId: $accessory->AccessoryId,
            quantityReserved: 3
        );

        $this->accessoryRepository->method('LoadById')
            ->willReturn(new Accessory(id: $accessory->AccessoryId, name: 'name1', quantityAvailable: $quantityAvailable));

        $this->reservationRepository->method('GetAccessoriesWithin')
            ->willReturn([$before, $after]);

        $result = $this->rule->Validate($reservation, null);

        $this->assertTrue($result->IsValid());
    }

    public function testReservationSpanningTwoNonOverlappingReservationsFailsWhenPeakExceedsQuantity(): void
    {
        $accessory = new ReservationAccessory(accessoryId: 1, quantityReserved: 3);
        $quantityAvailable = 5;

        $reservation = new TestReservationSeries();
        $reservation->WithAccessory($accessory);
        $reservation->WithDuration(new DateRange(
            begin: Date::Parse('2026-11-25 09:00', 'UTC'),
            end: Date::Parse('2026-11-25 10:00', 'UTC')
        ));

        $before = new AccessoryReservation(
            referenceNumber: 'A',
            startDate: Date::Parse('2026-11-25 08:30', 'UTC'),
            endDate: Date::Parse('2026-11-25 09:30', 'UTC'),
            accessoryId: $accessory->AccessoryId,
            quantityReserved: 2
        );
        $after = new AccessoryReservation(
            referenceNumber: 'B',
            startDate: Date::Parse('2026-11-25 09:30', 'UTC'),
            endDate: Date::Parse('2026-11-25 10:30', 'UTC'),
            accessoryId: $accessory->AccessoryId,
            quantityReserved: 3
        );

        $this->accessoryRepository->method('LoadById')
            ->willReturn(new Accessory(id: $accessory->AccessoryId, name: 'name1', quantityAvailable: $quantityAvailable));

        $this->reservationRepository->method('GetAccessoriesWithin')
            ->willReturn([$before, $after]);

        $result = $this->rule->Validate($reservation, null);

        $this->assertFalse($result->IsValid());
    }
}
