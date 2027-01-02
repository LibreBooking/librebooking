<?php

declare(strict_types=1);

class AdminExcludedRuleTest extends TestBase
{
    /**
     * @var AdminExcludedRule
     */
    private $rule;

    private IReservationValidationRule&\PHPUnit\Framework\MockObject\Stub $baseRule;

    private IUserRepository&\PHPUnit\Framework\MockObject\Stub $userRepository;

    /**
     * @var TestReservationSeries
     */
    private $reservationSeries;

    private $resource1;
    private $resource2;

    public function setUp(): void
    {
        parent::setup();

        $this->userRepository = $this->createStub('IUserRepository');
        $this->baseRule = $this->createStub('IReservationValidationRule');

        $this->rule = $this->createRule();

        $this->reservationSeries = new TestReservationSeries();
        $this->resource1 = new FakeBookableResource(1);
        $this->resource2 = new FakeBookableResource(2);

        $this->reservationSeries->WithResource($this->resource1);
        $this->reservationSeries->AddResource($this->resource2);
    }

    private function createRule(
        ?IReservationValidationRule $baseRule = null,
        ?IUserRepository $userRepository = null
    ): AdminExcludedRule {
        return new AdminExcludedRule(
            baseRule: $baseRule ?? $this->baseRule,
            userSession: $this->fakeUser,
            userRepository: $userRepository ?? $this->userRepository
        );
    }

    public function testIfUserIsApplicationAdmin_ReturnTrue()
    {
        $this->fakeUser->IsAdmin = true;

        $result = $this->rule->Validate($this->reservationSeries, null);

        $this->assertTrue($result->IsValid());
    }

    public function testIfUserIsAdminForAllResources_ReturnTrue()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsScheduleAdmin = true;

        $user = $this->createMock(User::class);
        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->once())
                    ->method('LoadById')
                    ->with($this->equalTo($this->fakeUser->UserId))
                    ->willReturn($user);

        $user->expects($this->exactly(2))
                    ->method('IsResourceAdminFor')
                    ->willReturn(true);

        $rule = $this->createRule(userRepository: $userRepository);
        $result = $rule->Validate(reservationSeries: $this->reservationSeries, retryParameters: null);

        $this->assertTrue($result->IsValid());
    }

    public function testIfUserIsNotAdminForAtLeastOneResource_InvokeBaseRule()
    {
        $expectedResult = new ReservationValidationResult(false, ['some error']);
        $this->fakeUser->IsAdmin = false;

        $user = $this->createMock(User::class);
        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->once())
                    ->method('LoadById')
                    ->with($this->equalTo($this->fakeUser->UserId))
                    ->willReturn($user);

        $user->expects($this->exactly(2))
                    ->method('IsResourceAdminFor')
                    ->willReturnCallback(function ($resource) {
                        return $this->equalTo($this->resource1)->evaluate($resource, '', true);
                    });

        $baseRule = $this->createMock(IReservationValidationRule::class);
        $baseRule->expects($this->once())
                    ->method('Validate')
                    ->with($this->equalTo($this->reservationSeries))
                    ->willReturn($expectedResult);

        $rule = $this->createRule(baseRule: $baseRule, userRepository: $userRepository);
        $result = $rule->Validate(reservationSeries: $this->reservationSeries, retryParameters: null);

        $this->assertEquals($expectedResult, $result);
    }

    public function testIfUserIsAdminForReservationUserReturnTrue()
    {
        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;

        $adminUser =  $this->createMock('User');
        $reservationUser =  $this->createStub('User');

        $userRepository = $this->createMock(IUserRepository::class);
        $userRepository->expects($this->exactly(2))
                            ->method('LoadById')
                            ->willReturnMap([
                                [$this->fakeUser->UserId, $adminUser],
                                [$this->reservationSeries->UserId(), $reservationUser]
                            ]);

        $adminUser->expects($this->once())
                    ->method('IsAdminFor')
                    ->with($this->equalTo($reservationUser))
                    ->willReturn(true);

        $rule = $this->createRule(userRepository: $userRepository);
        $result = $rule->Validate(reservationSeries: $this->reservationSeries, retryParameters: null);

        $this->assertTrue($result->IsValid());
    }
}
