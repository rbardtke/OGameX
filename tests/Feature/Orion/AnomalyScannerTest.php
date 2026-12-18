<?php

namespace Tests\Feature\Orion;

use Exception;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformSpecies;
use OGame\GameConstants\OrionConstants;
use OGame\GameConstants\UniverseConstants;
use OGame\Models\AnomalyOffer;
use OGame\Models\Planet;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\AnomalyOfferGenerator;
use OGame\Services\AnomalyScannerService;
use OGame\Services\LifeformService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;
use Tests\IsolatedAccountTestCase;

/**
 * The Interstellar Anomaly Scanner's scanner: costs, offers and slots.
 */
class AnomalyScannerTest extends IsolatedAccountTestCase
{
    private AnomalyScannerService $scanner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scanner = resolve(AnomalyScannerService::class);
    }

    /**
     * Scan cost = Li/h ÷ 2 × chosen ÷ highest, rounded half up. Live: 55,066 at level 167 of 167 and 330
     * at level 1 with 110,131 Lithium per hour; 407,768 at 405 of 405 with 815,535 per hour.
     */
    public function testScanCostMatchesLiveValues(): void
    {
        $this->assertSame(55066, $this->scanner->getScanCost(110131, 167, 167));
        $this->assertSame(330, $this->scanner->getScanCost(110131, 1, 167));
        $this->assertSame(407768, $this->scanner->getScanCost(815535, 405, 405));
    }

    /**
     * Claim cost = round(Li/h ÷ 4 × level ÷ highest × stars) × waves. Live: Delivery: Crystal level 417,
     * 4 stars, 2 waves at 815,535 per hour and highest 405: 839,699 per wave, 1,679,398 in all;
     * Valuable Delivery level 438, 5 stars, 4 waves: 1,102,483 per wave, 4,409,932 in all; a 5-star
     * delivery at 110,131 per hour, level 162 of 167, 4 waves: 534,168.
     */
    public function testClaimCostMatchesLiveValues(): void
    {
        $this->assertSame(839699, $this->scanner->getClaimCostPerWave(815535, 417, 405, 4));
        $this->assertSame(1679398, $this->scanner->getClaimCost(815535, 417, 405, 4, 2));
        $this->assertSame(1102483, $this->scanner->getClaimCostPerWave(815535, 438, 405, 5));
        $this->assertSame(4409932, $this->scanner->getClaimCost(815535, 438, 405, 5, 4));
        $this->assertSame(534168, $this->scanner->getClaimCost(110131, 162, 167, 5, 4));
    }

    /**
     * Reward value = claim cost × 0.3 × (waves + 50) / 50 × type factor. Live: Delivery: Crystal with
     * claim cost 1,679,398 and 2 waves is worth 6,811,638 metal standard units = 4,541,092 crystal.
     */
    public function testRewardValueOfDeliveryCrystalMatchesLiveOffer(): void
    {
        $this->assertEqualsWithDelta(6811638.29, $this->scanner->getRewardValue(1679398, 2, 'delivery_crystal', false, false), 0.01);

        $rewards = $this->scanner->getPossibleRewards(1679398, 2, 'delivery_crystal', false, false);
        $this->assertSame(0.0, $rewards->metal->get());
        $this->assertSame(4541092.0, $rewards->crystal->get());
        $this->assertSame(0.0, $rewards->deuterium->get());
    }

    /**
     * Valuable Delivery (factor 11), claim cost 4,409,932, 4 waves: 15,716,997.6 metal standard units.
     * Live possible rewards 5,893,873 / 3,483,933 / 1,532,406; the split of this offer type comes from
     * that one offer and lands within a few units.
     */
    public function testRewardValueOfValuableDeliveryMatchesLiveOffer(): void
    {
        $this->assertEqualsWithDelta(15716997.648, $this->scanner->getRewardValue(4409932, 4, 'valuable_delivery', false, false), 0.001);

        $rewards = $this->scanner->getPossibleRewards(4409932, 4, 'valuable_delivery', false, false);
        $this->assertSame(5893874.0, $rewards->metal->get());
        $this->assertSame(3483934.0, $rewards->crystal->get());
        $this->assertSame(1532407.0, $rewards->deuterium->get());
        $this->assertEqualsWithDelta(5893873, $rewards->metal->get(), 2);
        $this->assertEqualsWithDelta(3483933, $rewards->crystal->get(), 2);
        $this->assertEqualsWithDelta(1532406, $rewards->deuterium->get(), 2);
    }

    /**
     * The General doubles PvE rewards too (live): 4,541,092 × 2 = 9,082,184 crystal.
     */
    public function testGeneralDoublesRewards(): void
    {
        $rewards = $this->scanner->getPossibleRewards(1679398, 2, 'delivery_crystal', false, true);
        $this->assertSame(9082184.0, $rewards->crystal->get());
        // Delivery: Metal, same claim cost: all of the value as metal.
        $this->assertSame(6811638.0, $this->scanner->getPossibleRewards(1679398, 2, 'delivery_metal', false, false)->metal->get());
    }

    /**
     * Two concurrent missions and the base scan results, raised by purchases (at most 7 missions).
     */
    public function testSlotCounts(): void
    {
        $user = User::findOrFail($this->currentUserId);
        $this->assertSame(2, $this->scanner->getMissionSlotsMax($user));
        $this->assertSame(OrionConstants::SCAN_RESULTS_BASE, $this->scanner->getScanResultsCount($user));

        $user->orion_extra_mission_slots = 9;
        $this->assertSame(7, $this->scanner->getMissionSlotsMax($user));
    }

    /**
     * A scan pays round(Li/h ÷ 2 × chosen ÷ highest) Lithium and brings offers within the range, at
     * free positions, with the claim cost and rewards of the live formulas.
     */
    public function testScanCreatesOffers(): void
    {
        $this->enableOrion();
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        User::where('id', $this->currentUserId)->update(['lithium' => 1000]);

        // Level 10 at speed 1: 398 Lithium per hour; highest level 10.
        $this->assertSame(10, $this->scanner->getHighestLevel($this->currentUserId));
        $offers = $this->scanner->scan($this->player(), $this->planetService, 10, 10);

        // 398 ÷ 2 × 10 ÷ 10 = 199.
        $this->assertSame(801, (int)User::where('id', $this->currentUserId)->value('lithium'));
        $this->assertCount(OrionConstants::SCAN_RESULTS_BASE, $offers);

        $origin = $this->planetService->getPlanetCoordinates();
        $seen = [];
        foreach ($offers as $offer) {
            $this->assertGreaterThanOrEqual(8, $offer->level);
            $this->assertLessThanOrEqual(12, $offer->level);
            $this->assertSame($origin->galaxy, $offer->galaxy);
            $distance = abs($offer->system - $origin->system);
            $this->assertLessThanOrEqual(10, min($distance, UniverseConstants::MAX_SYSTEM_COUNT - $distance));
            $this->assertGreaterThanOrEqual(1, $offer->position);
            $this->assertLessThanOrEqual(15, $offer->position);
            $this->assertFalse(Planet::where('galaxy', $offer->galaxy)->where('system', $offer->system)->where('planet', $offer->position)->exists());
            $this->assertNotContains($offer->getCoordinate()->asString(), $seen);
            $seen[] = $offer->getCoordinate()->asString();

            $this->assertArrayHasKey($offer->type, OrionConstants::OFFER_TYPES);
            $this->assertIsBool($offer->pvp);
            $this->assertSame((int)round(398 * $offer->level * $offer->stars / 40) * $offer->waves, $offer->claim_cost);
            // PvP offers carry the doubled value (live).
            $rewards = $this->scanner->getPossibleRewards($offer->claim_cost, $offer->waves, $offer->type, $offer->pvp, false, $this->notPaidAsResources($offer));
            $this->assertSame((int)$rewards->metal->get(), $offer->reward_metal);
            $this->assertSame((int)$rewards->crystal->get(), $offer->reward_crystal);
            $this->assertSame((int)$rewards->deuterium->get(), $offer->reward_deuterium);

            $this->assertCount($offer->waves, $offer->wave_offsets);
            $offsets = array_values($offer->wave_offsets);
            $combat = OrionConstants::OFFER_TYPES[$offer->type]['combat'];
            // Deliveries: first wave 28 to 50 minutes in, then 19.8 to 29.6 minutes apart; combat offers: 20 to
            // 37 minutes, then 12.2 to 18.2 minutes apart (measured averages).
            $firstMin = $combat ? AnomalyOfferGenerator::COMBAT_FIRST_WAVE_MIN_SECONDS : AnomalyOfferGenerator::FIRST_WAVE_MIN_SECONDS;
            $firstMax = $combat ? AnomalyOfferGenerator::COMBAT_FIRST_WAVE_MAX_SECONDS : AnomalyOfferGenerator::FIRST_WAVE_MAX_SECONDS;
            $gapMin = $combat ? AnomalyOfferGenerator::COMBAT_WAVE_GAP_MIN_SECONDS : AnomalyOfferGenerator::WAVE_GAP_MIN_SECONDS;
            $gapMax = $combat ? AnomalyOfferGenerator::COMBAT_WAVE_GAP_MAX_SECONDS : AnomalyOfferGenerator::WAVE_GAP_MAX_SECONDS;
            $this->assertGreaterThanOrEqual($firstMin, $offsets[0]);
            $this->assertLessThanOrEqual($firstMax, $offsets[0]);
            for ($i = 1; $i < count($offsets); $i++) {
                $gap = $offsets[$i] - $offsets[$i - 1];
                $this->assertGreaterThanOrEqual($gapMin, $gap);
                $this->assertLessThanOrEqual($gapMax, $gap);
            }
            // Combat offers carry every wave's NPC fleet; deliveries none, unless they pay ships (a convoy per wave).
            $this->assertSame($combat || $offer->ship_share > 0 ? $offer->waves : 0, count($offer->wave_fleets ?? []));
        }
    }

    /**
     * A new scan replaces the previous offers. Without enough Lithium nothing changes.
     */
    public function testScanReplacesOffersAndNeedsLithium(): void
    {
        $this->enableOrion();
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        User::where('id', $this->currentUserId)->update(['lithium' => 300]);

        $first = $this->scanner->scan($this->player(), $this->planetService, 10, 50)->pluck('id')->all();
        // 101 left: a level-5 scan costs 100 (398 ÷ 2 × 5 ÷ 10 = 99.5 → 100).
        $second = $this->scanner->scan($this->player(), $this->planetService, 5, 150)->pluck('id')->all();
        $this->assertSame(1, (int)User::where('id', $this->currentUserId)->value('lithium'));
        $this->assertSame([], array_intersect($first, $second));
        $this->assertSame(count($second), AnomalyOffer::where('user_id', $this->currentUserId)->count());

        try {
            $this->scanner->scan($this->player(), $this->planetService, 10, 10);
            $this->fail('The scan should need Lithium.');
        } catch (Exception) {
        }
        $this->assertSame(1, (int)User::where('id', $this->currentUserId)->value('lithium'));
        $this->assertSame($second, AnomalyOffer::where('user_id', $this->currentUserId)->orderBy('id')->pluck('id')->all());
    }

    /**
     * The chosen level must be between 1 and the highest level; the range must be 10, 50 or 150.
     */
    public function testScanValidatesInput(): void
    {
        $this->enableOrion();
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        User::where('id', $this->currentUserId)->update(['lithium' => 100000]);

        foreach ([[11, 10], [0, 10], [5, 20]] as [$level, $range]) {
            try {
                $this->scanner->scan($this->player(), $this->planetService, $level, $range);
                $this->fail('Invalid scan accepted.');
            } catch (Exception) {
            }
        }
        $this->assertSame(100000, (int)User::where('id', $this->currentUserId)->value('lithium'));
    }

    /**
     * One more mission slot costs 3M / 1.5M / 0.75M and one more scan result 300M / 150M / 75M (live,
     * first purchase). Five extra mission slots at most (2 to 7).
     */
    public function testBuySlots(): void
    {
        $this->enableOrion();
        $this->planetAddResources(new Resources(400_000_000, 200_000_000, 100_000_000, 0));
        $this->planetService->reloadPlanet();
        $metal = $this->planetService->metal()->get();
        $crystal = $this->planetService->crystal()->get();
        $deuterium = $this->planetService->deuterium()->get();

        $this->scanner->buySlot($this->player(), $this->planetService, 'mission_slot');
        $this->assertSame(1, (int)User::where('id', $this->currentUserId)->value('orion_extra_mission_slots'));
        $this->assertSame($metal - 3_000_000, $this->planetService->metal()->get());
        $this->assertSame($crystal - 1_500_000, $this->planetService->crystal()->get());
        $this->assertSame($deuterium - 750_000, $this->planetService->deuterium()->get());

        $this->scanner->buySlot($this->player(), $this->planetService, 'scan_result');
        $this->assertSame(1, (int)User::where('id', $this->currentUserId)->value('orion_extra_scan_results'));
        $this->assertSame($metal - 303_000_000, $this->planetService->metal()->get());

        // Not enough resources for a second scan result: nothing changes.
        try {
            $this->scanner->buySlot($this->player(), $this->planetService, 'scan_result');
            $this->fail('Purchase without resources accepted.');
        } catch (Exception) {
        }
        $this->assertSame(1, (int)User::where('id', $this->currentUserId)->value('orion_extra_scan_results'));

        User::where('id', $this->currentUserId)->update(['orion_extra_mission_slots' => 5]);
        try {
            $this->scanner->buySlot($this->player(), $this->planetService, 'mission_slot');
            $this->fail('Purchase above the maximum accepted.');
        } catch (Exception) {
        }
        $this->assertSame(5, (int)User::where('id', $this->currentUserId)->value('orion_extra_mission_slots'));
    }

    /**
     * Offers keep the base rewards (PvP x2 included); the General's bonus is applied as the player has it now:
     * +50% on PvE, +100% on PvP, so a class change shows at once.
     */
    public function testGeneralBonusIsAppliedOnTopOfTheBaseRewards(): void
    {
        $this->enableOrion();
        $this->planetSetObjectLevel(OrionConstants::IAS_MACHINE_NAME, 10);
        User::where('id', $this->currentUserId)->update(['lithium' => 1000, 'character_class' => CharacterClass::GENERAL->value]);

        foreach ($this->scanner->scan($this->player(), $this->planetService, 10, 10) as $offer) {
            $rewards = $this->scanner->getPossibleRewards($offer->claim_cost, $offer->waves, $offer->type, (bool)$offer->pvp, false, $this->notPaidAsResources($offer));
            $this->assertSame((int)$rewards->metal->get(), $offer->reward_metal);
            $this->assertSame((int)$rewards->crystal->get(), $offer->reward_crystal);
        }

        $this->assertSame(2.0, $this->scanner->getClassRewardFactor($this->player(), false));
        $this->assertSame(2.0, $this->scanner->getClassRewardFactor($this->player(), true));
        User::where('id', $this->currentUserId)->update(['character_class' => CharacterClass::COLLECTOR->value]);
        $this->assertSame(1.0, $this->scanner->getClassRewardFactor($this->player(), true));
    }

    /**
     * Over many draws the durations follow the measured fit for deliveries: about 35.4 minutes for 1 wave and
     * 35.4 + 24.7 × 9 = 257.7 minutes for 10 waves; the 1-wave median is about 34 minutes.
     */
    public function testWaveTimingFollowsTheMeasuredFit(): void
    {
        $generator = new AnomalyOfferGenerator(new Randomizer(new Xoshiro256StarStar(42)));
        $one = [];
        $ten = [];
        for ($i = 0; $i < 4000; $i++) {
            $one[] = $generator->pickWaveOffsets(1)[1] / 60;
            $ten[] = $generator->pickWaveOffsets(10)[10] / 60;
        }
        sort($one);

        $this->assertEqualsWithDelta(35.4, array_sum($one) / count($one), 0.5);
        $this->assertEqualsWithDelta(34.4, $one[2000], 0.7);
        $this->assertEqualsWithDelta(257.7, array_sum($ten) / count($ten), 1.5);
    }

    /**
     * Listed rewards include the Control Centre and the class bonus, multiplied (live). A General with class
     * enhancement 1.18% (Mechan General Enhancement 5 at Mecha XP 96, High-Performance Transformer 15, Chip Mass
     * Production 10) and +48% Crystal Finishing sees a 2-wave PvP Delivery: Crystal at 5.408 × 1.48 × 2.0118
     * = 16.10 crystal per Lithium; live listed 15.98 and 16.29 for General PvP Delivery: Crystal offers at about
     * these levels.
     */
    public function testListedRewardsIncludeControlCentreAndClassBonus(): void
    {
        $this->enableOrion();
        $settings = resolve(SettingsService::class);
        $settings->set('lifeforms_enabled', 1);
        $settings->set('lifeform_population_required', 0);
        User::where('id', $this->currentUserId)->update(['character_class' => CharacterClass::GENERAL->value]);
        $this->planetSetObjectLevel('crystal_finishing_station', 240);
        $this->planetService->setLifeformSpecies(LifeformSpecies::Mechas);
        foreach ([13218 => 5, 13107 => 15, 13111 => 10] as $id => $level) {
            $this->planetService->setLifeformLevel($id, $level);
        }
        resolve(LifeformService::class)->setXpLevel($this->player(), LifeformSpecies::Mechas, 96);

        $claimCost = 1_000_000;
        $base = $this->scanner->getPossibleRewards($claimCost, 2, 'delivery_crystal', true, false);
        $shown = $this->scanner->getShownRewards($this->player(), $base, true);

        $this->assertEqualsWithDelta(5.408, $base->crystal->get() / $claimCost, 0.001);
        $this->assertEqualsWithDelta(16.10, $shown->crystal->get() / $claimCost, 0.01);
        $this->assertGreaterThan(15.98, $shown->crystal->get() / $claimCost);
        $this->assertLessThan(16.29, $shown->crystal->get() / $claimCost);
    }

    private function enableOrion(): void
    {
        $settings = resolve(SettingsService::class);
        $settings->set('orion_enabled', 1);
        $settings->set('economy_speed', 1);
    }

    private function player(): PlayerService
    {
        $player = $this->planetService->getPlayer();
        $this->assertNotNull($player);
        $player->getUser()->refresh();

        return $player;
    }

    /**
     * The share of an offer's value not listed as resources: its ship share, or for a mixed offer (each wave all
     * ships or all resources) its share of ship waves.
     */
    private function notPaidAsResources(AnomalyOffer $offer): float
    {
        $flags = array_filter(array_map(static fn (array $fleet): bool|null => $fleet['ships'] ?? null, $offer->wave_fleets ?? []), static fn (bool|null $flag): bool => $flag !== null);
        if ($flags === []) {
            return (float)$offer->ship_share;
        }

        return count(array_filter($flags)) / $offer->waves;
    }
}
