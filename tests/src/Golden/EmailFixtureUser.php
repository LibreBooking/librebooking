<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

class EmailFixtureUser
{
    public function __construct(private string $name)
    {
    }

    public function FullName(): string
    {
        return $this->name;
    }

    public function EmailAddress(): string
    {
        return 'm@x.test';
    }

    public function Timezone(): string
    {
        return 'UTC';
    }
}
