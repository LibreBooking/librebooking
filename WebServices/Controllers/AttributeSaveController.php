<?php

require_once(ROOT_DIR . 'Presenters/Admin/ManageAttributesPresenter.php');
require_once(ROOT_DIR . 'WebServices/Responses/CustomAttributes/LegacyAttributeFields.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinitionMapper;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\AttributeType;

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
    public function __construct(private $attributeId, private $errors = [], private bool $notFound = false)
    {
    }

    /**
     * @return AttributeControllerResult the attribute to change does not exist
     */
    public static function NotFound(): self
    {
        return new self(attributeId: null, errors: ['attribute not found'], notFound: true);
    }

    /**
     * @return bool
     */
    public function WasSuccessful()
    {
        return !empty($this->attributeId) && empty($this->errors);
    }

    public function IsNotFound(): bool
    {
        return $this->notFound;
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
    private const OLD_FIELDS = ['appliesToIds', 'adminOnly', 'isPrivate', 'secondaryCategoryId', 'secondaryEntityIds'];
    private const NEW_FIELDS = ['scope', 'viewLevel', 'editLevel'];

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
        $errors = $this->ValidateRequest(request: $request, stored: null);
        if (!empty($errors)) {
            return new AttributeControllerResult(attributeId: null, errors: $errors);
        }

        $attribute = CustomAttribute::Create(
            label: $request->label,
            type: $request->type,
            category: $request->categoryId,
            regex: $request->regex . '',
            required: $request->required,
            possibleValues: $this->GetPossibleValues($request),
            sortOrder: $request->sortOrder
        );
        $attribute->WithDescription($request->description);
        $this->ApplyScopeAndAccess(attribute: $attribute, request: $request);

        $attributeId = $this->repository->Add($attribute);

        return new AttributeControllerResult(attributeId: $attributeId);
    }

    /**
     * Changes only what the request sends. The type and the category cannot change.
     *
     * @param int $attributeId
     * @param CustomAttributeRequest $request
     * @param WebServiceUserSession $session
     * @return AttributeControllerResult
     */
    public function Update($attributeId, $request, $session)
    {
        if (empty($attributeId)) {
            return new AttributeControllerResult(attributeId: null, errors: ['attributeId is required']);
        }

        $stored = $this->repository->LoadById($attributeId);
        if ($stored === null) {
            return AttributeControllerResult::NotFound();
        }

        $errors = $this->ValidateRequest(request: $request, stored: $stored);
        if (!empty($errors)) {
            return new AttributeControllerResult(attributeId: null, errors: $errors);
        }

        // Old fields a client sends back unchanged (read-modify-write) leave the scope and levels as they are.
        $request = clone $request;
        foreach ($this->UnchangedOldFields(request: $request, stored: $stored) as $property) {
            $request->$property = null;
        }

        $current = $stored->Definition();
        $attribute = CustomAttribute::FromDefinition(definition: $current->with(
            label: $request->label === null ? $current->label : (string)$request->label,
            required: $request->required === null ? $current->required : BooleanConverter::ConvertValue($request->required),
            regex: $request->regex === null ? $current->regex : AttributeDefinitionMapper::pattern(regex: (string)$request->regex),
            options: $request->possibleValues === null ? $current->options : AttributeDefinitionMapper::options(text: $this->GetPossibleValues($request)),
            sortOrder: $request->sortOrder === null ? $current->sortOrder : (int)$request->sortOrder,
            description: $request->description === null ? $current->description : AttributeDefinitionMapper::description(text: (string)$request->description),
        ));
        $this->ApplyScopeAndAccess(attribute: $attribute, request: $request);

        $this->repository->Update($attribute);

        return new AttributeControllerResult(attributeId: $attributeId);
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
            return new AttributeControllerResult(attributeId: null, errors: $errors);
        }

        $this->repository->DeleteById($attributeId);

        return new AttributeControllerResult($attributeId);
    }

    /**
     * Sets the scope and levels the request sends. The request is valid.
     */
    private function ApplyScopeAndAccess(CustomAttribute $attribute, CustomAttributeRequest $request): void
    {
        $category = $attribute->Definition()->category;

        if ($request->scope !== null) {
            $attribute->ChangeScope(scope: $this->ParseScope(scope: $request->scope, category: $category));
        } elseif ($category === AttributeCategory::Reservation
            ? $request->appliesToIds !== null || $request->secondaryCategoryId !== null || $request->secondaryEntityIds !== null
            : $request->appliesToIds !== null
        ) {
            $this->ApplyOldScope(attribute: $attribute, request: $request);
        }

        if ($request->viewLevel !== null || $request->editLevel !== null) {
            $attribute->ChangeAccess(access: $attribute->Access()->withLevels(viewLevel: $request->viewLevel, editLevel: $request->editLevel));
        } else {
            if ($request->adminOnly !== null) {
                $attribute->SetAdminOnly(adminOnly: $request->adminOnly);
            }
            if ($request->isPrivate !== null) {
                LegacyAttributeFields::SetPrivate(attribute: $attribute, isPrivate: $request->isPrivate);
            }
        }
    }

    /**
     * The old fields act on a single case: the scope becomes one case made of
     * what they give, with the fields the request leaves out taken from the
     * stored attribute.
     */
    private function ApplyOldScope(CustomAttribute $attribute, CustomAttributeRequest $request): void
    {
        $dimension = $attribute->Definition()->category->ownDimension();
        if ($dimension === null) {
            LegacyAttributeFields::SetSecondaryEntities(
                attribute: $attribute,
                category: $request->secondaryCategoryId ?? LegacyAttributeFields::SecondaryCategory(attribute: $attribute),
                entityIds: $request->secondaryEntityIds ?? LegacyAttributeFields::SecondaryEntityIds(attribute: $attribute)
            );

            return;
        }

        $ids = (array)$request->appliesToIds;
        $attribute->ChangeScope(scope: AttributeScope::single(conditions: $ids === [] ? [] : [new ScopeCondition(dimension: $dimension, ids: $ids)]));
    }

    /**
     * @return list<string> the old fields the request sends with the value the response gives for the stored attribute
     */
    private function UnchangedOldFields(CustomAttributeRequest $request, CustomAttribute $stored): array
    {
        $ids = static function (mixed $ids): array {
            $list = array_values(array_unique(array_map(callback: intval(...), array: is_string($ids) ? explode(separator: ',', string: $ids) : (array)$ids)));
            sort($list);

            return array_values(array_filter(array: $list, callback: static fn (int $id): bool => $id > 0));
        };
        $unchanged = [
            'appliesToIds' => static fn (): bool => $ids($request->appliesToIds) === $ids(LegacyAttributeFields::EntityIds(attribute: $stored)),
            'secondaryCategoryId' => static fn (): bool => (int)$request->secondaryCategoryId === (int)LegacyAttributeFields::SecondaryCategory(attribute: $stored),
            'secondaryEntityIds' => static fn (): bool => $ids($request->secondaryEntityIds) === $ids(LegacyAttributeFields::SecondaryEntityIds(attribute: $stored)),
            'adminOnly' => static fn (): bool => (bool)(int)$request->adminOnly === (bool)LegacyAttributeFields::AdminOnly(attribute: $stored), // as SetAdminOnly reads it
            'isPrivate' => static fn (): bool => BooleanConverter::ConvertValue($request->isPrivate) === LegacyAttributeFields::IsPrivate(attribute: $stored),
        ];

        return array_keys(array_filter(
            array: $unchanged,
            callback: static fn (callable $isUnchanged, string $property): bool => $request->$property !== null && $isUnchanged(),
            mode: ARRAY_FILTER_USE_BOTH
        ));
    }

    /**
     * The errors of old scope fields that change the scope of a stored attribute.
     *
     * @return list<string>
     */
    private function OldScopeErrors(CustomAttributeRequest $request, CustomAttribute $stored): array
    {
        $category = $stored->Definition()->category;
        $fields = $category === AttributeCategory::Reservation ? ['secondaryCategoryId', 'secondaryEntityIds'] : ['appliesToIds'];
        $changed = array_diff(array_filter(array: $fields, callback: static fn (string $property): bool => $request->$property !== null), $this->UnchangedOldFields(request: $request, stored: $stored));
        if ($changed === []) {
            return [];
        }

        $errors = [];
        // The old fields give one case with a single condition: the own one, or the secondary one of a reservation.
        $cases = $stored->Scope()->cases;
        $expressible = $cases === [] || (count($cases) === 1 && count($cases[0]->conditions) === 1 && (LegacyAttributeFields::EntityIds(attribute: $stored) !== [] || LegacyAttributeFields::SecondaryCategory(attribute: $stored) !== null));
        if (!$expressible) {
            $errors[] = sprintf('the scope of this attribute cannot be expressed in %s. Send it as scope', implode(separator: ', ', array: $fields));
        }
        if (in_array(needle: 'secondaryEntityIds', haystack: $changed, strict: true) && $request->secondaryCategoryId === null && LegacyAttributeFields::SecondaryCategory(attribute: $stored) === null) {
            $errors[] = 'secondaryEntityIds needs secondaryCategoryId: the attribute has no secondary category';
        }

        return $errors;
    }

    /**
     * A list of conditions is one case.
     *
     * @throws InvalidArgumentException naming what is wrong with the scope
     */
    private function ParseScope(mixed $scope, AttributeCategory $category): AttributeScope
    {
        $isFlat = is_array($scope) && $scope !== [] && array_filter(array: $scope, callback: $this->IsCondition(...)) === $scope;

        return AttributeScope::parse(cases: $isFlat ? [$scope] : $scope, category: $category);
    }

    /**
     * A condition is a JSON object, which is an object or a keyed array here; a case is a list.
     */
    private function IsCondition(mixed $condition): bool
    {
        return is_object($condition) || (is_array($condition) && !array_is_list($condition));
    }

    /**
     * @param CustomAttributeRequest $request
     * @param CustomAttribute|null $stored the attribute an update changes; null to create
     * @return array|string[]
     */
    private function ValidateRequest($request, ?CustomAttribute $stored)
    {
        $errors = [];

        if (empty($request->label) && ($stored === null || $request->label !== null)) {
            $errors[] = 'label is required';
        }

        $types = [AttributeType::Checkbox->value, AttributeType::MultiLineText->value, AttributeType::Select->value, AttributeType::SingleLineText->value, AttributeType::DateTime->value];
        if ($stored === null || $request->type !== null) {
            if (!in_array(needle: $request->type, haystack: $types)) {
                $errors[] = sprintf(
                    'type is invalid. Allowed values for type: %s (checkbox), %s (multi line), %s (select list), %s (single line), %s (datetime)',
                    AttributeType::Checkbox->value,
                    AttributeType::MultiLineText->value,
                    AttributeType::Select->value,
                    AttributeType::SingleLineText->value,
                    AttributeType::DateTime->value
                );
            } elseif ($stored !== null && (int)$request->type !== $stored->Type()) {
                $errors[] = 'type cannot be changed';
            }
        }
        $type = $stored?->Type() ?? $request->type;

        $categories = [AttributeCategory::Reservation->value, AttributeCategory::Resource->value, AttributeCategory::ResourceType->value, AttributeCategory::User->value];
        if ($stored === null || $request->categoryId !== null) {
            if (!in_array(needle: $request->categoryId, haystack: $categories)) {
                $errors[] = sprintf(
                    'categoryId is invalid. Allowed values for category: %s (reservation), %s (resource), %s (resource type), %s (user)',
                    AttributeCategory::Reservation->value,
                    AttributeCategory::Resource->value,
                    AttributeCategory::ResourceType->value,
                    AttributeCategory::User->value
                );
            } elseif ($stored !== null && (int)$request->categoryId !== $stored->Category()) {
                $errors[] = 'categoryId cannot be changed';
            }
        }
        $categoryId = $stored?->Category() ?? $request->categoryId;
        $category = AttributeCategory::tryFrom((int)$categoryId);

        if (!empty($request->secondaryCategoryId) &&
                $request->secondaryCategoryId != AttributeCategory::User->value &&
                $request->secondaryCategoryId != AttributeCategory::Resource->value &&
                $request->secondaryCategoryId != AttributeCategory::ResourceType->value
        ) {
            $errors[] = sprintf(
                'secondaryCategoryId is invalid. Allowed values for secondary category: %s (resource), %s (resource type), %s (user)',
                AttributeCategory::Resource->value,
                AttributeCategory::ResourceType->value,
                AttributeCategory::User->value
            );
        }

        $hasOptions = $request->possibleValues === null ? $stored !== null && $stored->PossibleValueList() !== [] : !empty($request->possibleValues);
        if ($type == AttributeType::Select->value && !$hasOptions) {
            $errors[] = 'possibleValues is required when the type is a select list';
        }

        if ($type != AttributeType::Select->value && !empty($request->possibleValues)) {
            $errors[] = 'possibleValues is only valid when the type is a select list';
        }

        if ($categoryId == AttributeCategory::Reservation->value && !empty($request->appliesToIds)) {
            $errors[] = 'appliesToId is not valid when the type is reservation';
        }

        foreach (['appliesToIds' => false, 'secondaryEntityIds' => true] as $property => $allowList) {
            if (!$this->AreValidIds(ids: $request->$property, allowCommaList: $allowList)) {
                $errors[] = sprintf('%s is invalid. Each id must be a whole number from 1 to %d', $property, ScopeCondition::MAX_ID);
            }
        }

        $sent = static fn (string $property): bool => $request->$property !== null;
        $oldFields = array_filter(array: self::OLD_FIELDS, callback: $sent);
        $newFields = array_filter(array: self::NEW_FIELDS, callback: $sent);
        if ($oldFields !== [] && $newFields !== []) {
            $errors[] = sprintf(
                '%s cannot be combined with %s. Use the old fields (%s) or the new ones (%s)',
                implode(separator: ', ', array: $oldFields),
                implode(separator: ', ', array: $newFields),
                implode(separator: ', ', array: self::OLD_FIELDS),
                implode(separator: ', ', array: self::NEW_FIELDS)
            );
        }

        if ($stored !== null) {
            $errors = array_merge($errors, $this->OldScopeErrors(request: $request, stored: $stored));
        }

        if ($request->scope !== null && $category !== null) {
            try {
                $this->ParseScope(scope: $request->scope, category: $category);
            } catch (InvalidArgumentException $exception) {
                $errors[] = 'scope is invalid: ' . $exception->getMessage();
            }
        }

        if ($request->viewLevel !== null || $request->editLevel !== null) {
            try {
                ($stored?->Access() ?? new AttributeAccess())->withLevels(viewLevel: $request->viewLevel, editLevel: $request->editLevel);
            } catch (InvalidArgumentException $exception) {
                $errors[] = 'viewLevel or editLevel is invalid: ' . $exception->getMessage();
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
