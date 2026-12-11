<?php

declare(strict_types=1);

namespace LibreBooking\Domain\Reservation;

use RuntimeException;

final class InsufficientCreditsException extends RuntimeException
{
}
