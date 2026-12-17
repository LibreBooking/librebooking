<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeType;

require_once(ROOT_DIR . 'lib/Application/Schedule/namespace.php');

class ScheduleResourceFilterTest extends TestBase
{
    /**
     * @var IResourceRepository|PHPUnit\Framework\MockObject\MockObject
     */
    private $resourceRepository;

    /**
     * @var IAttributeService|PHPUnit\Framework\MockObject\MockObject
     */
    private $attributeService;

    public function setUp(): void
    {
        $this->resourceRepository = $this->createMock('IResourceRepository');
        $this->attributeService = $this->createMock('IAttributeService');

        parent::setup();
    }

    public function testReturnsAllWhenNoFilter()
    {
        $resource1 = new FakeBookableResource(1, 'resource1');
        $resource2 = new FakeBookableResource(2, 'resource2');
        $resource3 = new FakeBookableResource(3, 'resource3');
        $resource4 = new FakeBookableResource(4, 'resource4');
        $resources = [$resource1, $resource2, $resource3, $resource4];

        $filter = new ScheduleResourceFilter();
        $resourceIds = $filter->FilterResources(resources: $resources, resourceRepository: $this->resourceRepository, attributeService: $this->attributeService, viewer: null);

        $this->assertEquals(count($resources), count($resourceIds));
    }

    public function testFiltersByResourceId()
    {
        $resourceId = 10;

        $resource1 = new FakeBookableResource(1, 'resource1');
        $resource2 = new FakeBookableResource(2, 'resource2');
        $resource3 = new FakeBookableResource(3, 'resource3');
        $resource4 = new FakeBookableResource($resourceId, 'resource4');
        $resources = [$resource1, $resource2, $resource3, $resource4];

        $filter = new ScheduleResourceFilter();
        $filter->ResourceIds = [$resourceId];

        $resourceIds = $filter->FilterResources(resources: $resources, resourceRepository: $this->resourceRepository, attributeService: $this->attributeService, viewer: null);

        $this->assertEquals(1, count($resourceIds));
        $this->assertEquals($resourceId, $resourceIds[0]);
    }

    public function testConvertsResourceIdsToInts()
    {
        $filter = new ScheduleResourceFilter(resourceIds: ['3', '10', 7]);

        $this->assertSame([3, 10, 7], $filter->ResourceIds);
    }

    public function testDropsResourceIdsThatAreNotPositiveWholeNumbers()
    {
        $filter = new ScheduleResourceFilter(
            resourceIds: ['1,2', 'abc', '', '0', '-4', '5x', ' 6', '1.5', ['9'], null, '8']
        );

        $this->assertSame([8], $filter->ResourceIds);
    }

    public function testConvertsResourceIdsLoadedFromCookie()
    {
        $cookie = json_decode(
            json: '{"ScheduleId":1,"ResourceTypeId":null,"MinCapacity":null,'
                . '"ResourceAttributes":[],"ResourceTypeAttributes":[],'
                . '"ResourceIds":["4","2,3",5]}'
        );

        $filter = ScheduleResourceFilter::FromCookie($cookie);

        $this->assertSame([4, 5], $filter->ResourceIds);
    }

    public function testConvertsResourceTypeAndCapacityLoadedFromCookie()
    {
        $cookie = json_decode(
            json: '{"ScheduleId":1,"ResourceTypeId":"3","MinCapacity":"12",'
                . '"ResourceAttributes":[],"ResourceTypeAttributes":[],"ResourceIds":[]}'
        );

        $filter = ScheduleResourceFilter::FromCookie($cookie);

        $this->assertSame(3, $filter->ResourceTypeId);
        $this->assertSame(12, $filter->MinCapacity);
    }

    public function testDropsResourceTypeAndCapacityThatAreNotPositiveWholeNumbers()
    {
        $cookie = json_decode(
            json: '{"ScheduleId":1,"ResourceTypeId":"3x","MinCapacity":"-1",'
                . '"ResourceAttributes":[],"ResourceTypeAttributes":[],"ResourceIds":[]}'
        );

        $filter = ScheduleResourceFilter::FromCookie($cookie);

        $this->assertNull($filter->ResourceTypeId);
        $this->assertNull($filter->MinCapacity);
        $this->assertFalse($filter->HasFilter());
    }

    public function testResourceIdsMustBeAnArray()
    {
        $this->assertSame([], ScheduleResourceFilter::ToResourceIds(values: '4'));
        $this->assertSame([], ScheduleResourceFilter::ToResourceIds(values: null));
    }

    public function testFiltersByMinCapacity()
    {
        $minCapacity = 10;

        $resource1 = new FakeBookableResource(1, 'resource1');
        $resource1->SetMaxParticipants($minCapacity);

        $resource2 = new FakeBookableResource(2, 'resource2');
        $resource2->SetMaxParticipants($minCapacity - 1);

        $resource3 = new FakeBookableResource(3, 'resource3');
        $resource3->SetMaxParticipants($minCapacity + 1);

        $resources = [$resource1, $resource2, $resource3];

        $filter = new ScheduleResourceFilter();
        $filter->MinCapacity = $minCapacity;

        $resourceIds = $filter->FilterResources(resources: $resources, resourceRepository: $this->resourceRepository, attributeService: $this->attributeService, viewer: null);

        $this->assertEquals(2, count($resourceIds));
        $this->assertEquals(1, $resourceIds[0]);
        $this->assertEquals(3, $resourceIds[1]);
    }

    public function testFiltersByResourceType()
    {
        $resourceTypeId = 4;

        $resource1 = new FakeBookableResource(1, 'resource1');
        $resource1->SetResourceTypeId($resourceTypeId);

        $resource2 = new FakeBookableResource(2, 'resource2');
        $resource2->SetResourceTypeId(null);

        $resource3 = new FakeBookableResource(3, 'resource3');
        $resource3->SetResourceTypeId(10);

        $resources = [$resource1, $resource2, $resource3];

        $filter = new ScheduleResourceFilter();
        $filter->ResourceTypeId = $resourceTypeId;

        $resourceIds = $filter->FilterResources(resources: $resources, resourceRepository: $this->resourceRepository, attributeService: $this->attributeService, viewer: null);

        $this->assertEquals(1, count($resourceIds));
        $this->assertEquals(1, $resourceIds[0]);
    }

    public function testFiltersResourceCustomAttributes()
    {
        $checkbox = self::Attribute(id: 1, type: AttributeType::Checkbox, category: AttributeCategory::Resource);
        $text = self::Attribute(id: 2, type: AttributeType::MultiLineText, category: AttributeCategory::Resource);
        $this->GivenAttributes(category: CustomAttributeCategory::RESOURCE, attributes: [$checkbox, $text], values: [
            new AttributeEntityValue(attributeId: 1, entityId: 4, value: '1'),
            new AttributeEntityValue(attributeId: 2, entityId: 4, value: 'Something else'),
            new AttributeEntityValue(attributeId: 2, entityId: 1, value: 'something'),
            new AttributeEntityValue(attributeId: 2, entityId: 3, value: 'something'),
        ]);

        $filter = new ScheduleResourceFilter(resourceAttributes: [1 => '1', 2 => 'SOMETHING']);

        $resourceIds = $filter->FilterResources(resources: self::Resources(ids: [1, 2, 3, 4]), resourceRepository: $this->resourceRepository, attributeService: $this->attributeService, viewer: null);

        $this->assertSame([4], $resourceIds);
    }

    public function testFiltersResourceTypeCustomAttributes()
    {
        $checkbox = self::Attribute(id: 1, type: AttributeType::Checkbox, category: AttributeCategory::ResourceType);
        $text = self::Attribute(id: 2, type: AttributeType::MultiLineText, category: AttributeCategory::ResourceType);
        $this->GivenAttributes(category: CustomAttributeCategory::RESOURCE_TYPE, attributes: [$checkbox, $text], values: [
            new AttributeEntityValue(attributeId: 1, entityId: 4, value: '1'),
            new AttributeEntityValue(attributeId: 2, entityId: 4, value: 'something'),
            new AttributeEntityValue(attributeId: 2, entityId: 100, value: 'something'),
        ]);

        $filter = new ScheduleResourceFilter(resourceTypeAttributes: [1 => '1', 2 => 'something']);

        $resources = self::Resources(ids: [1, 2, 3, 4]);
        $resources[0]->SetResourceTypeId(100);
        $resources[1]->SetResourceTypeId(200);
        $resources[2]->SetResourceTypeId(4);

        $resourceIds = $filter->FilterResources(resources: $resources, resourceRepository: $this->resourceRepository, attributeService: $this->attributeService, viewer: null);

        $this->assertSame([3], $resourceIds);
    }

    public function testAMissingValueCountsAsNoForACheckbox()
    {
        $checkbox = self::Attribute(id: 1, type: AttributeType::Checkbox, category: AttributeCategory::Resource);
        $this->GivenAttributes(category: CustomAttributeCategory::RESOURCE, attributes: [$checkbox], values: [
            new AttributeEntityValue(attributeId: 1, entityId: 1, value: '1'),
            new AttributeEntityValue(attributeId: 1, entityId: 2, value: '0'),
        ]);

        $filter = new ScheduleResourceFilter(resourceAttributes: [1 => '0']);

        $resourceIds = $filter->FilterResources(resources: self::Resources(ids: [1, 2, 3]), resourceRepository: $this->resourceRepository, attributeService: $this->attributeService, viewer: null);

        $this->assertSame([2, 3], $resourceIds);
    }

    /**
     * @return array<string, array{Closure(): ?UserSession, list<int>, list<int>, list<int>}>
     */
    public static function viewersOfAnAdminLevelValue(): array
    {
        return [
            'an anonymous viewer does not filter' => [static fn (): ?UserSession => null, [], [1], [1, 2]],
            'the admin of one resource matches only that one' => [static fn (): UserSession => new FakeUserSession(), [1], [1, 2], [1]],
            'a group admin does not filter' => [static function (): UserSession {
                $groupAdmin = new FakeUserSession();
                $groupAdmin->IsResourceAdmin = false;
                $groupAdmin->IsGroupAdmin = true;
                return $groupAdmin;
            }, [], [1], [1, 2]],
        ];
    }

    /**
     * Only a value the viewer may see matches; a filter on a value it may not see is ignored.
     *
     * @param Closure(): ?UserSession $viewer
     * @param list<int> $adminOf the resources the viewer is an admin of
     * @param list<int> $withValue the resources that have the value
     * @param list<int> $expected
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('viewersOfAnAdminLevelValue')]
    public function testAnAdminLevelValueFiltersOnlyWhereTheViewerMaySeeIt(Closure $viewer, array $adminOf, array $withValue, array $expected): void
    {
        $adminOnly = self::Attribute(id: 1, type: AttributeType::SingleLineText, category: AttributeCategory::Resource, viewLevel: AttributeAccessLevel::Admin);
        $this->GivenAttributes(category: CustomAttributeCategory::RESOURCE, attributes: [$adminOnly], values: array_map(
            callback: static fn (int $resourceId): AttributeEntityValue => new AttributeEntityValue(attributeId: 1, entityId: $resourceId, value: 'secret'),
            array: $withValue,
        ));
        $this->fakePluginManager->authorizationPlugin = new class ($adminOf) extends FakeAuthorizationService {
            /**
             * @param list<int> $adminOf
             */
            public function __construct(private readonly array $adminOf)
            {
            }

            public function CanEditForResource(UserSession $userSession, IResource $resource)
            {
                return in_array(needle: $resource->GetId(), haystack: $this->adminOf);
            }
        };

        $filter = new ScheduleResourceFilter(resourceAttributes: [1 => 'secret']);

        $resourceIds = $filter->FilterResources(resources: self::Resources(ids: [1, 2]), resourceRepository: $this->resourceRepository, attributeService: $this->attributeService, viewer: $viewer());

        $this->assertSame($expected, $resourceIds);
    }

    public function testTheFilterSurvivesTheCookie()
    {
        $filter = new ScheduleResourceFilter(
            scheduleId: 1,
            resourceTypeId: 2,
            minCapacity: 3,
            resourceAttributes: [4 => 'a', 5 => '0'],
            resourceTypeAttributes: [6 => 'b'],
            resourceIds: [7, 8],
        );

        $restored = ScheduleResourceFilter::FromCookie(json_decode(json: json_encode(value: $filter)));

        $this->assertEquals($filter, $restored);
        $this->assertSame([4 => 'a', 5 => '0'], $restored->ResourceAttributes);
    }

    public function testFilterValuesSavedInTheOldCookieFormatAreDropped()
    {
        $cookie = json_decode(
            json: '{"ScheduleId":1,"ResourceTypeId":null,"MinCapacity":null,'
                . '"ResourceAttributes":[{"AttributeId":1,"Value":"x"}],"ResourceTypeAttributes":{"2":"y","3":""},"ResourceIds":[]}'
        );

        $filter = ScheduleResourceFilter::FromCookie($cookie);

        $this->assertSame([], $filter->ResourceAttributes);
        $this->assertSame([2 => 'y'], $filter->ResourceTypeAttributes);
    }

    /**
     * @param CustomAttribute[] $attributes
     * @param AttributeEntityValue[] $values
     */
    private function GivenAttributes(int $category, array $attributes, array $values): void
    {
        $list = new AttributeList();
        foreach ($attributes as $attribute) {
            $list->AddDefinition($attribute);
        }
        foreach ($values as $value) {
            $list->AddValue($value);
        }
        $this->attributeService->method('GetAttributes')->with($this->equalTo($category), $this->isNull())->willReturn($list);
        $this->attributeService->method('GetByCategory')->with($this->equalTo($category))->willReturn($attributes);
    }

    /**
     * @param int[] $ids
     * @return FakeBookableResource[]
     */
    private static function Resources(array $ids): array
    {
        return array_map(callback: static fn (int $id): FakeBookableResource => new FakeBookableResource(resourceId: $id, name: "resource{$id}"), array: $ids);
    }

    private static function Attribute(int $id, AttributeType $type, AttributeCategory $category, AttributeAccessLevel $viewLevel = AttributeAccessLevel::Everyone): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: "attribute {$id}",
            type: $type,
            category: $category,
            access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
        ));
    }
}
