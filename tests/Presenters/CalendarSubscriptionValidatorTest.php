<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Export/CalendarSubscriptionPage.php');
require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');

class CalendarSubscriptionValidatorTest extends TestBase
{
    private ICalendarSubscriptionPage&\PHPUnit\Framework\MockObject\Stub $page;

    /**
     * @var CalendarSubscriptionValidator
     */
    private $validator;

    private ICalendarSubscriptionService&\PHPUnit\Framework\MockObject\Stub $subscriptionService;

    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createStub(ICalendarSubscriptionPage::class);
        $this->subscriptionService = $this->createStub(ICalendarSubscriptionService::class);
        $this->validator = $this->CreateValidator();
    }

    private function CreateValidator(
        ?ICalendarSubscriptionPage $page = null,
        ?ICalendarSubscriptionService $subscriptionService = null,
    ): CalendarSubscriptionValidator {
        return new CalendarSubscriptionValidator(
            page: $page ?? $this->page,
            subscriptionService: $subscriptionService ?? $this->subscriptionService,
        );
    }

    public function testIsNotValidWhenTurnedOffForResource()
    {
        $resource = new FakeBookableResource(12);
        $resource->DisableSubscription();

        $publicId = uniqid();

        $page = $this->createMock(ICalendarSubscriptionPage::class);
        $subscriptionService = $this->createMock(ICalendarSubscriptionService::class);

        $page->expects($this->once())
                ->method('GetResourceId')
                ->willReturn($publicId);

        $subscriptionService->expects($this->once())
                ->method('GetResource')
                ->with($this->equalTo($publicId))
                ->willReturn($resource);

        $this->StubSubscriptionKey($page);

        $isValid = $this->CreateValidator(page: $page, subscriptionService: $subscriptionService)->IsValid();

        $this->assertFalse($isValid);
    }

    public function testIsNotValidWhenTurnedOffForSchedule()
    {
        $schedule = new FakeSchedule(12);
        $schedule->DisableSubscription();

        $publicId = uniqid();

        $page = $this->createMock(ICalendarSubscriptionPage::class);
        $subscriptionService = $this->createMock(ICalendarSubscriptionService::class);

        $page->expects($this->once())
                ->method('GetScheduleId')
                ->willReturn($publicId);

        $subscriptionService->expects($this->once())
                ->method('GetSchedule')
                ->with($this->equalTo($publicId))
                ->willReturn($schedule);

        $this->StubSubscriptionKey($page);

        $isValid = $this->CreateValidator(page: $page, subscriptionService: $subscriptionService)->IsValid();

        $this->assertFalse($isValid);
    }

    public function testIsNotValidWhenTurnedOffForUser()
    {
        $user = new FakeUser();
        $user->DisableSubscription();

        $publicId = uniqid();

        $page = $this->createMock(ICalendarSubscriptionPage::class);
        $subscriptionService = $this->createMock(ICalendarSubscriptionService::class);

        $page->expects($this->once())
                ->method('GetUserId')
                ->willReturn($publicId);

        $subscriptionService->expects($this->once())
                ->method('GetUser')
                ->with($this->equalTo($publicId))
                ->willReturn($user);

        $this->StubSubscriptionKey($page);

        $isValid = $this->CreateValidator(page: $page, subscriptionService: $subscriptionService)->IsValid();

        $this->assertFalse($isValid);
    }

    public function testIsNotValidWhenSubscriptionKeyDoesNotMatch()
    {
        $this->fakeConfig->SetKey(ConfigKeys::ICS_ENABLED, true);
        $page = $this->createMock(ICalendarSubscriptionPage::class);
        $page->expects($this->once())
            ->method('GetSubscriptionKey')
            ->willReturn('12');

        $this->fakeConfig->SetKey(ConfigKeys::ICS_SUBSCRIPTION_KEY, '123');

        $isValid = $this->CreateValidator(page: $page)->IsValid();

        $this->assertFalse($isValid);
    }

    public function testIsNotValidWhenSubscriptionKeyIsNotConfigured()
    {
        $this->fakeConfig->SetKey(ConfigKeys::ICS_ENABLED, true);
        $this->fakeConfig->SetKey(ConfigKeys::ICS_SUBSCRIPTION_KEY, '');

        $isValid = $this->validator->IsValid();

        $this->assertFalse($isValid);
    }

    public function testIsNotValidWhenIcsFeatureIsDisabled()
    {
        $this->fakeConfig->SetKey(ConfigKeys::ICS_ENABLED, false);
        $this->fakeConfig->SetKey(ConfigKeys::ICS_SUBSCRIPTION_KEY, '123');

        $page = $this->createMock(ICalendarSubscriptionPage::class);
        $subscriptionService = $this->createMock(ICalendarSubscriptionService::class);
        $page->expects($this->never())->method('GetSubscriptionKey');
        $subscriptionService->expects($this->never())->method('GetResource');
        $subscriptionService->expects($this->never())->method('GetSchedule');
        $subscriptionService->expects($this->never())->method('GetUser');

        $isValid = $this->CreateValidator(page: $page, subscriptionService: $subscriptionService)->IsValid();

        $this->assertFalse($isValid);
    }

    private function StubSubscriptionKey(ICalendarSubscriptionPage&\PHPUnit\Framework\MockObject\MockObject $page)
    {
        $this->fakeConfig->SetKey(ConfigKeys::ICS_ENABLED, true);
        $page->expects($this->once())
            ->method('GetSubscriptionKey')
            ->willReturn('123');

        $this->fakeConfig->SetKey(ConfigKeys::ICS_SUBSCRIPTION_KEY, '123');
    }
}
