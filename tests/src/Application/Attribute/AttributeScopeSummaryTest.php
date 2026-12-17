<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Application\Attribute;

use ColumnNames;
use CustomAttribute;
use LibreBooking\Application\Attribute\AttributeScopeSummary;
use Resources;
use TestBase;
use LibreBooking\Domain\Attribute\AttributeCategory;

class AttributeScopeSummaryTest extends TestBase
{
    public function setUp(): void
    {
        parent::setUp();
        Resources::SetInstance(null);
        Resources::GetInstance()->SetLanguage('en_us');
    }

    public function tearDown(): void
    {
        Resources::SetInstance(null);
        parent::tearDown();
    }

    public function testSummaryForAlways(): void
    {
        $attribute = self::Attribute(category: AttributeCategory::Reservation->value, scope: '', descriptions: '');

        $this->assertSame(
            'Always collected. Visible to everyone, changeable by the person booking.',
            (new AttributeScopeSummary())->summarize(attribute: $attribute)
        );
    }

    public function testSummaryForOneCase(): void
    {
        $attribute = self::Attribute(
            category: AttributeCategory::Reservation->value,
            scope: '0:resource:1!sep!0:resource:2!sep!0:schedule:3',
            descriptions: 'Room A!sep!Room B!sep!Main'
        );

        $this->assertSame(
            'Collected when the resource is Room A or Room B and the schedule is Main. Visible to everyone, changeable by the person booking.',
            (new AttributeScopeSummary())->summarize(attribute: $attribute)
        );
    }

    /**
     * The same example is pinned for the dialog's sentence in tests/Web/AttributeScopeSummaryTest.cjs.
     */
    public function testSummaryForTwoCases(): void
    {
        $attribute = self::Attribute(
            category: AttributeCategory::Reservation->value,
            scope: '0:resource:1!sep!0:schedule:3!sep!1:group:4',
            descriptions: 'Room A!sep!Main!sep!External',
            viewLevel: 'owner',
            editLevel: 'admin'
        );

        $this->assertSame(
            'Collected when the resource is Room A and the schedule is Main, or when the person booking is in group External.'
            . ' Visible to the person booking, changeable by administrators only.',
            (new AttributeScopeSummary())->summarize(attribute: $attribute)
        );
    }

    public function testSummaryUsesTheCategoriesWording(): void
    {
        $summary = new AttributeScopeSummary();
        $resource = self::Attribute(
            category: AttributeCategory::Resource->value,
            scope: '0:resource_type:5!sep!0:schedule:3',
            descriptions: 'Projector!sep!Main'
        );
        $user = self::Attribute(
            category: AttributeCategory::User->value,
            scope: '0:group:4',
            descriptions: 'Staff',
            viewLevel: 'owner',
            editLevel: 'owner'
        );

        // A resource has no owner: the owner level reads as administrators.
        $this->assertSame(
            'Collected when its type is Projector and its schedule is Main. Visible to everyone, changeable by administrators only.',
            $summary->summarize(attribute: $resource)
        );
        $this->assertSame(
            'Collected when the user is in group Staff. Visible to the user themselves, changeable by the user themselves.',
            $summary->summarize(attribute: $user)
        );
    }

    public function testSummaryShowsDeletedEntitiesById(): void
    {
        $attribute = self::Attribute(
            category: AttributeCategory::ResourceType->value,
            scope: '0:resource_type:5!sep!0:resource_type:7',
            descriptions: 'Projector!sep!'
        );

        $this->assertSame(
            'Collected when the resource type is Projector or #7. Visible to everyone, changeable by administrators only.',
            (new AttributeScopeSummary())->summarize(attribute: $attribute)
        );
    }

    /**
     * @param string $scope the scope column: case:dimension:id joined by !sep!
     * @param string $descriptions the names aligned with the scope, empty for a deleted entity
     */
    public static function Attribute(
        int $category,
        string $scope,
        string $descriptions,
        string $viewLevel = 'everyone',
        string $editLevel = 'owner',
        int $id = 5
    ): CustomAttribute {
        return CustomAttribute::FromRow([
            ColumnNames::ATTRIBUTE_ID => (string)$id, ColumnNames::ATTRIBUTE_LABEL => 'Badge', ColumnNames::ATTRIBUTE_TYPE => '1',
            ColumnNames::ATTRIBUTE_CATEGORY => (string)$category, ColumnNames::ATTRIBUTE_CONSTRAINT => null, ColumnNames::ATTRIBUTE_REQUIRED => '0',
            ColumnNames::ATTRIBUTE_POSSIBLE_VALUES => null, ColumnNames::ATTRIBUTE_SORT_ORDER => '1',
            ColumnNames::ATTRIBUTE_SCOPE => $scope, ColumnNames::ATTRIBUTE_SCOPE_DESCRIPTIONS => $descriptions,
            ColumnNames::ATTRIBUTE_VIEW_LEVEL => $viewLevel, ColumnNames::ATTRIBUTE_EDIT_LEVEL => $editLevel,
        ]);
    }
}
