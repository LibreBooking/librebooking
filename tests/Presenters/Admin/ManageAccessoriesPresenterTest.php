<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Admin/ManageAccessoriesPage.php');

class ManageAccessoriesPresenterTest extends TestBase
{
    private IManageAccessoriesPage&\PHPUnit\Framework\MockObject\Stub $page;

    public IResourceRepository&\PHPUnit\Framework\MockObject\Stub $resourceRepository;

    public IAccessoryRepository&\PHPUnit\Framework\MockObject\Stub $accessoryRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createStub('IManageAccessoriesPage');
        $this->resourceRepository = $this->createStub('IResourceRepository');
        $this->accessoryRepository = $this->createStub('IAccessoryRepository');
    }

    public function teardown(): void
    {
        parent::teardown();
    }

    private function CreatePresenter(
        ?IManageAccessoriesPage $page = null,
        ?IResourceRepository $resourceRepository = null,
        ?IAccessoryRepository $accessoryRepository = null,
    ): ManageAccessoriesPresenter {
        return new ManageAccessoriesPresenter(
            page: $page ?? $this->page,
            resourceRepository: $resourceRepository ?? $this->resourceRepository,
            accessoryRepository: $accessoryRepository ?? $this->accessoryRepository,
        );
    }

    public function testWhenInitializing()
    {
        $accessories = [];
        $resources = [];

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository->expects($this->once())
            ->method('GetAccessoryList')
            ->willReturn($accessories);

        $resourceRepository->expects($this->once())
            ->method('GetResourceList')
            ->willReturn($resources);

        $page = $this->createMock('IManageAccessoriesPage');
        $page->expects($this->once())
            ->method('BindAccessories')
            ->with($this->equalTo($accessories));

        $page->expects($this->once())
            ->method('BindResources')
            ->with($this->equalTo($resources));

        $this->CreatePresenter(page: $page, resourceRepository: $resourceRepository)->PageLoad();
    }

    public function testWhenAdding()
    {
        $name = 'accessory';
        $quantity = 2;

        $expectedAccessory = Accessory::Create($name, $quantity);

        $page = $this->createMock('IManageAccessoriesPage');
        $page->expects($this->once())
                ->method('GetAccessoryName')
                ->willReturn($name);

        $page->expects($this->once())
                ->method('GetQuantityAvailable')
                ->willReturn($quantity);

        $accessoryRepository = $this->createMock('IAccessoryRepository');
        $accessoryRepository->expects($this->once())
            ->method('Add')
            ->with($this->equalTo($expectedAccessory));

        $this->CreatePresenter(page: $page, accessoryRepository: $accessoryRepository)->AddAccessory();
    }

    public function testWhenEditing()
    {
        $id = 1982;
        $name = 'accessory';
        $quantity = 2;

        $currentAccessory = new Accessory($id, 'lskdjfl', 18181);
        $expectedAccessory = new Accessory($id, $name, $quantity);

        $page = $this->createMock('IManageAccessoriesPage');
        $page->expects($this->once())
                ->method('GetAccessoryId')
                ->willReturn($id);

        $page->expects($this->once())
                ->method('GetAccessoryName')
                ->willReturn($name);

        $page->expects($this->once())
                ->method('GetQuantityAvailable')
                ->willReturn($quantity);

        $accessoryRepository = $this->createMock('IAccessoryRepository');
        $accessoryRepository->expects($this->once())
            ->method('LoadById')
            ->with($this->equalTo($id))
            ->willReturn($currentAccessory);

        $accessoryRepository->expects($this->once())
            ->method('Update')
            ->with($this->equalTo($expectedAccessory));

        $this->CreatePresenter(page: $page, accessoryRepository: $accessoryRepository)->ChangeAccessory();
    }

    public function testWhenDeleting()
    {
        $id = 1982;

        $page = $this->createMock('IManageAccessoriesPage');
        $page->expects($this->once())
                ->method('GetAccessoryId')
                ->willReturn($id);

        $accessoryRepository = $this->createMock('IAccessoryRepository');
        $accessoryRepository->expects($this->once())
            ->method('Delete')
            ->with($this->equalTo($id));

        $this->CreatePresenter(page: $page, accessoryRepository: $accessoryRepository)->DeleteAccessory();
    }

    public function testEditingUnknownAccessoryChangesNothing(): void
    {
        $this->page->method('GetAccessoryId')->willReturn(999);
        $this->page->method('GetAccessoryName')->willReturn('name');
        $this->page->method('GetQuantityAvailable')->willReturn(1);
        $accessoryRepository = $this->createMock('IAccessoryRepository');
        $accessoryRepository->method('LoadById')->willReturn(null);
        $accessoryRepository->expects($this->never())->method('Update');

        $this->CreatePresenter(accessoryRepository: $accessoryRepository)->ChangeAccessory();
    }

    public function testLoadingResourcesOfUnknownAccessoryBindsNoResources(): void
    {
        $page = $this->createMock('IManageAccessoriesPage');
        $page->method('GetAccessoryId')->willReturn(999);
        $this->accessoryRepository->method('LoadById')->willReturn(null);
        $page->expects($this->once())
            ->method('SetAccessoryResources')
            ->with($this->equalTo([]));

        $this->CreatePresenter(page: $page)->ProcessDataRequest('accessoryResources');
    }

    public function testChangingResourcesOfUnknownAccessoryChangesNothing(): void
    {
        $this->page->method('GetAccessoryId')->willReturn(999);
        $this->page->method('GetAccessoryResources')->willReturn([]);
        $this->page->method('GetAccessoryResourcesMinimums')->willReturn([]);
        $this->page->method('GetAccessoryResourcesMaximums')->willReturn([]);
        $accessoryRepository = $this->createMock('IAccessoryRepository');
        $accessoryRepository->method('LoadById')->willReturn(null);
        $accessoryRepository->expects($this->never())->method('Update');

        $this->CreatePresenter(accessoryRepository: $accessoryRepository)->ChangeAccessoryResources();
    }

    public function testChangesAccessoryResources(): void
    {
        $accessory = new Accessory(1, 'accessory', 10);

        // The form submits both quantities for every resource, keyed by
        // resource ID, whether or not the resource is selected.
        $this->page->method('GetAccessoryId')->willReturn(1);
        $this->page->method('GetAccessoryResources')->willReturn([5 => '5', 7 => '7']);
        $this->page->method('GetAccessoryResourcesMinimums')->willReturn([5 => '1', 6 => '', 7 => '']);
        $this->page->method('GetAccessoryResourcesMaximums')->willReturn([5 => '3', 6 => '', 7 => '']);
        $accessoryRepository = $this->createMock('IAccessoryRepository');
        $accessoryRepository->method('LoadById')->willReturn($accessory);
        $accessoryRepository->expects($this->once())
            ->method('Update')
            ->with($this->identicalTo($accessory));

        $this->CreatePresenter(accessoryRepository: $accessoryRepository)->ChangeAccessoryResources();

        // A blank quantity means no limit.
        $this->assertEquals(
            [new ResourceAccessory('5', '1', '3'), new ResourceAccessory('7', '', '')],
            $accessory->Resources()
        );
        $this->assertNull($accessory->Resources()[1]->MinQuantity);
        $this->assertNull($accessory->Resources()[1]->MaxQuantity);
    }

    public function testRemovesAllAccessoryResourcesWhenNoneAreSelected(): void
    {
        $accessory = new Accessory(1, 'accessory', 10);
        $accessory->ChangeResources([new ResourceAccessory('5', '1', '3')]);

        $this->page->method('GetAccessoryId')->willReturn(1);
        $this->page->method('GetAccessoryResources')->willReturn([]);
        $this->page->method('GetAccessoryResourcesMinimums')->willReturn([5 => '1']);
        $this->page->method('GetAccessoryResourcesMaximums')->willReturn([5 => '3']);
        $accessoryRepository = $this->createMock('IAccessoryRepository');
        $accessoryRepository->method('LoadById')->willReturn($accessory);
        $accessoryRepository->expects($this->once())->method('Update');

        $this->CreatePresenter(accessoryRepository: $accessoryRepository)->ChangeAccessoryResources();

        $this->assertSame([], $accessory->Resources());
    }

    /**
     * @return array<string, array{mixed, mixed, mixed}>
     */
    public static function malformedAccessoryResourcesProvider(): array
    {
        return [
            // resource=5&min=1&max=3
            'everything sent as a single value' => ['5', '1', '3'],
            // The quantities must be keyed by resource ID.
            'quantities sent as single values' => [['5'], '1', '3'],
            'quantities not keyed by resource' => [['5'], ['1'], ['3']],
            'no minimum for the resource' => [['5'], [6 => '1'], [5 => '3']],
            'no maximum for the resource' => [['5'], [5 => '1'], [6 => '3']],
            'no quantities at all' => [['5'], [], []],
            'nested minimum' => [['5'], [5 => ['1']], [5 => '3']],
            'nested maximum' => [['5'], [5 => '1'], [5 => ['3']]],
            'nested resource' => [[['5']], [5 => '1'], [5 => '3']],
            'second resource has no quantities' => [['5', '7'], [5 => '1'], [5 => '3']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedAccessoryResourcesProvider')]
    public function testMalformedAccessoryResourcesChangeNothing(mixed $resources, mixed $min, mixed $max): void
    {
        $existing = [new ResourceAccessory('9', '2', '4')];
        $accessory = new Accessory(1, 'accessory', 10);
        $accessory->ChangeResources($existing);

        $this->page->method('GetAccessoryId')->willReturn(1);
        $this->page->method('GetAccessoryResources')->willReturn($resources);
        $this->page->method('GetAccessoryResourcesMinimums')->willReturn($min);
        $this->page->method('GetAccessoryResourcesMaximums')->willReturn($max);
        $accessoryRepository = $this->createMock('IAccessoryRepository');
        $accessoryRepository->method('LoadById')->willReturn($accessory);
        $accessoryRepository->expects($this->never())->method('Update');

        $this->CreatePresenter(accessoryRepository: $accessoryRepository)->ChangeAccessoryResources();

        $this->assertSame($existing, $accessory->Resources());
    }
}
