<?php

require_once(ROOT_DIR . 'Presenters/Admin/ManageAttributesPresenter.php');

interface IAttributeSaveController
{
    /**
     * @param CustomAttributeRequest $request
     * @param WebServiceUserSession $session
     * @return AttributeControllerResult
     */
    public function Create($request, $session);

    /**
     * @param int $attributeId
     * @param CustomAttributeRequest $request
     * @param WebServiceUserSession $session
     * @return AttributeControllerResult
     */
    public function Update($attributeId, $request, $session);

    /**
     * @param int $attributeId
     * @param WebServiceUserSession $session
     * @return AttributeControllerResult
     */
    public function Delete($attributeId, $session);
}

class AttributeControllerResult
{
    public function __construct(private $attributeId, private $errors = [])
    {
    }

    /**
     * @return bool
     */
    public function WasSuccessful()
    {
        return !empty($this->attributeId) && empty($this->errors);
    }

    /**
     * @return int
     */
    public function AttributeId()
    {
        return $this->attributeId;
    }

    /**
     * @return string[]
     */
    public function Errors()
    {
        return $this->errors;
    }
}

class AttributeSaveController implements IAttributeSaveController
{
    /**
     * @var IAttributeRepository
     */
    private $repository;

    public function __construct(IAttributeRepository $repository)
    {
        $this->repository = $repository;
    }

    /**
     * @param CustomAttributeRequest $request
     * @param WebServiceUserSession $session
     * @return AttributeControllerResult
     */
    public function Create($request, $session)
    {
        $errors = $this->ValidateRequest($request);
        if (!empty($errors)) {
            return new AttributeControllerResult(null, $errors);
        }

        $attribute = CustomAttribute::Create(
            label: $request->label,
            type: $request->type,
            category: $request->categoryId,
            regex: $request->regex . '',
            required: $request->required,
            possibleValues: $this->GetPossibleValues($request),
            sortOrder: $request->sortOrder,
            entityIds: $request->appliesToIds,
            adminOnly: $request->adminOnly
        );

        $attribute->WithSecondaryEntities($request->secondaryCategoryId, $request->secondaryEntityIds);

        $attribute->WithIsPrivate($request->isPrivate);

        $attributeId = $this->repository->Add($attribute);

        return new AttributeControllerResult($attributeId, null);
    }

    /**
     * @param int $attributeId
     * @param CustomAttributeRequest $request
     * @param WebServiceUserSession $session
     * @return AttributeControllerResult
     */
    public function Update($attributeId, $request, $session)
    {
        $errors = $this->ValidateRequest($request);
        if (empty($attributeId)) {
            $errors[] = 'attributeId is required';
        }
        if (!empty($errors)) {
            return new AttributeControllerResult(null, $errors);
        }

        $attribute = new CustomAttribute(
            id: $attributeId,
            label: $request->label,
            type: $request->type,
            category: $request->categoryId,
            regex: $request->regex,
            required: $request->required,
            possibleValues: $this->GetPossibleValues($request),
            sortOrder: $request->sortOrder,
            entityIds: $request->appliesToIds,
            adminOnly: $request->adminOnly
        );

        $attribute->WithSecondaryEntities($request->secondaryCategoryId, $request->secondaryEntityIds);
        $attribute->WithIsPrivate($request->isPrivate);
        // The API has no description field, so an update keeps the stored one.
        $attribute->WithDescription($this->repository->LoadById($attributeId)?->Description());

        $this->repository->Update($attribute);

        return new AttributeControllerResult($attributeId, null);
    }

    /**
     * @param int $attributeId
     * @param WebServiceUserSession $session
     * @return AttributeControllerResult
     */
    public function Delete($attributeId, $session)
    {
        $errors = empty($attributeId) ? ['attributeId is required'] : [];
        if (!empty($errors)) {
            return new AttributeControllerResult(null, $errors);
        }

        $this->repository->DeleteById($attributeId);

        return new AttributeControllerResult($attributeId);
    }

    /**
     * @param CustomAttributeRequest $request
     * @return array|string[]
     */
    private function ValidateRequest($request)
    {
        $errors = [];

        if (empty($request->label)) {
            $errors[] = 'label is required';
        }

        if ($request->type != CustomAttributeTypes::CHECKBOX &&
                $request->type != CustomAttributeTypes::MULTI_LINE_TEXTBOX &&
                $request->type != CustomAttributeTypes::SELECT_LIST &&
                $request->type != CustomAttributeTypes::SINGLE_LINE_TEXTBOX &&
                $request->type != CustomAttributeTypes::DATETIME
        ) {
            $errors[] = sprintf(
                'type is invalid. Allowed values for type: %s (checkbox), %s (multi line), %s (select list), %s (single line), %s (datetime)',
                CustomAttributeTypes::CHECKBOX,
                CustomAttributeTypes::MULTI_LINE_TEXTBOX,
                CustomAttributeTypes::SELECT_LIST,
                CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
                CustomAttributeTypes::DATETIME
            );
        }

        if ($request->categoryId != CustomAttributeCategory::RESERVATION &&
                $request->categoryId != CustomAttributeCategory::RESOURCE &&
                $request->categoryId != CustomAttributeCategory::RESOURCE_TYPE &&
                $request->categoryId != CustomAttributeCategory::USER
        ) {
            $errors[] = sprintf(
                'categoryId is invalid. Allowed values for category: %s (reservation), %s (resource), %s (resource type), %s (user)',
                CustomAttributeCategory::RESERVATION,
                CustomAttributeCategory::RESOURCE,
                CustomAttributeCategory::RESOURCE_TYPE,
                CustomAttributeCategory::USER
            );
        }

        if (!empty($request->secondaryCategoryId) &&
                $request->secondaryCategoryId != CustomAttributeCategory::USER &&
                $request->secondaryCategoryId != CustomAttributeCategory::RESOURCE &&
                $request->secondaryCategoryId != CustomAttributeCategory::RESOURCE_TYPE
        ) {
            $errors[] = sprintf(
                'secondaryCategoryId is invalid. Allowed values for secondary category: %s (resource), %s (resource type), %s (user)',
                CustomAttributeCategory::RESOURCE,
                CustomAttributeCategory::RESOURCE_TYPE,
                CustomAttributeCategory::USER
            );
        }

        if ($request->type == CustomAttributeTypes::SELECT_LIST && empty($request->possibleValues)) {
            $errors[] = 'possibleValues is required when the type is a select list';
        }

        if ($request->type != CustomAttributeTypes::SELECT_LIST && !empty($request->possibleValues)) {
            $errors[] = 'possibleValues is only valid when the type is a select list';
        }

        if ($request->categoryId == CustomAttributeCategory::RESERVATION && !empty($request->appliesToIds)) {
            $errors[] = 'appliesToId is not valid when the type is reservation';
        }

        foreach (['appliesToIds' => false, 'secondaryEntityIds' => true] as $property => $allowList) {
            if (!$this->AreValidIds(ids: $request->$property, allowCommaList: $allowList)) {
                $errors[] = sprintf('%s is invalid. Each id must be a whole number from 1 to %d', $property, \LibreBooking\Domain\Attribute\ScopeCondition::MAX_ID);
            }
        }

        return $errors;
    }

    /**
     * @param mixed $ids
     * @param bool $allowCommaList whether a comma-separated string is a list of ids
     */
    private function AreValidIds($ids, bool $allowCommaList): bool
    {
        if (empty($ids)) {
            return true;
        }

        // CustomAttribute::SetEntityIds stores a scalar as one id, so only the secondary scope may be a list text.
        foreach (is_string($ids) && $allowCommaList ? explode(separator: ',', string: $ids) : (array)$ids as $id) {
            if (filter_var(value: $id, filter: FILTER_VALIDATE_INT, options: ['options' => ['min_range' => 1, 'max_range' => \LibreBooking\Domain\Attribute\ScopeCondition::MAX_ID]]) === false) {
                return false;
            }
        }

        return true;
    }

    private function GetPossibleValues(CustomAttributeRequest $request): ?string
    {
        if (empty($request->possibleValues)) {
            return null;
        }

        if (!is_array($request->possibleValues)) {
            return $request->possibleValues . '';
        }

        return implode(',', $request->possibleValues);
    }
}
