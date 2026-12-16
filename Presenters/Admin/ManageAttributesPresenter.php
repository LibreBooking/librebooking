<?php

require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'Presenters/ActionPresenter.php');
require_once(ROOT_DIR . 'lib/Common/Validators/namespace.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;

class ManageAttributesActions
{
    public const AddAttribute = 'addAttribute';
    public const DeleteAttribute = 'deleteAttribute';
    public const UpdateAttribute = 'updateAttribute';
}

class ManageAttributesPresenter extends ActionPresenter
{
    /**
     * @var IManageAttributesPage
     */
    private $page;

    /**
     * @var IAttributeRepository
     */
    private $attributeRepository;

    public function __construct(IManageAttributesPage $page, IAttributeRepository $attributeRepository)
    {
        parent::__construct($page);

        $this->page = $page;
        $this->attributeRepository = $attributeRepository;

        $this->AddAction(ManageAttributesActions::AddAttribute, 'AddAttribute');
        $this->AddAction(ManageAttributesActions::DeleteAttribute, 'DeleteAttribute');
        $this->AddAction(ManageAttributesActions::UpdateAttribute, 'UpdateAttribute');
    }

    public function PageLoad()
    {
    }

    public function AddAttribute()
    {
        $attributeName = $this->page->GetLabel();

        Log::Debug('Adding new attribute named: %s', $attributeName);

        $attribute = CustomAttribute::Create(
            label: $attributeName,
            type: $this->page->GetType(),
            category: $this->page->GetCategory(),
            regex: $this->page->GetValidationExpression(),
            required: $this->page->GetIsRequired(),
            possibleValues: $this->page->GetPossibleValues(),
            sortOrder: $this->page->GetSortOrder()
        );
        $attribute->WithDescription($this->page->GetDescription());
        $attribute->ChangeScope(scope: $this->ReadScope(category: $attribute->Definition()->category));
        $attribute->ChangeAccess(access: $this->ReadAccess(current: $attribute->Access()));

        $this->attributeRepository->Add($attribute);
    }

    public function DeleteAttribute()
    {
        $attributeId = $this->page->GetAttributeId();
        Log::Debug('Deleting attribute with id: %s', $attributeId);
        $this->attributeRepository->DeleteById($attributeId);
    }

    public function UpdateAttribute()
    {
        $attributeId = $this->page->GetAttributeId();

        Log::Debug('Updating attribute with id: %s', $attributeId);

        $attribute = $this->attributeRepository->LoadById($attributeId);
        $scope = $this->ReadScope(category: $attribute->Definition()->category);
        $access = $this->ReadAccess(current: $attribute->Access());

        // Update() also takes the old entity ids and admin only; the scope and levels are set right after.
        $attribute->Update(
            label: $this->page->GetLabel(),
            regex: $this->page->GetValidationExpression(),
            required: $this->page->GetIsRequired(),
            possibleValues: $this->page->GetPossibleValues(),
            sortOrder: $this->page->GetSortOrder(),
            entityIds: [],
            adminOnly: false
        );
        $attribute->WithDescription($this->page->GetDescription());
        $attribute->ChangeScope(scope: $scope);
        $attribute->ChangeAccess(access: $access);

        $this->attributeRepository->Update($attribute);
    }

    public function HandleDataRequest($dataRequest)
    {
        $categoryId = $this->page->GetRequestedCategory();

        if (empty($categoryId)) {
            $categoryId = CustomAttributeCategory::RESERVATION;
        }

        $this->page->SetCategory($categoryId);
        $this->page->BindAttributes($this->attributeRepository->GetByCategory($categoryId));
    }

    protected function LoadValidators($action)
    {
        if ($action !== ManageAttributesActions::AddAttribute && $action !== ManageAttributesActions::UpdateAttribute) {
            return;
        }

        $attribute = $action === ManageAttributesActions::UpdateAttribute
            ? $this->attributeRepository->LoadById($this->page->GetAttributeId())
            : null;
        $category = $attribute?->Definition()->category ?? AttributeCategory::tryFrom((int)$this->page->GetCategory());
        $current = $attribute?->Access() ?? new AttributeAccess();

        $this->page->RegisterValidator('attributeScopeValidator', new AttributeFormValidator(
            check: fn () => $this->ReadScope(category: $category ?? throw new InvalidArgumentException(message: 'Unknown category')),
            messageKey: 'AttributeScopeInvalid'
        ));
        $this->page->RegisterValidator('attributeLevelsValidator', new AttributeFormValidator(
            check: fn () => $this->ReadAccess(current: $current),
            messageKey: 'AttributeLevelsInvalid'
        ));
    }

    /**
     * When the attribute is asked: always is an empty scope, when is the submitted cases.
     *
     * @throws InvalidArgumentException when the answer, a dimension, an id or the number of cases is not valid,
     *                                  or when has no case, which would mean everywhere
     */
    private function ReadScope(AttributeCategory $category): AttributeScope
    {
        $ask = $this->page->GetAsk();
        if ($ask === 'always') {
            return new AttributeScope();
        }
        if ($ask !== 'when') {
            throw new InvalidArgumentException(message: 'Ask must be always or when');
        }

        $cases = $this->page->GetScopeCases();
        if ($cases === []) {
            throw new InvalidArgumentException(message: 'When needs at least one rule with a chosen entity');
        }

        return AttributeScope::parse(cases: $cases, category: $category);
    }

    /**
     * The submitted levels; a level that is not submitted keeps its current value.
     *
     * @throws InvalidArgumentException when a level is unknown or the pair is not allowed
     */
    private function ReadAccess(AttributeAccess $current): AttributeAccess
    {
        return $current->withLevels(viewLevel: $this->page->GetViewLevel(), editLevel: $this->page->GetEditLevel());
    }
}

/**
 * Fails with a message when a check of the attribute form throws InvalidArgumentException.
 */
class AttributeFormValidator extends ValidatorBase implements IValidator
{
    /**
     * @param Closure(): mixed $check
     */
    public function __construct(private Closure $check, private string $messageKey)
    {
    }

    public function Validate()
    {
        try {
            ($this->check)();
        } catch (InvalidArgumentException) {
            $this->isValid = false;
            $this->AddMessageKey($this->messageKey);
        }
    }
}
