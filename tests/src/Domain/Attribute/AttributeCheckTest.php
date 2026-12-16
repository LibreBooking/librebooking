<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;
use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeCheck;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeError;
use LibreBooking\Domain\Attribute\AttributeErrorReason;
use LibreBooking\Domain\Attribute\AttributeScope;
use LibreBooking\Domain\Attribute\AttributeSubject;
use LibreBooking\Domain\Attribute\AttributeValues;
use LibreBooking\Domain\Attribute\AttributeType;
use LibreBooking\Domain\Attribute\ScopeCondition;
use LibreBooking\Domain\Attribute\ScopeDimension;
use PHPUnit\Framework\Attributes\DataProvider;

class AttributeCheckTest extends \TestBase
{
    /**
     * @return array<string, array{array<int, string>}>
     */
    public static function missingValues(): array
    {
        return [
            'blank' => [[1 => '  ']],
            'not submitted' => [[]],
        ];
    }

    /**
     * @param array<int, string> $submitted
     */
    #[DataProvider('missingValues')]
    public function testARequiredValueMustNotBeEmpty(array $submitted): void
    {
        $errors = $this->check(definition: $this->text(required: true), submitted: SubmittedAttributeValues::fromArray(values: $submitted));

        $this->assertEquals([new AttributeError(attributeId: 1, reason: AttributeErrorReason::Required)], $errors);
    }

    public function testAnAdminMayLeaveARequiredValueEmpty(): void
    {
        $errors = $this->check(definition: $this->text(required: true), submitted: SubmittedAttributeValues::fromArray(values: []), access: AccessContext::admin());

        $this->assertSame([], $errors);
    }

    public function testAnAdminsInvalidValueIsStillRefused(): void
    {
        $checkbox = new AttributeDefinition(id: 1, label: 'Agree', type: AttributeType::Checkbox, category: AttributeCategory::User);

        $errors = $this->check(definition: $checkbox, submitted: SubmittedAttributeValues::fromArray(values: [1 => 'yes']), access: AccessContext::admin());

        $this->assertEquals([new AttributeError(attributeId: 1, reason: AttributeErrorReason::InvalidType)], $errors);
    }

    public function testAnOptionalValueMayBeEmpty(): void
    {
        $this->assertSame([], $this->check(definition: $this->text(regex: '/^\d+$/'), submitted: SubmittedAttributeValues::fromArray(values: [1 => ''])));
    }

    public function testAnAttributeOutsideItsScopeIsSkipped(): void
    {
        $definition = $this->text(
            required: true,
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [5])]),
        );

        $this->assertSame([], $this->check(definition: $definition, submitted: SubmittedAttributeValues::fromArray(values: []), subject: AttributeSubject::forUser(userId: 6)));
    }

    public function testANewEntityIsOutsideAScopeLimitedToIds(): void
    {
        $definition = $this->text(
            required: true,
            scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [5])]),
        );

        $this->assertSame([], $this->check(definition: $definition, submitted: SubmittedAttributeValues::fromArray(values: []), subject: AttributeSubject::forUser(userId: null)));
    }

    public function testAnAttributeOneMayNotEditIsSkipped(): void
    {
        $definition = $this->text(
            required: true,
            access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin),
        );

        $this->assertSame([], $this->check(definition: $definition, submitted: SubmittedAttributeValues::fromArray(values: [1 => ''])));
    }

    public function testATextMustMatchItsPattern(): void
    {
        $definition = $this->text(regex: '/^\d+$/');

        $this->assertSame([], $this->check(definition: $definition, submitted: SubmittedAttributeValues::fromArray(values: [1 => ' 42 '])));
        $this->assertEquals(
            [new AttributeError(attributeId: 1, reason: AttributeErrorReason::NoMatch)],
            $this->check(definition: $definition, submitted: SubmittedAttributeValues::fromArray(values: [1 => 'abc'])),
        );
    }

    public function testAnOptionalSelectAcceptsOnlyItsOptions(): void
    {
        $definition = new AttributeDefinition(id: 1, label: 'Colour', type: AttributeType::Select, category: AttributeCategory::User, options: ['red', 'blue']);

        $this->assertSame([], $this->check(definition: $definition, submitted: SubmittedAttributeValues::fromArray(values: [1 => 'red'])));
        $this->assertSame([], $this->check(definition: $definition, submitted: SubmittedAttributeValues::fromArray(values: [1 => ''])));
        $this->assertEquals(
            [new AttributeError(attributeId: 1, reason: AttributeErrorReason::NotAnOption)],
            $this->check(definition: $definition, submitted: SubmittedAttributeValues::fromArray(values: [1 => 'green'])),
        );
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function checkboxes(): array
    {
        return [
            'ticked' => ['1', true],
            'unticked from an API client' => ['0', true],
            'true' => ['true', false],
            'yes' => ['yes', false],
        ];
    }

    #[DataProvider('checkboxes')]
    public function testACheckboxIsZeroOrOne(string $value, bool $valid): void
    {
        $definition = new AttributeDefinition(id: 1, label: 'Agree', type: AttributeType::Checkbox, category: AttributeCategory::User);

        $this->assertSame($valid, AttributeCheck::checkValue(definition: $definition, value: $value) === null);
    }

    /**
     * @return array<string, array{string, ?AttributeErrorReason}>
     */
    public static function dates(): array
    {
        return [
            'date' => ['2026-12-15', null],
            'date picker' => ['2026-12-15 14:30', null],
            'with seconds' => ['2026-12-15 14:30:59', null],
            'ISO 8601' => ['2026-12-15T14:30', null],
            'ISO 8601 with offset' => ['2026-12-15T14:30:00+01:00', null],
            'ISO 8601 UTC' => ['2026-12-15T14:30:00Z', null],
            'ISO 8601 with fractional seconds' => ['2026-12-15T13:30:00.000Z', null],
            'ISO 8601 compact offset' => ['2026-12-15T14:30+0100', null],
            'German format' => ['15.12.2026', AttributeErrorReason::InvalidType],
            'relative' => ['tomorrow', AttributeErrorReason::InvalidType],
            'no such day' => ['2026-02-30', AttributeErrorReason::InvalidType],
            'no such hour' => ['2026-12-15 25:00', AttributeErrorReason::InvalidType],
            'no such minute' => ['2026-12-15 14:60', AttributeErrorReason::InvalidType],
            'offset without time' => ['2026-12-15+01:00', AttributeErrorReason::InvalidType],
        ];
    }

    #[DataProvider('dates')]
    public function testADateMustBeARealDateInAKnownFormat(string $value, ?AttributeErrorReason $reason): void
    {
        $definition = new AttributeDefinition(id: 1, label: 'Due', type: AttributeType::DateTime, category: AttributeCategory::User);

        $this->assertSame($reason, AttributeCheck::checkValue(definition: $definition, value: $value));
    }

    public function testAStoredValueThatDidNotChangeIsNotCheckedAgain(): void
    {
        $definition = new AttributeDefinition(id: 1, label: 'Colour', type: AttributeType::Select, category: AttributeCategory::Reservation, options: ['red', 'blue']);

        $errors = AttributeCheck::check(
            definitions: [$definition],
            subject: AttributeSubject::forReservation(ownerId: 5, resourceIds: [], resourceTypeIds: [], scheduleIds: []),
            access: AccessContext::owner(),
            submitted: SubmittedAttributeValues::fromArray(values: [1 => 'green']),
            stored: AttributeValues::fromArray(values: [1 => 'green']),
        );

        $this->assertSame([], $errors);
    }

    public function testAnUnchangedRequiredValueMustStillNotBeEmpty(): void
    {
        $errors = AttributeCheck::check(
            definitions: [$this->text(required: true)],
            subject: AttributeSubject::forUser(userId: 5),
            access: AccessContext::owner(),
            submitted: SubmittedAttributeValues::fromArray(values: [1 => '']),
            stored: AttributeValues::fromArray(values: [1 => '']),
        );

        $this->assertEquals([new AttributeError(attributeId: 1, reason: AttributeErrorReason::Required)], $errors);
    }

    public function testValuesOfUnknownAttributesAreIgnored(): void
    {
        $this->assertSame([], $this->check(definition: $this->text(), submitted: SubmittedAttributeValues::fromArray(values: [99 => 'x'])));
    }

    /**
     * @return list<AttributeError>
     */
    private function check(
        AttributeDefinition $definition,
        SubmittedAttributeValues $submitted,
        ?AttributeSubject $subject = null,
        ?AccessContext $access = null,
    ): array {
        return AttributeCheck::check(
            definitions: [$definition],
            subject: $subject ?? AttributeSubject::forUser(userId: 5),
            access: $access ?? AccessContext::owner(),
            submitted: $submitted,
        );
    }

    private function text(
        bool $required = false,
        ?string $regex = null,
        AttributeScope $scope = new AttributeScope(),
        AttributeAccess $access = new AttributeAccess(),
    ): AttributeDefinition {
        return new AttributeDefinition(
            id: 1,
            label: 'Name',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            required: $required,
            regex: $regex,
            scope: $scope,
            access: $access,
        );
    }
}
