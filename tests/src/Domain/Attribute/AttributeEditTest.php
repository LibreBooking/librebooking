<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Domain\Attribute;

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

class AttributeEditTest extends \TestBase
{
    public function testASubmittedValueIsSet(): void
    {
        $result = $this->apply(stored: [], submitted: SubmittedAttributeValues::fromArray(values: [1 => 'a']));

        $this->assertSame([1 => 'a'], $this->texts($result));
    }

    public function testAValueThatIsNotSubmittedIsKept(): void
    {
        $result = $this->apply(stored: [1 => 'a'], submitted: SubmittedAttributeValues::fromArray(values: []));

        $this->assertSame([1 => 'a'], $this->texts($result));
    }

    public function testASubmittedBlankClearsTheValue(): void
    {
        $result = $this->apply(stored: [1 => 'a'], submitted: SubmittedAttributeValues::fromArray(values: [1 => '']));

        $this->assertSame([], $this->texts($result));
    }

    public function testAValueOneMayNotEditIsKept(): void
    {
        $admin = $this->definition(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin));

        $kept = $this->apply(stored: [1 => 'a'], submitted: SubmittedAttributeValues::fromArray(values: [1 => 'b']), definitions: [$admin]);
        $notAdded = $this->apply(stored: [], submitted: SubmittedAttributeValues::fromArray(values: [1 => 'b']), definitions: [$admin]);

        $this->assertSame([1 => 'a'], $this->texts($kept));
        $this->assertSame([], $this->texts($notAdded));
    }

    public function testAValueOutsideTheScopeIsKept(): void
    {
        $scoped = $this->definition(scope: AttributeScope::single(conditions: [new ScopeCondition(dimension: ScopeDimension::User, ids: [5])]));
        $subject = AttributeSubject::forUser(userId: 6);

        $kept = $this->apply(stored: [1 => 'a'], submitted: SubmittedAttributeValues::fromArray(values: [1 => 'b']), definitions: [$scoped], subject: $subject);
        $notAdded = $this->apply(stored: [], submitted: SubmittedAttributeValues::fromArray(values: [1 => 'b']), definitions: [$scoped], subject: $subject);

        $this->assertSame([1 => 'a'], $this->texts($kept));
        $this->assertSame([], $this->texts($notAdded));
    }

    public function testValuesOfUnknownAttributesAreDropped(): void
    {
        $result = $this->apply(stored: [], submitted: SubmittedAttributeValues::fromArray(values: [1 => 'a', 99 => 'x']));

        $this->assertSame([1 => 'a'], $this->texts($result));
    }

    public function testAStoredValueWithoutADefinitionIsKept(): void
    {
        $result = $this->apply(stored: [99 => 'z'], submitted: SubmittedAttributeValues::fromArray(values: []));

        $this->assertSame([99 => 'z'], $this->texts($result));
    }

    public function testAnAdminMayEditAnAdminValue(): void
    {
        $admin = $this->definition(access: new AttributeAccess(viewLevel: AttributeAccessLevel::Admin, editLevel: AttributeAccessLevel::Admin));

        $result = $this->apply(
            stored: [1 => 'a'],
            submitted: SubmittedAttributeValues::fromArray(values: [1 => 'b']),
            definitions: [$admin],
            access: AccessContext::admin(),
        );

        $this->assertSame([1 => 'b'], $this->texts($result));
    }

    /**
     * @param array<int, string> $stored
     * @param list<AttributeDefinition>|null $definitions
     */
    private function apply(
        array $stored,
        SubmittedAttributeValues $submitted,
        ?array $definitions = null,
        ?AttributeSubject $subject = null,
        ?AccessContext $access = null,
    ): AttributeValues {
        return AttributeEdit::apply(
            definitions: $definitions ?? [$this->definition()],
            subject: $subject ?? AttributeSubject::forUser(userId: 5),
            access: $access ?? AccessContext::owner(),
            stored: AttributeValues::fromArray(values: $stored),
            submitted: $submitted,
        );
    }

    /**
     * @return array<int, string>
     */
    private function texts(AttributeValues $values): array
    {
        return array_map(callback: static fn ($value): string => $value->value, array: $values->all());
    }

    private function definition(?AttributeScope $scope = null, ?AttributeAccess $access = null): AttributeDefinition
    {
        return new AttributeDefinition(
            id: 1,
            label: 'Attribute',
            type: AttributeType::SingleLineText,
            category: AttributeCategory::User,
            scope: $scope ?? new AttributeScope(),
            access: $access ?? new AttributeAccess(),
        );
    }
}
