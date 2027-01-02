<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Admin/ManageResourceGroupsPresenter.php');

class ManageResourceGroupsPresenterTest extends TestBase
{
    /**
     * @var ManageResourceGroupsPresenter
     */
    private $presenter;

    /**
     * @var IManageResourceGroupsPage|PHPUnit\Framework\MockObject\MockObject
     */
    private $page;

    private IResourceRepository&\PHPUnit\Framework\MockObject\Stub $resourceRepository;


    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createMock('IManageResourceGroupsPage');
        $this->resourceRepository = $this->createStub('IResourceRepository');

        $this->presenter = $this->CreatePresenter();
    }

    private function CreatePresenter(?IResourceRepository $resourceRepository = null): ManageResourceGroupsPresenter
    {
        return new ManageResourceGroupsPresenter(
            page: $this->page,
            resourceRepository: $resourceRepository ?? $this->resourceRepository,
        );
    }

    public function testBindsResourcesAndGroupsOnLoad()
    {
        $groupTree = new ResourceGroupTree();
        $resources = [];

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository
                ->expects($this->once())
        ->method('GetResourceGroups')
        ->with($this->anything(), $this->anything(), $this->isTrue())
        ->willReturn($groupTree);

        $resourceRepository
                ->expects($this->once())
        ->method('GetResourceList')
        ->willReturn($resources);

        $this->page
                ->expects($this->atLeastOnce())
        ->method('BindResourceGroups')
        ->with($this->equalTo($groupTree));

        $this->page
                ->expects($this->atLeastOnce())
        ->method('BindResources')
        ->with($this->equalTo($resources));

        $this->CreatePresenter(resourceRepository: $resourceRepository)->PageLoad();
    }

    public function testAddsResourceToGroup()
    {
        $resourceId = 1;
        $groupId = 2;

        $this->page
                ->expects($this->atLeastOnce())
        ->method('GetResourceId')
        ->willReturn($resourceId);

        $this->page
                ->expects($this->atLeastOnce())
        ->method('GetGroupId')
        ->willReturn($groupId);

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository
                ->expects($this->once())
        ->method('AddResourceToGroup')
        ->with($this->equalTo($resourceId), $this->equalTo($groupId));

        $this->CreatePresenter(resourceRepository: $resourceRepository)->AddResource();
    }

    public function testRemovesResourceFromGroup()
    {
        $resourceId = 1;
        $groupId = 2;

        $this->page
                ->expects($this->atLeastOnce())
        ->method('GetResourceId')
        ->willReturn($resourceId);

        $this->page
                ->expects($this->atLeastOnce())
        ->method('GetGroupId')
        ->willReturn($groupId);

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository
                ->expects($this->once())
        ->method('RemoveResourceFromGroup')
        ->with($this->equalTo($resourceId), $this->equalTo($groupId));

        $this->CreatePresenter(resourceRepository: $resourceRepository)->RemoveResource();
    }

    public function testMovesGroupNode()
    {
        $nodeId = 1;
        $targetId = 2;
        $nodeType = ResourceGroup::GROUP_TYPE;
        $previousNodeId = 'resource-2-3';

        $group = new ResourceGroup($nodeId, 'name', $previousNodeId);
        $group->MoveTo($targetId);

        $this->page
                ->expects($this->atLeastOnce())
        ->method('GetNodeId')
        ->willReturn($nodeId);

        $this->page
                ->expects($this->atLeastOnce())
        ->method('GetTargetNodeId')
        ->willReturn($targetId);

        $this->page
                ->expects($this->atLeastOnce())
        ->method('GetNodeType')
        ->willReturn($nodeType);

        $this->page
                ->expects($this->atLeastOnce())
        ->method('GetPreviousNodeId')
        ->willReturn($previousNodeId);

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository
                ->expects($this->once())
        ->method('LoadResourceGroup')
        ->with($this->equalTo($nodeId))
        ->willReturn($group);

        $resourceRepository
                ->expects($this->once())
        ->method('UpdateResourceGroup')
        ->with($group);

        $this->CreatePresenter(resourceRepository: $resourceRepository)->MoveNode();
    }

    public function testReportsAFailedActionToThePage()
    {
        $this->givenTheActionIsRequested(ManageResourceGroupsActions::AddResource);

        $this->resourceRepository
            ->method('AddResourceToGroup')
            ->willThrowException(new Exception('database error'));

        $this->page
            ->expects($this->once())
            ->method('SetActionFailed');

        $this->presenter->ProcessAction();
    }

    public function testDoesNotReportASuccessfulActionAsFailed()
    {
        $this->givenTheActionIsRequested(ManageResourceGroupsActions::AddResource);

        $resourceRepository = $this->createMock('IResourceRepository');
        $resourceRepository
            ->expects($this->once())
            ->method('AddResourceToGroup');

        $this->page
            ->expects($this->never())
            ->method('SetActionFailed');

        $this->CreatePresenter(resourceRepository: $resourceRepository)->ProcessAction();
    }

    private function givenTheActionIsRequested(string $action): void
    {
        $this->page->method('GetAction')->willReturn($action);
        $this->page->method('IsValid')->willReturn(true);
        $this->page->method('GetResourceId')->willReturn(1);
        $this->page->method('GetGroupId')->willReturn(2);
    }
}
