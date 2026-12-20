<?php

namespace Modules\Orion\Tests\Feature;

use Illuminate\Support\Facades\Date;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use Modules\Orion\Models\AnomalyWave;
use Modules\Orion\Services\AnomalyOfferGenerator;
use Modules\Orion\Services\AnomalyRewardService;
use Modules\Orion\Services\AnomalyScannerService;
use Modules\Orion\Services\AnomalyService;
use Modules\Orion\Services\AnomalyWaveFleetGenerator;
use Modules\Orion\Services\AnomalyWaveService;
use OGame\Contracts\Orion;
use OGame\Factories\PlanetServiceFactory;
use OGame\Models\BattleReport;
use OGame\Models\DebrisField;
use OGame\Models\FleetMission;
use OGame\Models\Message;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\FleetMissionService;
use OGame\Services\ObjectService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use PHPUnit\Framework\Attributes\DataProvider;
use Random\Engine\Mt19937;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Tests\IsolatedAccountTestCase;
use Tests\OverridesModuleStatuses;

/**
 * Combat anomalies: NPC waves fight the holding fleets and pay a share of their ships.
 */
class AnomalyCombatTest extends IsolatedAccountTestCase
{
    use OverridesModuleStatuses;

    /**
     * The Orion module's tests run with the module enabled (it is off by default).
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
     * Live Fighter Patrol PvP waves (1:23:2) paid 16.35% of every ship type, rounded down, at least one:
     * 34,009 Light Fighters → 5,560; 11,188 + 2,814 Cruisers → 1,829 + 460; 8,793 + 5,737 Heavy Fighters
     * + 4 Deathstars → 1,437 + 937 + 1. 12.5% × (1 + 0.2% × 154 Recovery Centre levels) = 16.35%.
     * Defences pay nothing.
     */
    public function testShipShareMatchesLiveFighterPatrolWaves(): void
    {
        Planet::where('id', $this->planetService->getPlanetId())->update(['intergalactic_recovery_centre' => 154]);
        $scanner = resolve(AnomalyScannerService::class);
        $share = $scanner->getShipRewardShare($this->currentUserId);
        $this->assertEqualsWithDelta(0.1635, $share, 1e-9);

        $this->assertSame(['light_fighter' => 5560], $scanner->getWaveShipRewards(['light_fighter' => 34009], $share));
        $this->assertSame(
            ['light_fighter' => 1829, 'cruiser' => 460],
            $scanner->getWaveShipRewards(['light_fighter' => 11188, 'cruiser' => 2814], $share)
        );
        $this->assertSame(
            ['light_fighter' => 1437, 'heavy_fighter' => 937, 'deathstar' => 1],
            $scanner->getWaveShipRewards(['light_fighter' => 8793, 'heavy_fighter' => 5737, 'deathstar' => 4], $share)
        );
        $this->assertSame(['cruiser' => 16], $scanner->getWaveShipRewards(['cruiser' => 100, 'plasma_turret' => 50], $share));
    }

    /**
     * The scanner lists "Random Ships a – b": b is what a full collection brings, a the fewest one wave pays.
     */
    public function testRandomShipsRangeOfACombatOffer(): void
    {
        $scanner = resolve(AnomalyScannerService::class);
        $range = $scanner->getShownShipRange($this->currentUserId, [
            1 => ['units' => ['light_fighter' => 100], 'weapon' => 0, 'shield' => 0, 'armor' => 0],
            2 => ['units' => ['light_fighter' => 40, 'rocket_launcher' => 30], 'weapon' => 0, 'shield' => 0, 'armor' => 0],
        ], 1.0);
        // 12.5%: 12 and 5 Light Fighters; the Rocket Launchers pay nothing.
        $this->assertSame(['min' => 5, 'max' => 17], $range);
        $this->assertNull($scanner->getShownShipRange($this->currentUserId, [], 1.0));
        // A resources-only offer lists no ships; a mixed one half the share (6.25%: 6 and 2).
        $fleets = [1 => ['units' => ['light_fighter' => 100], 'weapon' => 0, 'shield' => 0, 'armor' => 0], 2 => ['units' => ['light_fighter' => 40], 'weapon' => 0, 'shield' => 0, 'armor' => 0]];
        $this->assertNull($scanner->getShownShipRange($this->currentUserId, $fleets, 0.0));
        $this->assertSame(['min' => 2, 'max' => 8], $scanner->getShownShipRange($this->currentUserId, $fleets, 0.5));
    }

    /**
     * Type and PvP are drawn together from the measured mix; half of the offers are PvP, and every type the
     * generator draws is known.
     */
    public function testOfferMixFollowsTheMeasuredTable(): void
    {
        $pve = 0;
        $pvp = 0;
        foreach (AnomalyOfferGenerator::TYPE_WEIGHTS as $type => $weights) {
            $this->assertArrayHasKey($type, OrionConstants::OFFER_TYPES);
            $pve += $weights[0];
            $pvp += $weights[1];
        }
        $this->assertEqualsWithDelta(0.50, $pvp / ($pve + $pvp), 0.015);

        $generator = new AnomalyOfferGenerator(new Randomizer(new Xoshiro256StarStar(7)));
        $combat = 0;
        for ($i = 0; $i < 2000; $i++) {
            [$type] = $generator->pickTypeAndPvp();
            $combat += OrionConstants::OFFER_TYPES[$type]['combat'] ? 1 : 0;
        }
        // Combat types are 1,222 / 1,657 of the weight (74%; live: 1,222 of 1,651 logged offers).
        $this->assertEqualsWithDelta(0.74, $combat / 2000, 0.04);

        // Stars and waves follow the logged offers: 1 star most often, deliveries never more than 6 waves.
        $stars = array_fill(1, 5, 0);
        $deliveryWaves = 0;
        $combatWaves = 0;
        for ($i = 0; $i < 3000; $i++) {
            $stars[$generator->pickStars()]++;
            $deliveryWaves = max($deliveryWaves, $generator->pickWaves(false));
            $combatWaves += $generator->pickWaves();
        }
        $this->assertGreaterThan($stars[5], $stars[1]);
        $this->assertLessThanOrEqual(6, $deliveryWaves);
        // Combat offers have 3.6 waves on average (live).
        $this->assertEqualsWithDelta(3.6, $combatWaves / 3000, 0.2);
    }

    /**
     * A combat scan fixes every wave's NPC fleet on the offer, with the owner's techs at most 2 below.
     */
    public function testWaveTechsFollowTheOwnersByType(): void
    {
        $generator = resolve(AnomalyWaveFleetGenerator::class);
        $techs = ['weapon' => 23, 'shield' => 22, 'armor' => 24];
        for ($i = 0; $i < 20; $i++) {
            // Alien Encounter NPCs are 4 to 7 levels above the owner on all three (live).
            $alien = $generator->generate('alien_encounter', 600, 2, 30_000_000, $techs)[1];
            $this->assertGreaterThanOrEqual(27, $alien['weapon']);
            $this->assertLessThanOrEqual(30, $alien['weapon']);
            $this->assertGreaterThanOrEqual(26, $alien['shield']);
            $this->assertLessThanOrEqual(29, $alien['shield']);
            $this->assertGreaterThanOrEqual(28, $alien['armor']);
            $this->assertLessThanOrEqual(31, $alien['armor']);

            // Most types: 4 below to 4 above.
            $pirate = $generator->generate('medium_pirate_encounter', 600, 2, 30_000_000, $techs)[1];
            $this->assertGreaterThanOrEqual(19, $pirate['weapon']);
            $this->assertLessThanOrEqual(27, $pirate['weapon']);
        }
    }

    public function testCombatOfferWavesAreFixedAtScanTime(): void
    {
        $generator = resolve(AnomalyWaveFleetGenerator::class);
        // 30M metal standard units of ship value over 3 waves: 10M a wave.
        $fleets = $generator->generate('fighter_patrol', 600, 3, 30_000_000, ['weapon' => 20, 'shield' => 20, 'armor' => 20]);

        $this->assertCount(3, $fleets);
        foreach ($fleets as $fleet) {
            $this->assertArrayHasKey('light_fighter', $fleet['units']);
            // Fighter Patrol NPCs are 0 to 5 weapon levels below the owner (live).
            $this->assertGreaterThanOrEqual(15, $fleet['weapon']);
            $this->assertLessThanOrEqual(20, $fleet['weapon']);
            // A wave's ships at shipyard cost (MSU 3:2:1) are its 10M × 0.75 ÷ 12.5% = 60M: less what rounding
            // down to whole ships leaves out, more by the Deathstars rounded up (under one Deathstar, 14M).
            $value = 0.0;
            foreach ($fleet['units'] as $machineName => $amount) {
                $price = ObjectService::getUnitObjectByMachineName($machineName)->price->resources;
                $value += $amount * ($price->metal->get() + 1.5 * $price->crystal->get() + 3 * $price->deuterium->get());
            }
            $this->assertLessThan(60_000_000 + 14_000_000, $value);
            $this->assertGreaterThan(60_000_000 * 0.97, $value);
        }
        $this->assertSame([], $generator->generate('delivery_crystal', 600, 3, 30_000_000, ['weapon' => 20, 'shield' => 20, 'armor' => 20]));
    }

    /**
     * Every type has a factor (the Chaos Mission's from the universe setting). A combat offer pays its value as
     * resources only, ships only or both, rolled per offer; its waves are sized from the whole value with the class
     * bonus of the scanning player.
     */
    public function testValueSplitsIntoResourcesAndShips(): void
    {
        $scanner = resolve(AnomalyScannerService::class);
        foreach (OrionConstants::OFFER_TYPES as $type => $definition) {
            $this->assertGreaterThan(0, $scanner->getTypeFactor($type), $type);
        }
        $this->assertSame(25.0, $scanner->getTypeFactor('chaos_mission'));
        resolve(SettingsService::class)->set('orion_chaos_mission_factor', 32);
        $this->assertSame(32.0, $scanner->getTypeFactor('chaos_mission'));
        $this->assertSame(9.0, $scanner->getTypeFactor('defend'));
        $this->assertSame(15.0, $scanner->getTypeFactor('rescue'));

        // Defend, 1,000,000 claim, 2 waves, PvE: value 1,000,000 × 0.3 × 52 / 50 × 9 = 2,808,000. Resources only pays
        // it all as resources, mixed half, ships only none; the waves are sized from all of it in each case.
        $value = $scanner->getRewardValue(1_000_000, 2, 'defend', false, false);
        $this->assertEqualsWithDelta(2_808_000, $value, 0.01);
        $msu = fn (Resources $r): float => $r->metal->get() + 1.5 * $r->crystal->get() + 3 * $r->deuterium->get();
        $this->assertEqualsWithDelta(2_808_000, $msu($scanner->getPossibleRewards(1_000_000, 2, 'defend', false, false, 0.0)), 5);
        $this->assertEqualsWithDelta(1_404_000, $msu($scanner->getPossibleRewards(1_000_000, 2, 'defend', false, false, 0.5)), 5);
        $this->assertSame(0.0, $msu($scanner->getPossibleRewards(1_000_000, 2, 'defend', false, false, 1.0)));
        $this->assertEqualsWithDelta(2_808_000, $scanner->getShipValue($this->planetService->getPlayer() ?? $this->fail(), 1_000_000, 2, 'defend', false), 0.01);

        // The form depends on the type (live): Rescue 9 resources only / 44 mixed / 60 ships only, Fighter Patrol ships
        // only, Medium Alien Encounter and the deliveries resources only.
        $generator = new AnomalyOfferGenerator(new Randomizer(new Xoshiro256StarStar(3)));
        $forms = ['resources' => 0, 'mixed' => 0, 'ships' => 0];
        for ($i = 0; $i < 1130; $i++) {
            $share = $generator->pickShipShare('rescue');
            $forms[$share <= 0 ? 'resources' : ($share >= 1 ? 'ships' : 'mixed')]++;
        }
        $this->assertEqualsWithDelta(90, $forms['resources'], 35);
        $this->assertEqualsWithDelta(440, $forms['mixed'], 60);
        $this->assertEqualsWithDelta(600, $forms['ships'], 60);
        for ($i = 0; $i < 20; $i++) {
            $this->assertSame(1.0, $generator->pickShipShare('fighter_patrol'));
            $this->assertSame(0.0, $generator->pickShipShare('medium_alien_encounter'));
            $this->assertSame(0.0, $generator->pickShipShare('delivery_metal'));
        }

        // A mixed offer's waves pay all ships or all resources, at least one of each.
        foreach ([2, 5, 10] as $waves) {
            $flags = $generator->pickShipWaves($waves);
            $this->assertCount($waves, $flags);
            $this->assertContains(true, $flags);
            $this->assertContains(false, $flags);
        }

        // Deliveries pay it all as resources.
        $delivery = $scanner->getPossibleRewards(1_000_000, 2, 'delivery_metal', false, false);
        $this->assertSame((int)floor($scanner->getRewardValue(1_000_000, 2, 'delivery_metal', false, false)), (int)$delivery->metal->get());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function engineProvider(): array
    {
        return ['php' => ['php'], 'rust' => ['rust']];
    }

    /**
     * A wave the holders destroy pays its ships; the holders keep their fleet; a combat report from
     * "Deep space" is written. Collected, the reward ships come home with the transport.
     */
    #[DataProvider('engineProvider')]
    public function testDestroyedWavePaysItsShips(string $engine): void
    {
        resolve(SettingsService::class)->set('battle_engine', $engine);
        $anomaly = $this->createCombatAnomaly(['light_fighter' => 10]);
        $mission = $this->hold($anomaly, ['battle_ship' => 200]);

        $this->travelTo(Date::createFromTimestamp(self::START + 1900));
        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);

        $wave = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->firstOrFail();
        $this->assertTrue($wave->processed);
        $this->assertTrue($wave->paid);
        // 12.5% of 10 Light Fighters, at least one.
        $this->assertSame(['light_fighter' => 1], $wave->reward_ships);
        $mission->refresh();
        $this->assertSame(200, (int)$mission->battle_ship);

        $report = BattleReport::findOrFail($wave->battle_report_id);
        $this->assertSame(OrionConstants::WAVE_NPC_PLAYER_ID, $report->attacker['player_id'] ?? null);
        $this->assertSame($this->currentUserId, $report->defender['player_id'] ?? null);
        $this->assertSame(4, $report->planet_type);
        $this->assertSame(1, Message::where('user_id', $this->currentUserId)->where('key', 'battle_report')->count());
        // NPC losses leave no debris.
        $this->assertSame(0, DebrisField::where('galaxy', $anomaly->galaxy)->where('system', $anomaly->system)->where('planet', $anomaly->position)->count());

        // Collect: the ship comes home with the transport.
        User::where('id', $this->currentUserId)->update(['lithium' => 10_000_000]);
        $transport = resolve(AnomalyRewardService::class)->collect($this->player(), $anomaly->id, 1);
        $this->assertSame(['light_fighter' => 1], $transport->anomaly_reward_ships);
        // A ships-only reward is still a transport the player sees: one Large Cargo, friendly, from deep space,
        // the ships listed under its shipment.
        $this->assertSame(1, (int)$transport->large_cargo);
        $this->get('/ajax/fleet/eventlist/fetch')->assertStatus(200)
            ->assertSee('Anomaly Reward Delivery')
            ->assertSee('Deep space')
            ->assertSee('Light Fighter:&lt;/td&gt;', false);
        $before = (int)Planet::where('id', $this->planetService->getPlanetId())->value('light_fighter');
        $this->travelTo(Date::createFromTimestamp($transport->time_arrival + 1));
        resolve(FleetMissionService::class, ['player' => $this->player()])->updateMission($transport);
        $this->assertSame($before + 1, (int)Planet::where('id', $this->planetService->getPlanetId())->value('light_fighter'));
        $arrived = Message::where('user_id', $this->currentUserId)->where('key', 'anomaly_reward_arrived')->firstOrFail();
        $this->assertSame("\nLight Fighter: 1", $arrived->params['ships'] ?? null);
        $this->get('/ajax/messages/' . $arrived->id)->assertStatus(200)->assertSee('Light Fighter: 1');

        // The combat report renders, with the NPC as "Deep space".
        $message = Message::where('user_id', $this->currentUserId)->where('key', 'battle_report')->firstOrFail();
        $this->get('/ajax/messages/' . $message->id)->assertStatus(200)->assertSee('Deep space');
    }

    /**
     * Live: a mixed offer pays each wave all ships or all resources, never both; its resource waves share the
     * listed resources.
     */
    public function testMixedOfferPaysEachWaveShipsOrResources(): void
    {
        $offer = $this->createCombatOffer(['light_fighter' => 10]);
        $fleet = ['units' => ['light_fighter' => 10], 'weapon' => 0, 'shield' => 0, 'armor' => 0];
        $fleets = [1 => $fleet + ['ships' => true], 2 => $fleet + ['ships' => false]];
        $offer->wave_fleets = $fleets;
        $offer->ship_share = OrionConstants::MIXED_SHIP_SHARE;
        $offer->reward_metal = 1_000_000;
        $offer->save();
        $anomaly = resolve(AnomalyService::class)->investigate($this->player(), $offer->id);
        $this->hold($anomaly, ['battle_ship' => 200]);

        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 1));
        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);

        $first = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->firstOrFail();
        $second = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 2)->firstOrFail();
        $this->assertTrue($first->paid);
        $this->assertSame(['light_fighter' => 1], $first->reward_ships);
        $this->assertSame(0, (int)$first->metal);
        $this->assertTrue($second->paid);
        $this->assertSame([], $second->reward_ships ?? []);
        // The only resource wave pays all the listed metal (no Control Centre levels here).
        $this->assertSame(1_000_000, (int)$second->metal);

        // The listed ship range counts the ship wave only.
        $this->assertSame(['min' => 1, 'max' => 1], resolve(AnomalyScannerService::class)->getShownShipRange($this->currentUserId, $fleets, OrionConstants::MIXED_SHIP_SHARE));
    }

    /**
     * Rewards go to the body the fleet was sent from (live), whichever body the claim is made from; before any
     * fleet is sent, to the body the anomaly was investigated from.
     */
    public function testRewardsGoToTheFleetsBody(): void
    {
        $moon = resolve(PlanetServiceFactory::class)->createMoonForPlanet($this->planetService, 2000000, 20);
        $offer = $this->createCombatOffer(['light_fighter' => 10]);
        $anomaly = resolve(AnomalyService::class)->investigate($this->player(), $offer->id, $moon);
        $this->assertSame($moon->getPlanetId(), $anomaly->planet_id);
        $rewardService = resolve(AnomalyRewardService::class);
        $this->assertSame($moon->getPlanetId(), $rewardService->getReceivingPlanet($this->player(), $anomaly)->getPlanetId());

        // The fleet flies from the planet: the rewards go there.
        $this->hold($anomaly, ['battle_ship' => 50]);
        $this->travelTo(Date::createFromTimestamp(self::START + 1900));
        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);
        User::where('id', $this->currentUserId)->update(['lithium' => 10_000_000]);

        $transport = $rewardService->collect($this->player(), $anomaly->id, 1);
        $this->assertSame($this->planetService->getPlanetId(), $transport->planet_id_to);
        $this->assertSame(1, $transport->type_to);
    }

    /**
     * A wave that wipes out the holders pays nothing; the lost fleet does not return and leaves debris at
     * the anomaly's position.
     */
    #[DataProvider('engineProvider')]
    public function testHoldersLostToAWave(string $engine): void
    {
        resolve(SettingsService::class)->set('battle_engine', $engine);
        $anomaly = $this->createCombatAnomaly(['battle_ship' => 500], 20);
        $mission = $this->hold($anomaly, ['small_cargo' => 1]);

        $this->travelTo(Date::createFromTimestamp(self::START + 1900));
        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);

        $wave = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->firstOrFail();
        $this->assertTrue($wave->processed);
        $this->assertFalse($wave->paid);
        $this->assertNull($wave->reward_ships);

        $mission->refresh();
        $this->assertSame(0, (int)$mission->small_cargo);
        $this->assertSame(1, $mission->processed);
        $this->assertSame(1, Message::where('user_id', $this->currentUserId)->where('key', 'fleet_lost_contact')->count());

        $debris = DebrisField::where('galaxy', $anomaly->galaxy)->where('system', $anomaly->system)->where('planet', $anomaly->position)->firstOrFail();
        $this->assertGreaterThan(0, $debris->metal + $debris->crystal);

        // The galaxy shows the debris field at the planet-less position.
        $this->get('/');
        $response = $this->post('ajax/galaxy', ['_token' => csrf_token(), 'galaxy' => $anomaly->galaxy, 'system' => $anomaly->system]);
        $response->assertStatus(200);
        /** @var array<int, array{position: int, planets: array<int, array{planetType: int}>}> $rows */
        $rows = $response->json('system.galaxyContent');
        $row = array_values(array_filter($rows, static fn (array $row): bool => $row['position'] === $anomaly->position))[0] ?? null;
        $this->assertNotNull($row);
        $this->assertSame(2, $row['planets'][0]['planetType'] ?? null);
    }

    /**
     * The holders' surviving Reapers harvest the combat debris field limit (25%) of the wave's debris into their
     * fleet's cargo; the rest stays in the field; the report shows the whole debris and the harvest.
     */
    #[DataProvider('engineProvider')]
    public function testReapersHarvestTheWavesDebris(string $engine): void
    {
        $settings = resolve(SettingsService::class);
        $settings->set('battle_engine', $engine);
        $settings->set('debris_field_from_ships', '60');
        $settings->set('debris_field_deuterium_on', '1');
        $anomaly = $this->createCombatAnomaly(['light_fighter' => 2000]);
        // Light Fighters cannot hurt the Reapers; the Small Cargos fall and leave debris.
        $mission = $this->hold($anomaly, ['reaper' => 200, 'small_cargo' => 50]);

        $this->travelTo(Date::createFromTimestamp(self::START + 1900));
        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);

        $wave = AnomalyWave::where('anomaly_id', $anomaly->id)->where('wave', 1)->firstOrFail();
        $report = BattleReport::findOrFail($wave->battle_report_id);
        $mission->refresh();
        $this->assertSame(200, (int)$mission->reaper);
        $lostCargos = 50 - (int)$mission->small_cargo;
        $this->assertGreaterThan(0, $lostCargos);

        // 60% of each lost Small Cargo (2,000 metal, 2,000 crystal), no deuterium in its price.
        $debrisMetal = (int)floor(2000 * $lostCargos * 0.6);
        $this->assertSame($debrisMetal, (int)($report->debris['metal'] ?? -1));
        // The Reapers' cargo holds far more than 25%, so they take exactly 25% of the field.
        $harvest = (int)floor($debrisMetal * 0.25);
        $this->assertSame($harvest, (int)$mission->metal);
        $this->assertSame($harvest, (int)$mission->crystal);
        $this->assertSame($harvest, (int)($report->debris['defender_collected_metal'] ?? -1));

        $field = DebrisField::where('galaxy', $anomaly->galaxy)->where('system', $anomaly->system)->where('planet', $anomaly->position)->firstOrFail();
        $this->assertSame($debrisMetal - $harvest, (int)$field->metal);

        // The harvest comes home with the fleet.
        $metalBefore = (int)Planet::where('id', $this->planetService->getPlanetId())->value('metal');
        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 1));
        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->player()]);
        $fleetMissionService->updateMission($mission->refresh());
        $return = FleetMission::where('parent_id', $mission->id)->firstOrFail();
        $carried = (int)$return->metal;
        $this->assertGreaterThanOrEqual($harvest, $carried);
        $this->travelTo(Date::createFromTimestamp($return->time_arrival + 1));
        $fleetMissionService->updateMission($return);
        $this->assertSame($metalBefore + $carried, (int)Planet::where('id', $this->planetService->getPlanetId())->value('metal'));
    }

    /**
     * Live: the waves of one anomaly are worth the same but each draws its own template; Fighter Patrol draws
     * fighters only; Pirate Hideout waves bring defences; low levels hold only the early units.
     */
    public function testWavesDrawLiveTemplates(): void
    {
        $generator = new AnomalyWaveFleetGenerator(new Randomizer(new Mt19937(7)));
        $techs = ['weapon' => 20, 'shield' => 20, 'armor' => 20];
        $msu = static function (array $units): float {
            $value = 0.0;
            foreach ($units as $machineName => $amount) {
                $price = ObjectService::getUnitObjectByMachineName($machineName)->price->resources;
                $value += $amount * ($price->metal->get() + 1.5 * $price->crystal->get() + 3 * $price->deuterium->get());
            }

            return $value;
        };

        $fleets = $generator->generate('alien_encounter', 550, 10, 50_000_000, $techs);
        $this->assertCount(10, $fleets);
        // Equal value per wave: short only by the rounding down to whole units, over only by Deathstars rounded up.
        $budget = 50_000_000 / 10 * OrionConstants::SHIP_REWARD_VALUE_FACTOR / OrionConstants::SHIP_REWARD_SHARE;
        foreach ($fleets as $fleet) {
            $value = $msu($fleet['units']);
            $this->assertGreaterThan($budget * 0.97, $value);
            $this->assertLessThan($budget + 14_000_000, $value);
        }
        // Live: a ships-only offer pays ships worth 0.75 × its value (here without Recovery Centre levels).
        $scanner = resolve(AnomalyScannerService::class);
        $paid = 0.0;
        foreach ($fleets as $fleet) {
            $paid += $msu($scanner->getWaveShipRewards($fleet['units'], OrionConstants::SHIP_REWARD_SHARE));
        }
        $this->assertEqualsWithDelta(0.75 * 50_000_000, $paid, 0.05 * 0.75 * 50_000_000);
        $mixes = array_unique(array_map(static fn (array $fleet): string => implode(',', array_keys($fleet['units'])), $fleets));
        $this->assertGreaterThan(1, count($mixes));
        $this->assertSame(1, count(array_unique(array_map(static fn (array $fleet): string => $fleet['weapon'] . '/' . $fleet['shield'] . '/' . $fleet['armor'], $fleets))));

        foreach ($generator->generate('fighter_patrol', 550, 10, 50_000_000, $techs) as $fleet) {
            $this->assertSame([], array_diff(array_keys($fleet['units']), ['small_cargo', 'light_fighter', 'heavy_fighter', 'cruiser', 'deathstar']));
        }
        foreach ($generator->generate('pirate_hideout', 550, 5, 50_000_000, $techs) as $fleet) {
            $this->assertArrayHasKey('plasma_turret', $fleet['units']);
        }
        foreach ($generator->generate('resource_metal', 10, 10, 1_000_000, $techs) as $fleet) {
            $this->assertSame([], array_diff(array_keys($fleet['units']), ['small_cargo', 'large_cargo', 'light_fighter', 'rocket_launcher', 'light_laser']));
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function generatedWaveProvider(): array
    {
        $cases = [];
        foreach (['resource_metal', 'alien_encounter', 'fighter_patrol', 'defend', 'chaos_mission', 'pirate_hideout'] as $type) {
            foreach (['php', 'rust'] as $engine) {
                $cases[$type . ' ' . $engine] = [$type, $engine];
            }
        }

        return $cases;
    }

    /**
     * Waves as the generator makes them, for every fleet kind (Chaos Mission brings defences on the attacking
     * side), fight two holding fleets on both engines; both waves settle in one call and their reports render.
     */
    #[DataProvider('generatedWaveProvider')]
    public function testGeneratedWavesFightAndReportOnBothEngines(string $type, string $engine): void
    {
        resolve(SettingsService::class)->set('battle_engine', $engine);
        $fleets = resolve(AnomalyWaveFleetGenerator::class)->generate($type, 550, 2, 1_000_000, ['weapon' => 15, 'shield' => 15, 'armor' => 15]);
        $offer = $this->createCombatOffer([]);
        $offer->type = $type;
        $offer->wave_fleets = $fleets;
        $offer->save();
        $anomaly = resolve(AnomalyService::class)->investigate($this->player(), $offer->id);
        $this->hold($anomaly, ['battle_ship' => 30, 'cruiser' => 40]);
        $this->hold($anomaly, ['light_fighter' => 200]);

        $this->travelTo(Date::createFromTimestamp($anomaly->last_wave_at + 1));
        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);

        $waves = AnomalyWave::where('anomaly_id', $anomaly->id)->orderBy('wave')->get();
        $this->assertCount(2, $waves);
        foreach ($waves as $wave) {
            $this->assertTrue($wave->processed);
            if ($wave->battle_report_id === null) {
                // Both holding fleets were lost to the first wave: nobody fights the second.
                $this->assertSame(2, $wave->wave);
                continue;
            }
            if ($wave->paid) {
                $this->assertNotEmpty($wave->reward_ships);
            }
        }
        foreach (Message::where('user_id', $this->currentUserId)->where('key', 'battle_report')->get() as $message) {
            $this->get('/ajax/messages/' . $message->id)->assertStatus(200)->assertSee('Deep space');
        }
        $this->assertGreaterThanOrEqual(1, Message::where('user_id', $this->currentUserId)->where('key', 'battle_report')->count());
    }

    /**
     * A holding fleet whose time is over returns only after the waves it held are settled.
     */
    public function testHoldingFleetReturnsAfterItsWavesAreSettled(): void
    {
        $anomaly = $this->createCombatAnomaly(['light_fighter' => 10]);
        $mission = $this->hold($anomaly, ['battle_ship' => 5], self::START + 2000);

        $this->travelTo(Date::createFromTimestamp(self::START + 2100));
        $fleetMissionService = resolve(FleetMissionService::class, ['player' => $this->player()]);
        $fleetMissionService->updateMission($mission);
        $mission->refresh();
        $this->assertSame(0, $mission->processed);

        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);
        $fleetMissionService->updateMission($mission);
        $mission->refresh();
        $this->assertSame(1, $mission->processed);
        $this->assertSame(1, FleetMission::where('parent_id', $mission->id)->count());
    }

    /**
     * The scanner card lists the combat type and its Random Ships; the mission card shows every wave to come
     * with its ships and techs.
     */
    public function testCardsShowRandomShipsAndEnemyWaves(): void
    {
        $offer = $this->createCombatOffer(['light_fighter' => 10, 'rocket_launcher' => 4], 18);

        $this->get('/orion?tab=scanner')->assertStatus(200)
            ->assertSee('data-offer-id="' . $offer->id . '"', false)
            ->assertSee('Fighter Patrol')
            ->assertSee('Combat')
            // 12.5% of 10 Light Fighters per wave, two waves.
            ->assertSee('Random Ships 1 – 2');

        $this->post('/orion/investigate', ['_token' => csrf_token(), 'offer_id' => $offer->id])
            ->assertRedirect(route('orion.index', ['tab' => 'missions']));
        $this->planetAddUnit('cruiser', 1);

        $this->get('/orion?tab=missions')->assertStatus(200)
            // The waves' ships and techs show on hovering their row's fleet arrow, as on the Fleet movement page.
            ->assertDontSee('Enemy waves')
            ->assertSee('_wt2"', false)
            ->assertSee('Light Fighter:</td><td class="value">10</td>', false)
            ->assertSee('Rocket Launcher:</td><td class="value">4</td>', false)
            ->assertSee('Weapons 18 / Shielding 18 / Armour 18')
            ->assertSee('Random Ships 1 – 2');
    }

    /**
     * A Fighter Patrol anomaly (ships only) whose first wave arrives 1,800 seconds after Investigate.
     *
     * @param array<string, int> $units The NPC fleet of every wave.
     */
    /**
     * The combat simulator lists the coming waves (NPC ships and levels) with the player's fleet holding the anomaly;
     * a fought wave drops out.
     */
    public function testSimulatorWavesListTheComingWaves(): void
    {
        $anomaly = $this->createCombatAnomaly(['light_fighter' => 10, 'cruiser' => 2], 7);
        $this->hold($anomaly, ['battle_ship' => 200]);

        $waves = resolve(Orion::class)->getSimulatorWaves($this->player());
        $this->assertSame([1, 2], array_column($waves, 'wave'));
        $this->assertSame(['light_fighter' => 10, 'cruiser' => 2], $waves[0]['units']);
        $this->assertSame([7, 7, 7], [$waves[0]['weapon'], $waves[0]['shield'], $waves[0]['armor']]);
        $this->assertSame(2, $waves[0]['waves']);
        $this->assertSame($anomaly->getCoordinate()->asString(), $waves[0]['coordinates']);
        $this->assertSame(['battle_ship' => 200], $waves[0]['fleet']);

        $this->travelTo(Date::createFromTimestamp(self::START + 1900));
        resolve(AnomalyWaveService::class)->processDueWaves($anomaly->id);
        $this->assertSame([2], array_column(resolve(Orion::class)->getSimulatorWaves($this->player()), 'wave'));
    }

    private function createCombatAnomaly(array $units, int $tech = 0): Anomaly
    {
        return resolve(AnomalyService::class)->investigate($this->player(), $this->createCombatOffer($units, $tech)->id);
    }

    /**
     * The mission card's journey strip uses the Fleet movement layout: the fleet arrow on its way (placed by
     * flight progress), the next wave's arrow, ticking countdowns that reload the tab when they run out, and
     * the clock times; the header says Combat.
     */
    public function testJourneyStripTicksLikeFleetMovement(): void
    {
        $anomaly = $this->createCombatAnomaly(['light_fighter' => 10]);
        // Sent at START, physically there at START + 1,000.
        $mission = $this->hold($anomaly, ['battle_ship' => 5]);
        $this->travelTo(Date::createFromTimestamp(self::START + 400));

        $prefix = 'orion_' . $anomaly->id;
        $this->get('/orion?tab=missions')->assertStatus(200)
            ->assertSee('class="starStreak"', false)
            ->assertSee('Combat')
            ->assertSee('Anomaly Encounter')
            // Fleet: 600 s to go of a 1,000 s flight; wave 1: 1,400 s to go since Investigate at START.
            ->assertSee('id="' . $prefix . '_fleet" data-seconds="600" data-reload="1"', false)
            ->assertSee('id="' . $prefix . '_fleetArrow" data-seconds="600" data-duration="1000" data-return="0"', false)
            ->assertSee('id="' . $prefix . '_wave" data-seconds="1400" data-reload="1"', false)
            ->assertSee('id="' . $prefix . '_waveArrow" data-seconds="1400" data-duration="1800" data-return="1"', false)
            ->assertSee('id="' . $prefix . '_remove" data-seconds="' . ($anomaly->last_wave_at - self::START - 400) . '"', false)
            ->assertSee(Date::createFromTimestamp(self::START + 1000)->format('H:i:s') . ' Clock')
            ->assertSee('new movementImageCountdown(', false);

        // Holding: the arrow sits at the anomaly and the countdown runs to the end of the hold.
        $this->travelTo(Date::createFromTimestamp(self::START + 1200));
        $this->get('/orion?tab=missions')->assertStatus(200)
            ->assertSee('<span class="fleet_icon_forward_end tooltipRel tooltipClose" rel="' . $prefix . '_fleetTip"></span>', false)
            ->assertSee('id="' . $prefix . '_fleet" data-seconds="' . ($mission->time_arrival - self::START - 1200) . '"', false);
    }

    /**
     * A Fighter Patrol offer of two waves, the first 1,800 seconds after Investigate.
     *
     * @param array<string, int> $units The NPC fleet of every wave.
     */
    private function createCombatOffer(array $units, int $tech = 0): AnomalyOffer
    {
        $coordinate = $this->planetService->getPlanetCoordinates();
        $system = $coordinate->system >= 490 ? $coordinate->system - 3 : $coordinate->system + 3;
        Planet::where('galaxy', $coordinate->galaxy)->where('system', $system)->where('planet', 8)->delete();

        $fleet = ['units' => $units, 'weapon' => $tech, 'shield' => $tech, 'armor' => $tech];
        $offer = AnomalyOffer::create([
            'user_id' => $this->currentUserId,
            'planet_id' => $this->planetService->getPlanetId(),
            'galaxy' => $coordinate->galaxy,
            'system' => $system,
            'position' => 8,
            'level' => 100,
            'highest_level' => 100,
            'type' => 'fighter_patrol',
            'pvp' => false,
            'stars' => 3,
            'waves' => 2,
            'wave_offsets' => [1 => 1800, 2 => 2700],
            'wave_fleets' => [1 => $fleet, 2 => $fleet],
            'claim_cost' => 1_000_000,
            'reward_metal' => 0,
            'reward_crystal' => 0,
            'reward_deuterium' => 0,
            // Ships only, like the logged live waves.
            'ship_share' => 1.0,
        ]);

        return $offer;
    }

    /**
     * A fleet holding the anomaly from START + 1,000 until $until (by default its last wave).
     *
     * @param array<string, int> $ships
     */
    private function hold(Anomaly $anomaly, array $ships, int|null $until = null): FleetMission
    {
        $until ??= $anomaly->last_wave_at;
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
        $mission->time_holding = $until - (self::START + 1000);
        $mission->time_arrival = $until;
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
