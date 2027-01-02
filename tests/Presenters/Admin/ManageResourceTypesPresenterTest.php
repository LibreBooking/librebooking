<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Admin/ManageResourceTypesPresenter.php');

class ManageResourceTypesPresenterTest extends TestBase
{
    /**
     * @var ManageResourceTypesPresenter
     */
    private $presenter;

    private IManageResourceTypesPage&\PHPUnit\Framework\MockObject\Stub $page;

    /**
     * @var IResourceRepository|PHPUnit\Framework\MockObject\MockObject
     */
    private $resourceRepository;

    private IAttributeService&\PHPUnit\Framework\MockObject\Stub $attributeService;

    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createStub('IManageResourceTypesPage');
        $this->resourceRepository = $this->createMock('IResourceRepository');
        $this->attributeService = $this->createStub('IAttributeService');

        $this->presenter = $this->CreatePresenter();
    }

    private function CreatePresenter(
        ?IManageResourceTypesPage $page = null,
        ?IAttributeService $attributeService = null,
    ): ManageResourceTypesPresenter {
        return new ManageResourceTypesPresenter(
            page: $page ?? $this->page,
            resourceRepository: $this->resourceRepository,
            attributeService: $attributeService ?? $this->attributeService,
        );
    }

    public function testBindsResourceTypes()
    {
        $types = [new ResourceType(1, 'name', 'desc')];

        $attributes = [new FakeCustomAttribute(1)];

        $this->resourceRepository
                ->expects($this->once())
        ->method('GetResourceTypes')
        ->willReturn($types);

        $attributeService = $this->createMock('IAttributeService');
        $attributeService
                ->expects($this->once())
        ->method('GetByCategory')
        ->with($this->equalTo(CustomAttributeCategory::RESOURCE_TYPE))
        ->willReturn($attributes);

        $page = $this->createMock('IManageResourceTypesPage');
        $page
                ->expects($this->once())
        ->method('BindResourceTypes')
        ->with($this->equalTo($types));

        $page
                ->expects($this->once())
        ->method('BindAttributeList')
        ->with($this->equalTo($attributes));

        $this->CreatePresenter(page: $page, attributeService: $attributeService)->PageLoad();
    }

    public function testAddsNewResourceType()
    {
        $name = 'name';
        $description = 'description';
        $page = $this->createMock('IManageResourceTypesPage');
        $page->expects($this->once())
        ->method('GetResourceTypeName')
        ->willReturn($name);

        $page->expects($this->once())
        ->method('GetDescription')
        ->willReturn($description);

        $type = ResourceType::CreateNew($name, $description);

        $this->resourceRepository
                ->expects($this->once())
        ->method('AddResourceType')
        ->with($this->equalTo($type));

        $this->CreatePresenter(page: $page)->Add();
    }

    public function testUpdatesResourceType()
    {
        $id = 1232;
        $name = 'name';
        $description = 'description';

        $resourceType = new ResourceType($id, $name, $description);

        $page = $this->createMock('IManageResourceTypesPage');
        $page
                ->expects($this->once())
        ->method('GetId')
        ->willReturn($id);

        $page
                ->expects($this->once())
        ->method('GetResourceTypeName')
        ->willReturn($id);

        $page
                ->expects($this->once())
        ->method('GetDescription')
        ->willReturn($id);

        $this->resourceRepository
                ->expects($this->once())
        ->method('LoadResourceType')
        ->with($this->equalTo($id))
        ->willReturn($resourceType);

        $this->resourceRepository
                ->expects($this->once())
        ->method('UpdateResourceType')
        ->with($this->equalTo($resourceType));

        $this->CreatePresenter(page: $page)->Update();
    }

    public function testDeletesResourceType()
    {
        $id = 9919;

        $page = $this->createMock('IManageResourceTypesPage');
        $page
                ->expects($this->once())
        ->method('GetId')
        ->willReturn($id);

        $this->resourceRepository
                        ->expects($this->once())
                ->method('RemoveResourceType')
                ->with($this->equalTo($id));

        $this->CreatePresenter(page: $page)->Delete();
    }

    public function testChangesAttribute(): void
    {
        $id = 9919;
        $type = new ResourceType($id, 'name', 'description');

        $this->page->method('GetId')->willReturn($id);
        $this->page->method('GetName')->willReturn(FormKeys::ATTRIBUTE_PREFIX . '5');
        $this->page->method('GetValue')->willReturn('value');

        $this->resourceRepository->expects($this->once())
            ->method('LoadResourceType')
            ->with($this->equalTo($id))
            ->willReturn($type);

        $this->resourceRepository->expects($this->once())
            ->method('UpdateResourceType')
            ->with($this->identicalTo($type));

        $this->presenter->ChangeAttribute();

        $this->assertSame('value', $type->GetAttributeValue('5'));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function missingAttributeNameProvider(): array
    {
        return [
            'missing' => [null],
            'empty' => [''],
            'prefix only' => [FormKeys::ATTRIBUTE_PREFIX],
            'no prefix' => ['foo'],
            'submitted as name[]' => [[FormKeys::ATTRIBUTE_PREFIX . '5']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingAttributeNameProvider')]
    public function testDoesNotChangeAttributeWithoutAttributeName(mixed $attributeName): void
    {
        $this->page->method('GetId')->willReturn(9919);
        $this->page->method('GetName')->willReturn($attributeName);
        $this->page->method('GetValue')->willReturn('value');

        $this->resourceRepository->expects($this->never())
            ->method('UpdateResourceType');

        $this->presenter->ChangeAttribute();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingAttributeNameProvider')]
    public function testAttributeChangeWithoutAttributeNameFailsValidation(mixed $attributeName): void
    {
        $page = $this->createMock('IManageResourceTypesPage');
        $page->method('GetAction')->willReturn(ManageResourceTypesActions::ChangeAttribute);
        $page->method('GetId')->willReturn(9919);
        $page->method('GetName')->willReturn($attributeName);
        $page->method('GetValue')->willReturn('value');

        $validator = null;
        $page->expects($this->once())
            ->method('RegisterValidator')
            ->willReturnCallback(function ($validatorId, $registered) use (&$validator) {
                $validator = $registered;
            });
        $page->method('IsValid')->willReturn(false);

        $this->resourceRepository->expects($this->never())
            ->method('UpdateResourceType');

        $this->CreatePresenter(page: $page)->ProcessAction();

        $this->assertInstanceOf(AttributeValidatorInline::class, $validator);
        $validator->Validate();
        $this->assertFalse($validator->IsValid());
        $this->assertSame(['CustomAttributeInvalidAttribute'], $validator->Messages());
    }
}
