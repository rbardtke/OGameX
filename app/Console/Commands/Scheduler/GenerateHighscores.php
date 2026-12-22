<?php

namespace OGame\Console\Commands\Scheduler;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\Highscore;
use OGame\Models\User;
use OGame\Services\HighscoreService;

#[Description('Generates Highscore data')]
#[Signature('ogamex:scheduler:generate-highscores')]
class GenerateHighscores extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(HighscoreService $highscoreService, PlayerServiceFactory $playerServiceFactory): void
    {
        $users = User::query()->whereHas('tech');
        $this->info('Updating highscores...');
        $bar = $this->output->createProgressBar();
        $bar->start($users->count());
        $users->chunk(200, function ($players) use ($playerServiceFactory, $highscoreService, &$bar) {
            foreach ($players as $player) {
                $playerService = $playerServiceFactory->make($player->id);
                $military = $highscoreService->getPlayerScoreMilitary($playerService);
                Highscore::updateOrCreate(['player_id' => $player->id], [
                    'general' => $highscoreService->getPlayerScore($playerService),
                    'economy' => $highscoreService->getPlayerScoreEconomy($playerService),
                    'research' => $highscoreService->getPlayerScoreResearch($playerService),
                    'military' => $military,
                    'honour' => (int)$player->honour_points,
                    'lifeform' => $highscoreService->getPlayerScoreLifeform($playerService),
                    'lifeform_economy' => $highscoreService->getPlayerScoreLifeformEconomy($playerService),
                    'lifeform_technology' => $highscoreService->getPlayerScoreLifeformTechnology($playerService),
                    'lifeform_discovery' => $highscoreService->getPlayerScoreLifeformDiscovery($playerService),
                    // Military points built: what the player has now plus what they lost in battles.
                    'military_built' => $military + (int)$player->military_units_lost_points,
                    'military_destroyed' => (int)$player->military_units_destroyed_points,
                    'military_lost' => (int)$player->military_units_lost_points,
                ]);
                unset($playerService);
                $bar->advance();
            }
        });
        $this->info('All highscores completed!');
    }
}
