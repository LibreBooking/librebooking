<?php

declare(strict_types=1);

namespace LibreBooking\Application\Attribute;

use CustomAttribute;
use IResourceLocalization;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\ScopeDimension;
use Resources;

/**
 * Says in one sentence when an attribute is collected and who sees and changes its value.
 * The admin dialog builds the same sentence live in attributes.js (attributeScopeSummary)
 * from texts(), so both read the same language keys.
 *
 * Depends on the legacy global classes (CustomAttribute, IResourceLocalization,
 * Resources); callers must have loaded them through the legacy include chain.
 */
class AttributeScopeSummary
{
    /**
     * The wording of each rule, by category and dimension, in the order of scopeDimensions().
     */
    private const array RULES = [
        AttributeCategory::Reservation->value => [
            ScopeDimension::User->value => 'AttributeRuleBookerIs',
            ScopeDimension::Group->value => 'AttributeRuleBookerInGroup',
            ScopeDimension::Resource->value => 'AttributeRuleResourceIs',
            ScopeDimension::ResourceType->value => 'AttributeRuleResourceTypeIs',
            ScopeDimension::Schedule->value => 'AttributeRuleScheduleIs',
        ],
        AttributeCategory::User->value => [
            ScopeDimension::User->value => 'AttributeRuleUserIs',
            ScopeDimension::Group->value => 'AttributeRuleUserInGroup',
        ],
        AttributeCategory::Resource->value => [
            ScopeDimension::Resource->value => 'AttributeRuleResourceIs',
            ScopeDimension::ResourceType->value => 'AttributeRuleItsTypeIs',
            ScopeDimension::Schedule->value => 'AttributeRuleItsScheduleIs',
        ],
        AttributeCategory::ResourceType->value => [
            ScopeDimension::ResourceType->value => 'AttributeRuleResourceTypeIs',
        ],
    ];

    /**
     * Who owns a value, as a select option and in the sentence. Resources and resource types have no owner.
     */
    private const array OWNERS = [
        AttributeCategory::Reservation->value => ['AttributeLevelBooker', 'AttributeSummaryBooker'],
        AttributeCategory::User->value => ['AttributeLevelUserThemselves', 'AttributeSummaryUserThemselves'],
    ];

    /**
     * @var array<string, mixed>|null
     */
    private ?array $texts = null;

    public function __construct(private ?IResourceLocalization $resources = null)
    {
    }

    /**
     * Everything the sentence and the dialog's level selects need, translated.
     *
     * @return array{askedWhen: string, askedAlways: string, and: string, or: string, orWhen: string, visibleTo: string,
     *     changeableBy: string, categories: array<int, array{rules: array<string, string>, view: array<string, string>,
     *     edit: array<string, string>, levels: array<string, string>}>}
     */
    public function texts(): array
    {
        if ($this->texts !== null) {
            return $this->texts;
        }

        $text = fn (string $key): string => ($this->resources ?? Resources::GetInstance())->GetString($key);
        $admins = $text('AttributeLevelAdmins');
        $adminsWord = $text('AttributeSummaryAdmins');
        $categories = [];
        foreach (AttributeCategory::cases() as $category) {
            $owner = self::OWNERS[$category->value] ?? null;
            $ownerOption = $owner === null ? [] : ['owner' => $text($owner[0])];
            $categories[$category->value] = [
                'rules' => array_map(callback: $text, array: self::RULES[$category->value]),
                'view' => ['everyone' => $text('AttributeLevelEveryone')] + $ownerOption + ['admin' => $admins],
                'edit' => $ownerOption + ['admin' => $admins],
                'levels' => [
                    'everyone' => $text('AttributeSummaryEveryone'),
                    'owner' => $owner === null ? $adminsWord : $text($owner[1]),
                    'admin' => $adminsWord,
                ],
            ];
        }

        return $this->texts = [
            'askedWhen' => $text('AttributeCollectedWhen'),
            'askedAlways' => $text('AttributeCollectedAlways'),
            'and' => $text('AttributeAnd'),
            'or' => $text('AttributeOr'),
            'orWhen' => $text('AttributeOrWhen'),
            'visibleTo' => $text('AttributeVisibleTo'),
            'changeableBy' => $text('AttributeChangeableBy'),
            'addRule' => $text('AddRule'),
            'removeRule' => $text('AttributeRemoveRule'),
            'categories' => $categories,
        ];
    }

    public function summarize(CustomAttribute $attribute): string
    {
        $texts = $this->texts();
        $category = $texts['categories'][$attribute->Category()];
        $fill = static fn (string $template, string $value): string => str_replace(search: '%s', replace: $value, subject: $template);

        $cases = [];
        foreach ($attribute->ScopeDescriptions() as $names) {
            $rules = [];
            foreach ($category['rules'] as $dimension => $wording) {
                if (isset($names[$dimension])) {
                    $rules[] = $wording . ' ' . implode(separator: ' ' . $texts['or'] . ' ', array: $names[$dimension]);
                }
            }
            $cases[] = implode(separator: ' ' . $texts['and'] . ' ', array: $rules);
        }
        $asked = $cases === []
            ? $texts['askedAlways']
            : $fill(template: $texts['askedWhen'], value: implode(separator: ', ' . $texts['orWhen'] . ' ', array: $cases));

        $access = $attribute->Access();

        return $asked . ' '
            . $fill(template: $texts['visibleTo'], value: $category['levels'][$access->viewLevel->value]) . ', '
            . $fill(template: $texts['changeableBy'], value: $category['levels'][$access->editLevel->value]) . '.';
    }
}
