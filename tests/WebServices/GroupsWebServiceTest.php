<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/GroupsWebService.php');

class GroupsWebServiceTest extends TestBase
{
    /**
     * @var FakeRestServer
     */
    private $server;

    private IGroupRepository&\PHPUnit\Framework\MockObject\Stub $groupRepository;

    private IGroupViewRepository&\PHPUnit\Framework\MockObject\Stub $groupViewRepository;

    public function setUp(): void
    {
        parent::setup();

        $this->server = new FakeRestServer();
        $this->groupRepository = $this->createStub('IGroupRepository');
        $this->groupViewRepository = $this->createStub('IGroupViewRepository');
    }

    private function createService(
        ?IGroupRepository $groupRepository = null,
        ?IGroupViewRepository $groupViewRepository = null
    ): GroupsWebService {
        return new GroupsWebService(
            server: $this->server,
            groupRepository: $groupRepository ?? $this->groupRepository,
            groupViewRepository: $groupViewRepository ?? $this->groupViewRepository
        );
    }

    public function testGetsAllGroups()
    {
        $groupId = 123232;
        $groupItemView = new GroupItemView($groupId, 'name');
        $groupItemView->Id = $groupId;

        $list = [$groupItemView];
        $groups = new PageableData($list);

        $groupViewRepository = $this->createMock(IGroupViewRepository::class);
        $groupViewRepository->expects($this->once())
                ->method('GetList')
                ->with($this->isNull(), $this->isNull())
                ->willReturn($groups);

        $this->createService(groupViewRepository: $groupViewRepository)->GetGroups();

        $expectedResponse = new GroupsResponse($this->server, $list);
        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testGetsASingleGroup()
    {
        $groupId = 999;
        $group = new FakeGroup($groupId);

        $groupRepository = $this->createMock(IGroupRepository::class);
        $groupRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($groupId))
                ->willReturn($group);

        $expectedResponse = new GroupResponse($this->server, $group);

        $this->createService(groupRepository: $groupRepository)->GetGroup($groupId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testWhenGroupIsNotFound()
    {
        $groupId = 999;
        $groupRepository = $this->createMock(IGroupRepository::class);
        $groupRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($groupId))
                ->willReturn(null);

        $expectedResponse = RestResponse::NotFound();

        $this->createService(groupRepository: $groupRepository)->GetGroup($groupId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
        $this->assertEquals(RestResponse::NOT_FOUND_CODE, $this->server->_LastResponseCode);
    }
}
