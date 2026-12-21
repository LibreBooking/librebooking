<?php

declare(strict_types=1);

namespace LibreBooking\Application\Admin;

/**
 * Finds problems an administrator has to fix; see Page for the list of checks.
 */
interface AdminCheck
{
    /**
     * @return list<AdminWarning> one per problem found
     */
    public function warnings(): array;
}
