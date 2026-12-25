<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeEdit;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeValues;

class FakeAttributeService implements IAttributeService
{
    /**
     * @var LBAttribute[]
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
     * @param $attributeValues AttributeValue[]|array
     * @param $entityIds int[]
     * @param bool $isAdmin
     * @return AttributeServiceValidationResult
     */
    public function Validate($category, $attributeValues, $entityIds = [], $isAdmin = false)
    {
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
     * A reservation attribute that applies to every reservation; limit it with WithSecondaryEntities().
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
     * @return LBAttribute[]
     */
    public function GetReservationAttributes(UserSession $userSession, ReservationView $reservationView, $requestedUserId = 0, $requestedResourceIds = []): array
    {
        return $this->_ReservationAttributes;
    }
}
