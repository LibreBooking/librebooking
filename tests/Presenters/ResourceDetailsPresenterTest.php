<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Ajax/ResourceDetailsPage.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;

class ResourceDetailsPresenterTest extends TestBase
{
    private const RESOURCE_ID = 10;

    private FakeResourceDetailsPage $page;

    private FakeAuthorizationService $authorization;

    private ResourceDetailsPresenter $presenter;

    public function setUp(): void
    {
        parent::setUp();

        $this->authorization = new FakeAuthorizationService();
        $this->fakePluginManager->authorizationPlugin = $this->authorization;

        $resourceRepository = new FakeResourceRepository();
        $resourceRepository->_Resource = new FakeBookableResource(self::RESOURCE_ID);

        $attributes = new AttributeList();
        $entityValues = [];
        foreach ([1 => AttributeAccessLevel::Everyone, 2 => AttributeAccessLevel::Admin] as $id => $viewLevel) {
            $attributes->AddDefinition(CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: $id,
                label: $viewLevel->value,
                type: AttributeType::SingleLineText,
                category: AttributeCategory::Resource,
                access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
            )));
            $entityValues[$id] = $viewLevel->value;
        }
        $attributes->AddValues(entityId: self::RESOURCE_ID, values: AttributeValues::fromArray(values: $entityValues));
        $attributeService = new FakeAttributeService();
        $attributeService->_EntityAttributeList = $attributes;

        $this->page = new FakeResourceDetailsPage();
        $this->presenter = new ResourceDetailsPresenter($this->page, $resourceRepository, $attributeService);
    }

    /**
     * @return array<string, array{Closure(): UserSession, bool, list<string>}>
     */
    public static function viewers(): array
    {
        return [
            'a user' => [static fn (): UserSession => new FakeUserSession(), false, ['everyone']],
            'an anonymous viewer' => [static fn (): UserSession => new NullUserSession(), true, ['everyone']],
            'the resource admin' => [static fn (): UserSession => new FakeUserSession(), true, ['everyone', 'admin']],
        ];
    }

    /**
     * @param Closure(): UserSession $viewer
     * @param list<string> $values
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('viewers')]
    public function testTheResourcePopupShowsAdminOnlyValuesOnlyToTheResourceAdmin(Closure $viewer, bool $canEditResource, array $values): void
    {
        $this->authorization->_CanEditForResource = $canEditResource;

        $this->presenter->PageLoad(viewer: $viewer());

        $this->assertSame($values, $this->page->BoundValues());
    }
}

class FakeResourceDetailsPage implements IResourceDetailsPage
{
    /**
     * @var list<array{definition: CustomAttribute, value: ?string}>
     */
    public array $_Attributes = [];

    public function BindResource(BookableResource $resource)
    {
    }

    public function BindAttributes($attributes)
    {
        $this->_Attributes = $attributes;
    }

    public function BindResourceType(ResourceType $resourceType, $attributes)
    {
    }

    public function GetResourceId()
    {
        return 10;
    }

    /**
     * @return array<string|null>
     */
    public function BoundValues(): array
    {
        return array_map(callback: static fn (array $attribute): ?string => $attribute['value'], array: $this->_Attributes);
    }
}
