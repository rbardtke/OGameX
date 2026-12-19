<?php

namespace OGame\Enums;

enum Officer: string
{
    case COMMANDER = 'commander';
    case ADMIRAL = 'admiral';
    case ENGINEER = 'engineer';
    case GEOLOGIST = 'geologist';
    case TECHNOCRAT = 'technocrat';

    /**
     * Number of officers (all five make the Commanding Staff).
     */
    public static function count(): int
    {
        return count(self::cases());
    }

    /**
     * Column on the users table that holds the officer's expiry time.
     */
    public function expiryColumn(): string
    {
        return 'officer_' . $this->value . '_until';
    }
}
