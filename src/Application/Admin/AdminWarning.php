<?php

declare(strict_types=1);

namespace LibreBooking\Application\Admin;

/**
 * One problem shown to administrators in the banner at the top of every page.
 */
final class AdminWarning
{
    /**
     * @param string $messageKey language key of the message
     * @param string|null $linkPath page that fixes the problem, relative to Web/
     * @param string|null $linkKey language key of the link text
     */
    public function __construct(
        public readonly string $messageKey,
        public readonly ?string $linkPath = null,
        public readonly ?string $linkKey = null,
    ) {
    }
}
