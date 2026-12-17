<?php

declare(strict_types=1);

use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use LibreBooking\Domain\Attribute\AttributeType;

class ReservationColorRuleTest extends TestBase
{
    public function testAMissingCheckboxValueSatisfiesANoRule(): void
    {
        $rule = self::Rule(type: AttributeType::Checkbox->value, requiredValue: '0');

        $this->assertTrue($rule->IsSatisfiedBy(self::Reservation(value: null)));
        $this->assertTrue($rule->IsSatisfiedBy(self::Reservation(value: '0')));
        $this->assertFalse($rule->IsSatisfiedBy(self::Reservation(value: '1')));
    }

    public function testANoRuleMatchesOnlyWhereTheAttributeApplies(): void
    {
        $rule = self::Rule(type: AttributeType::Checkbox->value, requiredValue: '0');
        $rule->Scope = AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::Resource, ids: [4])]);
        $onResource = static function (int $resourceId): ReservationItemView {
            $reservation = self::Reservation(value: null);
            $reservation->ResourceId = $resourceId;

            return $reservation;
        };

        $this->assertTrue($rule->IsSatisfiedBy($onResource(4)));
        $this->assertFalse($rule->IsSatisfiedBy($onResource(5)));
    }

    public function testAYesRuleNeedsATickedCheckbox(): void
    {
        $rule = self::Rule(type: AttributeType::Checkbox->value, requiredValue: '1');

        $this->assertTrue($rule->IsSatisfiedBy(self::Reservation(value: '1')));
        $this->assertFalse($rule->IsSatisfiedBy(self::Reservation(value: null)));
    }

    public function testOtherTypesNeedTheValue(): void
    {
        $rule = self::Rule(type: AttributeType::SingleLineText->value, requiredValue: 'x');

        $this->assertTrue($rule->IsSatisfiedBy(self::Reservation(value: 'x')));
        $this->assertFalse($rule->IsSatisfiedBy(self::Reservation(value: null)));
    }

    private static function Rule(int $type, string $requiredValue): ReservationColorRule
    {
        return ReservationColorRule::FromRow([
            ColumnNames::ATTRIBUTE_ID => 5,
            ColumnNames::REQUIRED_VALUE => $requiredValue,
            ColumnNames::RESERVATION_COLOR => 'ff0000',
            ColumnNames::ATTRIBUTE_LABEL => 'label',
            ColumnNames::RESERVATION_COLOR_RULE_ID => 1,
            ColumnNames::ATTRIBUTE_TYPE => $type,
        ]);
    }

    private static function Reservation(?string $value): ReservationItemView
    {
        $reservation = new ReservationItemView();
        $reservation->Attributes = new CustomAttributes();
        if ($value !== null) {
            $reservation->Attributes->Add(id: 5, value: $value);
        }

        return $reservation;
    }
}
