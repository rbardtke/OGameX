<?php

namespace Modules\Lifeform\Tests\Feature\Orion;

use Illuminate\Support\Facades\Date;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Models\AnomalyWave;
use Modules\Orion\Services\AnomalyOfferGenerator;
use Modules\Orion\Services\AnomalyRewardService;
use Modules\Orion\Services\AnomalyScannerService;
use Modules\Orion\Services\AnomalyService;
use Modules\Orion\Services\AnomalyWaveService;
use OGame\Enums\LifeformSpecies;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\User;
use OGame\Models\UserLifeformXp;
use OGame\Services\FleetMissionService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Random\Engine\Mt19937;
use Random\Randomizer;
use ReflectionMethod;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Lifeform Rescue (live): every won wave pays lifeform experience, some waves pay artefacts instead of resources;
 * both scale with the Anomaly Analysis Centre and come home with the reward delivery.
 */
class LifeformRescueTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * Needs the Orion module as well (off by default).
     *
     * @return array<string, bool>
     */
    protected function moduleStatuses(): array
    {
        return ['Orion' => true];
    }

    private const int START = 1_800_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        $settings = resolve(SettingsService::class);
        $settings->set('economy_speed', 1);
        $this->travelTo(Date::createFromTimestamp(self::START));
    }

    protected function tearDown(): void
    {
        $this->travelTo(null);
        parent::tearDown();
    }

    /**
     * Live ranges: experience 1 to 10 × level × stars per wave, artefacts 0.1 to 1 × level per artefact wave, both
     * × (1 + 0.2% × Anomaly Analysis Centre levels): at level 583, 5 stars, 5 waves and 153 levels the live screen
     * shows 19,030 – 190,345 experience.
     */
    public function testShownRanges(): void
    {
        Planet::where('id', $this->planetService->getPlanetId())->update(['anomaly_analysis_centre' => 153]);
        $scanner = resolve(AnomalyScannerService::class);
        $fleets = [1 => ['artefacts' => true], 2 => ['artefacts' => false], 3 => [], 4 => [], 5 => []];
        $shown = $scanner->getShownLifeformRewards($this->currentUserId, 'lifeform_rescue', 583, 5, 5, $fleets);
        $this->assertNotNull($shown);
        // 10 × 583 × 5 × 1.306 = 38,069 per wave (live: 190,345 / 5 = 38,069).
        $this->assertSame(['min' => 19_030, 'max' => 190_345], $shown['xp']);
        // One artefact wave: 583 × 1.306 = 761 (live: 76 – 761).
        $this->assertSame(['min' => 76, 'max' => 761], $shown['artefacts']);
        $this->assertNull($scanner->getShownLifeformRewards($this->currentUserId, 'fighter_patrol', 583, 5, 5, $fleets));
    }

    /**
     * Only waves that pay no ships can pay artefacts; about 40% of them do.
     */
    public function testArtefactWaves(): void
    {
        $generator = new AnomalyOfferGenerator(new Randomizer(new Mt19937(7)));
        $flagged = 0;
        for ($i = 0; $i < 1000; $i++) {
            $flags = $generator->pickArtefactWaves(4, [1 => true, 2 => false, 3 => true, 4 => false]);
            $this->assertFalse($flags[1]);
            $this->assertFalse($flags[3]);
            $flagged += (int)$flags[2] + (int)$flags[4];
        }
        $this->assertEqualsWithDelta(0.4, $flagged / 2000, 0.05);
    }

    /**
     * A won artefact wave pays artefacts and experience but no resources; the resource wave pays all the listed
     * resources and experience. Collected, the delivery adds the artefacts and the experience of the receiving
     * planet's lifeform.
     */
    public function testWavesPayExperienceAndArtefacts(): void
    {
        Planet::where('id', $this->planetService->getPlanetId())->update(['anomaly_analysis_centre' => 50]);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Rocktal);
        User::where('id', $this->currentUserId)->update(['artefacts' => 100, 'lithium' => 10_000_000]);
        $anomaly = $this->createRescue();
        $this->hold($anomaly, ['battle_ship' => 200]);

        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 1));
        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);

        // Level 100, 3 stars, 50 levels (× 1.1): experience 330 – 3,300 a wave, artefacts 11 – 110.
        $first = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->firstOrFail();
        $second = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 2)->firstOrFail();
        $this->assertTrue($first->paid);
        $this->assertSame(0, (int)$first->metal);
        $this->assertGreaterThanOrEqual(11, $first->reward_artefacts);
        $this->assertLessThanOrEqual(110, $first->reward_artefacts);
        $this->assertTrue($second->paid);
        $this->assertSame(1_000_000, (int)$second->metal);
        $this->assertSame(0, $second->reward_artefacts);
        foreach ([$first, $second] as $wave) {
            $this->assertGreaterThanOrEqual(330, $wave->reward_lifeform_xp);
            $this->assertLessThanOrEqual(3300, $wave->reward_lifeform_xp);
        }

        $this->get('/orion?tab=missions')->assertStatus(200)
            ->assertSee('Lifeform Experience 660 – 6,600')
            ->assertSee('Artefacts 11 – 110');

        $transport = resolve(AnomalyRewardService::class)->collect($this->player(), $anomaly->id, 2);
        $xp = $first->reward_lifeform_xp + $second->reward_lifeform_xp;
        $this->assertSame($xp, (int)$transport->anomaly_reward_lifeform_xp);
        $this->assertSame($first->reward_artefacts, (int)$transport->anomaly_reward_artefacts);

        $this->travelTo(Date::createFromTimestamp($transport->time_arrival + 1));
        resolve(FleetMissionService::class, ['player' => $this->player()])->updateMission($transport);
        $this->assertSame(100 + $first->reward_artefacts, (int)User::where('id', $this->currentUserId)->value('artefacts'));
        $row = UserLifeformXp::query()->where('user_id', $this->currentUserId)->where('species', LifeformSpecies::Rocktal->value)->firstOrFail();
        $this->assertGreaterThan(0, (int)$row->xp + (int)$row->level);
        $arrived = Message::where('user_id', $this->currentUserId)->where('key', 'anomaly_reward_arrived')->firstOrFail();
        $this->assertStringContainsString('Lifeform Experience', (string)($arrived->params['ships'] ?? ''));
        $this->assertStringContainsString('Artefacts: ' . number_format($first->reward_artefacts), (string)($arrived->params['ships'] ?? ''));
    }

    /**
     * A scanned Lifeform Rescue offer lists the resources of its resource waves only.
     */
    public function testScannedOffersFlagArtefactWaves(): void
    {
        $seen = 0;
        for ($seed = 1; $seed <= 40 && $seen === 0; $seed++) {
            app()->instance(AnomalyOfferGenerator::class, new AnomalyOfferGenerator(new Randomizer(new Mt19937($seed))));
            $scanner = resolve(AnomalyScannerService::class);
            $method = new ReflectionMethod($scanner, 'generateOfferRows');
            $rows = $method->invoke($scanner, $this->player(), $this->planetService, 100, 100, 10, 1000, false, 10);
            foreach ($rows as $row) {
                if ($row['type'] !== 'lifeform_rescue' || !is_array($row['wave_fleets'])) {
                    continue;
                }
                $artefactWaves = count(array_filter($row['wave_fleets'], fn ($fleet) => $fleet['artefacts'] ?? false));
                if ($artefactWaves === 0) {
                    continue;
                }
                $seen++;
                foreach ($row['wave_fleets'] as $fleet) {
                    $this->assertArrayHasKey('ships', $fleet);
                    $this->assertFalse(($fleet['ships'] ?? false) && ($fleet['artefacts'] ?? false));
                }
            }
        }
        $this->assertGreaterThan(0, $seen);
        app()->forgetInstance(AnomalyOfferGenerator::class);
    }

    /**
     * A Lifeform Rescue offer of two waves: the first pays artefacts, the second resources.
     */
    private function createRescue(): Anomaly
    {
        $coordinate = $this->planetService->getPlanetCoordinates();
        $system = $coordinate->system >= 490 ? $coordinate->system - 3 : $coordinate->system + 3;
        Planet::where('galaxy', $coordinate->galaxy)->where('system', $system)->where('planet', 8)->delete();
        $fleet = ['units' => ['light_fighter' => 10], 'weapon' => 0, 'shield' => 0, 'armor' => 0];
        $offer = AnomalyOffer::create([
            'user_id' => $this->currentUserId,
            'planet_id' => $this->planetService->getPlanetId(),
            'galaxy' => $coordinate->galaxy,
            'system' => $system,
            'position' => 8,
            'level' => 100,
            'highest_level' => 100,
            'type' => 'lifeform_rescue',
            'pvp' => false,
            'stars' => 3,
            'waves' => 2,
            'wave_offsets' => [1 => 1800, 2 => 2700],
            'wave_fleets' => [1 => $fleet + ['ships' => false, 'artefacts' => true], 2 => $fleet + ['ships' => false, 'artefacts' => false]],
            'claim_cost' => 1_000_000,
            'reward_metal' => 1_000_000,
            'reward_crystal' => 0,
            'reward_deuterium' => 0,
            'ship_share' => 0.0,
        ]);

        return resolve(AnomalyService::class)->investigate($this->player(), $offer->id);
    }

    /**
     * @param array<string, int> $ships
     */
    private function hold(Anomaly $anomaly, array $ships): FleetMission
    {
        $coordinate = $this->planetService->getPlanetCoordinates();
        $mission = new FleetMission();
        $mission->user_id = $this->currentUserId;
        $mission->planet_id_from = $this->planetService->getPlanetId();
        $mission->galaxy_from = $coordinate->galaxy;
        $mission->system_from = $coordinate->system;
        $mission->position_from = $coordinate->position;
        $mission->type_from = 1;
        $mission->type_to = 4;
        $mission->galaxy_to = $anomaly->galaxy;
        $mission->system_to = $anomaly->system;
        $mission->position_to = $anomaly->position;
        $mission->mission_type = OrionConstants::MISSION_ANOMALY_ENCOUNTER;
        $mission->anomaly_id = $anomaly->id;
        $mission->time_departure = self::START;
        $mission->time_holding = $anomaly->last_wave_at - (self::START + 1000);
        $mission->time_arrival = $anomaly->last_wave_at;
        foreach ($ships as $machineName => $amount) {
            $mission->{$machineName} = $amount;
        }
        $mission->save();

        return $mission;
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertInstanceOf(PlayerService::class, $player);
        $player->getUser()->refresh();

        return $player;
    }
}
