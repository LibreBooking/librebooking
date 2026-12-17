<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeEdit;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;

class FakeAttributeService implements IAttributeService
{
    /**
     * @var list<array{definition: CustomAttribute, value: ?string, readonly: bool}>
     */
    public $_ReservationAttributes = [];

    /**
     * @var AttributeServiceValidationResult
     */
    public $_ValidationResult;
    /**
     * @var array<int, array<CustomAttribute>>
     */
    public $_ByCategory = [];
    public $_EntityAttributeList;

    /**
     * @var int[] the default groups NewUserSubject() adds
     */
    public array $_DefaultGroupIds = [];

    /**
     * @var list<AttributeSubject|null> the subjects Validate() was called with
     */
    public array $_ValidatedSubjects = [];

    /**
     * @param $category CustomAttributeCategory|int
     * @param $entityIds array|int[]|int
     * @return IEntityAttributeList
     */
    public function GetAttributes($category, $entityIds = [])
    {
        return $this->_EntityAttributeList;
    }

    /**
     * @param $category int|CustomAttributeCategory
     * @param array<int, string|null> $attributeValues
     * @param $entityIds int[]
     * @param bool $isAdmin
     * @return AttributeServiceValidationResult
     */
    public function Validate($category, $attributeValues, $entityIds = [], $isAdmin = false, ?AttributeSubject $subject = null)
    {
        $this->_ValidatedSubjects[] = $subject;

        return $this->_ValidationResult;
    }

    public function Check(int $category, AttributeSubject $subject, AccessContext $access, SubmittedAttributeValues $submitted, ?AttributeValues $stored = null): AttributeServiceValidationResult
    {
        return $this->_ValidationResult;
    }

    /**
     * Applies the real edit rule to the definitions in $_ByCategory.
     */
    public function ApplyEdit(int $category, AttributeSubject $subject, AccessContext $access, AttributeValues $stored, SubmittedAttributeValues $submitted): AttributeValues
    {
        return AttributeEdit::apply(
            definitions: array_map(callback: static fn (CustomAttribute $attribute): AttributeDefinition => $attribute->Definition(), array: $this->GetByCategory($category)),
            subject: $subject,
            access: $access,
            stored: $stored,
            submitted: $submitted,
        );
    }

    public function NewUserSubject(array $groupIds = []): AttributeSubject
    {
        return AttributeSubject::forUser(userId: null, groupIds: array_merge($groupIds, $this->_DefaultGroupIds));
    }

    /**
     * A user attribute that applies to every user.
     */
    public static function UserAttribute(
        int $id,
        AttributeType $type = AttributeType::SingleLineText,
        AttributeAccessLevel $editLevel = AttributeAccessLevel::Owner,
    ): CustomAttribute {
        return CustomAttribute::FromDefinition(
            definition: new AttributeDefinition(
                id: $id,
                label: "attribute {$id}",
                type: $type,
                category: AttributeCategory::User,
                access: new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: $editLevel),
            )
        );
    }

    /**
     * A reservation attribute that applies to every reservation; limit it with ChangeScope().
     */
    public static function ReservationAttribute(
        int $id,
        AttributeType $type = AttributeType::SingleLineText,
        AttributeAccessLevel $editLevel = AttributeAccessLevel::Owner,
    ): CustomAttribute {
        return CustomAttribute::FromDefinition(
            definition: new AttributeDefinition(
                id: $id,
                label: "attribute {$id}",
                type: $type,
                category: AttributeCategory::Reservation,
                access: new AttributeAccess(viewLevel: AttributeAccessLevel::Everyone, editLevel: $editLevel),
            )
        );
    }

    /**
     * A resource select list (a, b) asked only for resources of this type
     * or schedule.
     */
    public static function ResourceSelectLimitedTo(int $id, ScopeDimension $dimension, int $entityId): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: "attribute {$id}",
            type: AttributeType::Select,
            category: AttributeCategory::Resource,
            options: ['a', 'b'],
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: $dimension, ids: [$entityId])]),
        ));
    }

    /**
     * A resource attribute, limited to the given resources or, without any, applying to every resource.
     *
     * @param int[] $resourceIds
     */
    public static function ResourceAttribute(int $id, array $resourceIds = []): CustomAttribute
    {
        return new CustomAttribute(
            id: $id,
            label: "attribute {$id}",
            type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
            category: CustomAttributeCategory::RESOURCE,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 0,
            entityIds: $resourceIds,
        );
    }

    /**
     * A resource type attribute that applies to every resource type.
     */
    public static function ResourceTypeAttribute(int $id): CustomAttribute
    {
        return new CustomAttribute(
            id: $id,
            label: "attribute {$id}",
            type: CustomAttributeTypes::SINGLE_LINE_TEXTBOX,
            category: CustomAttributeCategory::RESOURCE_TYPE,
            regex: null,
            required: false,
            possibleValues: null,
            sortOrder: 0,
        );
    }

    /**
     * @param $category int|CustomAttributeCategory
     * @return array|CustomAttribute[]
     */
    public function GetByCategory($category)
    {
        return $this->_ByCategory[$category] ?? [];
    }

    /**
     * @param $attributeId int
     * @return CustomAttribute
     */
    public function GetById($attributeId)
    {
        throw new LogicException('GetById() not implemented in FakeAttributeService');
    }

    /**
     * @param UserSession $userSession
     * @param ReservationView $reservationView
     * @param int $requestedUserId
     * @return list<array{definition: CustomAttribute, value: ?string, readonly: bool}>
     */
    public function GetReservationAttributes(UserSession $userSession, ReservationView $reservationView, $requestedUserId = 0, $requestedResourceIds = []): array
    {
        return $this->_ReservationAttributes;
    }
}
