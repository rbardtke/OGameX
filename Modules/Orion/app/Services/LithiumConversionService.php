<?php

namespace Modules\Orion\Services;

use Exception;
use Illuminate\Support\Facades\DB;
use Modules\Orion\GameConstants\OrionConstants;
use OGame\Contracts\Lifeforms;
use OGame\Models\Enums\ResourceType;
use OGame\Models\Planet;
use OGame\Models\Resource;
use OGame\Models\Resources;
use OGame\Models\User;
use OGame\Services\PlanetService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use Throwable;
use WeakMap;

/**
 * Class LithiumConversionService.
 *
 * Converts a planet's resource into account-wide Lithium with the planet's Interstellar Anomaly
 * Scanner (Orion). Lithium belongs to the user but is settled per planet: every time a planet's
 * resources are brought up to date (PlanetService::updateResourcesUntil), the conversion of that
 * time span is settled here.
 *
 * Rules and their confidence label (docs/live-parity.md section 9):
 * - One chosen resource per planet: metal, crystal or deuterium (live). Food does not exist in OGameX.
 * - Lithium per hour at 100%: floor(15.36 × L × 1.1^L × economy speed), times the workload of
 *   0% to 100% in 10% steps (live).
 * - Each Lithium costs 3 metal, 2 crystal or 1 deuterium (live), × (1 − 0.0005 × summed Catalytic
 *   Convertor levels) (live for food, assumed for metal, crystal and deuterium).
 * - Planets only, needs the scanner at level 1 or more (live).
 * - No conversion in vacation mode (live).
 * - When the chosen resource runs out, conversion only uses what production brings in, and picks up
 *   again by itself (assumed: live only says it "stops when the stock runs out").
 * - When the Lithium storage is full, conversion switches itself off and stays off until the
 *   player switches it on again (players).
 *
 * Concurrency: settle() runs inside PlanetService::update(), which holds the planet row lock. The
 * Lithium credit then locks the user row (LithiumService), so the lock order is planet, then user.
 */
class LithiumConversionService
{
    /**
     * Tolerance when flooring converted Lithium to whole units.
     */
    private const float FLOAT_EPSILON = 1e-9;

    /**
     * The Lithium Production factor of the time span settle() was called for last, per planet that converts food: its
     * food is credited right after that, without the time span.
     *
     * @var WeakMap<PlanetService, float>|null
     */
    private static WeakMap|null $foodFactors = null;

    /**
     * LithiumConversionService constructor.
     */
    public function __construct(
        private LithiumService $lithiumService,
        private ControlCentreService $controlCentreService,
        private SettingsService $settingsService
    ) {
    }

    /**
     * Whether the planet converts Lithium right now: Orion is on, the planet (not a moon) has a
     * scanner, the conversion is switched on with a workload above 0% and the player is not in
     * vacation mode.
     */
    public function isConverting(PlanetService $planet): bool
    {
        if (!$planet->isPlanet() || $planet->getObjectLevel(OrionConstants::IAS_MACHINE_NAME) < 1) {
            return false;
        }

        if (!$planet->isLithiumConversionActive() || $planet->getLithiumConversionPercent() < 1) {
            return false;
        }

        if (!$this->settingsService->orionEnabled()) {
            return false;
        }

        $player = $planet->getPlayer();

        return $player !== null && !$player->isInVacationMode();
    }

    /**
     * Lithium per hour of this planet's scanner at its current workload.
     */
    public function getLithiumPerHour(PlanetService $planet): float
    {
        $atFullWorkload = $this->lithiumService->getLithiumPerHourAtLevel($planet->getObjectLevel(OrionConstants::IAS_MACHINE_NAME));

        return $atFullWorkload * $planet->getLithiumConversionPercent() / OrionConstants::CONVERSION_MAX_PERCENT_STEP;
    }

    /**
     * Lithium per hour this planet's scanner credits: getLithiumPerHour() × an active Lithium Production item. The
     * extra Lithium costs no resources (live), so the drain stays at getLithiumPerHour().
     */
    public function getCreditedLithiumPerHour(PlanetService $planet): float
    {
        $player = $planet->getPlayer();
        $factor = $player === null ? 1.0 : resolve(OrionBoosterService::class)->getLithiumProductionFactor($player->getId());

        return $this->getLithiumPerHour($planet) * $factor;
    }

    /**
     * Resource needed per Lithium: 3 metal, 2 crystal or 1 deuterium, cut by the Catalytic Convertor.
     *
     * @param float $feeFactor From ControlCentreService::getConversionFeeFactor().
     */
    public function getCostPerLithium(ResourceType $resource, float $feeFactor): float
    {
        return OrionConstants::CONVERSION_COST_PER_LITHIUM[$resource->value] * $feeFactor;
    }

    /**
     * Resource this planet's scanner drains per hour at its current workload (0 when it does not
     * convert).
     */
    public function getResourceDrainPerHour(PlanetService $planet): float
    {
        if (!$this->isConverting($planet) || $planet->isLithiumConversionFood()) {
            return 0;
        }

        $player = $planet->getPlayer();
        if ($player === null) {
            return 0;
        }

        $feeFactor = $this->controlCentreService->getConversionFeeFactor($player->getId());

        return $this->getLithiumPerHour($planet) * $this->getCostPerLithium($planet->getLithiumConversionResource(), $feeFactor);
    }

    /**
     * Food this planet's scanner converts per hour at its current workload: 100 food per Lithium, cut by the
     * Catalytic Convertor (live). 0 when it does not convert food.
     *
     * @param PlanetService $planet
     * @return float
     */
    public function getFoodDrainPerHour(PlanetService $planet): float
    {
        if (!$planet->isLithiumConversionFood() || !$this->isConverting($planet)) {
            return 0.0;
        }

        $player = $planet->getPlayer();
        if ($player === null) {
            return 0.0;
        }

        $feeFactor = $this->controlCentreService->getConversionFeeFactor($player->getId());

        return $this->getLithiumPerHour($planet) * OrionConstants::CONVERSION_COST_PER_LITHIUM[OrionConstants::CONVERSION_FOOD] * $feeFactor;
    }

    /**
     * Credit the Lithium for food a planet converted (see Lifeforms::settlePopulation()). When the Lithium
     * storage fills up, the food that did not fit goes back to the planet and the conversion switches off.
     *
     * The caller must hold the planet row lock and save the planet afterwards.
     *
     * @param PlanetService $planet
     * @param float $converted Food converted.
     * @return void
     * @throws Exception
     */
    public function creditFoodConversion(PlanetService $planet, float $converted): void
    {
        if ($converted <= 0) {
            return;
        }

        $player = $planet->getPlayer();
        if ($player === null) {
            return;
        }
        $user = $player->getUser();

        $feeFactor = $this->controlCentreService->getConversionFeeFactor($user->id);
        $foodPerLithium = OrionConstants::CONVERSION_COST_PER_LITHIUM[OrionConstants::CONVERSION_FOOD] * $feeFactor;
        // A Lithium Production item multiplies the Lithium; the food it costs stays the same (live).
        $factor = self::$foodFactors[$planet] ?? resolve(OrionBoosterService::class)->getLithiumProductionFactor($user->id);
        $lithium = ($foodPerLithium > 0 ? $converted / $foodPerLithium : 0.0) * $factor;

        $capacity = $this->lithiumService->getStorageCapacity($user->id);
        $remainder = $planet->getLithiumConversionRemainder();
        $total = $remainder + $lithium;
        $toCredit = (int)floor($total + self::FLOAT_EPSILON);
        $credited = $toCredit > 0 ? $this->lithiumService->credit($user, $toCredit, $capacity) : 0;

        if ($credited < $toCredit) {
            $usedShare = $lithium > 0 ? max(0.0, min(1.0, ($credited - $remainder) / $lithium)) : 0.0;
            resolve(Lifeforms::class)->refundFood($planet, $converted * (1 - $usedShare));
            $planet->setLithiumConversionActive(false, false);
            $planet->setLithiumConversionRemainder(0);
        } else {
            $planet->setLithiumConversionRemainder(max(0.0, $total - $toCredit));
        }
    }

    /**
     * Let a planet's scanner convert lifeform food (see configure()).
     *
     * @param PlanetService $planet
     * @param int $percent
     * @param bool $active
     * @return void
     * @throws Throwable
     */
    public function configureFood(PlanetService $planet, int $percent, bool $active): void
    {
        $planet->update();

        DB::transaction(function () use ($planet, $percent, $active) {
            Planet::where('id', $planet->getPlanetId())->lockForUpdate()->first();
            $planet->reloadPlanet();
            $planet->setLithiumConversionFood($percent, $active);
        });
    }

    /**
     * Change the Lithium conversion of a planet. The time up to now is settled with the old settings
     * first, then the new ones are written under the planet row lock.
     *
     * @param PlanetService $planet
     * @param ResourceType $resource
     * @param int $percent Workload 0 to 10 (0% to 100% in 10% steps).
     * @param bool $active
     * @return void
     * @throws Throwable
     */
    public function configure(PlanetService $planet, ResourceType $resource, int $percent, bool $active): void
    {
        $planet->update();

        DB::transaction(function () use ($planet, $resource, $percent, $active) {
            Planet::where('id', $planet->getPlanetId())->lockForUpdate()->first();
            $planet->reloadPlanet();
            $planet->setLithiumConversion($resource, $percent, $active);
        });
    }

    /**
     * Whether settleAllPlanets() is switched off (dev fast-forward runs only, see OrionRun): settling runs a full
     * planet update, which at a moved clock would credit production and finish queues early.
     */
    private static bool $settlingSuspended = false;

    public static function suspendSettling(bool $suspended): void
    {
        self::$settlingSuspended = $suspended;
    }

    /**
     * Settle the conversion of every planet of a player that has a scanner, so the account's Lithium
     * is up to date (e.g. before showing or spending it). Conversion is otherwise settled lazily,
     * whenever a planet is updated.
     *
     * @param PlayerService $player
     * @return void
     * @throws Throwable
     */
    public function settleAllPlanets(PlayerService $player): void
    {
        if (self::$settlingSuspended) {
            return;
        }

        foreach ($player->planets->allPlanets() as $planet) {
            if ($planet->getObjectLevel(OrionConstants::IAS_MACHINE_NAME) > 0) {
                $planet->update();
            }
        }
    }

    /**
     * Settle the conversion of a time span on a planet.
     *
     * Replaces the change of the converted resource in $add_resources (computed by the caller from
     * production and storage) with production minus conversion, credits the Lithium to the player and
     * keeps the fraction of a Lithium not yet credited on the planet. Does nothing when the planet
     * does not convert.
     *
     * The caller must hold the planet row lock and save the planet afterwards.
     *
     * @param float $hours Length of the time span in hours.
     * @param Resources $add_resources Resource change of the time span; changed in place.
     *
     * @throws Exception
     */
    public function settle(PlanetService $planet, float $hours, Resources $add_resources): void
    {
        if ($hours <= 0 || !$this->isConverting($planet)) {
            return;
        }

        $player = $planet->getPlayer();
        if ($player === null) {
            return;
        }
        $user = $player->getUser();

        // A Lithium Production item counts for the time it ran, not for the whole span.
        $from = (int)$planet->getUpdatedAt()->timestamp;
        $spans = resolve(LithiumProductionSpans::class)->split($user->id, $from, $from + (int)round($hours * 3600));

        // Food conversion is settled with the lifeform population (LifeformPopulationService), evenly over the span.
        if ($planet->isLithiumConversionFood()) {
            $boosted = array_sum(array_map(fn (array $span): float => $span['hours'] * $span['factor'], $spans));
            self::$foodFactors ??= new WeakMap();
            self::$foodFactors[$planet] = $boosted / $hours;

            return;
        }

        // A full storage switches the conversion off until the player switches it on again.
        $capacity = $this->lithiumService->getStorageCapacity($user->id);
        $balance = (int)User::where('id', $user->id)->value('lithium');
        if ($balance >= $capacity) {
            $planet->setLithiumConversionActive(false, false);
            $planet->setLithiumConversionRemainder(0);

            return;
        }

        $resource = $planet->getLithiumConversionResource();
        $feeFactor = $this->controlCentreService->getConversionFeeFactor($user->id);
        $lithiumPerHour = $this->getLithiumPerHour($planet);
        $drainPerHour = $lithiumPerHour * $this->getCostPerLithium($resource, $feeFactor);

        $stock = $this->getStock($planet, $resource);
        // A Catalytic Convertor cut of 100% makes the conversion free: production is untouched.
        $stockAfter = $drainPerHour > 0 ? $stock : $stock + $add_resources->{$resource->value}->get();
        $lithium = 0.0;
        $parts = [];
        foreach ($spans as $span) {
            if ($drainPerHour > 0) {
                [$stockAfter, $converted] = $this->simulate(
                    $stockAfter,
                    $this->getStorage($planet, $resource),
                    $this->getProductionPerHour($planet, $resource),
                    $drainPerHour,
                    $span['hours']
                );
                // Lithium made in this span: what the converted resource pays for.
                $made = $converted / $this->getCostPerLithium($resource, $feeFactor);
            } else {
                $converted = 0.0;
                $made = $lithiumPerHour * $span['hours'];
            }
            // A Lithium Production item multiplies the Lithium; the resources it costs stay the same (live).
            $made *= $span['factor'];
            $lithium += $made;
            $parts[] = ['converted' => $converted, 'lithium' => $made];
        }

        $remainder = $planet->getLithiumConversionRemainder();
        $total = $remainder + $lithium;
        // The epsilon keeps float noise (e.g. 99.9999999) from losing a whole Lithium.
        $toCredit = (int)floor($total + self::FLOAT_EPSILON);

        $credited = $toCredit > 0 ? $this->lithiumService->credit($user, $toCredit, $capacity) : 0;

        if ($credited < $toCredit) {
            // The storage filled up during this span: only the Lithium that fitted was converted.
            // The resource for the rest stays on the planet and the conversion switches off.
            $room = max(0.0, $credited - $remainder);
            foreach ($parts as $part) {
                $usedShare = $part['lithium'] > 0 ? min(1.0, $room / $part['lithium']) : 0.0;
                $room -= $part['lithium'] * $usedShare;
                $stockAfter += $part['converted'] * (1 - $usedShare);
            }
            $planet->setLithiumConversionActive(false, false);
            $planet->setLithiumConversionRemainder(0);
        } else {
            $planet->setLithiumConversionRemainder(max(0.0, $total - $toCredit));
        }

        $add_resources->{$resource->value} = new Resource($stockAfter - $stock);
    }

    /**
     * Simulate a resource stock over a time span with production and conversion.
     *
     * Follows the storage rule of PlanetService::updateResourcesUntil: production only runs while the
     * stock is below the storage capacity. Above the capacity the conversion alone lowers the stock.
     * When the stock is empty, conversion is limited to what production brings in.
     *
     * @param float $stock Stock at the start.
     * @param float $storage Storage capacity.
     * @param float $productionPerHour Production per hour (may be negative for deuterium).
     * @param float $drainPerHour Conversion per hour (> 0).
     * @param float $hours Length of the time span.
     * @return array{0: float, 1: float} Stock at the end, and the amount converted.
     */
    public function simulate(float $stock, float $storage, float $productionPerHour, float $drainPerHour, float $hours): array
    {
        $converted = 0.0;
        $remaining = $hours;

        // Above the storage capacity production is off: only the conversion lowers the stock.
        if ($stock > $storage) {
            $hoursToStorage = ($stock - $storage) / $drainPerHour;
            if ($remaining <= $hoursToStorage) {
                return [$stock - $drainPerHour * $remaining, $drainPerHour * $remaining];
            }

            $converted += $stock - $storage;
            $stock = $storage;
            $remaining -= $hoursToStorage;
        }

        $net = $productionPerHour - $drainPerHour;
        if ($net >= 0) {
            // Production covers the conversion: the stock grows up to the storage capacity.
            $converted += $drainPerHour * $remaining;
            $stock = min(max($stock, $storage), $stock + $net * $remaining);

            return [$stock, $converted];
        }

        // The conversion outruns production: the stock falls until it is empty.
        $hoursToEmpty = $stock / -$net;
        if ($remaining <= $hoursToEmpty) {
            return [$stock + $net * $remaining, $converted + $drainPerHour * $remaining];
        }

        $converted += $drainPerHour * $hoursToEmpty + max(0.0, $productionPerHour) * ($remaining - $hoursToEmpty);

        return [0.0, $converted];
    }

    private function getStock(PlanetService $planet, ResourceType $resource): float
    {
        return match ($resource) {
            ResourceType::Metal => $planet->metal()->get(),
            ResourceType::Crystal => $planet->crystal()->get(),
            ResourceType::Deuterium => $planet->deuterium()->get(),
        };
    }

    private function getStorage(PlanetService $planet, ResourceType $resource): float
    {
        return match ($resource) {
            ResourceType::Metal => $planet->metalStorage()->get(),
            ResourceType::Crystal => $planet->crystalStorage()->get(),
            ResourceType::Deuterium => $planet->deuteriumStorage()->get(),
        };
    }

    private function getProductionPerHour(PlanetService $planet, ResourceType $resource): float
    {
        return match ($resource) {
            ResourceType::Metal => $planet->getMetalProductionPerHour(),
            ResourceType::Crystal => $planet->getCrystalProductionPerHour(),
            ResourceType::Deuterium => $planet->getDeuteriumProductionPerHour(),
        };
    }
}
