<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Reservation/ReservationUpdatePresenter.php');
require_once(ROOT_DIR . 'Pages/Ajax/ReservationUpdatePage.php');
require_once(ROOT_DIR . 'lib/Application/Reservation/namespace.php');

use LibreBooking\Application\Attribute\ReservationAttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeCategory;

class ReservationUpdatePresenterTest extends TestBase
{
    /**
     * @var UserSession
     */
    private $user;

    /**
     * @var FakeReservationUpdatePage
     */
    private $page;

    private IUpdateReservationPersistenceService&\PHPUnit\Framework\MockObject\MockObject $persistenceService;

    private IReservationHandler&\PHPUnit\Framework\MockObject\MockObject $handler;

    private IResourceRepository&\PHPUnit\Framework\MockObject\MockObject $resourceRepository;

    /**
     * @var FakeScheduleRepository
     */
    private $scheduleRepository;

    /**
     * @var ReservationUpdatePresenter
     */
    private $presenter;

    private FakeAttributeService $attributeService;

    private FakeUserRepository $userRepository;

    private FakeUser $booker;

    public function setUp(): void
    {
        parent::setup();
        // the booker may book for the owner, as the earlier rules make sure
        $authorization = new FakeAuthorizationService();
        $authorization->_CanReserveFor = true;
        $this->fakePluginManager->authorizationPlugin = $authorization;

        $this->user = $this->fakeServer->UserSession;

        $this->persistenceService = $this->createMock('IUpdateReservationPersistenceService');
        $this->handler = $this->createMock('IReservationHandler');
        $this->resourceRepository = $this->createMock('IResourceRepository');
        $this->scheduleRepository = new FakeScheduleRepository();

        $this->page = new FakeReservationUpdatePage();

        $this->attributeService = new FakeAttributeService();
        $this->attributeService->_ByCategory[AttributeCategory::Reservation->value] = [FakeAttributeService::ReservationAttribute(id: 1)];
        $this->booker = new FakeUser(110);
        $this->booker->_IsResourceAdmin = false;
        $this->userRepository = new FakeUserRepository();
        $this->userRepository->_User = $this->booker;

        $this->presenter = new ReservationUpdatePresenter(
            page: $this->page,
            persistenceService: $this->persistenceService,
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

    public function testLoadsExistingReservationAndUpdatesData()
    {
        $this->fakeConfig->SetKey(ConfigKeys::CREDITS_ENABLED, 'true');

        $seriesId = 109809;
        $expectedSeries = new ExistingReservationSeries();
        $currentDuration = new DateRange(Date::Now()->AddDays(1), Date::Now()->AddDays(2), 'UTC');
        $removedResourceId = 190;

        $resource = new FakeBookableResource(1);
        $resource->SetCreditsPerSlot(1);
        $resource->SetPeakCreditsPerSlot(1);
        $additionalId1 = $this->page->resourceIds[0];
        $additionalId2 = $this->page->resourceIds[1];
        $additional1 = new FakeBookableResource($additionalId1);
        $additional2 = new FakeBookableResource($additionalId2);

        $reservation = new Reservation($expectedSeries, $currentDuration, 1);
        $expectedSeries->WithId($seriesId);
        $expectedSeries->WithCurrentInstance($reservation);
        $expectedSeries->WithPrimaryResource($resource);
        $expectedSeries->WithResource(new FakeBookableResource($removedResourceId));
        $expectedSeries->WithAttributeValues(values: AttributeValues::fromArray(values: [100 => 'no longer defined']));
        $expectedSeries->WithAttachment(1, '1');
        $expectedSeries->WithAttachment(2, '1');
        $expectedSeries->WithAttachment(3, '1');

        $referenceNumber = $this->page->existingReferenceNumber;

        $timezone = $this->user->Timezone;

        $this->persistenceService->expects($this->once())
                                 ->method('LoadByReferenceNumber')
                                 ->with($this->equalTo($referenceNumber))
                                 ->willReturn($expectedSeries);

        $this->resourceRepository->expects($this->exactly(3))
                                 ->method('LoadById')
                                 ->willReturnMap(
                                     [
                                         [$this->page->resourceId, $resource],
                                         [$additionalId1, $additional1],
                                         [$additionalId2, $additional2]
                                     ]
                                 );

        $this->page->repeatType = RepeatType::Daily;
        $roFactory = new RepeatOptionsFactory();
        $repeatOptions = $roFactory->CreateFromComposite($this->page, $this->user->Timezone);

        $expectedDuration = DateRange::Create(
            $this->page->GetStartDate() . ' ' . $this->page->GetStartTime(),
            $this->page->GetEndDate() . ' ' . $this->page->GetEndTime(),
            $timezone
        );

        $attachment = new FakeUploadedFile();
        $this->page->attachment = $attachment;

        $this->page->hasEndReminder = false;
        $participatingGuests = ['p1@email.com'];
        $this->page->participatingGuests = $participatingGuests;
        $invitedGuests = ['i1@email.com'];
        $this->page->invitedGuests = $invitedGuests;

        $fakeScheduleLayout = new FakeScheduleLayout();
        $fakeScheduleLayout->_SlotCount = new SlotCount(1, 2);
        $this->scheduleRepository->_Layout = $fakeScheduleLayout;
        $expectedCredits = 168;

        $existingSeries = $this->presenter->BuildReservation();

        $expectedAccessories = [new ReservationAccessory(1, 2, 'accessoryname')];
        $expectedAttributes = AttributeValues::fromArray(values: [1 => 'something', 100 => 'no longer defined']);


        $this->assertEquals($seriesId, $existingSeries->SeriesId());
        $this->assertEquals($this->page->seriesUpdateScope, $existingSeries->SeriesUpdateScope());
        $this->assertEquals($this->page->title, $existingSeries->Title());
        $this->assertEquals($this->page->description, $existingSeries->Description());
        $this->assertEquals($this->page->userId, $existingSeries->UserId());
        $this->assertEquals($resource, $existingSeries->Resource());
        $this->assertEquals($repeatOptions, $existingSeries->RepeatOptions());
        $this->assertEquals([$additional1, $additional2], $existingSeries->AdditionalResources());
        $this->assertEquals($this->page->participants, $existingSeries->CurrentInstance()->AddedParticipants());
        $this->assertEquals($this->page->invitees, $existingSeries->CurrentInstance()->AddedInvitees());
        $this->assertTrue(
            $expectedDuration->Equals($existingSeries->CurrentInstance()->Duration()),
            "Expected: $expectedDuration Actual: {$existingSeries->CurrentInstance()->Duration()}"
        );
        $this->assertEquals($this->user, $expectedSeries->BookedBy());
        $this->assertEquals($expectedAccessories, $existingSeries->Accessories());
        $this->assertEquals($expectedAttributes, $existingSeries->AttributeValues());
        $expectedAttachment = ReservationAttachment::Create(
            $attachment->OriginalName(),
            $attachment->MimeType(),
            $attachment->Size(),
            $attachment->Contents(),
            $attachment->Extension(),
            $seriesId
        );
        $this->assertEquals([$expectedAttachment], $expectedSeries->AddedAttachments());
        $this->assertEquals($this->page->removedFileIds, $existingSeries->RemovedAttachmentIds());
        $this->assertEquals(
            new ReservationReminder($this->page->GetStartReminderValue(), $this->page->GetStartReminderInterval()),
            $existingSeries->GetStartReminder()
        );
        $this->assertEquals(ReservationReminder::None(), $existingSeries->GetEndReminder());
        $this->assertEquals($participatingGuests, $existingSeries->CurrentInstance()->AddedParticipatingGuests());
        $this->assertEquals($invitedGuests, $existingSeries->CurrentInstance()->AddedInvitedGuests());
        $this->assertEquals($expectedCredits, $existingSeries->GetCreditsRequired(), '3 credits, 28 instances, 2 resources');
    }

    public function testAnUpdateKeepsAValueTheBookerMayNotEdit(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Reservation->value][] = FakeAttributeService::ReservationAttribute(id: 2, editLevel: AttributeAccessLevel::Admin);
        $this->page->attributes = [1 => 'something', 2 => 'changed by the booker'];

        $series = $this->UpdateSeriesWith(stored: [2 => 'set by an admin']);

        $this->assertEquals(AttributeValues::fromArray(values: [1 => 'something', 2 => 'set by an admin']), $series->AttributeValues());
    }

    public function testAnUpdateKeepsAValueWhoseAttributeNoLongerApplies(): void
    {
        $limited = FakeAttributeService::ReservationAttribute(id: 3);
        $limited->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [99])]));
        $this->attributeService->_ByCategory[AttributeCategory::Reservation->value][] = $limited;

        // the series was on resource 99; the update books other resources
        $series = $this->UpdateSeriesWith(stored: [3 => 'for resource 99'], resourceId: 99);

        $this->assertEquals(AttributeValues::fromArray(values: [1 => 'something', 3 => 'for resource 99']), $series->AttributeValues());
    }

    public function testAnUpdateClearsAnUntickedCheckbox(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Reservation->value][] = FakeAttributeService::ReservationAttribute(id: 4, type: AttributeType::Checkbox);
        // the hidden field in front of the checkbox submits a blank
        $this->page->attributes[4] = '';

        $series = $this->UpdateSeriesWith(stored: [4 => '1']);

        $this->assertEquals(AttributeValues::fromArray(values: [1 => 'something']), $series->AttributeValues());
    }

    public function testTheApiUpdateChangesOnlySentAttributes(): void
    {
        $this->attributeService->_ByCategory[AttributeCategory::Reservation->value][] = FakeAttributeService::ReservationAttribute(id: 5);
        $this->page->attributes = [1 => 'new'];

        $series = $this->UpdateSeriesWith(stored: [1 => 'old', 5 => 'not sent']);

        $this->assertEquals(AttributeValues::fromArray(values: [1 => 'new', 5 => 'not sent']), $series->AttributeValues());
    }

    public function testUsesFirstAdditionalResourceIfPrimaryIsRemoved()
    {
        $referenceNumber = $this->page->existingReferenceNumber;
        $builder = new ExistingReservationSeriesBuilder();
        $builder->WithPrimaryResource(new FakeBookableResource(100));
        $expectedSeries = $builder->Build();

        $additionalId = 5;
        $this->page->resourceId = null;
        $this->page->resourceIds = [$additionalId];

        $resource = new FakeBookableResource($additionalId);

        $this->persistenceService->expects($this->once())
                                 ->method('LoadByReferenceNumber')
                                 ->with($this->equalTo($referenceNumber))
                                 ->willReturn($expectedSeries);

        $this->resourceRepository->expects($this->once())
                                 ->method('LoadById')
                                 ->with($this->equalTo($additionalId))
                                 ->willReturn($resource);

        $existingSeries = $this->presenter->BuildReservation();

        $this->assertEquals($resource, $existingSeries->Resource());
    }

    public function testHandlingReservationCreationDelegatesToServicesForValidationAndPersistenceAndNotification()
    {
        $builder = new ExistingReservationSeriesBuilder();
        $series = $builder->Build();
        $series->SetStatusId(ReservationStatus::Pending);
        $instance = new Reservation($series, NullDateRange::Instance());
        $series->WithCurrentInstance($instance);

        $this->handler->expects($this->once())
                      ->method('Handle')
                      ->with($this->equalTo($series), $this->isInstanceOf('FakeReservationUpdatePage'))
                      ->willReturn(true);

        $this->presenter->HandleReservation($series);

        $this->assertEquals($instance->ReferenceNumber(), $this->page->referenceNumber);
        $this->assertEquals($series->RequiresApproval(), $this->page->requiresApproval);
    }

    public function testRejectedUploadFailsUpdateWithEscapedFileNameInsteadOfSilentlyDroppingFile()
    {
        $file = new FakeUploadedFile();
        $file->OriginalName = '<b>big</b>.pdf';
        $file->IsError = true;
        $this->page->attachment = $file;

        $this->handler->expects($this->never())->method('Handle');

        $this->presenter->HandleReservation((new ExistingReservationSeriesBuilder())->Build());

        $this->assertFalse($this->page->saveSuccessful);
        $this->assertCount(1, $this->page->errors);
        $this->assertStringContainsString('&lt;b&gt;big&lt;/b&gt;.pdf', $this->page->errors[0]);
    }

    /**
     * Updates a series holding the given values from the page.
     *
     * @param array<int, string> $stored
     */
    private function UpdateSeriesWith(array $stored, int $resourceId = 1): ExistingReservationSeries
    {
        $builder = new ExistingReservationSeriesBuilder();
        $builder->WithPrimaryResource(new FakeBookableResource($resourceId));
        $series = $builder->Build();
        $series->WithAttributeValues(values: AttributeValues::fromArray(values: $stored));
        $this->persistenceService->method('LoadByReferenceNumber')->willReturn($series);
        $this->resourceRepository->method('LoadById')->willReturnCallback(static fn ($id): BookableResource => new FakeBookableResource($id));

        return $this->presenter->BuildReservation();
    }
}

class FakeReservationUpdatePage extends FakeReservationSavePage implements IReservationUpdatePage
{
    public $existingReferenceNumber = 100;
    public $seriesUpdateScope = SeriesUpdateScope::FullSeries;
    public $removedFileIds = [1, 2, 3];

    public function __construct()
    {
        parent::__construct();
    }

    public function GetReferenceNumber()
    {
        return $this->existingReferenceNumber;
    }

    public function GetSeriesUpdateScope()
    {
        return $this->seriesUpdateScope;
    }

    public function GetRemovedAttachmentIds()
    {
        return $this->removedFileIds;
    }
}
