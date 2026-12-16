<?php

require_once(ROOT_DIR . 'Pages/Admin/AdminPage.php');
require_once(ROOT_DIR . 'Presenters/Admin/ManageAttributesPresenter.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

use LibreBooking\Application\Attribute\AttributeScopeSummary;

interface IManageAttributesPage extends IActionPage
{
    /**
     * @abstract
     * return string
     */
    public function GetLabel();

    /**
     * @abstract
     * return int|CustomAttributeTypes
     */
    public function GetType();

    /**
     * return int|CustomAttributeCategory
     */
    public function GetCategory();

    /**
     * return string
     */
    public function GetValidationExpression();

    /**
     * return bool
     */
    public function GetIsRequired();

    /**
     * return string
     */
    public function GetPossibleValues();

    /**
     * return int|CustomAttributeCategory
     */
    public function GetRequestedCategory();

    public function GetSortOrder(): ?int;

    /**
     * @param $attributes CustomAttribute[]|array
     */
    public function BindAttributes($attributes);

    /**
     * @param $categoryId int|CustomAttributeCategory
     */
    public function SetCategory($categoryId);

    public function GetAttributeId(): ?int;

    /**
     * @return string|null
     */
    public function GetDescription();

    /**
     * @return list<list<array{dimension: string, ids: int[]}>> the cases of the scope in order, each a list of conditions; empty rules and cases are dropped
     */
    public function GetScopeCases(): array;

    /**
     * @return string always or when; with always the scope is empty
     */
    public function GetAsk(): string;

    public function GetViewLevel(): ?string;

    public function GetEditLevel(): ?string;
}

class ManageAttributesPage extends ActionPage implements IManageAttributesPage
{
    /**
     * @var ManageAttributesPresenter
     */
    private $presenter;

    public function __construct()
    {
        parent::__construct('CustomAttributes', 1);
        $this->presenter = new ManageAttributesPresenter($this, new AttributeRepository());
    }

    public function PageLoad()
    {
        $typeLookup = [
            CustomAttributeTypes::SINGLE_LINE_TEXTBOX => 'SingleLineTextbox',
            CustomAttributeTypes::MULTI_LINE_TEXTBOX => 'MultiLineTextbox',
            CustomAttributeTypes::CHECKBOX => 'Checkbox',
            CustomAttributeTypes::SELECT_LIST => 'SelectList',
            CustomAttributeTypes::DATETIME => 'DateTime',
        ];

        $this->Set('Types', $typeLookup);
        $this->SetScriptJson(var: 'ScopeTexts', value: (new AttributeScopeSummary())->texts());

        parent::PageLoad();
    }

    public function ProcessPageLoad()
    {
        $this->presenter->PageLoad();
        $this->Display('Admin/Attributes/manage_attributes.tpl');
    }

    public function ProcessAction()
    {
        $this->presenter->ProcessAction();
    }

    public function GetLabel()
    {
        return $this->GetForm(FormKeys::ATTRIBUTE_LABEL);
    }

    public function GetType()
    {
        return $this->GetForm(FormKeys::ATTRIBUTE_TYPE);
    }

    public function GetCategory()
    {
        return $this->GetForm(FormKeys::ATTRIBUTE_CATEGORY);
    }

    public function GetValidationExpression()
    {
        return $this->GetForm(FormKeys::ATTRIBUTE_VALIDATION_EXPRESSION);
    }

    public function GetIsRequired()
    {
        $required = $this->GetForm(FormKeys::ATTRIBUTE_IS_REQUIRED);
        return !empty($required);
    }

    public function GetPossibleValues()
    {
        return $this->GetForm(FormKeys::ATTRIBUTE_POSSIBLE_VALUES);
    }

    public function GetSortOrder(): ?int
    {
        return $this->GetFormInt(key: FormKeys::ATTRIBUTE_SORT_ORDER);
    }

    public function GetRequestedCategory()
    {
        return $this->GetQuerystring(QueryStringKeys::ATTRIBUTE_CATEGORY);
    }

    public function BindAttributes($attributes)
    {
        $summary = new AttributeScopeSummary();
        $summaries = [];
        $data = [];
        foreach ($attributes as $attribute) {
            $summaries[$attribute->Id()] = $summary->summarize(attribute: $attribute);
            $data[$attribute->Id()] = self::AttributeData(attribute: $attribute);
        }

        $this->Set('Attributes', $attributes);
        $this->Set('Summaries', $summaries);
        $this->SetScriptJson(var: 'AttributeData', value: (object)$data);
        $this->Display('Admin/Attributes/attribute-list.tpl');
    }

    /**
     * What the edit dialog needs: the scope is a list of cases, each the ids and names by dimension.
     *
     * @return array<string, mixed>
     */
    private static function AttributeData(CustomAttribute $attribute): array
    {
        $descriptions = $attribute->ScopeDescriptions();
        $scope = [];
        foreach ($attribute->Scope()->cases as $index => $case) {
            $rules = [];
            foreach ($case->conditions as $condition) {
                $dimension = $condition->dimension->value;
                $rules[$dimension] = ['ids' => $condition->ids, 'names' => $descriptions[$index][$dimension]];
            }
            $scope[] = $rules;
        }

        return [
            'id' => $attribute->Id(),
            'label' => $attribute->Label(),
            'required' => $attribute->Required(),
            'regex' => $attribute->Regex(),
            'possibleValues' => $attribute->PossibleValues(),
            'type' => $attribute->Type(),
            'sortOrder' => $attribute->SortOrder(),
            'description' => $attribute->Description(),
            'scope' => $scope,
            'viewLevel' => $attribute->Access()->viewLevel->value,
            'editLevel' => $attribute->Access()->editLevel->value,
        ];
    }

    public function SetCategory($categoryId)
    {
        $this->Set('Category', $categoryId);
    }

    public function GetAttributeId(): ?int
    {
        return $this->GetQuerystringInt(key: QueryStringKeys::ATTRIBUTE_ID);
    }

    public function GetDescription()
    {
        return $this->GetForm(FormKeys::ATTRIBUTE_DESCRIPTION);
    }

    public function GetScopeCases(): array
    {
        $cases = [];
        $submitted = $this->GetForm(FormKeys::ATTRIBUTE_SCOPE);
        foreach (is_array($submitted) ? $submitted : [] as $rules) {
            $case = [];
            foreach (is_array($rules) ? $rules : [] as $dimension => $ids) {
                $ids = self::IntList(value: $ids);
                if ($ids !== []) {
                    $case[] = ['dimension' => (string) $dimension, 'ids' => $ids];
                }
            }
            if ($case !== []) {
                $cases[] = $case;
            }
        }

        return $cases;
    }

    public function GetAsk(): string
    {
        return $this->GetFormString(key: FormKeys::ATTRIBUTE_ASK) ?? '';
    }

    public function GetViewLevel(): ?string
    {
        return $this->GetFormString(key: FormKeys::ATTRIBUTE_VIEW_LEVEL);
    }

    public function GetEditLevel(): ?string
    {
        return $this->GetFormString(key: FormKeys::ATTRIBUTE_EDIT_LEVEL);
    }

    public function ProcessDataRequest($dataRequest)
    {
        $this->presenter->HandleDataRequest($dataRequest);
    }
}
