<?php

require_once(ROOT_DIR . 'lib/WebService/JsonRequest.php');

/**
 * Every property is null when the request leaves it out. An update changes only
 * the properties it sends; an empty list or text is a value, so it clears.
 *
 * The old scope and access fields (appliesToIds, secondaryCategoryId,
 * secondaryEntityIds, adminOnly, isPrivate) cannot be combined with the new
 * ones (scope, viewLevel, editLevel).
 */
class CustomAttributeRequest extends JsonRequest
{
    /**
     * @var string|null required to create
     */
    public $label;

    /**
     * @var int|string|CustomAttributeTypes|null required to create; an update cannot change it
     */
    public $type;

    /**
     * @var int|string|CustomAttributeCategory|null required to create; an update cannot change it
     */
    public $categoryId;

    /**
     * @var string
     */
    public $regex;

    /**
     * @var bool
     */
    public $required;

    /**
     * @var array|string
     */
    public $possibleValues;

    /**
     * @var int
     */
    public $sortOrder;

    /**
     * @var int[]|null old field: the entities a user, resource or resource type attribute is limited to
     */
    public $appliesToIds;

    /**
     * @var bool|null old field
     */
    public $adminOnly;

    /**
     * @var bool|null old field
     */
    public $isPrivate;

    /**
     * @var int|null old field
     */
    public $secondaryCategoryId;

    /**
     * @var int[]|string|null old field: ids, or a comma-separated list
     */
    public $secondaryEntityIds;

    /**
     * @var string|null
     */
    public $description;

    /**
     * Where the attribute applies: a list of cases, each a list of
     * {dimension, ids}. The attribute applies when any case does, and a case
     * applies when all its conditions do. A list of conditions is one case, an
     * empty list means everywhere. Dimensions: user, group, resource,
     * resource_type, schedule, as far as the category has them.
     *
     * @var array<int, array<int, array{dimension: string, ids: int[]}>>|null
     */
    public $scope;

    /**
     * @var string|null everyone, owner or admin: who sees the value
     */
    public $viewLevel;

    /**
     * @var string|null owner or admin: who changes the value, never less strict than viewLevel
     */
    public $editLevel;

    /**
     * @return ExampleCustomAttributeRequest
     */
    public static function Example()
    {
        return new ExampleCustomAttributeRequest();
    }
}

class ExampleCustomAttributeRequest extends CustomAttributeRequest
{
    public function __construct()
    {
        $this->label = 'attribute name';
        $this->type = 3;
        $this->categoryId = 1;
        $this->regex = 'validation regex';
        $this->required = true;
        $this->possibleValues = ['possible','values','only valid for select list'];
        $this->sortOrder = 100;
        $this->description = 'text shown with the attribute';
        $this->scope = [
            [['dimension' => 'user', 'ids' => [1, 2]], ['dimension' => 'resource', 'ids' => [3]]],
            [['dimension' => 'group', 'ids' => [4]]],
        ];
        $this->viewLevel = 'owner';
        $this->editLevel = 'admin';
    }
}
