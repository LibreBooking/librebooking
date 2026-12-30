<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/ResourceViewerViewResourcesPage.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeType;

class ViewResourcesPresenterTest extends TestBase
{
    public function testAdminLevelFiltersAreOfferedOnlyToApplicationAdmins(): void
    {
        $attributeService = new FakeAttributeService();
        $attributeService->_ByCategory[AttributeCategory::Resource->value] = [
            self::Attribute(id: 1, viewLevel: AttributeAccessLevel::Everyone),
            self::Attribute(id: 2, viewLevel: AttributeAccessLevel::Admin),
        ];
        $resourceRepository = $this->createStub(IResourceRepository::class);
        $resourceRepository->method('GetUserResourcePermissions')->willReturn([]);
        $resourceRepository->method('GetUserGroupResourcePermissions')->willReturn([]);
        $resourceRepository->method('GetResourceGroupsList')->willReturn([]);
        $resourceRepository->method('GetStatusReasons')->willReturn([]);
        $resourceRepository->method('GetResourceTypes')->willReturn([]);
        $resourceRepository->method('GetUserList')->willReturn(new PageableData([]));
        $scheduleRepository = $this->createStub(IScheduleRepository::class);
        $scheduleRepository->method('GetAll')->willReturn([]);
        $groupRepository = $this->createStub(IGroupViewRepository::class);
        $groupRepository->method('GetGroupsByRole')->willReturn([]);
        $page = $this->createMock(ResourceViewerViewResourcesPage::class);
        $page->method('GetFilterValues')->willReturn(new ResourceFilterValues());
        $offered = [];
        $page->method('BindAttributeFilters')->willReturnCallback(
            static function (array $attributes) use (&$offered): void {
                $offered[] = array_map(callback: static fn (CustomAttribute $attribute): int => $attribute->Id(), array: $attributes);
            }
        );
        $presenter = new ViewResourcesPresenter(
            page: $page,
            resourceRepo: $resourceRepository,
            scheduleRepo: $scheduleRepository,
            groupRepo: $groupRepository,
            attributeService: $attributeService,
        );

        // a resource admin: the list may hold resources it does not administer
        $presenter->PageLoad();
        $this->fakeUser->IsAdmin = true;
        $presenter->PageLoad();

        $this->assertSame([[1], [1, 2]], $offered);
    }

    private static function Attribute(int $id, AttributeAccessLevel $viewLevel): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: "a$id",
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Resource,
            access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
        ));
    }
}
