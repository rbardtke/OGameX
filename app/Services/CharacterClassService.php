<?php

namespace OGame\Services;

use Exception;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\CharacterClass;
use OGame\Enums\DarkMatterTransactionType;
use OGame\Factories\PlayerServiceFactory;
use OGame\Models\FleetMission;
use OGame\Models\Planet;
use OGame\Models\User;
use RuntimeException;

/**
 * Class CharacterClassService.
 *
 * Primary service for all Character Class operations.
 *
 * @package OGame\Services
 */
class CharacterClassService
{
    /**
     * Usable crawlers per mine level (metal + crystal + deuterium mine levels). Confidence: wiki.
     */
    public const CRAWLERS_PER_MINE_LEVEL = 8;

    /**
     * Collector: crawler bonus +50%. Confidence: wiki.
     */
    public const COLLECTOR_CRAWLER_BONUS = 0.5;

    /**
     * Collector with Geologist: 10% more usable crawlers. Confidence: wiki; the class enhancement scaling of it is
     * unverified.
     */
    public const COLLECTOR_GEOLOGIST_CRAWLER_BONUS = 0.1;

    /**
     * Discoverer: extra expedition slots. Confidence: wiki.
     */
    public const DISCOVERER_EXPEDITION_SLOTS = 2;

    /**
     * General: extra weapon, shield and armour levels in combat. Confidence: sim. With the class enhancement
     * floor(2 * (1 + enhancement)) levels are assumed (the probable game rule; unverified).
     */
    public const GENERAL_COMBAT_RESEARCH_LEVELS = 2;

    /**
     * CharacterClassService constructor.
     *
     * @param DarkMatterService $darkMatterService
     * @param SettingsService $settingsService
     */
    public function __construct(
        private DarkMatterService $darkMatterService,
        private SettingsService $settingsService
    ) {
    }

    /**
     * Check if user has a character class selected.
     *
     * @param User $user
     * @return bool
     */
    public function hasCharacterClass(User $user): bool
    {
        return $user->character_class !== null;
    }

    /**
     * Get the user's character class.
     *
     * @param User $user
     * @return CharacterClass|null
     */
    public function getCharacterClass(User $user): CharacterClass|null
    {
        if ($user->character_class === null) {
            return null;
        }

        return CharacterClass::tryFrom($user->character_class);
    }

    /**
     * Check if user is a Collector.
     *
     * @param User $user
     * @return bool
     */
    public function isCollector(User $user): bool
    {
        return $user->character_class === CharacterClass::COLLECTOR->value;
    }

    /**
     * Check if user is a General.
     *
     * @param User $user
     * @return bool
     */
    public function isGeneral(User $user): bool
    {
        return $user->character_class === CharacterClass::GENERAL->value;
    }

    /**
     * Check if user is a Discoverer.
     *
     * @param User $user
     * @return bool
     */
    public function isDiscoverer(User $user): bool
    {
        return $user->character_class === CharacterClass::DISCOVERER->value;
    }

    /**
     * Get the cost to change/select a character class.
     *
     * @param User $user
     * @return int Dark Matter cost (0 if free selection available)
     */
    public function getChangeCost(User $user): int
    {
        // TODO: Refactor this to use a dark matter add/subtract feature in developer shortcuts instead of bypassing the cost flow
        // This would reduce complexity by removing the special case handling for dev_free_class_changes
        // Check developer setting for free class changes
        $freeClassChanges = $this->settingsService->get('dev_free_class_changes', '0');
        if ($freeClassChanges !== '0') {
            return 0;
        }

        // First selection is free
        if (!$user->character_class_free_used) {
            return 0;
        }

        return 500000;
    }

    /**
     * Check if user can afford to change class.
     *
     * @param User $user
     * @param CharacterClass $newClass
     * @return bool
     */
    public function canChangeClass(User $user, CharacterClass $newClass): bool
    {
        $cost = $this->getChangeCost($user);

        if ($cost === 0) {
            return true;
        }

        return $this->darkMatterService->canAfford($user, $cost);
    }

    /**
     * Select or change character class.
     *
     * @param User $user
     * @param CharacterClass $newClass
     * @return void
     * @throws Exception
     */
    public function selectClass(User $user, CharacterClass $newClass): void
    {
        DB::transaction(function () use ($user, $newClass): void {
            // The planets are locked before the player, as everywhere else. The checks need what the player has now:
            // another request may have changed the class or spent the Dark Matter.
            $this->settlePlanets($user->id);
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $cost = $this->getChangeCost($lockedUser);

            // Check if user can afford the change
            if ($cost > 0 && !$this->darkMatterService->canAfford($lockedUser, $cost)) {
                throw new Exception('Not enough Dark Matter to change class');
            }

            // Check if trying to select the same class
            if ($lockedUser->character_class === $newClass->value) {
                throw new Exception('This class is already selected');
            }

            // Check if user has active fleet missions
            if ($this->hasActiveFleetMissions($lockedUser)) {
                throw new Exception('Cannot change character class while fleet missions are active. Please wait for all fleets to return.');
            }

            // Deduct Dark Matter if not free
            if ($cost > 0) {
                $this->darkMatterService->debit(
                    $lockedUser,
                    $cost,
                    DarkMatterTransactionType::PLAYER_CLASS->value,
                    'Changed character class to ' . $newClass->getName()
                );
            }

            // Update user's character class
            $lockedUser->character_class = $newClass->value;
            $lockedUser->character_class_free_used = true;
            $lockedUser->character_class_changed_at = now();
            $lockedUser->save();

            // Reset crawler overload if switching away from Collector
            // Non-Collector classes can only use up to 100% (value 10)
            if ($newClass !== CharacterClass::COLLECTOR) {
                $this->resetCrawlerOverload($lockedUser);
            }
            $this->refreshProduction($lockedUser);
        });
        $user->refresh();
    }

    /**
     * Lock all planets and moons of a player and bring them up to now with the present class. Call inside the
     * transaction that changes the class, before the player is locked.
     */
    public function settlePlanets(int $userId): void
    {
        Planet::where('user_id', $userId)->orderBy('id')->lockForUpdate()->get(['id']);
        foreach (resolve(PlayerServiceFactory::class)->make($userId, true)->planets->all() as $planet) {
            $planet->update();
        }
    }

    /**
     * Let all planets and moons of a player produce with the new class, once the change is committed.
     */
    private function refreshProduction(User $user): void
    {
        resolve(AllianceClassService::class)->refreshMemberProduction([$user->id], (int)Date::now()->timestamp);
    }

    /**
     * Change to a class with a class item: no Dark Matter is paid and the free first selection is kept. The caller
     * settled the planets (settlePlanets()) and locked the player.
     *
     * @throws RuntimeException When the class is already active or fleets are on their way.
     */
    public function selectClassByItem(User $user, CharacterClass $newClass): void
    {
        if ($user->character_class === $newClass->value) {
            throw new RuntimeException(__('t_items.activation.error_class_active'));
        }
        if ($this->hasActiveFleetMissions($user)) {
            throw new RuntimeException(__('t_items.activation.error_class_fleets'));
        }
        $user->character_class = $newClass->value;
        $user->character_class_changed_at = now();
        $user->save();
        if ($newClass !== CharacterClass::COLLECTOR) {
            $this->resetCrawlerOverload($user);
        }
        $this->refreshProduction($user);
    }

    /**
     * Deselect/deactivate character class.
     *
     * @param User $user
     * @return void
     * @throws Exception
     */
    public function deselectClass(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->settlePlanets($user->id);
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($lockedUser->character_class === null) {
                throw new Exception('No character class selected');
            }

            // Check if user has active fleet missions
            if ($this->hasActiveFleetMissions($lockedUser)) {
                throw new Exception('Cannot deactivate character class while fleet missions are active. Please wait for all fleets to return.');
            }

            $lockedUser->character_class = null;
            $lockedUser->character_class_changed_at = now();
            $lockedUser->save();

            // Reset crawler overload when deactivating class
            $this->resetCrawlerOverload($lockedUser);
            $this->refreshProduction($lockedUser);
        });
        $user->refresh();
    }

    /**
     * Check if user has any active (unprocessed) fleet missions.
     *
     * @param User $user
     * @return bool
     */
    private function hasActiveFleetMissions(User $user): bool
    {
        return FleetMission::where('user_id', $user->id)
            ->where('processed', 0)
            ->exists();
    }

    /**
     * Get mine production bonus (Collector only).
     * Returns multiplier (e.g., 1.25 for +25%).
     *
     * Class enhancement: every class bonus is multiplied by (1 + enhancement), the player's slot-18 lifeform
     * research total (Lifeforms::getClassEnhancement()); 0 without lifeforms.
     *
     * @param User $user
     * @param float $enhancement
     * @return float
     */
    public function getMineProductionBonus(User $user, float $enhancement = 0.0): float
    {
        if ($this->isCollector($user)) {
            return 1 + $this->settingsService->minerBonusResourceProduction() * (1 + $enhancement);
        }

        return 1.0;
    }

    /**
     * Get energy production bonus (Collector only).
     * Returns multiplier (e.g., 1.10 for +10%).
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return float
     */
    public function getEnergyProductionBonus(User $user, float $enhancement = 0.0): float
    {
        if ($this->isCollector($user)) {
            return 1 + $this->settingsService->minerBonusEnergy() * (1 + $enhancement);
        }

        return 1.0;
    }

    /**
     * Get transporter speed bonus (Collector only).
     * Returns multiplier (e.g., 2.0 for +100%).
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return float
     */
    public function getTransporterSpeedBonus(User $user, float $enhancement = 0.0): float
    {
        if ($this->isCollector($user)) {
            return 1 + $this->settingsService->minerBonusFasterTradingShips() * (1 + $enhancement);
        }

        return 1.0;
    }

    /**
     * Get transporter cargo bonus (Collector only).
     * Returns multiplier (e.g., 1.25 for +25%).
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return float
     */
    public function getTransporterCargoBonus(User $user, float $enhancement = 0.0): float
    {
        if ($this->isCollector($user)) {
            return 1 + $this->settingsService->minerBonusIncreasedCargoCapacityForTradingShips() * (1 + $enhancement);
        }

        return 1.0;
    }

    /**
     * Get crawler bonus multiplier (Collector only).
     * Returns multiplier (e.g., 1.5 for +50%).
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return float
     */
    public function getCrawlerBonusMultiplier(User $user, float $enhancement = 0.0): float
    {
        if ($this->isCollector($user)) {
            return 1 + self::COLLECTOR_CRAWLER_BONUS * (1 + $enhancement);
        }

        return 1.0;
    }

    /**
     * Usable crawlers per mine level: 8, for a Collector with Geologist 8 * (1 + 10% * (1 + enhancement)).
     * Confidence: wiki (8 per level checked on a live account); the Collector part unverified.
     *
     * @param User $user
     * @param bool $has_geologist
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return float
     */
    public function getCrawlersPerMineLevel(User $user, bool $has_geologist, float $enhancement = 0.0): float
    {
        if ($this->isCollector($user) && $has_geologist) {
            return self::CRAWLERS_PER_MINE_LEVEL * (1 + self::COLLECTOR_GEOLOGIST_CRAWLER_BONUS * (1 + $enhancement));
        }

        return self::CRAWLERS_PER_MINE_LEVEL;
    }

    /**
     * Get maximum crawler overload percentage (Collector only).
     * Returns max percentage (e.g., 150 for 150%).
     *
     * @param User $user
     * @return int
     */
    public function getMaxCrawlerOverload(User $user): int
    {
        if ($this->isCollector($user)) {
            return 150; // Can overload up to 150%
        }

        return 100; // Normal max is 100%
    }

    /**
     * Reset crawler overload on all user's planets to max 100%.
     * Called when switching away from Collector class.
     *
     * @param User $user
     * @return void
     */
    private function resetCrawlerOverload(User $user): void
    {
        // Get all planets for this user using direct query
        $planets = Planet::where('user_id', $user->id)->get();

        foreach ($planets as $planet) {
            // If crawler percentage is above 10 (100%), reset to 10
            if ($planet->crawler_percent > 10) {
                $planet->crawler_percent = 10;
                $planet->save();
            }
        }
    }

    /**
     * Get combat ship speed bonus (General only).
     * Returns multiplier (e.g., 2.0 for +100%).
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return float
     */
    public function getCombatShipSpeedBonus(User $user, float $enhancement = 0.0): float
    {
        if ($this->isGeneral($user)) {
            return 1 + $this->settingsService->warriorBonusFasterCombatShips() * (1 + $enhancement);
        }

        return 1.0;
    }

    /**
     * Get recycler speed bonus (General only).
     * Returns multiplier (e.g., 2.0 for +100%).
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return float
     */
    public function getRecyclerSpeedBonus(User $user, float $enhancement = 0.0): float
    {
        if ($this->isGeneral($user)) {
            return 1 + $this->settingsService->warriorBonusFasterRecyclers() * (1 + $enhancement);
        }

        return 1.0;
    }

    /**
     * Largest fuel consumption cut in percent (live OGame: class and lifeform cuts together stop at 90%;
     * confidence: sim, from calculator readings not checked on the dispatch page).
     */
    public const int MAX_FUEL_CONSUMPTION_REDUCTION_PERCENT = 90;

    /**
     * Get the fuel consumption cut in percent (General only): the universe setting in whole percent, times
     * (1 + class enhancement). It is applied per ship, see FuelPropertyService.
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return float Percentage (e.g. 50 for -50%)
     */
    public function getFuelConsumptionReductionPercent(User $user, float $enhancement = 0.0): float
    {
        if (!$this->isGeneral($user)) {
            return 0.0;
        }

        $percent = round($this->settingsService->generalFuelConsumptionReduction() * 100) * (1 + $enhancement);

        return max(0.0, min($percent, (float)self::MAX_FUEL_CONSUMPTION_REDUCTION_PERCENT));
    }

    /**
     * Get recycler and pathfinder cargo bonus (General only).
     * Returns multiplier (e.g., 1.20 for +20%).
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return float
     */
    public function getRecyclerPathfinderCargoBonus(User $user, float $enhancement = 0.0): float
    {
        if ($this->isGeneral($user)) {
            return 1 + $this->settingsService->warriorBonusRecyclerCargoCapacity() * (1 + $enhancement);
        }

        return 1.0;
    }

    /**
     * Get additional combat research levels (General only): floor(2 * (1 + enhancement)), e.g. 3 from +50%.
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return int
     */
    public function getAdditionalCombatResearchLevels(User $user, float $enhancement = 0.0): int
    {
        if ($this->isGeneral($user)) {
            // A tiny tolerance so that an exact whole number (e.g. +50%) is not floored to one below.
            return (int)floor(self::GENERAL_COMBAT_RESEARCH_LEVELS * (1 + $enhancement) + 1e-9);
        }

        return 0;
    }

    /**
     * Get additional fleet slots (General only).
     *
     * @param User $user
     * @return int
     */
    public function getAdditionalFleetSlots(User $user): int
    {
        if ($this->isGeneral($user)) {
            return 2;
        }

        return 0;
    }

    /**
     * Get additional moon fields (General only).
     *
     * @param User $user
     * @return int
     */
    public function getAdditionalMoonFields(User $user): int
    {
        if ($this->isGeneral($user)) {
            return 5;
        }

        return 0;
    }

    /**
     * Check if user has detailed fleet speed settings (General only).
     *
     * @param User $user
     * @return bool
     */
    public function hasDetailedFleetSpeedSettings(User $user): bool
    {
        return $this->isGeneral($user);
    }

    /**
     * Get the share of the whole debris field that one side's Reapers harvest directly after a
     * battle (serverData combatDebrisFieldLimit, default 0.25). Each side is capped separately.
     *
     * Note: only the General can build Reapers, but the harvest works for every class that has
     * Reapers in its fleet. Whether the live game gates the harvest to the General is not settled
     * (needs an in-game check), so it stays available to all classes.
     *
     * @param User $user
     * @return float Share as decimal (e.g. 0.25 for 25%)
     */
    public function getReaperDebrisCollectionPercentage(User $user): float
    {
        return $this->settingsService->combatDebrisFieldLimit();
    }

    /**
     * Get research time multiplier (Discoverer only).
     * Returns multiplier (e.g., 0.75 for -25%).
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()). Confidence: serverData base.
     * @return float
     */
    public function getResearchTimeMultiplier(User $user, float $enhancement = 0.0): float
    {
        if ($this->isDiscoverer($user)) {
            return 1 - $this->settingsService->explorerBonusIncreasedResearchSpeed() * (1 + $enhancement);
        }

        return 1.0;
    }

    /**
     * Get the class factor on expedition resource and ship finds.
     *
     * Every class gets the economy speed (since OGame 13.1.0; before, only the Discoverer did).
     * The Discoverer additionally gets × (1 + explorerBonusIncreasedExpeditionOutcome), 1.5 by default.
     *
     * With the class enhancement the whole Discoverer factor is multiplied by (1 + enhancement): the live
     * bonuses page shows the Discoverer's expedition bonus as base * (1 + enhancement) (1,200% -> 1,629.66% at
     * +35.8%). Confidence: derived from the live bonuses page; that finds scale with it is 3rd-party.
     *
     * @param User $user
     * @param float $universeEconomicSpeed
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return float
     */
    public function getExpeditionResourceMultiplier(User $user, float $universeEconomicSpeed, float $enhancement = 0.0): float
    {
        if ($this->isDiscoverer($user)) {
            return (1 + $this->settingsService->explorerBonusIncreasedExpeditionOutcome()) * $universeEconomicSpeed * (1 + $enhancement);
        }

        return $universeEconomicSpeed;
    }

    /**
     * Get planet size bonus on colonization (Discoverer only).
     * Returns multiplier (e.g., 1.10 for +10% = 21% more fields).
     *
     * @param User $user
     * @return float
     */
    public function getPlanetSizeBonus(User $user): float
    {
        if ($this->isDiscoverer($user)) {
            return 1.10; // +10% planet size
        }

        return 1.0;
    }

    /**
     * Get additional expeditions (Discoverer only).
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getExpeditionSlotsBonus()).
     * @return int
     */
    public function getAdditionalExpeditions(User $user, float $enhancement = 0.0): int
    {
        if ($this->isDiscoverer($user)) {
            return $this->getExpeditionSlotsBonus($user, $enhancement);
        }

        return 0;
    }

    /**
     * Get expedition enemy chance multiplier (Discoverer only).
     * Returns multiplier (e.g., 0.5 for -50%).
     *
     * @param User $user
     * @return float
     */
    public function getExpeditionEnemyChanceMultiplier(User $user): float
    {
        if ($this->isDiscoverer($user)) {
            return 0.5; // -50% chance
        }

        return 1.0;
    }

    /**
     * Get phalanx range bonus (Discoverer only).
     * Returns multiplier (e.g., 1.20 for +20%).
     *
     * @param User $user
     * @return float
     */
    public function getPhalanxRangeBonus(User $user): float
    {
        if ($this->isDiscoverer($user)) {
            return 1.20; // +20%
        }

        return 1.0;
    }

    /**
     * Get expedition slots bonus (Discoverer only).
     * Returns the number of additional expedition slots.
     *
     * With the class enhancement: trunc(2 * (1 + enhancement)), e.g. 3 from +50%. Confidence: live bonuses page
     * ("More Expeditions: base 2, increased 2" at +35.8%).
     *
     * @param User $user
     * @param float $enhancement Class enhancement (see getMineProductionBonus()).
     * @return int
     */
    public function getExpeditionSlotsBonus(User $user, float $enhancement = 0.0): int
    {
        if ($this->isDiscoverer($user)) {
            // A tiny tolerance so that an exact whole number (e.g. +50%) is not truncated to one below.
            return (int)floor(self::DISCOVERER_EXPEDITION_SLOTS * (1 + $enhancement) + 1e-9);
        }

        return 0;
    }

    /**
     * Get inactive player loot percentage (Discoverer only).
     * Returns percentage (e.g., 0.75 for 75%).
     *
     * @param User $user The attacker.
     * @param bool $defenderInactive Whether the defender is an inactive player.
     * @return float
     */
    public function getInactiveLootPercentage(User $user, bool $defenderInactive): float
    {
        // Discoverer: 75% loot from inactive players only.
        if ($defenderInactive && $this->isDiscoverer($user)) {
            return 0.75; // 75% loot
        }

        return 0.5; // Default 50%
    }

    /**
     * Get speedup discount percentage for a specific type.
     *
     * @param User $user
     * @param string $type 'building', 'research', or 'shipyard'
     * @return float Discount multiplier (e.g., 0.9 for 10% discount)
     */
    public function getSpeedupDiscount(User $user, string $type): float
    {
        return match ($type) {
            'building' => $this->isCollector($user) ? 0.9 : 1.0,
            'research' => $this->isDiscoverer($user) ? 0.9 : 1.0,
            'shipyard' => $this->isGeneral($user) ? 0.9 : 1.0,
            default => 1.0,
        };
    }

    /**
     * Check if expedition debris fields are visible (Discoverer only).
     *
     * @param User $user
     * @return bool
     */
    public function hasExpeditionDebrisFieldsVisible(User $user): bool
    {
        return $this->isDiscoverer($user);
    }
}
