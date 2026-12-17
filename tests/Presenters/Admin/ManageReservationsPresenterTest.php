<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Admin/ManageReservationsPresenter.php');

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeEdit;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\AttributeScope;

class ManageReservationsPresenterTest extends TestBase
{
    /**
     * @var ManageReservationsPresenter
     */
    private $presenter;

    private IManageReservationsPage&\PHPUnit\Framework\MockObject\MockObject $page;

    private IManageReservationsService&\PHPUnit\Framework\MockObject\MockObject $reservationsService;

    private IScheduleRepository&\PHPUnit\Framework\MockObject\MockObject $scheduleRepository;

    private IResourceRepository&\PHPUnit\Framework\MockObject\MockObject $resourceRepository;

    private IAttributeService&\PHPUnit\Framework\MockObject\MockObject $attributeService;

    private IUserRepository&\PHPUnit\Framework\MockObject\MockObject $userRepository;

    private ITermsOfServiceRepository&\PHPUnit\Framework\MockObject\MockObject $termsOfServiceRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createMock('IManageReservationsPage');
        $this->reservationsService = $this->createMock('IManageReservationsService');
        $this->scheduleRepository = $this->createMock('IScheduleRepository');
        $this->resourceRepository = $this->createMock('IResourceRepository');
        $this->attributeService = $this->createMock('IAttributeService');
        $this->userRepository = $this->createMock('IUserRepository');
        $this->userRepository->method('LoadGroups')->willReturn([]);
        $this->termsOfServiceRepository = $this->createMock('ITermsOfServiceRepository');

        $this->presenter = new ManageReservationsPresenter(
            $this->page,
            $this->reservationsService,
            $this->scheduleRepository,
            $this->resourceRepository,
            $this->attributeService,
            $this->userRepository,
            $this->termsOfServiceRepository
        );

        $this->userRepository->expects($this->any())
            ->method('LoadById')
            ->with($this->anything())
            ->willReturn(new FakeUser());
    }

    public function testUsesTwoWeekSpanWhenNoDateFilterProvided()
    {
        $userTimezone = 'America/Chicago';
        $defaultStart = Date::Now()->AddDays(-7)->ToTimezone($userTimezone)->GetDate();
        $defaultEnd = Date::Now()->AddDays(7)->ToTimezone($userTimezone)->GetDate();
        $searchedScheduleId = 15;
        $searchedResourceId = 105;
        $searchedStatusId = ReservationStatus::Pending;
        $searchedUserId = 111;
        $searchedReferenceNumber = 'abc123';
        $searchedUserName = 'some user';
        $searchedResourceStatusId = 292;
        $searchedResourceStatusReasonId = 4292;
        $customAttributes = [self::ReservationAttribute(id: 1)];
        /** @var list<array{definition: CustomAttribute, value: ?string}> $attributes */
        $attributes = [['definition' => $customAttributes[0], 'value' => 'value']];

        $this->resourceRepository->expects($this->once())
            ->method('GetStatusReasons')
            ->willReturn([]);

        $this->page->expects($this->any())
            ->method('FilterButtonPressed')
            ->willReturn(true);

        $this->page->expects($this->atLeastOnce())
            ->method('GetStartDate')
            ->willReturn(null);

        $this->page->expects($this->atLeastOnce())
            ->method('GetEndDate')
            ->willReturn(null);

        $this->page->expects($this->atLeastOnce())
            ->method('GetScheduleId')
            ->willReturn($searchedScheduleId);

        $this->page->expects($this->atLeastOnce())
            ->method('GetResourceId')
            ->willReturn($searchedResourceId);

        $this->page->expects($this->atLeastOnce())
            ->method('GetReservationStatusId')
            ->willReturn($searchedStatusId);

        $this->page->expects($this->atLeastOnce())
            ->method('GetUserId')
            ->willReturn($searchedUserId);

        $this->page->expects($this->atLeastOnce())
            ->method('GetUserName')
            ->willReturn($searchedUserName);

        $this->page->expects($this->atLeastOnce())
            ->method('GetReferenceNumber')
            ->willReturn($searchedReferenceNumber);

        $this->page->expects($this->atLeastOnce())
            ->method('GetResourceStatusFilterId')
            ->willReturn($searchedResourceStatusId);

        $this->page->expects($this->atLeastOnce())
            ->method('GetResourceStatusReasonFilterId')
            ->willReturn($searchedResourceStatusReasonId);

        $this->page->expects($this->atLeastOnce())
            ->method('GetAttributeFilters')
            ->willReturn([1 => 'value']);

        $filter = $this->GetExpectedFilter(
            $defaultStart,
            $defaultEnd,
            $searchedReferenceNumber,
            $searchedScheduleId,
            $searchedResourceId,
            $searchedUserId,
            $searchedStatusId,
            $searchedResourceStatusId,
            $searchedResourceStatusReasonId,
            [1 => 'value'],
            $customAttributes
        );

        $data = new PageableData($this->getReservations());
        $this->reservationsService->expects($this->once())
            ->method('LoadFiltered')
            ->with(
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->anything(),
                $this->equalTo($filter),
                $this->equalTo($this->fakeUser)
            )
            ->willReturn($data);

        $this->attributeService->expects($this->once())
            ->method('GetByCategory')
            ->with($this->equalTo(CustomAttributeCategory::RESERVATION))
            ->willReturn($customAttributes);

        $this->page->expects($this->once())
            ->method('SetAttributeFilters')
            ->with($attributes);

        $this->page->expects($this->once())
            ->method('SetStartDate')
            ->with($this->equalTo($defaultStart));

        $this->page->expects($this->once())
            ->method('SetEndDate')
            ->with($this->equalTo($defaultEnd));

        $this->page->expects($this->once())
            ->method('SetReferenceNumber')
            ->with($this->equalTo($searchedReferenceNumber));

        $this->page->expects($this->once())
            ->method('SetScheduleId')
            ->with($this->equalTo($searchedScheduleId));

        $this->page->expects($this->once())
            ->method('SetResourceId')
            ->with($this->equalTo($searchedResourceId));

        $this->page->expects($this->once())
            ->method('SetReservationStatusId')
            ->with($this->equalTo($searchedStatusId));

        $this->page->expects($this->once())
            ->method('SetUserId')
            ->with($this->equalTo($searchedUserId));

        $this->page->expects($this->once())
            ->method('SetUserName')
            ->with($this->equalTo($searchedUserName));

        $this->page->expects($this->once())
            ->method('SetUserName')
            ->with($this->equalTo($searchedUserName));

        $this->page->expects($this->once())
            ->method('SetResourceStatusFilterId')
            ->with($this->equalTo($searchedResourceStatusId));

        $this->page->expects($this->once())
            ->method('SetResourceStatusReasonFilterId')
            ->with($this->equalTo($searchedResourceStatusReasonId));

        $this->presenter->PageLoad($userTimezone);
    }

    public function testTheFilterOffersOnlyAttributesTheViewerMaySee()
    {
        $everyone = self::ReservationAttribute(id: 1);
        $adminOnly = self::ReservationAttribute(id: 2, viewLevel: AttributeAccessLevel::Admin);
        $this->attributeService->method('GetByCategory')->willReturn([$everyone, $adminOnly]);
        $this->fakeUser->AllowAdminPrivileges = false;
        $this->ExpectLoadFilteredPaging(format: null, expectedPageNumber: 3, expectedPageSize: 20);

        $this->page->expects($this->once())->method('SetAttributeFilters')->with([['definition' => $everyone, 'value' => null]]);

        $this->presenter->PageLoad('America/Chicago');
    }

    public function testTheListShowsOnlyTheValuesTheViewerMaySee()
    {
        $everyone = self::ReservationAttribute(id: 1);
        $adminOnly = self::ReservationAttribute(id: 2, viewLevel: AttributeAccessLevel::Admin);
        $forOtherResource = self::ReservationAttribute(id: 3);
        $forOtherResource->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [99])]));
        $reservation = new ReservationItemView(referenceNumber: 'ref-1', resourceId: 10, userId: 20, attribute_list: '1=open!sep!2=secret!sep!3=elsewhere');
        $this->page->method('GetFormat')->willReturn(null);
        $this->page->method('GetAttributeFilters')->willReturn([]);
        $this->resourceRepository->method('GetStatusReasons')->willReturn([]);
        $this->attributeService->method('GetByCategory')->willReturn([$everyone, $adminOnly, $forOtherResource]);
        $this->reservationsService->method('LoadFiltered')->willReturn(new PageableData([$reservation]));
        $authorization = new FakeAuthorizationService();
        $this->fakePluginManager->authorizationPlugin = $authorization;
        $bound = new stdClass();
        $this->page->method('BindAttributesByReservation')->willReturnCallback(
            static function (array $attributes) use ($bound): void {
                $bound->values = array_column(array: $attributes[0], column_key: 'value');
            }
        );

        $this->presenter->PageLoad('America/Chicago');
        $this->assertSame(['open'], $bound->values, 'not an admin for the reservation');

        $authorization->_CanEditForResource = true;
        $this->presenter->PageLoad('America/Chicago');
        $this->assertSame(['open', 'secret'], $bound->values, 'an admin of its resource');
    }

    public function testEachRowOfAReservationShowsTheValuesOfItsOwnResource()
    {
        $forResource1 = self::ReservationAttribute(id: 1);
        $forResource1->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [1])]));
        $adminOnly = self::ReservationAttribute(id: 2, viewLevel: AttributeAccessLevel::Admin);
        $values = '1=on resource 1!sep!2=secret';
        $rows = [
            new ReservationItemView(referenceNumber: 'ref-1', resourceId: 1, userId: 20, attribute_list: $values),
            new ReservationItemView(referenceNumber: 'ref-1', resourceId: 2, userId: 20, attribute_list: $values),
        ];
        $this->page->method('GetFormat')->willReturn(null);
        $this->page->method('GetAttributeFilters')->willReturn([]);
        $this->resourceRepository->method('GetStatusReasons')->willReturn([]);
        $this->attributeService->method('GetByCategory')->willReturn([$forResource1, $adminOnly]);
        $this->reservationsService->method('LoadFiltered')->willReturn(new PageableData($rows));
        $this->fakePluginManager->authorizationPlugin = new class () extends FakeAuthorizationService {
            public function CanEditForResource(UserSession $userSession, IResource $resource)
            {
                return $resource->GetId() == 2;
            }
        };
        $bound = new stdClass();
        $this->page->method('BindAttributesByReservation')->willReturnCallback(
            static function (array $attributes) use ($bound): void {
                $bound->values = array_map(callback: static fn (array $row): array => array_column(array: $row, column_key: 'value'), array: $attributes);
            }
        );

        $this->presenter->PageLoad('America/Chicago');

        $this->assertSame([0 => ['on resource 1'], 1 => ['secret']], $bound->values);
    }

    public function testPageLoadRequestsCurrentPage()
    {
        $this->ExpectLoadFilteredPaging(format: null, expectedPageNumber: 3, expectedPageSize: 20);

        $this->page->expects($this->once())->method('ShowPage');

        $this->presenter->PageLoad('America/Chicago');
    }

    public function testCsvExportLoadsAllReservations()
    {
        $this->ExpectLoadFilteredPaging(format: 'csv', expectedPageNumber: null, expectedPageSize: null);

        $this->page->expects($this->once())->method('ShowCsv');
        $this->page->expects($this->never())->method('ShowPage');

        $this->presenter->PageLoad('America/Chicago');
    }

    private function ExpectLoadFilteredPaging(?string $format, ?int $expectedPageNumber, ?int $expectedPageSize): void
    {
        $this->page->method('GetFormat')->willReturn($format);
        $this->page->method('GetPageNumber')->willReturn(3);
        $this->page->method('GetPageSize')->willReturn(20);
        $this->page->method('FilterButtonPressed')->willReturn(true);
        $this->page->method('GetAttributeFilters')->willReturn([]);
        $this->resourceRepository->method('GetStatusReasons')->willReturn([]);
        $this->attributeService->method('GetByCategory')->willReturn([]);

        $this->reservationsService->expects($this->once())
            ->method('LoadFiltered')
            ->with($this->identicalTo($expectedPageNumber), $this->identicalTo($expectedPageSize))
            ->willReturn(new PageableData([]));
    }

    public function testUpdatesSingleResourceStatus()
    {
        $resourceId = 19191;
        $resourceStatusId = ResourceStatus::HIDDEN;
        $resourceStatusReasonId = 111;
        $referenceNumber = 'abc123';

        $resource = new FakeBookableResource($resourceId);
        $resource->ChangeStatus(ResourceStatus::AVAILABLE, null);

        $this->page->expects($this->once())
            ->method('CanUpdateResourceStatuses')
            ->willReturn(true);

        $this->page->expects($this->once())
            ->method('GetResourceStatus')
            ->willReturn($resourceStatusId);

        $this->page->expects($this->once())
            ->method('GetUpdateScope')
            ->willReturn('');

        $this->page->expects($this->once())
            ->method('GetResourceStatusReason')
            ->willReturn($resourceStatusReasonId);

        $this->page->expects($this->once())
            ->method('GetUpdateResourceId')
            ->willReturn($resourceId);

        $this->page->expects($this->once())
            ->method('GetResourceStatusReferenceNumber')
            ->willReturn($referenceNumber);

        $this->resourceRepository->expects($this->once())
            ->method('LoadById')
            ->with($resourceId)
            ->willReturn($resource);

        $this->resourceRepository->expects($this->once())
            ->method('Update')
            ->with($this->anything());

        $this->presenter->UpdateResourceStatus();

        $this->assertEquals($resourceStatusId, $resource->GetStatusId());
        $this->assertEquals($resourceStatusReasonId, $resource->GetStatusReasonId());
    }

    public function testUpdatesReservationResourceStatuses()
    {
        $resourceStatusId = ResourceStatus::HIDDEN;
        $resourceStatusReasonId = 111;
        $referenceNumber = 'abc123';

        $reservations = [new TestReservationItemView(1, Date::Now(), Date::Now(), 1), new TestReservationItemView(1, Date::Now(), Date::Now(), 2)];
        $pageableReservations = new PageableData($reservations);

        $resource1 = new FakeBookableResource(1);
        $resource1->ChangeStatus(ResourceStatus::AVAILABLE, null);

        $resource2 = new FakeBookableResource(2);
        $resource2->ChangeStatus(ResourceStatus::AVAILABLE, null);

        $this->page->expects($this->once())
            ->method('CanUpdateResourceStatuses')
            ->willReturn(true);

        $this->page->expects($this->once())
            ->method('GetResourceStatus')
            ->willReturn($resourceStatusId);

        $this->page->expects($this->once())
            ->method('GetUpdateScope')
            ->willReturn('all');

        $this->page->expects($this->once())
            ->method('GetResourceStatusReason')
            ->willReturn($resourceStatusReasonId);

        $this->page->expects($this->once())
            ->method('GetResourceStatusReferenceNumber')
            ->willReturn($referenceNumber);

        $this->reservationsService->expects($this->once())
            ->method('LoadFiltered')
            ->with(
                $this->isNull(),
                $this->isNull(),
                $this->anything(),
                $this->anything(),
                $this->equalTo(new ReservationFilter(null, null, $referenceNumber, null, null, null, null, null)),
                $this->equalTo($this->fakeUser)
            )
            ->willReturn($pageableReservations);

        $this->resourceRepository->expects($this->exactly(2))
            ->method('LoadById')
            ->willReturnMap(
                [
                    [1, $resource1],
                    [2, $resource2]
                ]
            );

        $this->resourceRepository->expects($this->exactly(2))
            ->method('Update')
            ->with($this->anything());

        $this->presenter->UpdateResourceStatus();

        $this->assertEquals($resourceStatusId, $resource1->GetStatusId());
        $this->assertEquals($resourceStatusReasonId, $resource1->GetStatusReasonId());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidReferenceNumberProvider(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            // ReservationFilter treats '0' as empty and drops the condition.
            'zero' => ['0'],
            // The page reads reference_number[]=x as null, but the interface
            // getter is untyped, so another implementation can return an
            // array.
            'array' => [['abc123']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidReferenceNumberProvider')]
    public function testDoesNotUpdateReservationResourceStatusesWithoutReferenceNumber(mixed $referenceNumber)
    {
        $this->page->expects($this->once())
            ->method('CanUpdateResourceStatuses')
            ->willReturn(true);

        $this->page->expects($this->once())
            ->method('GetUpdateScope')
            ->willReturn('all');

        $this->page->expects($this->once())
            ->method('GetResourceStatusReferenceNumber')
            ->willReturn($referenceNumber);

        $this->reservationsService->expects($this->never())
            ->method('LoadFiltered');

        $this->resourceRepository->expects($this->never())
            ->method('LoadById');

        $this->resourceRepository->expects($this->never())
            ->method('Update');

        $this->presenter->UpdateResourceStatus();
    }

    public function testLoadsReservation()
    {
        $referenceNumber = 'rn';

        $reservationView = new ReservationView();

        $this->page->expects($this->once())
            ->method('GetReferenceNumber')
            ->willReturn($referenceNumber);

        $this->reservationsService->expects($this->once())
            ->method('LoadByReferenceNumber')
            ->with($this->equalTo($referenceNumber), $this->equalTo($this->fakeUser))
            ->willReturn($reservationView);

        $this->page->expects($this->once())
            ->method('SetReservationJson')
            ->with($this->equalTo($reservationView));

        $this->presenter->ProcessDataRequest('load');
    }

    public function testUpdatesReservationAttribute()
    {
        $referenceNumber = 'rn';
        $attrId = '15';
        $attrValue = 'val';

        $this->page->expects($this->once())
            ->method('GetReferenceNumber')
            ->willReturn($referenceNumber);

        $this->page->expects($this->once())
            ->method('GetName')
            ->willReturn(FormKeys::ATTRIBUTE_PREFIX . $attrId);

        $this->page->expects($this->once())
            ->method('GetValue')
            ->willReturn($attrValue);

        $this->reservationsService->expects($this->once())
            ->method('UpdateAttribute')
            ->with($this->equalTo($referenceNumber), $this->equalTo($attrId), $this->equalTo($attrValue), $this->equalTo($this->fakeUser))
            ->willReturn([]);

        $this->presenter->UpdateAttribute();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function missingAttributeNameProvider(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'prefix only' => [FormKeys::ATTRIBUTE_PREFIX],
            'no prefix' => ['foo'],
            'submitted as name[]' => [[FormKeys::ATTRIBUTE_PREFIX . '1']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingAttributeNameProvider')]
    public function testDoesNotUpdateReservationAttributeWithoutAttributeName(mixed $attributeName)
    {
        $this->page->expects($this->once())
            ->method('GetReferenceNumber')
            ->willReturn('rn');

        $this->page->expects($this->once())
            ->method('GetName')
            ->willReturn($attributeName);

        $this->reservationsService->expects($this->never())
            ->method('UpdateAttribute');

        $this->page->expects($this->once())
            ->method('BindAttributeUpdateErrors')
            ->with($this->equalTo(['CustomAttributeInvalidAttribute']));

        $this->presenter->UpdateAttribute();
    }

    public function testDoesNotUpdateReservationAttributeWithNestedValue()
    {
        $this->page->method('GetReferenceNumber')->willReturn('rn');
        $this->page->method('GetName')->willReturn(FormKeys::ATTRIBUTE_PREFIX . '1');
        // Sent as value[][]=x.
        $this->page->method('GetValue')->willReturn([['nested']]);

        $this->reservationsService->expects($this->never())
            ->method('UpdateAttribute');

        $this->page->expects($this->once())
            ->method('BindAttributeUpdateErrors')
            ->with($this->equalTo(['CustomAttributeInvalidAttribute']));

        $this->presenter->UpdateAttribute();
    }

    public function testImportsReservations()
    {
        ReferenceNumberGenerator::$__referenceNumber = 'test';
        $this->fakeUser->IsAdmin = true;

        $importFile = new FakeUploadedFile();
        $importFile->Contents = "email,resource names,title,description,begin,end,att1,att2\n" .
            "u@e.com,\"r1,r2\",title,description,1/2/17 8:30 am,1/2/17 9:30 am,a1value,a2value\n" .
            "u2@e.com,r2,title2,description2,1/4/17 8:30 pm,1/4/17 22:00,,\n" .
            "madeupuser,r2,title2,description2,1/4/17 8:30 pm,1/4/17 22:00,,\n" .
            "u@e.com,makeupresource,title2,description2,1/4/17 8:30 pm,1/4/17 22:00,,\n" .
            'u@e.com,r2,title2,description2,unparseabledate,1/4/17 22:00,,';

        $attributes = [new TestCustomAttribute(1, 'att1'), new TestCustomAttribute(2, 'att2'), new TestCustomAttribute(3, 'att3')];

        $resources = [new FakeBookableResource(1, 'r1'), new FakeBookableResource(2, 'r2')];

        $users = [new FakeUser(1, 'u@e.com'), new FakeUser(2, 'u2@e.com')];

        $res1 = ReservationSeries::Create(1, $resources[0], 'title', 'description', DateRange::Create('2017-1-2 8:30', '2017-1-2 9:30', $this->fakeUser->Timezone), new RepeatNone(), $this->fakeUser);
        $res1->AddResource($resources[1]);
        $res1->ChangeAttributeValues(values: AttributeValues::fromArray(values: [1 => 'a1value', 2 => 'a2value']));

        $res2 = ReservationSeries::Create(2, $resources[1], 'title2', 'description2', DateRange::Create('2017-1-4 20:30', '2017-1-4 22:00', $this->fakeUser->Timezone), new RepeatNone(), $this->fakeUser);

        $this->page->expects($this->once())
            ->method('GetImportFile')
            ->willReturn($importFile);

        $this->attributeService->expects($this->once())
            ->method('GetByCategory')
            ->with($this->equalTo(CustomAttributeCategory::RESERVATION))
            ->willReturn($attributes);
        $this->ApplyingTheEditRuleTo(attributes: $attributes);

        $this->resourceRepository->expects($this->once())
            ->method('GetResourceList')
            ->willReturn($resources);

        $this->userRepository->expects($this->once())
            ->method('GetAll')
            ->willReturn($users);

        $matcher = $this->exactly(2);
        $this->reservationsService->expects($matcher)
            ->method('UnsafeAdd')
            ->willReturnCallback(function ($res) use ($matcher, $res1, $res2) {
                match ($matcher->numberOfInvocations()) {
                    1 => $this->assertEquals($res, $res1),
                    2 => $this->assertEquals($res, $res2),
                    default => $this->fail('Unexpected invocation ' . $matcher->numberOfInvocations()),
                };
            });

        $this->page->expects($this->once())
            ->method('SetImportResult')
            ->with($this->equalTo(new CsvImportResult(2, [], ['Invalid data in row 3. Ensure the user and resource in this row exist.', 'Invalid data in row 4. Ensure the user and resource in this row exist.', 'Invalid data in row 5'])));

        $this->presenter->ImportReservations();
    }

    public function testAnInvalidImportedValueIsNotStoredAndIsReported()
    {
        $this->fakeUser->IsAdmin = true;

        $importFile = new FakeUploadedFile();
        $importFile->Contents = "email,resource names,title,description,begin,end,Colour\n" .
            ",r1,skipped,description,1/1/17 8:30 am,1/1/17 9:30 am,a\n" .
            "u@e.com,r1,title,description,1/2/17 8:30 am,1/2/17 9:30 am,a\n" .
            'u@e.com,r1,title2,description2,1/4/17 8:30 pm,1/4/17 10:00 pm,c';
        $attribute = new CustomAttribute(
            id: 7,
            label: 'Colour',
            type: CustomAttributeTypes::SELECT_LIST,
            category: CustomAttributeCategory::RESERVATION,
            regex: null,
            required: false,
            possibleValues: 'a,b',
            sortOrder: 0
        );
        $added = [];

        $this->page->method('GetImportFile')->willReturn($importFile);
        $this->attributeService->method('GetByCategory')->willReturn([$attribute]);
        $this->ApplyingTheEditRuleTo(attributes: [$attribute]);
        $this->resourceRepository->method('GetResourceList')->willReturn([new FakeBookableResource(resourceId: 1, name: 'r1')]);
        $this->userRepository->method('GetAll')->willReturn([new FakeUser(userId: 1, email: 'u@e.com')]);
        $this->reservationsService->method('UnsafeAdd')->willReturnCallback(function (ReservationSeries $series) use (&$added): void {
            $added[] = $series;
        });
        $this->page->expects($this->once())->method('SetImportResult')->with($this->callback(function (CsvImportResult $result): bool {
            $this->assertSame(2, $result->importCount);
            $this->assertSame([1], $result->skippedRows);
            $this->assertSame(['Invalid value for Colour in row 3'], $result->messages);

            return true;
        }));

        $this->presenter->ImportReservations();

        $this->assertCount(2, $added);
        $this->assertSame('a', $added[0]->GetAttributeValue(7));
        $this->assertNull($added[1]->GetAttributeValue(7));
    }

    public function testImportStoresZero(): void
    {
        $this->fakeUser->IsAdmin = true;
        $importFile = new FakeUploadedFile();
        $importFile->Contents = "email,resource names,title,description,begin,end,Count\n" .
            'u@e.com,r1,title,description,1/2/17 8:30 am,1/2/17 9:30 am,0';
        $attribute = new CustomAttribute(id: 7, label: 'Count', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::RESERVATION, regex: null, required: false, possibleValues: null, sortOrder: 0);
        $added = [];

        $this->page->method('GetImportFile')->willReturn($importFile);
        $this->attributeService->method('GetByCategory')->willReturn([$attribute]);
        $this->ApplyingTheEditRuleTo(attributes: [$attribute]);
        $this->resourceRepository->method('GetResourceList')->willReturn([new FakeBookableResource(resourceId: 1, name: 'r1')]);
        $this->userRepository->method('GetAll')->willReturn([new FakeUser(userId: 1, email: 'u@e.com')]);
        $this->reservationsService->method('UnsafeAdd')->willReturnCallback(function (ReservationSeries $series) use (&$added): void {
            $added[] = $series;
        });

        $this->presenter->ImportReservations();

        $this->assertCount(1, $added);
        $this->assertSame('0', $added[0]->GetAttributeValue(7));
    }

    public function testDeletesMultiple()
    {
        $ids = [1, 2];

        $this->page->expects($this->once())
            ->method('GetDeletedReservationIds')
            ->willReturn($ids);

        $matcher = $this->exactly(2);
        $this->reservationsService->expects($matcher)
            ->method('UnsafeDelete')
            ->willReturnCallback(function (int $id, UserSession $session) use ($matcher) {
                $this->assertEquals($this->fakeUser, $session);
                match ($matcher->numberOfInvocations()) {
                    1 => $this->assertEquals(1, $id),
                    2 => $this->assertEquals(2, $id),
                    default => $this->fail('Unexpected invocation ' . $matcher->numberOfInvocations()),
                };
            });

        $this->presenter->DeleteMultiple();
    }

    /**
     * @param Date $startDate
     * @param Date $endDate
     * @param string $referenceNumber
     * @param int $scheduleId
     * @param int $resourceId
     * @param int $userId
     * @param int $statusId
     * @param int|null $resourceStatusId
     * @param int|null $resourceStatusReasonId
     * @param array<int, string>|null $attributeValues
     * @param CustomAttribute[] $attributeDefinitions
     * @return ReservationFilter
     */
    private function GetExpectedFilter(
        $startDate = null,
        $endDate = null,
        $referenceNumber = null,
        $scheduleId = null,
        $resourceId = null,
        $userId = null,
        $statusId = null,
        $resourceStatusId = null,
        $resourceStatusReasonId = null,
        $attributeValues = null,
        array $attributeDefinitions = []
    ) {
        return new ReservationFilter(
            startDate: $startDate,
            endDate: $endDate,
            referenceNumber: $referenceNumber,
            scheduleId: $scheduleId,
            resourceId: $resourceId,
            userId: $userId,
            statusId: $statusId,
            resourceStatusId: $resourceStatusId,
            resourceStatusReasonId: $resourceStatusReasonId,
            attributeValues: $attributeValues,
            attributeDefinitions: $attributeDefinitions,
        );
    }

    private static function ReservationAttribute(int $id, AttributeAccessLevel $viewLevel = AttributeAccessLevel::Everyone): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: "attribute {$id}",
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Reservation,
            access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
        ));
    }

    private function getReservations()
    {
        $reservations = [];
        for ($i = 1; $i <= 10; $i++) {
            $r1 = new ReservationItemView();
            $r1->SeriesId = $i;
            $reservations[] = $r1;
        }

        return $reservations;
    }

    /**
     * @param CustomAttribute[] $attributes
     */
    private function ApplyingTheEditRuleTo(array $attributes): void
    {
        $this->attributeService->method('ApplyEdit')->willReturnCallback(
            static fn (int $category, AttributeSubject $subject, AccessContext $access, AttributeValues $stored, SubmittedAttributeValues $submitted): AttributeValues => AttributeEdit::apply(
                definitions: array_map(callback: static fn (CustomAttribute $attribute): AttributeDefinition => $attribute->Definition(), array: $attributes),
                subject: $subject,
                access: $access,
                stored: $stored,
                submitted: $submitted,
            )
        );
    }
}
