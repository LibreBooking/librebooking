<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'WebServices/AttributesWebService.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class AttributesWebServiceTest extends TestBase
{
    /**
     * @var IAttributeService|PHPUnit\Framework\MockObject\MockObject
     */
    private $attributeService;

    /**
     * @var AttributesWebService
     */
    private $service;

    /**
     * @var FakeRestServer
     */
    private $server;

    public function setUp(): void
    {
        parent::setup();

        $this->attributeService = $this->createMock('IAttributeService');
        $this->server = new FakeRestServer();

        $this->service = new AttributesWebService($this->server, $this->attributeService);
    }


    public function testGetsSingleAttribute()
    {
        $attributeId = 123;
        $attribute = new TestCustomAttribute($attributeId, 'label');

        $this->attributeService->expects($this->once())
                ->method('GetById')
                ->with($this->equalTo($attributeId))
                ->willReturn($attribute);

        $expectedResponse = new CustomAttributeDefinitionResponse($this->server, $attribute);

        $this->service->GetAttribute($attributeId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testWhenAttributeNotFound()
    {
        $attributeId = 123;

        $this->attributeService->expects($this->once())
                ->method('GetById')
                ->with($this->equalTo($attributeId))
                ->willReturn(null);

        $this->service->GetAttribute($attributeId);

        $this->assertEquals(RestResponse::NotFound(), $this->server->_LastResponse);
    }

    public function testGetsAttributesByCategory()
    {
        $attributes = [new TestCustomAttribute(1, 'label')];

        $categoryId = CustomAttributeCategory::RESERVATION;
        $this->attributeService->expects($this->once())
                ->method('GetByCategory')
                ->with($this->equalTo($categoryId))
                ->willReturn($attributes);

        $expectedResponse = new CustomAttributesResponse($this->server, $attributes);

        $this->service->GetAttributes($categoryId);

        $this->assertEquals($expectedResponse, $this->server->_LastResponse);
    }

    public function testResponseCarriesScopeLevelsAndDescription(): void
    {
        $attribute = CustomAttribute::Create(label: 'label', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::RESERVATION, regex: null, required: false, possibleValues: null, sortOrder: 1);
        $attribute->WithDescription('Shown below the field');
        $attribute->ChangeScope(scope: new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [2, 1]), new ScopeCondition(dimension: ScopeDimension::Resource, ids: [3])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Group, ids: [4])]),
        ]));
        $attribute->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Owner, editLevel: AttributeAccessLevel::Admin));

        $response = json_decode(json: json_encode(value: new CustomAttributeDefinitionResponse($this->server, $attribute)), associative: true);

        $this->assertSame('Shown below the field', $response['description']);
        $this->assertSame('owner', $response['viewLevel']);
        $this->assertSame('admin', $response['editLevel']);
        $this->assertSame(
            [
                [['dimension' => 'user', 'ids' => [1, 2]], ['dimension' => 'resource', 'ids' => [3]]],
                [['dimension' => 'group', 'ids' => [4]]],
            ],
            $response['scope']
        );
    }

    public function testResponseDerivesTheOldFieldsOnlyForOneCase(): void
    {
        $attribute = CustomAttribute::Create(label: 'label', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::RESERVATION, regex: null, required: false, possibleValues: null, sortOrder: 1);
        $attribute->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [3, 5])]));
        $attribute->ChangeAccess(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin));

        $one = json_decode(json: json_encode(value: new CustomAttributeDefinitionResponse($this->server, $attribute)), associative: true);

        $this->assertSame(CustomAttributeCategory::RESOURCE, $one['secondaryCategoryId']);
        $this->assertSame([3, 5], $one['secondaryEntityIds']);
        $this->assertSame(1, $one['adminOnly']);
        $this->assertFalse($one['isPrivate']);
        $this->assertSame([], $one['appliesToIds']);

        $attribute->ChangeScope(scope: new AttributeScope(cases: [
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [3])]),
            new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [4])]),
        ]));

        $two = json_decode(json: json_encode(value: new CustomAttributeDefinitionResponse($this->server, $attribute)), associative: true);

        $this->assertNull($two['secondaryCategoryId']);
        $this->assertSame([], $two['secondaryEntityIds']);
        $this->assertSame([], $two['appliesToIds']);
        $this->assertCount(2, $two['scope']);
    }

    public function testResponseDerivesTheOwnIdsForOneCase(): void
    {
        $attribute = CustomAttribute::Create(label: 'label', type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX, category: CustomAttributeCategory::USER, regex: null, required: false, possibleValues: null, sortOrder: 1);
        $attribute->ChangeScope(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [7]), new ScopeCondition(dimension: ScopeDimension::Group, ids: [2])]));

        $response = json_decode(json: json_encode(value: new CustomAttributeDefinitionResponse($this->server, $attribute)), associative: true);

        $this->assertSame([7], $response['appliesToIds']);
        $this->assertNull($response['secondaryCategoryId']);
    }
}
