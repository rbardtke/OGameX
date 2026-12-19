<?php

namespace Modules\Orion\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Modules\Orion\GameConstants\OrionBoosterConstants;
use Modules\Orion\Models\OrionBooster as OrionBoosterModel;
use Modules\Orion\Services\OrionBoosterService;
use OGame\Models\User;
use RuntimeException;

/**
 * Activate an Orion booster item for an account, or list its boosters (OGameX has no item shop yet).
 */
#[Description('Activate an Orion booster item for an account, or list its boosters (dev tool).')]
#[Signature('ogamex:dev:orion-booster
                            {username : The account}
                            {item? : Item key, e.g. orion_resource_booster_40 (omit to list the items and the account\'s boosters)}
                            {--days=30 : 7, 30 or 90}')]
class OrionBooster extends Command
{
    public function handle(OrionBoosterService $boosters): int
    {
        $user = User::where('username', self::text($this->argument('username')))->first();
        if ($user === null) {
            $this->error('User not found.');
            return self::FAILURE;
        }

        $item = $this->argument('item');
        if ($item === null) {
            $this->line('Items: ' . implode(', ', array_keys(OrionBoosterConstants::items())) . '.');
            foreach (OrionBoosterModel::where('user_id', $user->id)->orderBy('expires_at')->get() as $booster) {
                $this->line(sprintf('%s until %s', $booster->item, date('Y-m-d H:i', $booster->expires_at)));
            }
            return self::SUCCESS;
        }

        try {
            $booster = $boosters->activate($user->id, self::text($item), (int)$this->option('days'));
        } catch (InvalidArgumentException|RuntimeException $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->info(sprintf('%s is active until %s.', $booster->item, date('Y-m-d H:i', $booster->expires_at)));

        return self::SUCCESS;
    }

    /**
     * An argument or option as text (empty when it is not a single value).
     */
    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string)$value : '';
    }
}
