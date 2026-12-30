<?php

use LibreBooking\Domain\Attribute\AttributeValues;

class ResourceType
{
    /**
     * @var int
     */
    private $id;

    /**
     * @var string
     */
    private $name;

    /**
     * @var string
     */
    private $description;

    private ?AttributeValues $attributeValues = null;

    private bool $attributeValuesChanged = false;

    public function __construct($id, $name, $description, $attributeList = null)
    {
        $this->id = $id;
        $this->name = $name;
        $this->description = $description;
        if (!empty($attributeList)) {
            $attributes = CustomAttributes::Parse($attributeList);
            $this->WithAttributeValues(values: AttributeValues::fromArray(values: $attributes->All()));
        }
    }

    /**
     * @param string $name
     * @param string $description
     * @return ResourceType
     */
    public static function CreateNew($name, $description)
    {
        return new ResourceType(0, $name, $description);
    }

    /**
     * @return int
     */
    public function Id()
    {
        return $this->id;
    }

    /**
     * @return string
     */
    public function Name()
    {
        return $this->name;
    }

    /**
     * @return string
     */
    public function Description()
    {
        return $this->description;
    }

    /**
     * @param $name string
     */
    public function SetName($name)
    {
        $this->name = $name;
    }

    /**
     * @param $description string
     */
    public function SetDescription($description)
    {
        $this->description = $description;
    }

    /**
     * Sets the stored values, as when loading.
     */
    public function WithAttributeValues(AttributeValues $values): void
    {
        $this->attributeValues = $values;
    }

    public function AttributeValues(): AttributeValues
    {
        return $this->attributeValues ?? AttributeValues::fromList(values: []);
    }

    /**
     * Sets the values, which the repository then stores in place of the stored ones.
     */
    public function ChangeAttributeValues(AttributeValues $values): void
    {
        $this->attributeValues = $values;
        $this->attributeValuesChanged = true;
    }

    public function AttributeValuesChanged(): bool
    {
        return $this->attributeValuesChanged;
    }

    /**
     * @param int|string $customAttributeId
     */
    public function GetAttributeValue($customAttributeId): ?string
    {
        return $this->AttributeValues()->value(attributeId: (int) $customAttributeId);
    }
}
