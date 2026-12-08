<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'tests/fakes/namespace.php');

/**
 * ResourceRepository::GetResourceGroups(). The other ResourceRepository tests are in
 * ResourceRepositoryTest_BROKEN.php, which does not run.
 */
class ResourceRepositoryResourceGroupsTest extends TestBase
{
    private const int GROUP_ID = 1;
    private const int AVAILABLE_RESOURCE_ID = 1;
    private const int HIDDEN_RESOURCE_ID = 2;

    private ResourceRepository $repository;

    public function setUp(): void
    {
        parent::setUp();
        $this->repository = new ResourceRepository();
    }

    public function testLeavesHiddenResourcesOutOfTheirGroupsByDefault(): void
    {
        $this->givenAGroupWithAnAvailableAndAHiddenResource();

        $tree = $this->repository->GetResourceGroups();

        $this->assertEquals([self::AVAILABLE_RESOURCE_ID], $tree->GetResourceIds(self::GROUP_ID));
    }

    public function testPlacesHiddenResourcesInTheirGroupsWhenAsked(): void
    {
        $this->givenAGroupWithAnAvailableAndAHiddenResource();

        $tree = $this->repository->GetResourceGroups(includeHidden: true);

        $this->assertEquals(
            [self::AVAILABLE_RESOURCE_ID, self::HIDDEN_RESOURCE_ID],
            $tree->GetResourceIds(self::GROUP_ID)
        );
    }

    private function givenAGroupWithAnAvailableAndAHiddenResource(): void
    {
        $groups = (new ResourceGroupRow())->With(groupId: self::GROUP_ID, groupName: 'group');

        $assignments = (new ResourceGroupAssignmentRow())
            ->With(resourceId: self::AVAILABLE_RESOURCE_ID, resourceName: 'available', groupId: self::GROUP_ID)
            ->With(
                resourceId: self::HIDDEN_RESOURCE_ID,
                resourceName: 'hidden',
                groupId: self::GROUP_ID,
                statusId: ResourceStatus::HIDDEN
            );

        $resources = (new FakeResourceAccess())
            ->With(id: self::AVAILABLE_RESOURCE_ID, name: 'available')
            ->With(id: self::HIDDEN_RESOURCE_ID, name: 'hidden');

        // GetResourceGroups() reads the groups, then the assignments, then the resources.
        $this->db->SetRow(readerCount: 0, rows: $groups->Rows());
        $this->db->SetRow(readerCount: 1, rows: $assignments->Rows());
        $this->db->SetRow(readerCount: 2, rows: $resources->Rows());
    }
}
