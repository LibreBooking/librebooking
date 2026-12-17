<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Domain/namespace.php');

use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\AttributeCategory;

class FakeAttributeRepository implements IAttributeRepository
{
    /**
     * @var CustomAttribute|null
     */
    public $_CustomAttribute;

    /**
     * @var CustomAttribute[]
     */
    public $_CustomAttributes;

    /**
     * @var array<int, \LibreBooking\Domain\Attribute\AttributeValues> by entity id
     */
    public $_EntityValues = [];

    /**
     * @var int
     */
    public $_LastCreateId = 1;

    /**
     * @var CustomAttribute
     */
    public $_Added;

    /**
     * @var CustomAttribute
     */
    public $_Updated;

    public function __construct()
    {
        $this->_CustomAttribute = new CustomAttribute(
            1,
            'test attribute',
            AttributeType::SingleLineText->value,
            AttributeCategory::Reservation->value,
            null,
            true,
            null,
            0
        );
        $this->_CustomAttributes = [
            $this->_CustomAttribute,
            new CustomAttribute(2, 'test attribute2', AttributeType::SingleLineText->value, AttributeCategory::Reservation->value, null, true, null, 0),
        ];
    }


    /**
     * @param CustomAttribute $attribute
     * @return int
     */
    public function Add(CustomAttribute $attribute)
    {
        $this->_Added = $attribute;
        return $this->_LastCreateId;
    }

    /**
     * @param $attributeId int
     * @return CustomAttribute
     */
    public function LoadById($attributeId)
    {
        return $this->_CustomAttribute;
    }

    /**
     * @param CustomAttribute $attribute
     */
    public function Update(CustomAttribute $attribute)
    {
        $this->_Updated = $attribute;
    }

    /**
     * @param $attributeId int
     * @return void
     */
    public function DeleteById($attributeId)
    {
        // TODO: Implement DeleteById() method.
    }

    /**
     * @param int $category
     * @return array|CustomAttribute[]
     */
    public function GetByCategory($category)
    {
        return $this->_CustomAttributes;
    }

    /**
     * @param int $category
     * @param array|int[] $entityIds if null is passed, get all entity values
     * @return array<int, \LibreBooking\Domain\Attribute\AttributeValues> by entity id
     */
    public function GetEntityValues($category, $entityIds = null)
    {
        return $this->_EntityValues;
    }
}
