<?php

declare(strict_types=1);

/**
 * A required Color select list shared by the user and resource tests.
 */
use LibreBooking\Domain\Attribute\AttributeType;

final class RequiredColorFixture
{
    private const int ATTRIBUTE_ID = 60;
    private const string LABEL = 'Color';
    private const int FIRST_SORT_ORDER = 0;

    /**
     * @param int $category The resource or user attribute category.
     * @param bool $adminOnly Whether only administrators can change Color.
     * @param list<int> $entityIds Restrict the attribute to these IDs, or leave empty for all.
     * @return AttributeService A service that accepts red and green for Color.
     */
    public static function service(int $category, bool $adminOnly, array $entityIds = []): AttributeService
    {
        $repository = new FakeAttributeRepository();
        $repository->_CustomAttributes = [
            new CustomAttribute(
                id: self::ATTRIBUTE_ID,
                label: self::LABEL,
                type: AttributeType::Select->value,
                category: $category,
                regex: null,
                required: true,
                possibleValues: 'red,green',
                sortOrder: self::FIRST_SORT_ORDER,
                entityIds: $entityIds,
                adminOnly: $adminOnly
            ),
        ];

        return new AttributeService($repository);
    }

    public static function value(string $color): AttributeValueRequest
    {
        return new AttributeValueRequest(attributeId: self::ATTRIBUTE_ID, attributeValue: $color);
    }

    public static function invalidMessage(): string
    {
        return Resources::GetInstance()->GetString(key: 'CustomAttributeInvalid', args: self::LABEL);
    }
}
