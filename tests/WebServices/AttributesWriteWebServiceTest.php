<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/AttributesWriteWebService.php');

class AttributesWriteWebServiceTest extends TestBase
{
    public function testUpdateOfAMissingAttributeIsNotFound(): void
    {
        $server = new FakeRestServer();
        $server->SetRequest(new CustomAttributeRequest());
        $controller = $this->createMock(IAttributeSaveController::class);
        $controller->method('Update')->willReturn(AttributeControllerResult::NotFound());

        (new AttributesWriteWebService($server, $controller))->Update(5);

        $this->assertEquals(RestResponse::NotFound(), $server->_LastResponse);
        $this->assertSame(RestResponse::NOT_FOUND_CODE, $server->_LastResponseCode);
    }
}
