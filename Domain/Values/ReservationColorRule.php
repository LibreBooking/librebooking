<?php

use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeType;

class ReservationColorRule
{
    public $Id;
    public $AttributeId;
    public $AttributeType;
    public $AttributeName = 'Reservation Type';
    public $RequiredValue = 'a specific value';
    public $ComparisonType;
    public $Color = 'a32ca3';

    /**
     * Where the attribute applies; a checkbox rule for "no" matches only there.
     */
    public ?AttributeScope $Scope = null;

    public function IsCheckboxNoRule(): bool
    {
        return $this->AttributeType == AttributeType::Checkbox->value && (string) $this->RequiredValue === '0';
    }

    /**
     * @param int $attributeId
     * @param string $requiredValue
     * @param string $color
     * @return ReservationColorRule
     */
    public static function Create($attributeId, $requiredValue, $color)
    {
        $rule = new ReservationColorRule();

        $rule->AttributeId = $attributeId;
        $rule->RequiredValue = $requiredValue;
        $rule->Color = $color;

        return $rule;
    }

    /**
     * @param array $row
     * @return ReservationColorRule
     */
    public static function FromRow($row)
    {
        $rule = self::Create($row[ColumnNames::ATTRIBUTE_ID], $row[ColumnNames::REQUIRED_VALUE], $row[ColumnNames::RESERVATION_COLOR]);
        $rule->AttributeName = $row[ColumnNames::ATTRIBUTE_LABEL];
        $rule->Id = $row[ColumnNames::RESERVATION_COLOR_RULE_ID];
        $rule->AttributeType = $row[ColumnNames::ATTRIBUTE_TYPE] ?? null;

        return $rule;
    }

    /**
     * A checkbox rule for "no" is satisfied by no stored value as well as 0,
     * where the attribute applies.
     */
    public function IsSatisfiedBy(ReservationItemView $reservation)
    {
        $value = $reservation->Attributes->Get($this->AttributeId);
        if ($this->IsCheckboxNoRule()) {
            return (string) $value !== '1' && ($this->Scope === null || $this->Scope->appliesTo(subject: $reservation->AttributeSubject()));
        }
        if (!empty($value)) {
            return $value == $this->RequiredValue;
        }

        return false;
    }
}
