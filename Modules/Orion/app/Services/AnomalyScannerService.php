<?php

namespace Modules\Orion\Services;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use Modules\Orion\Models\Anomaly;
use Modules\Orion\Models\AnomalyOffer;
use OGame\Contracts\Lifeforms;
use OGame\GameObjects\Models\Enums\GameObjectType;
use OGame\Models\Planet;
use OGame\Models\Planet\Coordinate;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\CharacterClassService;
use OGame\Services\ObjectService;
use OGame\Services\PlanetLockService;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;

/**
 * Class AnomalyScannerService.
 *
 * The scanner of the Interstellar Anomaly Scanner (Orion): scan costs, offers, claim costs, the
 * reward value of an offer and the slots bought with resources.
 *
 * Live rules (docs/live-parity.md section 9, with their confidence label):
 * - Highest scannable level = the sum of the IAS levels of all planets (players, fits live readings).
 * - Scan cost = Lithium per hour of all scanners at 100% ÷ 2 × chosen level ÷ highest level,
 *   rounded half up (live: 55,066 at 167 of 167 for 110,131 per hour; 407,768 for 815,535).
 * - Claim cost per wave = Lithium per hour ÷ 4 × level ÷ highest level × stars, rounded half up;
 *   the offer's claim cost is that × waves, fixed at scan time (live: 839,699 × 2 = 1,679,398 and
 *   1,102,483 × 4 = 4,409,932; rounding per wave makes every wave cost the same whole amount).
 * - Reward value = claim cost × 0.3 × (waves + 50) / 50 × type factor (× 2 on PvP, × 1.5 for the
 *   General on PvE), in metal standard units at 1 / 1.5 / 3 (live for delivery offers; the
 *   General's bonus: players).
 * - Range 10, 50 or 150 systems; it changes the distance only (live).
 *
 * The random parts of an offer come from AnomalyOfferGenerator (invented, not live).
 */
class AnomalyScannerService
{
    /**
     * Tolerance when flooring reward amounts, so float noise does not lose a unit.
     */
    private const float FLOAT_EPSILON = 1e-6;

    /**
     * Tries to find a free position for an offer before the offer is dropped.
     */
    private const int COORDINATE_ATTEMPTS = 25;

    public function __construct(
        private LithiumService $lithiumService,
        private LithiumConversionService $conversionService,
        private SettingsService $settingsService,
        private CharacterClassService $characterClassService,
        private AnomalyOfferGenerator $generator,
        private AnomalyWaveFleetGenerator $fleetGenerator
    ) {
    }

    /**
     * Highest scannable level: the sum of the scanner levels of all planets of a user.
     */
    public function getHighestLevel(int $userId): int
    {
        return array_sum($this->lithiumService->getScannerLevels($userId));
    }

    /**
     * Scan cost: Lithium per hour (all scanners, 100%) ÷ 2 × chosen level ÷ highest level, rounded
     * half up. Live.
     */
    public function getScanCost(int $lithiumPerHour, int $chosenLevel, int $highestLevel): int
    {
        if ($highestLevel <= 0) {
            return 0;
        }

        return (int)round($lithiumPerHour * $chosenLevel / (2 * $highestLevel));
    }

    /**
     * Claim cost of one wave: Lithium per hour ÷ 4 × level ÷ highest level × stars, rounded half up.
     * Live.
     */
    public function getClaimCostPerWave(int $lithiumPerHour, int $level, int $highestLevel, int $stars): int
    {
        if ($highestLevel <= 0) {
            return 0;
        }

        return (int)round($lithiumPerHour * $level * $stars / (4 * $highestLevel));
    }

    /**
     * Claim cost of an offer: the claim cost of one wave × waves. Live.
     */
    public function getClaimCost(int $lithiumPerHour, int $level, int $highestLevel, int $stars, int $waves): int
    {
        return $this->getClaimCostPerWave($lithiumPerHour, $level, $highestLevel, $stars) * $waves;
    }

    /**
     * Reward value of an offer in metal standard units:
     * claim cost × 0.3 × (waves + 50) / 50 × type factor × (2 on PvP) × (1.5 for the General on PvE).
     */
    public function getRewardValue(int $claimCost, int $waves, string $type, bool $pvp, bool $general): float
    {
        $value = $claimCost * OrionConstants::REWARD_VALUE_FACTOR
            * ($waves + OrionConstants::REWARD_WAVES_OFFSET) / OrionConstants::REWARD_WAVES_OFFSET
            * $this->getTypeFactor($type);

        if ($pvp) {
            // PvP doubles the value: live for a few delivery offers, and the median listed rewards per Lithium of
            // one account's 472 scanned offers are 1.9 to 2.2 times the PvE ones for most types.
            $value *= 2;
        }

        if ($general) {
            // The General's bonus without lifeform enhancement (see getClassRewardFactor()).
            $value *= $pvp ? OrionConstants::GENERAL_PVP_REWARD_FACTOR : OrionConstants::GENERAL_PVE_REWARD_FACTOR;
        }

        return $value;
    }

    /**
     * Class factor on anomaly rewards for a player now (on ships through the wave size, see getShipValue()): the General gets +50% on
     * PvE and +100% on PvP, each times (1 + lifeform class enhancement); other classes 1.
     *
     * @param PlayerService $player
     * @param bool $pvp
     * @return float
     */
    public function getClassRewardFactor(PlayerService $player, bool $pvp): float
    {
        if (!$this->characterClassService->isGeneral($player->getUser())) {
            return 1.0;
        }

        $bonus = ($pvp ? OrionConstants::GENERAL_PVP_REWARD_FACTOR : OrionConstants::GENERAL_PVE_REWARD_FACTOR) - 1;

        return 1 + $bonus * (1 + resolve(Lifeforms::class)->getClassEnhancement($player));
    }

    /**
     * Rewards as a player sees them listed (scanner, mission card, galaxy): the base rewards × the Control Centre
     * bonus of each resource × the class factor. Live lists them that way: a Discoverer's listed crystal per
     * Lithium is the base × 1.48 at +48% Crystal Finishing, and a General's on PvP is that × (1 + 1.0 ×
     * (1 + class enhancement)), multiplied, not added. A wave pays the same product (AnomalyWaveService).
     *
     * @param PlayerService $player
     * @param Resources $base Base rewards (PvP ×2 included).
     * @param bool $pvp
     * @return Resources
     */
    public function getShownRewards(PlayerService $player, Resources $base, bool $pvp): Resources
    {
        $class = $this->getClassRewardFactor($player, $pvp);
        $controlCentre = resolve(ControlCentreService::class);
        $userId = $player->getId();
        $booster = resolve(OrionBoosterService::class)->getResourceRewardFactor($userId);

        return new Resources(
            floor($base->metal->get() * OrionBoosterService::combine($controlCentre->getMetalRewardFactor($userId), $booster) * $class + self::FLOAT_EPSILON),
            floor($base->crystal->get() * OrionBoosterService::combine($controlCentre->getCrystalRewardFactor($userId), $booster) * $class + self::FLOAT_EPSILON),
            floor($base->deuterium->get() * OrionBoosterService::combine($controlCentre->getDeuteriumRewardFactor($userId), $booster) * $class + self::FLOAT_EPSILON),
            0
        );
    }

    /**
     * An offer's whole reward value with the class bonus of the scanning player: the waves are sized from it when
     * the offer is scanned, whatever the offer pays in ships (the share a wave pays is the same for every class).
     */
    public function getShipValue(PlayerService $player, int $claimCost, int $waves, string $type, bool $pvp): float
    {
        return $this->getRewardValue($claimCost, $waves, $type, $pvp, false) * $this->getClassRewardFactor($player, $pvp);
    }

    /**
     * Share of every ship type of a combat wave the player gets: 12.5% × the offer's ship share (1 for ships only)
     * × the Intergalactic Recovery Centre factor (players' fit, see OrionConstants::SHIP_REWARD_SHARE).
     */
    public function getShipRewardShare(int $userId, float $shipShare = 1.0): float
    {
        $booster = resolve(OrionBoosterService::class)->getShipRewardFactor($userId);

        return OrionConstants::SHIP_REWARD_SHARE * $shipShare * OrionBoosterService::combine(resolve(ControlCentreService::class)->getShipRewardFactor($userId), $booster);
    }

    /**
     * The ship share one wave pays: a mixed offer's waves pay all ships (1) or none (0) by their flag; other
     * offers (and mixed ones scanned before the flags) their offer's ship share.
     *
     * @param array{units: array<string, int>, ships?: bool} $fleet
     */
    public function getWaveShipShare(array $fleet, float $offerShipShare): float
    {
        if (isset($fleet['ships'])) {
            return $fleet['ships'] ? 1.0 : 0.0;
        }

        return $offerShipShare;
    }

    /**
     * Ships a combat wave pays: the share of every ship type it had, rounded down, at least 1 of each;
     * defences pay nothing (live: 34,009 Light Fighters at 16.35% paid 5,560; 4 Deathstars paid 1).
     *
     * @param array<string, int> $npcUnits The wave's units by machine name.
     * @return array<string, int>
     */
    public function getWaveShipRewards(array $npcUnits, float $share): array
    {
        $ships = [];
        if ($share <= 0) {
            return $ships;
        }
        foreach ($npcUnits as $machineName => $amount) {
            if ($amount <= 0 || ObjectService::getUnitObjectByMachineName($machineName)->type !== GameObjectType::Ship) {
                continue;
            }
            $ships[$machineName] = max(1, (int)floor($amount * $share + self::FLOAT_EPSILON));
        }

        return $ships;
    }

    /**
     * Value in MSU (3:2:1: metal 1, crystal 1.5, deuterium 3) of resources.
     *
     * @param Resources $resources
     * @return float
     */
    public static function msu(Resources $resources): float
    {
        return $resources->metal->get() + 1.5 * $resources->crystal->get() + 3 * $resources->deuterium->get();
    }

    /**
     * Value in MSU of the ships a full collection of these waves pays the player (Recovery Centre included), each
     * ship at its build cost.
     *
     * @param array<int, array{units: array<string, int>}> $waveFleets
     */
    public function getShipRewardMsu(int $userId, array $waveFleets, float $shipShare): float
    {
        if ($waveFleets === [] || $shipShare <= 0) {
            return 0.0;
        }

        $value = 0.0;
        foreach ($waveFleets as $fleet) {
            $share = $this->getShipRewardShare($userId, $this->getWaveShipShare($fleet, $shipShare));
            if ($share <= 0) {
                continue;
            }
            foreach ($this->getWaveShipRewards($fleet['units'], $share) as $machineName => $amount) {
                $value += $amount * self::msu(ObjectService::getUnitObjectByMachineName($machineName)->price->resources);
            }
        }

        return $value;
    }

    /**
     * Possible rewards of an offer or anomaly in MSU per Lithium of its reward costs (OGameX only, see
     * SettingsService::orionShowMsuPerLithium()): the shown resources plus the ships a full collection pays.
     * Lifeform experience and artefacts are not counted.
     *
     * @param array<int, array{units: array<string, int>}> $waveFleets
     */
    public function getMsuPerLithium(int $userId, Resources $shownRewards, array $waveFleets, float $shipShare, int $claimCost): float
    {
        return (self::msu($shownRewards) + $this->getShipRewardMsu($userId, $waveFleets, $shipShare)) / max(1, $claimCost);
    }

    /**
     * The "Random Ships a – b" of a combat offer or anomaly for the player looking: b is what a full
     * collection brings (live: every logged case matched it), a is the fewest ships one wave pays
     * (invented). Null when the waves bring no ships.
     *
     * @param array<int, array{units: array<string, int>}> $waveFleets
     * @return array{min: int, max: int}|null
     */
    public function getShownShipRange(int $userId, array $waveFleets, float $shipShare): array|null
    {
        if ($waveFleets === [] || $shipShare <= 0) {
            return null;
        }

        $min = null;
        $max = 0;
        foreach ($waveFleets as $fleet) {
            $waveShare = $this->getWaveShipShare($fleet, $shipShare);
            if ($waveShare <= 0) {
                continue;
            }
            $count = array_sum($this->getWaveShipRewards($fleet['units'], $this->getShipRewardShare($userId, $waveShare)));
            $max += $count;
            $min = $min === null ? $count : min($min, $count);
        }

        return $max > 0 ? ['min' => (int)$min, 'max' => $max] : null;
    }

    /**
     * Lifeform experience and artefacts a Lifeform Rescue offer can pay, as shown: the sums of the lowest and the
     * highest draw over its waves (experience) and its artefact waves; null for other types.
     *
     * @param array<int, array<string, mixed>> $waveFleets
     * @return array{xp: array{min: int, max: int}, artefacts: array{min: int, max: int}|null}|null
     */
    public function getShownLifeformRewards(int $userId, string $type, int $level, int $stars, int $waves, array $waveFleets): array|null
    {
        if (!(OrionConstants::OFFER_TYPES[$type]['lifeform'] ?? false)) {
            return null;
        }
        $xp = $this->getLifeformXpRange($userId, $level, $stars);
        $artefactWaves = count(array_filter($waveFleets, fn (array $fleet): bool => (bool)($fleet['artefacts'] ?? false)));
        $artefacts = $this->getLifeformArtefactRange($userId, $level);

        return [
            'xp' => ['min' => $xp['min'] * $waves, 'max' => $xp['max'] * $waves],
            'artefacts' => $artefactWaves > 0 ? ['min' => $artefacts['min'] * $artefactWaves, 'max' => $artefacts['max'] * $artefactWaves] : null,
        ];
    }

    /**
     * Lifeform experience one Lifeform Rescue wave pays: from 1 to 10 times level × stars × the Anomaly Analysis Centre
     * factor.
     *
     * @return array{min: int, max: int}
     */
    public function getLifeformXpRange(int $userId, int $level, int $stars): array
    {
        $max = (int)floor(OrionConstants::LIFEFORM_RESCUE_XP_PER_LEVEL_AND_STAR * $level * $stars
            * resolve(ControlCentreService::class)->getLifeformRewardFactor($userId));

        return ['min' => (int)floor($max * OrionConstants::LIFEFORM_RESCUE_MIN_SHARE), 'max' => $max];
    }

    /**
     * Artefacts one artefact wave of a Lifeform Rescue pays: from 0.1 to 1 times level × the Anomaly Analysis Centre
     * factor.
     *
     * @return array{min: int, max: int}
     */
    public function getLifeformArtefactRange(int $userId, int $level): array
    {
        $max = (int)floor(OrionConstants::LIFEFORM_RESCUE_ARTEFACTS_PER_LEVEL * $level
            * resolve(ControlCentreService::class)->getLifeformRewardFactor($userId));

        return ['min' => (int)floor($max * OrionConstants::LIFEFORM_RESCUE_MIN_SHARE), 'max' => $max];
    }

    /**
     * The possible rewards of an offer: the reward value split into metal, crystal and deuterium by
     * the type's shares, each rounded down. Live for Delivery: Metal and Delivery: Crystal; one offer
     * for Valuable Delivery.
     */
    public function getPossibleRewards(int $claimCost, int $waves, string $type, bool $pvp, bool $general, float $shipShare = 0.0): Resources
    {
        // The part of the value not paid as ships is paid as resources.
        $value = $this->getRewardValue($claimCost, $waves, $type, $pvp, $general) * (1 - $shipShare);
        $shares = OrionConstants::OFFER_TYPES[$type]['shares'];

        $amounts = [];
        foreach (OrionConstants::REWARD_RESOURCE_WORTH as $resource => $worth) {
            $amounts[$resource] = (int)floor($value * $shares[$resource] / $worth + self::FLOAT_EPSILON);
        }

        return new Resources($amounts['metal'], $amounts['crystal'], $amounts['deuterium'], 0);
    }

    /**
     * Type factor of the reward formula (the Chaos Mission's from the universe setting).
     */
    public function getTypeFactor(string $type): float
    {
        if (!isset(OrionConstants::OFFER_TYPES[$type])) {
            throw new Exception('Unknown anomaly offer type: ' . $type);
        }

        return OrionConstants::OFFER_TYPES[$type]['factor'] ?? (float)$this->settingsService->orionChaosMissionFactor();
    }

    /**
     * Offers a scan brings: the base count plus the bought scan results.
     */
    public function getScanResultsCount(User $user): int
    {
        return OrionConstants::SCAN_RESULTS_BASE + (int)$user->orion_extra_scan_results;
    }

    /**
     * Concurrent anomaly missions: 2 plus the bought slots, at most 7.
     */
    public function getMissionSlotsMax(User $user): int
    {
        return min(OrionConstants::MISSION_SLOTS_MAX, OrionConstants::MISSION_SLOTS_BASE + (int)$user->orion_extra_mission_slots);
    }

    /**
     * The offers of a user's last scan.
     *
     * @return Collection<int, AnomalyOffer>
     */
    public function getOffers(int $userId): Collection
    {
        return AnomalyOffer::where('user_id', $userId)->orderBy('id')->get();
    }

    /**
     * Scan for anomalies around a planet or moon. Pays the scan cost in Lithium and replaces the
     * user's previous offers with the new ones.
     *
     * @param PlayerService $player
     * @param PlanetService $from The planet or moon the offers' distances are measured from.
     * @param int $chosenLevel 1 to the highest scannable level.
     * @param int $range 10, 50 or 150 systems.
     * @return Collection<int, AnomalyOffer>
     * @throws Throwable When Orion is off, the input is invalid or the Lithium is short.
     */
    public function scan(PlayerService $player, PlanetService $from, int $chosenLevel, int $range): Collection
    {
        if (!$this->settingsService->orionEnabled()) {
            throw new Exception('Orion is not enabled in this universe.');
        }

        $user = $player->getUser();
        $highestLevel = $this->getHighestLevel($user->id);
        if ($highestLevel < 1) {
            throw new Exception(__('t_orion.scan_no_scanner'));
        }
        if ($chosenLevel < 1 || $chosenLevel > $highestLevel) {
            throw new Exception(__('t_orion.scan_invalid_level', ['max' => $highestLevel]));
        }
        if (!in_array($range, OrionConstants::SCAN_RANGES, true)) {
            throw new Exception(__('t_orion.scan_invalid_range'));
        }
        if ($from->getPlayer()?->getId() !== $user->id) {
            throw new Exception('The scan has to start from an own planet or moon.');
        }

        // Lithium is settled lazily per planet: bring it up to date before spending it.
        $this->conversionService->settleAllPlanets($player);

        $lithiumPerHour = $this->lithiumService->getLithiumPerHourOfAllScanners($user->id);
        $scanCost = $this->getScanCost($lithiumPerHour, $chosenLevel, $highestLevel);
        // Offers keep the base rewards; the class bonus is applied when they are shown and paid (see
        // getClassRewardFactor()), so a class change shows at once, as on live.
        $rows = $this->generateOfferRows($player, $from, $chosenLevel, $highestLevel, $range, $lithiumPerHour, false, $this->getScanResultsCount($user));

        DB::transaction(function () use ($user, $scanCost, $rows) {
            // The debit locks the user row, which also serialises concurrent scans of this user.
            $this->lithiumService->debit($user, $scanCost);

            AnomalyOffer::where('user_id', $user->id)->delete();
            foreach ($rows as $row) {
                AnomalyOffer::create($row);
            }
        });

        return $this->getOffers($user->id);
    }

    /**
     * Whether a position may host a new anomaly: no planet or moon there and no anomaly that still
     * takes a mission slot (not removed, rewards not expired).
     */
    public function isPositionFree(Coordinate $coordinate): bool
    {
        $planet = Planet::where('galaxy', $coordinate->galaxy)
            ->where('system', $coordinate->system)
            ->where('planet', $coordinate->position)
            ->exists();
        if ($planet) {
            return false;
        }

        return !Anomaly::where('galaxy', $coordinate->galaxy)
            ->where('system', $coordinate->system)
            ->where('position', $coordinate->position)
            ->whereNull('removed_at')
            ->where('expires_at', '>', (int)Date::now()->timestamp)
            ->exists();
    }

    /**
     * Price of one more scan result or mission slot.
     *
     * @param string $kind 'scan_result' or 'mission_slot'.
     */
    public function getSlotPrice(string $kind): Resources
    {
        $price = match ($kind) {
            'scan_result' => OrionConstants::SCAN_RESULT_PRICE,
            'mission_slot' => OrionConstants::MISSION_SLOT_PRICE,
            default => throw new Exception('Unknown slot kind.'),
        };

        return new Resources($price['metal'], $price['crystal'], $price['deuterium'], 0);
    }

    /**
     * Whether one more scan result or mission slot can be bought.
     */
    public function canBuySlot(User $user, string $kind): bool
    {
        return match ($kind) {
            'scan_result' => (int)$user->orion_extra_scan_results < OrionConstants::SCAN_RESULTS_MAX_EXTRA,
            'mission_slot' => (int)$user->orion_extra_mission_slots < OrionConstants::MISSION_SLOTS_MAX - OrionConstants::MISSION_SLOTS_BASE,
            default => false,
        };
    }

    /**
     * Buy one more scan result or mission slot with resources of a planet or moon.
     *
     * The slot count is raised with a conditional update and the resources are taken with an atomic
     * update in the same transaction, so concurrent purchases cannot pass the maximum or overdraw. The planet
     * is locked before the user row, the order everywhere else.
     *
     * @param string $kind 'scan_result' or 'mission_slot'.
     * @throws Throwable When Orion is off, the maximum is reached or the resources are short.
     */
    public function buySlot(PlayerService $player, PlanetService $planet, string $kind): void
    {
        if (!$this->settingsService->orionEnabled()) {
            throw new Exception('Orion is not enabled in this universe.');
        }

        [$column, $maxExtra] = match ($kind) {
            'scan_result' => ['orion_extra_scan_results', OrionConstants::SCAN_RESULTS_MAX_EXTRA],
            'mission_slot' => ['orion_extra_mission_slots', OrionConstants::MISSION_SLOTS_MAX - OrionConstants::MISSION_SLOTS_BASE],
            default => throw new Exception('Unknown slot kind.'),
        };

        $user = $player->getUser();
        if ($planet->getPlayer()?->getId() !== $user->id) {
            throw new Exception('Slots are paid from an own planet or moon.');
        }

        $price = $this->getSlotPrice($kind);

        DB::transaction(function () use ($user, $planet, $column, $maxExtra, $price) {
            resolve(PlanetLockService::class)->lock($planet);

            $raised = User::where('id', $user->id)->where($column, '<', $maxExtra)->increment($column);
            if ($raised === 0) {
                throw new Exception(__('t_orion.slot_max_reached'));
            }

            if (!$planet->deductResourcesAtomic($price)) {
                throw new Exception(__('t_orion.slot_not_enough_resources'));
            }
        });

        // Refresh the caller's user model without marking it dirty.
        $user->setAttribute($column, (int)User::where('id', $user->id)->value($column));
        $user->syncOriginalAttribute($column);
        $planet->reloadPlanet();
    }

    /**
     * Generate the rows of the offers of one scan.
     *
     * @return array<int, array<string, mixed>>
     */
    private function generateOfferRows(PlayerService $player, PlanetService $from, int $chosenLevel, int $highestLevel, int $range, int $lithiumPerHour, bool $general, int $count): array
    {
        $userId = $player->getId();
        $levelRange = resolve(OrionBoosterService::class)->getLevelRange($userId);
        $origin = $from->getPlanetCoordinates();
        $ownerTechs = [
            'weapon' => $player->getResearchLevel('weapon_technology'),
            'shield' => $player->getResearchLevel('shielding_technology'),
            'armor' => $player->getResearchLevel('armor_technology'),
        ];
        $taken = [];
        $rows = [];

        for ($i = 0; $i < $count; $i++) {
            $coordinate = $this->pickCoordinate($origin, $range, $taken);
            if ($coordinate === null) {
                continue;
            }
            $taken[] = $coordinate->asString();

            $level = $this->generator->pickLevel($chosenLevel, $levelRange);
            [$type, $pvp] = $this->generator->pickTypeAndPvp();
            $combat = OrionConstants::OFFER_TYPES[$type]['combat'];
            $stars = $this->generator->pickStars($combat);
            $waves = $this->generator->pickWaves($combat);
            $claimCost = $this->getClaimCost($lithiumPerHour, $level, $highestLevel, $stars, $waves);
            // An offer pays resources only, ships only or both, rolled per offer by its type; a mixed one pays each
            // wave all ships or all resources, so its listed resources are those of its resource waves.
            $shipShare = $this->generator->pickShipShare($type);
            $mixed = $shipShare > 0 && $shipShare < 1;
            $shipWaves = $mixed ? $this->generator->pickShipWaves($waves) : [];
            $notResources = $mixed ? count(array_filter($shipWaves)) / $waves : $shipShare;
            // Lifeform Rescue: some waves that would pay resources pay artefacts instead.
            $artefactWaves = (OrionConstants::OFFER_TYPES[$type]['lifeform'] ?? false) && $shipShare < 1
                ? $this->generator->pickArtefactWaves($waves, $shipWaves) : [];
            if (in_array(true, $artefactWaves, true)) {
                $shipWaves = $shipWaves === [] ? array_fill(1, $waves, false) : $shipWaves;
                $notResources = (count(array_filter($shipWaves)) + count(array_filter($artefactWaves))) / $waves;
            }
            $rewards = $this->getPossibleRewards($claimCost, $waves, $type, $pvp, $general, $notResources);
            $fleets = null;
            if ($combat) {
                $fleets = $this->fleetGenerator->generate(
                    $type,
                    $level,
                    $waves,
                    $this->getShipValue($player, $claimCost, $waves, $type, $pvp),
                    $ownerTechs,
                    $mixed ? OrionConstants::MIXED_SHIP_VALUE_FACTOR : OrionConstants::SHIP_REWARD_VALUE_FACTOR
                );
                foreach ($shipWaves as $wave => $ships) {
                    $fleets[$wave]['ships'] = $ships;
                }
                foreach ($artefactWaves as $wave => $artefacts) {
                    $fleets[$wave]['artefacts'] = $artefacts;
                }
            } elseif ($shipShare > 0) {
                $fleets = $this->getDeliveryShipConvoys(
                    $waves,
                    $this->getShipValue($player, $claimCost, $waves, $type, $pvp),
                    $mixed ? OrionConstants::MIXED_SHIP_VALUE_FACTOR : OrionConstants::SHIP_REWARD_VALUE_FACTOR,
                    $mixed ? $shipWaves : array_fill(1, $waves, true)
                );
            }

            $rows[] = [
                'user_id' => $userId,
                'planet_id' => $from->getPlanetId(),
                'galaxy' => $coordinate->galaxy,
                'system' => $coordinate->system,
                'position' => $coordinate->position,
                'level' => $level,
                'highest_level' => $highestLevel,
                'type' => $type,
                'pvp' => $pvp,
                'stars' => $stars,
                'waves' => $waves,
                'wave_offsets' => $this->generator->pickWaveOffsets($waves, $combat),
                'wave_fleets' => $fleets,
                'claim_cost' => $claimCost,
                'reward_metal' => (int)$rewards->metal->get(),
                'reward_crystal' => (int)$rewards->crystal->get(),
                'reward_deuterium' => (int)$rewards->deuterium->get(),
                'ship_share' => $shipShare,
            ];
        }

        return $rows;
    }

    /**
     * The convoys of a delivery that pays ships: each ship wave is a convoy of DELIVERY_REWARD_SHIP sized so that the
     * share it pays is worth its part of the ship value, as a combat wave is; resource waves carry no ships here
     * (their convoy is set when the mission starts).
     *
     * @param array<int, bool> $shipWaves Wave => whether it pays ships, keyed from 1.
     * @return array<int, array{units: array<string, int>, weapon: int, shield: int, armor: int, ships: bool}>
     */
    private function getDeliveryShipConvoys(int $waves, float $shipValue, float $valueFactor, array $shipWaves): array
    {
        $ship = ObjectService::getUnitObjectByMachineName(OrionConstants::DELIVERY_REWARD_SHIP);
        $worth = $ship->price->resources->metal->get() * OrionConstants::REWARD_RESOURCE_WORTH['metal']
            + $ship->price->resources->crystal->get() * OrionConstants::REWARD_RESOURCE_WORTH['crystal']
            + $ship->price->resources->deuterium->get() * OrionConstants::REWARD_RESOURCE_WORTH['deuterium'];
        $perWave = (int)round($shipValue / $waves * $valueFactor / OrionConstants::SHIP_REWARD_SHARE / max(1.0, $worth));

        $fleets = [];
        for ($wave = 1; $wave <= $waves; $wave++) {
            $ships = $shipWaves[$wave] ?? false;
            $fleets[$wave] = [
                'units' => $ships ? [OrionConstants::DELIVERY_REWARD_SHIP => max(1, $perWave)] : [],
                'weapon' => 0,
                'shield' => 0,
                'armor' => 0,
                'ships' => $ships,
            ];
        }

        return $fleets;
    }

    /**
     * A free coordinate within the range of the origin's system, in the same galaxy. Systems wrap
     * around like fleet distances do.
     *
     * @param array<int, string> $taken Coordinates already used by this scan.
     */
    private function pickCoordinate(Coordinate $origin, int $range, array $taken): Coordinate|null
    {
        for ($attempt = 0; $attempt < self::COORDINATE_ATTEMPTS; $attempt++) {
            $system = $origin->system + $this->generator->pickSystemOffset($range);
            $systemCount = $this->settingsService->numberOfSystems();
            if ($this->settingsService->systemWrapAround()) {
                $system = (($system - 1) % $systemCount + $systemCount) % $systemCount + 1;
            } elseif ($system < 1 || $system > $systemCount) {
                continue;
            }
            $coordinate = new Coordinate($origin->galaxy, $system, $this->generator->pickPosition());

            if (in_array($coordinate->asString(), $taken, true)) {
                continue;
            }
            if ($this->isPositionFree($coordinate)) {
                return $coordinate;
            }
        }

        return null;
    }
}
