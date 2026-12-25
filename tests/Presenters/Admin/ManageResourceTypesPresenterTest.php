<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Presenters/Admin/ManageResourceTypesPresenter.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\ScopeCase;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeValues;

class ManageResourceTypesPresenterTest extends TestBase
{
    /**
     * @var ManageResourceTypesPresenter
     */
    private $presenter;

    /**
     * @var IManageResourceTypesPage|PHPUnit\Framework\MockObject\MockObject
     */
    private $page;

    /**
     * @var IResourceRepository|PHPUnit\Framework\MockObject\MockObject
     */
    private $resourceRepository;

    /**
     * @var IAttributeService|PHPUnit\Framework\MockObject\MockObject
     */
    private $attributeService;

    public function setUp(): void
    {
        parent::setup();

        $this->page = $this->createMock('IManageResourceTypesPage');
        $this->resourceRepository = $this->createMock('IResourceRepository');
        $this->attributeService = $this->createMock('IAttributeService');

        $this->presenter = new ManageResourceTypesPresenter($this->page, $this->resourceRepository, $this->attributeService);
    }

    public function testBindsResourceTypes()
    {
        $types = [new ResourceType(1, 'name', 'desc')];

        $attributes = [new FakeCustomAttribute(1)];

        $this->resourceRepository
                ->expects($this->once())
        ->method('GetResourceTypes')
        ->willReturn($types);

        $this->attributeService
                ->expects($this->once())
        ->method('GetByCategory')
        ->with($this->equalTo(AttributeCategory::ResourceType->value))
        ->willReturn($attributes);

        $this->page
                ->expects($this->once())
        ->method('BindResourceTypes')
        ->with($this->equalTo($types));

        $this->page
                ->expects($this->once())
        ->method('BindAttributeList')
        ->with($this->equalTo($attributes), $this->equalTo([1 => [1 => ['definition' => $attributes[0], 'value' => null]]]));

        $this->presenter->PageLoad();
    }

    public function testATwoCaseAttributeIsListedOnlyForTheTypesOfItsCases(): void
    {
        $types = [new ResourceType(id: 1, name: 'one', description: ''), new ResourceType(id: 2, name: 'two', description: ''), new ResourceType(id: 3, name: 'three', description: '')];
        $everywhere = FakeAttributeService::ResourceTypeAttribute(id: 1);
        $twoCases = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 2,
            label: 'two cases',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::ResourceType,
            scope: new AttributeScope(cases: [
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [1])]),
                new ScopeCase(conditions: [new ScopeCondition(dimension: ScopeDimension::ResourceType, ids: [2])]),
            ]),
        ));
        $this->resourceRepository->method('GetResourceTypes')->willReturn($types);
        $this->attributeService->method('GetByCategory')->willReturn([$everywhere, $twoCases]);

        $this->page->expects($this->once())->method('BindAttributeList')->with(
            [$everywhere, $twoCases],
            [
                1 => [1 => ['definition' => $everywhere, 'value' => null], 2 => ['definition' => $twoCases, 'value' => null]],
                2 => [1 => ['definition' => $everywhere, 'value' => null], 2 => ['definition' => $twoCases, 'value' => null]],
                3 => [1 => ['definition' => $everywhere, 'value' => null]],
            ]
        );

        $this->presenter->PageLoad();
    }

    public function testTheListShowsOnlyTheValuesTheViewerMaySee(): void
    {
        $type = new ResourceType(id: 1, name: 'one', description: '');
        $type->ChangeAttributeValues(values: AttributeValues::fromArray(values: [1 => 'open', 2 => 'secret']));
        $everyone = FakeAttributeService::ResourceTypeAttribute(id: 1);
        $adminOnly = CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: 2,
            label: 'admin only',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::ResourceType,
            access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin),
        ));
        $this->resourceRepository->method('GetResourceTypes')->willReturn([$type]);
        $this->attributeService->method('GetByCategory')->willReturn([$everyone, $adminOnly]);
        $bound = new stdClass();
        $this->page->method('BindAttributeList')->willReturnCallback(
            static function (array $attributeList, array $attributesByType) use ($bound): void {
                $bound->values = array_column(array: $attributesByType[1], column_key: 'value');
            }
        );

        $this->fakeUser->IsAdmin = false;
        $this->fakeUser->IsResourceAdmin = false;
        $this->presenter->PageLoad();
        $this->assertSame(['open'], $bound->values, 'neither an application nor a resource admin');

        $this->fakeUser->IsResourceAdmin = true;
        $this->presenter->PageLoad();
        $this->assertSame(['open', 'secret'], $bound->values, 'a resource admin');
    }

    public function testAddsNewResourceType()
    {
        $name = 'name';
        $description = 'description';
        $this->page->expects($this->once())
        ->method('GetResourceTypeName')
        ->willReturn($name);

        $this->page->expects($this->once())
        ->method('GetDescription')
        ->willReturn($description);

        $type = ResourceType::CreateNew($name, $description);

        $this->resourceRepository
                ->expects($this->once())
        ->method('AddResourceType')
        ->with($this->equalTo($type));

        $this->presenter->Add();
    }

    public function testUpdatesResourceType()
    {
        $id = 1232;
        $name = 'name';
        $description = 'description';

        $resourceType = new ResourceType($id, $name, $description);

        $this->page
                ->expects($this->once())
        ->method('GetId')
        ->willReturn($id);

        $this->page
                ->expects($this->once())
        ->method('GetResourceTypeName')
        ->willReturn($id);

        $this->page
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

        $this->presenter->Update();
    }

    public function testDeletesResourceType()
    {
        $id = 9919;

        $this->page
                ->expects($this->once())
        ->method('GetId')
        ->willReturn($id);

        $this->resourceRepository
                        ->expects($this->once())
                ->method('RemoveResourceType')
                ->with($this->equalTo($id));

        $this->presenter->Delete();
    }

    public function testChangesAttribute(): void
    {
        $id = 9919;
        $type = new ResourceType($id, 'name', 'description');
        $type->WithAttributeValues(values: AttributeValues::fromArray(values: [5 => 'old', 6 => 'other']));
        $attributeService = new FakeAttributeService();
        $attributeService->_ByCategory[AttributeCategory::ResourceType->value] = [
            FakeAttributeService::ResourceTypeAttribute(id: 5),
            FakeAttributeService::ResourceTypeAttribute(id: 6),
        ];
        $this->attributeService->method('ApplyEdit')->willReturnCallback($attributeService->ApplyEdit(...));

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

        $this->assertSame('value', $type->GetAttributeValue(5));
        $this->assertSame('other', $type->GetAttributeValue(6));
    }

    public function testTheInlineEditorChangesNothingForWhoIsNoResourceTypeAdmin(): void
    {
        $id = 9919;
        $type = new ResourceType($id, 'name', 'description');
        $type->WithAttributeValues(values: AttributeValues::fromArray(values: [5 => 'old', 6 => 'other']));
        $attributeService = new FakeAttributeService();
        $attributeService->_ByCategory[AttributeCategory::ResourceType->value] = [
            FakeAttributeService::ResourceTypeAttribute(id: 5),
            FakeAttributeService::ResourceTypeAttribute(id: 6),
        ];
        $this->fakeUser->IsResourceAdmin = false;
        $this->fakeUser->IsGroupAdmin = true;
        $this->attributeService->method('ApplyEdit')->willReturnCallback($attributeService->ApplyEdit(...));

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

        $this->assertSame('old', $type->GetAttributeValue(5));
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
        $this->page->method('GetAction')->willReturn(ManageResourceTypesActions::ChangeAttribute);
        $this->page->method('GetId')->willReturn(9919);
        $this->page->method('GetName')->willReturn($attributeName);
        $this->page->method('GetValue')->willReturn('value');

        $validator = null;
        $this->page->expects($this->once())
            ->method('RegisterValidator')
            ->willReturnCallback(function ($validatorId, $registered) use (&$validator) {
                $validator = $registered;
            });
        $this->page->method('IsValid')->willReturn(false);

        $this->resourceRepository->expects($this->never())
            ->method('UpdateResourceType');

        $this->presenter->ProcessAction();

        $this->assertInstanceOf(AttributeValidatorInline::class, $validator);
        $validator->Validate();
        $this->assertFalse($validator->IsValid());
        $this->assertSame(['CustomAttributeInvalidAttribute'], $validator->Messages());
    }
}
