<?php

require_once(ROOT_DIR . 'lib/WebService/namespace.php');
require_once(ROOT_DIR . 'WebServices/Responses/CustomAttributes/LegacyAttributeFields.php');

use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

class CustomAttributeDefinitionResponse extends RestResponse
{
    public $id;
    /**
     * @var string
     */
    public $label;

    /**
     * @var int
     */
    public $type;

    /**
     * @var int
     */
    public $categoryId;

    /**
     * @var string|null null when the attribute has no validation regex
     */
    public $regex;

    /**
     * @var bool
     */
    public $required;

    /**
     * @var string[]
     */
    public $possibleValues;

    /**
     * @var int
     */
    public $sortOrder;

    /**
     * @var int[] old field: the entities the attribute is limited to, only when the scope is a single case
     */
    public $appliesToIds = [];

    /**
     * @var int old field: 1 when only administrators see the value, otherwise 0
     */
    public $adminOnly;

    /**
     * @var bool old field: whether only the owner and administrators see the value
     */
    public $isPrivate;

    /**
     * @var int|null old field: null unless the scope is a single case limited by one user, resource or resource type condition
     */
    public $secondaryCategoryId;

    /**
     * @var int[] old field, see secondaryCategoryId
     */
    public $secondaryEntityIds;

    /**
     * @var string|null
     */
    public $description;

    /**
     * @var string everyone, owner or admin
     */
    public $viewLevel;

    /**
     * @var string owner or admin
     */
    public $editLevel;

    /**
     * Where the attribute applies, as cases of conditions. An empty list means everywhere.
     *
     * @var array<int, array<int, array{dimension: string, ids: int[]}>>
     */
    public $scope = [];

    public function __construct(IRestServer $server, CustomAttribute $attribute)
    {
        $this->id = $attribute->Id();
        $this->categoryId = $attribute->Category();
        $this->label = $attribute->Label();
        $this->possibleValues = $attribute->PossibleValueList();
        $this->regex = $attribute->Regex();
        $this->required = $attribute->Required();
        $this->type = $attribute->Type();
        $this->sortOrder = $attribute->SortOrder();
        $this->appliesToIds = LegacyAttributeFields::EntityIds(attribute: $attribute);
        $this->isPrivate = LegacyAttributeFields::IsPrivate(attribute: $attribute);
        $this->adminOnly = LegacyAttributeFields::AdminOnly(attribute: $attribute);
        $this->secondaryCategoryId = LegacyAttributeFields::SecondaryCategory(attribute: $attribute);
        $this->secondaryEntityIds = LegacyAttributeFields::SecondaryEntityIds(attribute: $attribute);
        $this->description = $attribute->Description();
        $this->viewLevel = $attribute->Access()->viewLevel->value;
        $this->editLevel = $attribute->Access()->editLevel->value;
        foreach ($attribute->Scope()->cases as $case) {
            $this->scope[] = array_map(
                callback: static fn (ScopeCondition $condition): array => ['dimension' => $condition->dimension->value, 'ids' => $condition->ids],
                array: $case->conditions
            );
        }

        $this->AddService($server, WebServices::AllCustomAttributes, [WebServiceParams::AttributeCategoryId => $this->categoryId]);
        $this->AddService($server, WebServices::GetCustomAttribute, [WebServiceParams::AttributeId => $this->id]);
        $this->AddService($server, WebServices::UpdateCustomAttribute, [WebServiceParams::AttributeId => $this->id]);
        $this->AddService($server, WebServices::DeleteCustomAttribute, [WebServiceParams::AttributeId => $this->id]);
    }

    public static function Example()
    {
        return new ExampleCustomAttributeDefinitionResponse();
    }
}

class ExampleCustomAttributeDefinitionResponse extends CustomAttributeDefinitionResponse
{
    public function __construct()
    {
        $this->id = 1;
        // Allowed values: AttributeType::Checkbox->value, AttributeType::MultiLineText->value,
        // AttributeType::Select->value, AttributeType::SingleLineText->value, AttributeType::DateTime->value.
        $this->type = AttributeType::SingleLineText->value;
        // Allowed values: AttributeCategory::Reservation->value, AttributeCategory::Resource->value,
        // AttributeCategory::ResourceType->value, AttributeCategory::User->value.
        $this->categoryId = AttributeCategory::Reservation->value;
        $this->label = 'display label';
        $this->possibleValues = ['possible', 'values'];
        $this->regex = 'validation regex';
        $this->required = true;
        $this->sortOrder = 100;
        $this->appliesToIds = [];
        $this->adminOnly = 1;
        $this->isPrivate = false;
        $this->secondaryCategoryId = AttributeCategory::Resource->value;
        $this->secondaryEntityIds = [1,2];
        $this->description = 'text shown with the attribute';
        $this->viewLevel = 'admin';
        $this->editLevel = 'admin';
        $this->scope = [[['dimension' => 'resource', 'ids' => [1, 2]]]];
    }
}
