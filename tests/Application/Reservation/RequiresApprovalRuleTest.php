<?php

declare(strict_types=1);

class RequiresApprovalRuleTest extends TestBase
{
    public IAuthorizationService&\PHPUnit\Framework\MockObject\Stub $authorizationService;

    /**
     * @var RequiresApprovalRule
     */
    public $rule;

    public function setUp(): void
    {
        parent::setup();

        $this->authorizationService = $this->createStub('IAuthorizationService');

        $this->rule = new RequiresApprovalRule($this->authorizationService);
    }

    public function testMarksReservationAsRequiringApprovalIfUserIsNotApprover()
    {
        $series = new TestReservationSeries();
        $resource = new FakeBookableResource(1);
        $resource->RequiresApproval(true);
        $series->WithResource($resource);
        $series->WithBookedBy($this->fakeUser);

        $authorizationService = $this->createMock(IAuthorizationService::class);
        $authorizationService->expects($this->once())
                            ->method('CanApproveForResource')
                            ->with($this->equalTo($this->fakeUser), $this->equalTo($resource))
                            ->willReturn(false);

        $rule = new RequiresApprovalRule($authorizationService);
        $rule->Validate(reservationSeries: $series, retryParameters: null);

        $this->assertTrue($series->RequiresApproval());
    }

    public function testDoesNotMarkAsRequiringApprovalIfNoResourceNeedsIt()
    {
        $series = new TestReservationSeries();
        $resource = new FakeBookableResource(1);
        $resource->RequiresApproval(false);
        $series->WithResource($resource);
        $series->WithBookedBy($this->fakeUser);

        $this->rule->Validate($series, null);

        $this->assertFalse($series->RequiresApproval());
    }

    public function testDoesNotMarkAsRequiringApprovalIfUserCanApproveForResource()
    {
        $series = new TestReservationSeries();
        $resource = new FakeBookableResource(1);
        $resource->RequiresApproval(true);
        $series->WithResource($resource);
        $series->WithBookedBy($this->fakeUser);

        $authorizationService = $this->createMock(IAuthorizationService::class);
        $authorizationService->expects($this->once())
                                    ->method('CanApproveForResource')
                                    ->with($this->equalTo($this->fakeUser), $this->equalTo($resource))
                                    ->willReturn(true);

        $rule = new RequiresApprovalRule($authorizationService);
        $rule->Validate(reservationSeries: $series, retryParameters: null);

        $this->assertFalse($series->RequiresApproval());
    }
}
