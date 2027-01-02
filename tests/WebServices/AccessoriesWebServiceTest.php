<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/AccessoriesWebService.php');


class AccessoriesWebServiceTest extends TestBase
{
    /**
     * @var FakeRestServer
     */
    private $server;

    private IResourceRepository&\PHPUnit\Framework\MockObject\Stub $resourceRepository;

    private IAccessoryRepository&\PHPUnit\Framework\MockObject\Stub $accessoryRepository;

    public function setUp(): void
    {
        $this->server = new FakeRestServer();
        $this->resourceRepository = $this->createStub('IResourceRepository');
        $this->accessoryRepository = $this->createStub('IAccessoryRepository');

        parent::setup();
    }

    private function createService(
        ?IResourceRepository $resourceRepository = null,
        ?IAccessoryRepository $accessoryRepository = null
    ): AccessoriesWebService {
        return new AccessoriesWebService(
            server: $this->server,
            resourceRepository: $resourceRepository ?? $this->resourceRepository,
            accessoryRepository: $accessoryRepository ?? $this->accessoryRepository
        );
    }

    public function testGetsAllAccessories()
    {
        $accessories = [new AccessoryDto(1, 'name', 23, 1)];

        $resourceRepository = $this->createMock(IResourceRepository::class);
        $resourceRepository->expects($this->once())
                ->method('GetAccessoryList')
                ->willReturn($accessories);

        $this->createService(resourceRepository: $resourceRepository)->GetAll();

        $this->assertEquals(new AccessoriesResponse($this->server, $accessories), $this->server->_LastResponse);
        $this->assertEquals(RestResponse::OK_CODE, $this->server->_LastResponseCode);
    }

    public function testGetsAccessoryById()
    {
        $accessoryId = 1233;

        $accessory = new Accessory($accessoryId, 'name', 123);

        $accessoryRepository = $this->createMock(IAccessoryRepository::class);
        $accessoryRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($accessoryId))
                ->willReturn($accessory);

        $this->createService(accessoryRepository: $accessoryRepository)->GetAccessory($accessoryId);

        $this->assertEquals(new AccessoryResponse($this->server, $accessory), $this->server->_LastResponse);
        $this->assertEquals(RestResponse::OK_CODE, $this->server->_LastResponseCode);
    }

    public function testWhenAccessoryNotFound()
    {
        $accessoryId = 1233;

        $accessoryRepository = $this->createMock(IAccessoryRepository::class);
        $accessoryRepository->expects($this->once())
                ->method('LoadById')
                ->with($this->equalTo($accessoryId))
                ->willReturn(null);

        $this->createService(accessoryRepository: $accessoryRepository)->GetAccessory($accessoryId);

        $this->assertEquals(RestResponse::NotFound(), $this->server->_LastResponse);
        $this->assertEquals(RestResponse::NOT_FOUND_CODE, $this->server->_LastResponseCode);
    }
}
