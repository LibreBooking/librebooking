<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'WebServices/Requests/CustomAttributes/CustomAttributeRequest.php');
require_once(ROOT_DIR . 'WebServices/Controllers/AttributeSaveController.php');

class AttributeSaveControllerTest extends TestBase
{
    /**
     * @var AttributeSaveController
     */
    private $controller;

    /**
     * @var FakeAttributeRepository
     */
    private $attributeRepository;
    private $session;

    public function setUp(): void
    {
        parent::setup();

        $this->attributeRepository = new FakeAttributeRepository();
        $this->controller = new AttributeSaveController($this->attributeRepository);
        $this->session = new FakeWebServiceUserSession(1);
    }

    public function testAddsAttribute()
    {
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = CustomAttributeTypes::SELECT_LIST;
        $request->categoryId = CustomAttributeCategory::USER;
        $request->regex = 'regex';
        $request->required = true;
        $request->possibleValues = '1,2,3';
        $request->sortOrder = 9;
        $request->appliesToIds = [100];

        $result = $this->controller->Create($request, $this->session);

        $this->assertEquals(true, $result->WasSuccessful());
        $this->assertEquals($this->attributeRepository->_LastCreateId, $result->AttributeId());

        $expected = CustomAttribute::Create(
            $request->label,
            $request->type,
            $request->categoryId,
            $request->regex,
            $request->required,
            $request->possibleValues,
            $request->sortOrder,
            $request->appliesToIds,
            $request->adminOnly
        );
        $expected->WithIsPrivate($request->isPrivate);
        $this->assertEquals($expected, $this->attributeRepository->_Added);
    }

    public function testAddsDateAttribute()
    {
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = CustomAttributeTypes::DATETIME;
        $request->categoryId = CustomAttributeCategory::USER;

        $result = $this->controller->Create(request: $request, session: $this->session);

        $this->assertEquals(true, $result->WasSuccessful());
        $this->assertEquals(CustomAttributeTypes::DATETIME, $this->attributeRepository->_Added->Type());
    }

    public function testWhenAddRequestIsInvalid()
    {
        $request = new CustomAttributeRequest();

        $result = $this->controller->Create($request, $this->session);

        $this->assertEquals(false, $result->WasSuccessful());
    }

    public function testUpdatesAttribute()
    {
        $attributeId = 123;
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = CustomAttributeTypes::SELECT_LIST;
        $request->categoryId = CustomAttributeCategory::USER;
        $request->regex = 'regex';
        $request->required = true;
        $request->possibleValues = '1,2,3';
        $request->sortOrder = 9;
        $request->appliesToIds = [100];

        $result = $this->controller->Update($attributeId, $request, $this->session);

        $this->assertEquals(true, $result->WasSuccessful());
        $this->assertEquals($attributeId, $result->AttributeId());

        $expected = new CustomAttribute(
            $attributeId,
            $request->label,
            $request->type,
            $request->categoryId,
            $request->regex,
            $request->required,
            $request->possibleValues,
            $request->sortOrder,
            $request->appliesToIds
        );

        $this->assertEquals($expected, $this->attributeRepository->_Updated);
    }

    public function testUpdateAcceptsOptionsAsAnArray(): void
    {
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = CustomAttributeTypes::SELECT_LIST;
        $request->categoryId = CustomAttributeCategory::USER;
        $request->possibleValues = ['a', 'b'];

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertTrue($result->WasSuccessful());
        $this->assertSame('a,b', $this->attributeRepository->_Updated->PossibleValues());
    }

    /**
     * Create and update read "required" the same way, also when it comes as a string.
     */
    public function testCreateAndUpdateReadRequiredFalseAsAStringTheSameWay(): void
    {
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = CustomAttributeTypes::SINGLE_LINE_TEXTBOX;
        $request->categoryId = CustomAttributeCategory::USER;
        // The API copies the JSON without checking types, so a client can send a string
        $request->required = 'false'; // @phpstan-ignore assign.propertyType

        $this->controller->Create(request: $request, session: $this->session);
        $this->controller->Update(attributeId: 1, request: $request, session: $this->session);

        $this->assertFalse($this->attributeRepository->_Added->Required());
        $this->assertFalse($this->attributeRepository->_Updated->Required());
    }

    public function testUpdateKeepsTheStoredDescription(): void
    {
        $this->attributeRepository->_CustomAttribute->WithDescription('stored description');
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = CustomAttributeTypes::SINGLE_LINE_TEXTBOX;
        $request->categoryId = CustomAttributeCategory::USER;

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertTrue($result->WasSuccessful());
        $this->assertSame('stored description', $this->attributeRepository->_Updated->Description());
    }

    public function testWhenUpdateRequestIsInvalid()
    {
        $request = new CustomAttributeRequest();

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertEquals(false, $result->WasSuccessful());
    }

    public function testRejectsAnUnknownSecondaryCategory(): void
    {
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = CustomAttributeTypes::SINGLE_LINE_TEXTBOX;
        $request->categoryId = CustomAttributeCategory::RESERVATION;
        $request->secondaryCategoryId = 3;
        $request->secondaryEntityIds = [1];

        $result = $this->controller->Update(1, $request, $this->session);

        $this->assertFalse($result->WasSuccessful());
        $this->assertStringStartsWith('secondaryCategoryId is invalid', implode(separator: "\n", array: $result->Errors()));
        $this->assertNull($this->attributeRepository->_Updated);
    }

    /**
     * @return array<string, array{string, array<int|string>|string}>
     */
    public static function invalidIdLists(): array
    {
        return [
            'negative scope id' => ['appliesToIds', [-1, 4]],
            'scope id above the column maximum' => ['appliesToIds', [16777216]],
            'zero scope id' => ['appliesToIds', [0]],
            'comma list for the entity ids' => ['appliesToIds', '3,4'],
            'negative secondary id' => ['secondaryEntityIds', [-1, 4]],
            'secondary id above the column maximum' => ['secondaryEntityIds', [16777216]],
            'text instead of an id' => ['secondaryEntityIds', ['abc']],
        ];
    }

    /**
     * @param array<int|string>|string $ids
     */
    #[DataProvider('invalidIdLists')]
    public function testRejectsAnInvalidScopeId(string $property, array|string $ids): void
    {
        $request = new CustomAttributeRequest();
        $request->label = 'attributename';
        $request->type = CustomAttributeTypes::SINGLE_LINE_TEXTBOX;
        $request->categoryId = $property === 'appliesToIds' ? CustomAttributeCategory::USER : CustomAttributeCategory::RESERVATION;
        $request->secondaryCategoryId = CustomAttributeCategory::RESOURCE;
        $request->$property = $ids;

        $update = $this->controller->Update(1, $request, $this->session);
        $create = $this->controller->Create($request, $this->session);

        $this->assertFalse($update->WasSuccessful());
        $this->assertFalse($create->WasSuccessful());
        $this->assertStringStartsWith($property . ' is invalid', implode(separator: "\n", array: $update->Errors()));
        $this->assertNull($this->attributeRepository->_Updated);
        $this->assertNull($this->attributeRepository->_Added);
    }

    public function testDeletesAttribute()
    {
        $result = $this->controller->Delete(1, $this->session);

        $this->assertEquals(true, $result->WasSuccessful());
        $this->assertEquals(1, $result->AttributeId());
    }
}
