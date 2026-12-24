<?php

namespace OGame\Exceptions;

use Error;
use PDOException;
use Throwable;

/**
 * What a player is told when an action fails.
 */
class PlayerMessage
{
    /**
     * The game's own exceptions carry a text for the player. Errors of the database or the code don't: they are
     * reported, and the player gets a general text without their details.
     */
    public static function from(Throwable $e): string
    {
        if (!$e instanceof PDOException && !$e instanceof Error) {
            return $e->getMessage();
        }
        report($e);

        return (string)__('t_merchant.error_occurred');
    }
}
