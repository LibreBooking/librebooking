<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationSavePresenter.php');
require_once(ROOT_DIR . 'Pages/Ajax/ReservationSavePage.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');

use LibreBooking\Application\Attribute\ReservationAttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeCategory;

class ReservationSavePresenterTest extends TestBase
{
    /**
     * @var UserSession
     */
    private $user;

    /**
     * @var FakeReservationSavePage
     */
    private $page;

    /**
     * @var ReservationSavePresenter
     */
    private $presenter;

    private IReservationHandler&\PHPUnit\Framework\MockObject\MockObject $handler;

    private IResourceRepository&\PHPUnit\Framework\MockObject\MockObject $resourceRepository;

    /**
     * @var FakeScheduleRepository
     */
    private $scheduleRepository;

    private FakeAttributeService $attributeService;

    private FakeUserRepository $userRepository;

    public function setUp(): void
    {
        parent::setup();
        // the booker may book for the owner, as the earlier rules make sure
        $authorization = new FakeAuthorizationService();
        $authorization->_CanReserveFor = true;
        $this->fakePluginManager->authorizationPlugin = $authorization;

        $this->user = $this->fakeServer->UserSession;

        $this->page = new FakeReservationSavePage();

        $this->handler = $this->createMock('IReservationHandler');
        $this->resourceRepository = $this->createMock('IResourceRepository');
        $this->scheduleRepository = new FakeScheduleRepository();

        $this->attributeService = new FakeAttributeService();
        $this->attributeService->_ByCategory[AttributeCategory::Reservation->value] = [FakeAttributeService::ReservationAttribute(id: 1)];
        $this->userRepository = new FakeUserRepository();

        $this->presenter = new ReservationSavePresenter(
            page: $this->page,
            handler: $this->handler,
            resourceRepository: $this->resourceRepository,
            scheduleRepository: $this->scheduleRepository,
            userSession: $this->fakeUser,
            attributeService: $this->attributeService,
            attributeAccess: new ReservationAttributeAccess(userRepository: $this->userRepository),
        );
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    public function testCreationBuildsReservationFromPageData()
    {
        $this->fakeConfig->SetKey(ConfigKeys::CREDITS_ENABLED, 'true');
        $timezone = $this->user->Timezone;

        $userId = $this->page->GetUserId();
        $resourceId = $this->page->GetResourceId();
        $title = $this->page->GetTitle();
        $description = $this->page->GetDescription();

        $startDate = $this->page->GetStartDate();
        $endDate = $this->page->GetEndDate();
        $startTime = $this->page->GetStartTime();
        $endTime = $this->page->GetEndTime();
        $additionalResources = $this->page->GetResources();
        $pageAccessories = $this->page->GetAccessories();
        $participatingGuests = ['p1@email.com'];
        $this->page->participatingGuests = $participatingGuests;
        $invitedGuests = ['i1@email.com'];
        $this->page->invitedGuests = $invitedGuests;

        $roFactory = new RepeatOptionsFactory();
        $repeatOptions = $roFactory->CreateFromComposite($this->page, $timezone);

        $participants = $this->page->GetParticipants();
        $invitees = $this->page->GetInvitees();
        $attachment = new FakeUploadedFile();
        $this->page->attachment = $attachment;

        $resource = new FakeBookableResource($resourceId, 'r1');
        $resource->SetCreditsPerSlot(1);
        $resource->SetPeakCreditsPerSlot(1);
        $additionalResource1 = new FakeBookableResource($additionalResources[0], 'r2');
        $additionalResource2 = new FakeBookableResource($additionalResources[1], 'r3');

        $accessories = [];
        foreach ($pageAccessories as $pa) {
            $accessories[] = new ReservationAccessory($pa->Id, $pa->Quantity, $pa->Name);
        }

        $startReminder = new ReservationReminder($this->page->GetStartReminderValue(), $this->page->GetStartReminderInterval());
        $endReminder = new ReservationReminder($this->page->GetEndReminderValue(), $this->page->GetEndReminderInterval());

        $this->resourceRepository->expects($this->exactly(3))
                                 ->method('LoadById')
                                 ->willReturnMap(
                                     [
                                         [$resourceId, $resource],
                                         [$additionalResources[0], $additionalResource1],
                                         [$additionalResources[1], $additionalResource2]
                                     ]
                                 );

        $fakeScheduleLayout = new FakeScheduleLayout();
        $fakeScheduleLayout->_SlotCount = new SlotCount(1, 2);
        $this->scheduleRepository->_Layout = $fakeScheduleLayout;
        $expectedCredits = 168;

        $duration = DateRange::Create($startDate . ' ' . $startTime, $endDate . ' ' . $endTime, $timezone);

        $actualReservation = $this->presenter->BuildReservation();

        $this->assertEquals($userId, $actualReservation->UserId());
        $this->assertEquals($resourceId, $actualReservation->ResourceId());
        $this->assertEquals($title, $actualReservation->Title());
        $this->assertEquals($description, $actualReservation->Description());
        $this->assertEquals($duration, $actualReservation->CurrentInstance()->Duration());
        $this->assertEquals($repeatOptions, $actualReservation->RepeatOptions());
        $this->assertEquals($participants, $actualReservation->CurrentInstance()->AddedParticipants());
        $this->assertEquals($invitees, $actualReservation->CurrentInstance()->AddedInvitees());
        $this->assertEquals($accessories, $actualReservation->Accessories());
        $this->assertEquals(AttributeValues::fromArray(values: [1 => 'something']), $actualReservation->AttributeValues());
        $expectedAttachment = ReservationAttachment::Create(
            $attachment->OriginalName(),
            $attachment->MimeType(),
            $attachment->Size(),
            $attachment->Contents(),
            $attachment->Extension(),
            0
        );
        $this->assertEquals([$expectedAttachment], $actualReservation->AddedAttachments());
        $this->assertEquals($startReminder, $actualReservation->GetStartReminder());
        $this->assertEquals($endReminder, $actualReservation->GetEndReminder());
        $this->assertEquals($participatingGuests, $actualReservation->CurrentInstance()->AddedParticipatingGuests());
        $this->assertEquals($invitedGuests, $actualReservation->CurrentInstance()->AddedInvitedGuests());
        $this->assertEquals($expectedCredits, $actualReservation->GetCreditsRequired(), '3 credits per slot, 2 day reservation, recurs 28 times');
    }

    public function testACreateStoresOnlyTheValuesTheBookerMayEditThatApply(): void
    {
        $limited = FakeAttributeService::ReservationAttribute(id: 3);
        $limited->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [99])]));
        $this->attributeService->_ByCategory[AttributeCategory::Reservation->value] = [
            FakeAttributeService::ReservationAttribute(id: 1),
            FakeAttributeService::ReservationAttribute(id: 2, editLevel: AttributeAccessLevel::Admin),
            $limited,
        ];
        $this->page->resourceIds = [];
        $this->page->attributes = [1 => 'by the booker', 2 => 'admin only', 3 => 'for resource 99'];
        $this->resourceRepository->method('LoadById')->willReturn(new FakeBookableResource($this->page->resourceId));
        // the booker is neither an admin for the owner nor a resource admin
        $booker = new FakeUser(123);
        $booker->_IsResourceAdmin = false;
        $this->userRepository->_User = $booker;

        $series = $this->presenter->BuildReservation();

        $this->assertEquals(AttributeValues::fromArray(values: [1 => 'by the booker']), $series->AttributeValues());
    }

    public function testHandlingReservationCreationDelegatesToHandler()
    {
        $series = new TestReservationSeries();
        $instance = new Reservation($series, NullDateRange::Instance());
        $series->WithCurrentInstance($instance);

        $this->handler->expects($this->once())
                      ->method('Handle')
                      ->with($this->equalTo($series), $this->isInstanceOf('FakeReservationSavePage'))
                      ->willReturn(true);

        $this->presenter->HandleReservation($series);

        $this->assertEquals($instance->ReferenceNumber(), $this->page->referenceNumber);
        $this->assertEquals($series->RequiresApproval(), $this->page->requiresApproval);
    }

    public function testRejectedUploadFailsSaveWithErrorInsteadOfSilentlyDroppingFile()
    {
        $file = new FakeUploadedFile();
        $file->OriginalName = '<b>big</b>.pdf';
        $file->IsError = true;
        $this->page->attachment = $file;

        $this->handler->expects($this->never())->method('Handle');

        $this->presenter->HandleReservation(new TestReservationSeries());

        $this->assertFalse($this->page->saveSuccessful);
        $this->assertCount(1, $this->page->errors);
        $this->assertStringContainsString('&lt;b&gt;big&lt;/b&gt;.pdf', $this->page->errors[0]);
    }
}
