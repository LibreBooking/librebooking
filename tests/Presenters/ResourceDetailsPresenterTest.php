<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Ajax/ResourceDetailsPage.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeType;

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
        foreach ([1 => AttributeAccessLevel::Everyone, 2 => AttributeAccessLevel::Admin] as $id => $viewLevel) {
            $attributes->AddDefinition(CustomAttribute::FromDefinition(definition: new AttributeDefinition(
                id: $id,
                label: $viewLevel->value,
                type: AttributeType::SingleLineText,
                category: AttributeCategory::Resource,
                access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
            )));
            $attributes->AddValue(new AttributeEntityValue(attributeId: $id, entityId: self::RESOURCE_ID, value: $viewLevel->value));
        }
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
     * @var LBAttribute[]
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
        return array_map(callback: static fn (LBAttribute $attribute): ?string => $attribute->Value(), array: $this->_Attributes);
    }
}
