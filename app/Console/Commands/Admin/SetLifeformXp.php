<?php

namespace OGame\Console\Commands\Admin;

use Exception;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use OGame\Enums\LifeformSpecies;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\User;
use OGame\Services\LifeformService;

#[Description('Set the lifeform XP level (0-100) of a player for one species (humans, rocktal, mechas, kaelesh or 1-4)')]
#[Signature('ogamex:admin:set-lifeform-xp {username} {species} {level}')]
class SetLifeformXp extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PlayerServiceFactory $playerServiceFactory, LifeformService $lifeformService): int
    {
        $user = User::where('username', $this->argument('username'))->first();
        if ($user === null) {
            $this->error('User not found.');
            return 1;
        }

        $speciesArgument = strtolower((string)$this->argument('species'));
        $species = null;
        foreach (LifeformSpecies::playable() as $candidate) {
            if ($speciesArgument === $candidate->getMachineName() || $speciesArgument === (string)$candidate->value) {
                $species = $candidate;
            }
        }
        if ($species === null) {
            $this->error('Unknown species. Use humans, rocktal, mechas, kaelesh or 1-4.');
            return 1;
        }

        try {
            $lifeformService->setXpLevel($playerServiceFactory->make($user->id, true), $species, (int)$this->argument('level'));
        } catch (Exception $e) {
            $this->error($e->getMessage());
            return 1;
        }

        $this->info(sprintf('Lifeform XP of %s for %s set to %d.', $user->username, $species->getMachineName(), (int)$this->argument('level')));

        return 0;
    }
}
