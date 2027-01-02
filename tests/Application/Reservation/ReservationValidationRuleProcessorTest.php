<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Reservation/Validation/namespace.php');

class ReservationValidationRuleProcessorTest extends TestBase
{
    public function setUp(): void
    {
        parent::setup();
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    public function testValidatesAgainstAllRules()
    {
        $reservation = new ExistingReservationSeries();
        $validResult = new ReservationRuleResult(true);

        $rule1 = $this->createMock(IReservationValidationRule::class);
        $rule2 = $this->createMock(IReservationValidationRule::class);
        $rule3 = $this->createMock(IReservationValidationRule::class);

        $rule1->expects($this->once())
            ->method('Validate')
            ->with($this->equalTo($reservation), null)
            ->willReturn($validResult);

        $rule2->expects($this->once())
            ->method('Validate')
            ->with($this->equalTo($reservation), null)
            ->willReturn($validResult);

        $rule3->expects($this->once())
            ->method('Validate')
            ->with($this->equalTo($reservation), null)
            ->willReturn($validResult);

        $rules = [$rule1, $rule2, $rule3];

        $vs = new ReservationValidationRuleProcessor($rules);
        $result = $vs->Validate($reservation);

        $this->assertEquals(true, $result->CanBeSaved());
        $this->assertEquals(0, count($result->GetErrors()));
        $this->assertEquals(0, count($result->GetWarnings()));
    }

    public function testValidatesStopsAfterFirstBrokenRule()
    {
        $reservation = new ExistingReservationSeries();

        $rule1 = $this->createMock(IReservationValidationRule::class);
        $rule2 = $this->createMock(IReservationValidationRule::class);
        $rule3 = $this->createMock(IReservationValidationRule::class);
        $rule3->expects($this->never())->method('Validate');

        $rules = [$rule1, $rule2, $rule3];

        $rule1->expects($this->once())
            ->method('Validate')
            ->with($this->equalTo($reservation), null)
            ->willReturn(new ReservationRuleResult());

        $error = 'something went wrong';
        $retryMessage = 'retry message';
        $retryParams = [new ReservationRetryParameter('n', 'v')];

        $rule2->expects($this->once())
            ->method('Validate')
            ->with($this->equalTo($reservation), null)
            ->willReturn(new ReservationRuleResult(false, $error, true, $retryMessage, $retryParams));

        $vs = new ReservationValidationRuleProcessor($rules);

        $result = $vs->Validate($reservation);

        $this->assertEquals(false, $result->CanBeSaved());
        $actualErrors = $result->GetErrors();
        $this->assertEquals($error, $actualErrors[0]);
        $this->assertEquals(0, count($result->GetWarnings()));
        $this->assertEquals(true, $result->CanBeRetried());
        $this->assertEquals([$retryMessage], $result->GetRetryMessages());
        $this->assertEquals($retryParams, $result->GetRetryParameters());
    }

    public function testFailedRuleWithoutMessagesReportsAGenericError()
    {
        $reservation = new ExistingReservationSeries();

        $rule = $this->createMock(IReservationValidationRule::class);
        $rule->expects($this->once())
            ->method('Validate')
            ->willReturn(new ReservationRuleResult(isValid: false));

        $vs = new ReservationValidationRuleProcessor(validationRules: [$rule]);

        $result = $vs->Validate($reservation);

        $this->assertFalse($result->CanBeSaved());
        $this->assertSame(
            [Resources::GetInstance()->GetString('ReservationFailed')],
            $result->GetErrors()
        );
        $this->assertSame([], $result->GetRetryMessages());
    }
}
