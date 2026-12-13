<?php

namespace Tests\Feature\Lifeform;

use OGame\Enums\HighscoreTypeEnum;
use OGame\Enums\LifeformSpecies;
use OGame\Services\HighscoreService;
use OGame\Services\LifeformService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Tests\IsolatedAccountTestCase;

/**
 * Lifeform points: every lifeform level at full cost / 1000, inactive species included, in their own highscore types
 * (8 lifeform, 9 economy = buildings, 10 technology = research, 11 discovery) and in the total, not in the economy or
 * research scores.
 */
class LifeformPointsTest extends IsolatedAccountTestCase
{
    public function testLifeformPointsSumEveryLevelAtFullCost(): void
    {
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $highscoreService = resolve(HighscoreService::class);

        $before = $this->freshPlayer();
        $generalBefore = $highscoreService->getPlayerScore($before);
        $economyBefore = $highscoreService->getPlayerScoreEconomy($before);
        $researchBefore = $highscoreService->getPlayerScoreResearch($before);

        // Planet 1: Rock'tal with Magma Forge 10 (10,423,441 resources over levels 1-10) and Depth Sounding 1
        // (130,000), then switched to Mechas: the Rock'tal levels are inactive but still count.
        $lifeformService = resolve(LifeformService::class);
        $lifeformService->switchSpecies($this->planetService, LifeformSpecies::Rocktal);
        $this->planetService->setLifeformLevel(12106, 10);
        $this->planetService->setLifeformLevel(12207, 1);
        $lifeformService->switchSpecies($this->planetService, LifeformSpecies::Mechas);

        // Planet 2: Catalyser Technology 10 (15,752,884 resources over levels 1-10).
        $this->assertNotNull($this->secondPlanetService);
        $this->secondPlanetService->setLifeformLevel(13201, 10);

        $player = $this->freshPlayer();
        $this->assertSame(['buildings' => 10423441.0, 'research' => 15882884.0], $lifeformService->getPlayerPointsCost($player));

        $this->assertSame(26306, $highscoreService->getPlayerScoreLifeform($player));
        $this->assertSame(10423, $highscoreService->getPlayerScoreLifeformEconomy($player));
        $this->assertSame(15882, $highscoreService->getPlayerScoreLifeformTechnology($player));
        $this->assertSame(0, $highscoreService->getPlayerScoreLifeformDiscovery($player));

        // The total includes them; economy and research do not.
        $this->assertSame($generalBefore + 26306, $highscoreService->getPlayerScore($player));
        $this->assertSame($economyBefore, $highscoreService->getPlayerScoreEconomy($player));
        $this->assertSame($researchBefore, $highscoreService->getPlayerScoreResearch($player));
    }

    public function testHighscoreTypesUseTheLiveNumbering(): void
    {
        $this->assertSame(8, HighscoreTypeEnum::lifeform->value);
        $this->assertSame(9, HighscoreTypeEnum::lifeform_economy->value);
        $this->assertSame(10, HighscoreTypeEnum::lifeform_technology->value);
        $this->assertSame(11, HighscoreTypeEnum::lifeform_discovery->value);

        $this->post('/ajax/highscore', ['_token' => csrf_token(), 'category' => 1, 'type' => 9])->assertStatus(200);
        $this->post('/ajax/highscore', ['_token' => csrf_token(), 'category' => 2, 'type' => 10])->assertStatus(200);

        // The lifeform type buttons only show when lifeforms are enabled.
        $this->get('/highscore')->assertStatus(200)->assertDontSee('subnav_lifeformscore');
        resolve(SettingsService::class)->set('lifeforms_enabled', 1);
        resolve(SettingsService::class)->set('lifeform_population_required', 0);
        $this->get('/highscore')->assertStatus(200)->assertSee('subnav_lifeformscore');
    }

    private function freshPlayer(): PlayerService
    {
        return resolve(PlayerService::class, ['player_id' => $this->currentUserId]);
    }
}
