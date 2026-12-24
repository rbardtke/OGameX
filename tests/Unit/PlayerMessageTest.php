<?php

namespace Tests\Unit;

use Exception;
use Illuminate\Database\QueryException;
use OGame\Exceptions\PlayerMessage;
use PDOException;
use Tests\TestCase;
use TypeError;

class PlayerMessageTest extends TestCase
{
    public function testGameTextIsShown(): void
    {
        $this->assertSame('Not enough resources.', PlayerMessage::from(new Exception('Not enough resources.')));
    }

    public function testDatabaseAndCodeErrorsShowNoDetails(): void
    {
        $query = new QueryException('mysql', 'update `users` set `dark_matter` = 5', [], new PDOException('Deadlock found'));
        foreach ([$query, new TypeError('must be of type int')] as $error) {
            $this->assertSame(__('t_merchant.error_occurred'), PlayerMessage::from($error));
        }
    }
}
