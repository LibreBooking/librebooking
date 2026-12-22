<?php

require_once(ROOT_DIR . 'Pages/Admin/AdminPage.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

interface IManageResourceTypesPage extends IActionPage
{
    /**
     * @param ResourceType[]|array $types
     */
    public function BindResourceTypes($types);

    public function GetId(): ?int;

    /**
     * @return string|null
     */
    public function GetResourceTypeName();

    /**
     * @return string|null
     */
    public function GetName();

    /**
     * @return string|null
     */
    public function GetDescription();

    /**
     * @return AttributeFormElement[]|array
     */
    public function GetAttributes();

    /**
     * @param CustomAttribute[] $attributeList
     * @param array<int, CustomAttribute[]> $attributesByType the attributes that apply to each resource type, by type id
     */
    public function BindAttributeList(array $attributeList, array $attributesByType): void;

    /**
     * @param ResourceTypeJson[] $resourceTypes
     */
    public function SetResourceTypesJson($resourceTypes);

    /**
     * @return string|array|null
     */
    public function GetValue();
}

class ManageResourceTypesPage extends ActionPage implements IManageResourceTypesPage
{
    /**
     * @var ManageResourceTypesPresenter
     */
    protected $presenter;

    public function __construct()
    {
        parent::__construct('ManageResourceTypes', 1);
        $this->presenter = new ManageResourceTypesPresenter(
            $this,
            new ResourceRepository(),
            new AttributeService(new AttributeRepository())
        );
    }

    public function ProcessPageLoad()
    {
        $this->presenter->PageLoad();

        $this->Display('Admin/Resources/manage_resource_types.tpl');
    }

    /**
     * @return void
     */
    public function ProcessAction()
    {
        $this->presenter->ProcessAction();
    }

    /**
     * @param $dataRequest string
     * @return void
     */
    public function ProcessDataRequest($dataRequest)
    {
        $this->presenter->ProcessDataRequest($dataRequest);
    }

    /**
     * @param ResourceType[]|array $types
     */
    public function BindResourceTypes($types)
    {
        $this->Set('ResourceTypes', $types);
    }

    public function GetResourceTypeName(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESOURCE_TYPE_NAME);
    }

    public function GetName(): ?string
    {
        return $this->GetFormString(key: FormKeys::NAME);
    }

    public function GetDescription(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESOURCE_TYPE_DESCRIPTION);
    }

    /**
     * @return AttributeFormElement[]|array
     */
    public function GetAttributes()
    {
        return AttributeFormParser::GetAttributes($this->GetForm(FormKeys::ATTRIBUTE_PREFIX));
    }

    /**
     * @param CustomAttribute[] $attributeList
     * @param array<int, CustomAttribute[]> $attributesByType
     */
    public function BindAttributeList(array $attributeList, array $attributesByType): void
    {
        $this->Set('AttributeList', $attributeList);
        $this->Set('AttributesByType', $attributesByType);
    }

    public function GetId(): ?int
    {
        $id = $this->GetQuerystringInt(key: QueryStringKeys::RESOURCE_TYPE_ID);
        if (empty($id)) {
            $id = $this->GetFormInt(key: FormKeys::PK);
        }

        return $id;
    }

    /**
     * @param ResourceTypeJson[] $resourceTypes
     */
    public function SetResourceTypesJson($resourceTypes)
    {
        $this->SetJson($resourceTypes);
    }

    public function GetValue()
    {
        return $this->GetForm(FormKeys::VALUE);
    }
}
