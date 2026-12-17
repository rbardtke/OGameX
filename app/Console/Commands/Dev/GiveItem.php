<?php

namespace OGame\Console\Commands\Dev;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use OGame\GameConstants\ItemConstants;
use OGame\Models\User;
use OGame\Services\ItemService;

/**
 * Put items into an account's inventory (OGameX has no Dark Matter item shop yet).
 */
#[Description('Put items into an account\'s inventory, or list its inventory (dev tool).')]
#[Signature('ogamex:dev:give-item
                            {username : The account}
                            {item? : Item reference, or type key such as platinum_metal_booster (omit to list the inventory)}
                            {--days= : For a type key: the duration in days (7, 30 or 90); the shortest by default}
                            {--amount=1 : How many}')]
class GiveItem extends Command
{
    public function handle(ItemService $itemService): int
    {
        $user = User::where('username', (string)$this->argument('username'))->first();
        if ($user === null) {
            $this->error('User not found.');
            return self::FAILURE;
        }

        $item = $this->argument('item');
        if ($item === null) {
            foreach ($itemService->inventory($user->id) as $ref => $amount) {
                $this->line(sprintf('%s  %dx %s', $ref, $amount, $itemService->exists($ref) ? $itemService->get($ref)['title'] : '?'));
            }
            return self::SUCCESS;
        }

        $ref = (string)$item;
        if (!$itemService->exists($ref)) {
            $days = $this->option('days') === null ? null : (int)$this->option('days');
            $candidates = array_filter(ItemConstants::ITEMS, fn (array $i): bool => $i['type'] === $ref && ($days === null || $i['duration'] === $days * 86400));
            uasort($candidates, fn (array $a, array $b): int => ($a['duration'] ?? PHP_INT_MAX) <=> ($b['duration'] ?? PHP_INT_MAX));
            if ($candidates === []) {
                $this->error('Unknown item: ' . $ref);
                return self::FAILURE;
            }
            $ref = (string)array_key_first($candidates);
        }

        $amount = max(1, (int)$this->option('amount'));
        $itemService->add($user->id, $ref, $amount);
        $this->info(sprintf('Gave %dx %s (%s) to %s.', $amount, $itemService->get($ref)['title'], $ref, $user->username));

        return self::SUCCESS;
    }
}
