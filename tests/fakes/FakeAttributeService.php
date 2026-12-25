<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeSubject;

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

    public function Check(int $category, AttributeSubject $subject, AccessContext $access, array $submitted, array $unchanged = []): AttributeServiceValidationResult
    {
        return $this->_ValidationResult;
    }

    /**
     * @var int[] ids of the attributes treated as admin only
     */
    public $_AdminOnlyIds = [];

    public function RemoveAdminOnlyValues($category, $attributeValues): array
    {
        return array_values(array_filter(
            $attributeValues,
            fn (AttributeValue $value): bool => !in_array($value->AttributeId, $this->_AdminOnlyIds),
        ));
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
