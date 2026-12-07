<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Admin/ManageResourceStatusPresenter.php');

class ManageResourceStatusPresenterTest extends TestBase
{
    public function testBindsEveryStatusEvenWithoutReasons(): void
    {
        $reason = new ResourceStatusReason(id: 1, statusId: ResourceStatus::UNAVAILABLE, description: 'Maintenance');

        $resourceRepository = $this->createMock(IResourceRepository::class);
        $resourceRepository->method('GetStatusReasons')->willReturn([$reason]);

        $page = $this->createMock(IManageResourceStatusPage::class);
        $page->expects($this->once())
            ->method('BindResourceStatusReasons')
            ->with($this->identicalTo([
                ResourceStatus::AVAILABLE => [],
                ResourceStatus::UNAVAILABLE => [$reason],
                ResourceStatus::HIDDEN => [],
            ]));

        $presenter = new ManageResourceStatusPresenter(page: $page, resourceRepository: $resourceRepository);
        $presenter->PageLoad();
    }
}
