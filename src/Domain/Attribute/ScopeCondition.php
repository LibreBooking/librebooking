<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Attribute;

use InvalidArgumentException;

/**
 * One limit of a scope: the subject must have one of these ids in this dimension.
 * An id is a stored entity id, 1 to 16777215 (the column is a mediumint unsigned).
 */
final class ScopeCondition
{
    /**
     * The largest id the entity_id column of the scope table can hold (mediumint unsigned).
     */
    public const MAX_ID = 16777215;

    /**
     * @var list<int> unique, ascending
     */
    public readonly array $ids;

    /**
     * @param int[] $ids
     * @throws InvalidArgumentException when there is no id or an id is out of range
     */
    public function __construct(public readonly ScopeDimension $dimension, array $ids)
    {
        $ids = array_values(array_unique(array: array_map(callback: intval(...), array: $ids)));
        sort($ids);
        if ($ids === []) {
            throw new InvalidArgumentException(message: 'A scope condition needs at least one id');
        }
        foreach ($ids as $id) {
            if ($id < 1 || $id > self::MAX_ID) {
                throw new InvalidArgumentException(message: sprintf('A scope id must be 1 to %d, got %d', self::MAX_ID, $id));
            }
        }
        $this->ids = $ids;
    }
}
