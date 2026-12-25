<?php

class LBAttribute
{
    /**
     * @var CustomAttribute
     */
    private $attributeDefinition;

    /**
     * @var mixed
     */
    private $value;

    public function __construct(CustomAttribute $attributeDefinition, $value = null)
    {
        $this->attributeDefinition = $attributeDefinition;
        $this->value = $value;
    }

    /**
     * @return string
     */
    public function Label()
    {
        return $this->attributeDefinition->Label();
    }

    /**
     * @return int
     */
    public function Id()
    {
        return $this->attributeDefinition->Id();
    }

    /**
     * @return mixed
     */
    public function Value()
    {
        return $this->value;
    }

    /**
     * @return CustomAttributeTypes|int
     */
    public function Type()
    {
        return $this->attributeDefinition->Type();
    }

    /**
     * @return array|string[]
     */
    public function PossibleValueList()
    {
        return $this->attributeDefinition->PossibleValueList();
    }

    /**
     * @return bool
     */
    public function Required()
    {
        return $this->attributeDefinition->Required();
    }

    /**
     * Returns 1 when the attribute is admin-only, otherwise 0.
     */
    public function AdminOnly(): int
    {
        return $this->attributeDefinition->AdminOnly();
    }

    /**
     * @return int
     */
    public function SortOrder()
    {
        return $this->attributeDefinition->SortOrder();
    }

    /**
     * @param $value mixed
     */
    public function SetValue($value)
    {
        $this->value = $value;
    }

    /**
     * @return string|null
     */
    public function Description()
    {
        return $this->attributeDefinition->Description();
    }
}
