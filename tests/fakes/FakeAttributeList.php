<?php

declare(strict_types=1);

class FakeAttributeList implements IEntityAttributeList
{
    private $_attributes = [];
    private $_entityAttributes = [];

    /**
     * @param list<array{definition: CustomAttribute, value: ?string}> $attributes
     */
    public function __construct($attributes = [])
    {
        $this->_attributes = $attributes;
    }

    /**
     * @return array|string[]
     */
    public function GetLabels(): array
    {
        return [];
    }

    /**
     * @param null $entityId
     * @return array|CustomAttribute[]
     */
    public function GetDefinitions($entityId = null, ?\LibreBooking\Domain\Attribute\AttributeSubject $subject = null): array
    {
        return [];
    }

    /**
     * @param $entityId int|null
     * @return list<array{definition: CustomAttribute, value: ?string}>
     */
    public function GetAttributes($entityId, \LibreBooking\Domain\Attribute\AccessContext $viewer, ?\LibreBooking\Domain\Attribute\AttributeSubject $subject = null): array
    {
        if ($entityId !== null && array_key_exists($entityId, $this->_entityAttributes)) {
            return $this->_entityAttributes[$entityId];
        }
        return $this->_attributes;
    }

    public function Add($entityId, $attribute)
    {
        $this->_entityAttributes[$entityId][] = $attribute;
    }
}
