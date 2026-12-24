<?php

namespace OGame\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Contracts\Lifeforms;
use OGame\Enums\CharacterClass;
use OGame\Enums\LifeformQueueKind;
use OGame\Models\BuildingQueue;
use OGame\Models\ItemActivation;
use OGame\Models\ResearchQueue;
use OGame\Models\Resources;
use OGame\Models\UnitQueue;
use OGame\Models\User;
use RuntimeException;

/**
 * Activating items from the inventory, and the lasting effects of activated items.
 *
 * Live: items act on the planet or moon they are activated on (boosters, fields, packages, time reductions) or on the
 * account (slots, expedition booster, Orion items, class items). Activating the same item (any duration) while it runs
 * extends it.
 * Assumed: another item of the same kind (e.g. a Gold Metal Booster while a Silver one runs) is refused until the first
 * ends; a booster's percentage joins the other production bonuses (additive).
 * Not built (refused with a message): M.O.O.N.S., the Expedition Computer, alliance class items, lifeform
 * experience and Robotics Factory+.
 */
class ItemActivationService
{
    /**
     * Activations by user id. The service is a scoped binding, so this lives for one request or queued job.
     *
     * @var array<int, array<int, ItemActivation>>
     */
    private array $cache = [];

    /** Categories that last for the item's duration, by kind. */
    private const array TIMED = ['production_booster', 'energy_booster', 'expedition_slots', 'fleet_slots', 'expedition_resource_booster', 'expedition_turbo'];

    /** Categories activated on the account rather than the planet or moon. */
    private const array ACCOUNT = ['expedition_slots', 'fleet_slots', 'expedition_resource_booster', 'expedition_turbo'];

    /** Categories without an effect here: they cannot be activated, so they are not sold either. */
    private const array NOT_BUILT = ['moons', 'expedition_computer', 'alliance_class', 'lifeform_experience', 'robotics_factory_plus'];

    /**
     * The queues that only exist with lifeforms.
     */
    private const array LIFEFORM_QUEUES = ['lifeform_building', 'lifeform_research', 'mecha_shipyard'];

    public function __construct(
        private ItemService $itemService,
        private HalvingService $halvingService,
        private CharacterClassService $characterClassService,
    ) {
    }

    /**
     * Activate one item from the player's inventory on a planet or moon. Nothing is used up when the item cannot act.
     *
     * @return string The message to show.
     */
    public function activate(PlayerService $player, PlanetService $body, string $ref): string
    {
        if (!$this->itemService->exists($ref)) {
            throw new RuntimeException(__('t_items.activation.error_unknown'));
        }
        $reason = $this->refusal($ref, $body);
        if ($reason !== null) {
            throw new RuntimeException($reason);
        }

        $message = DB::transaction(function () use ($player, $body, $ref): string {
            $this->lockBodies($player, $body, $ref);
            // Before the item row, as when an item is bought and activated.
            User::query()->whereKey($player->getId())->lockForUpdate()->firstOrFail();
            $body->updateResources();

            if (!$this->itemService->takeOne($player->getId(), $ref)) {
                throw new RuntimeException(__('t_items.activation.error_none'));
            }
            $message = $this->apply($player, $body, $ref);

            return $message;
        });
        $this->cache = [];
        if (in_array(ItemService::types()[ItemService::items()[$ref]['type']]['category'], ['production_booster', 'energy_booster'], true)) {
            $body->updateResourceProductionStats();
        }

        return $message;
    }

    /**
     * Lock what activating the item changes, before the player and the item are locked. Call inside a transaction.
     */
    public function lockBodies(PlayerService $player, PlanetService $body, string $ref): void
    {
        if (ItemService::types()[ItemService::items()[$ref]['type']]['category'] === 'character_class') {
            // A class counts on every planet.
            $this->characterClassService->settlePlanets($player->getId());
        }
        // Resources and units an item gives are added to what the planet or moon has now.
        resolve(PlanetLockService::class)->lock($body);
    }

    /**
     * The items of a list that can be activated in this universe: what may be handed out at random.
     *
     * @param array<int, string> $refs
     * @return array<int, string>
     */
    public function usable(array $refs): array
    {
        return array_values(array_filter($refs, fn (string $ref): bool => $this->universeRefusal($ref) === null));
    }

    /**
     * Why the item cannot be activated anywhere in this universe (null: it can). Such items must not be sold.
     */
    public function universeRefusal(string $ref): string|null
    {
        $type = ItemService::types()[ItemService::items()[$ref]['type']];
        $needsLifeforms = $type['category'] === 'artefact_package'
            || ($type['category'] === 'time_reduction' && in_array($type['resource'], self::LIFEFORM_QUEUES, true));
        $refused = in_array($type['category'], self::NOT_BUILT, true) || ($needsLifeforms && !resolve(Lifeforms::class)->enabled());

        return $refused ? (string)__('t_items.activation.error_not_built') : null;
    }

    /**
     * Why the item cannot be activated on this body (null: it can). Checks that need no lock.
     */
    public function refusal(string $ref, PlanetService $body): string|null
    {
        $refusal = $this->universeRefusal($ref);
        if ($refusal !== null) {
            return $refusal;
        }
        $category = ItemService::types()[ItemService::items()[$ref]['type']]['category'];

        $key = match ($category) {
            'moon_fields' => $body->isMoon() ? null : 'error_planet',
            'planet_fields', 'production_booster', 'energy_booster', 'resource_package' => $body->isMoon() ? 'error_moon' : null,
            default => null,
        };

        return $key === null ? null : (string)__('t_items.activation.' . $key);
    }

    /**
     * Production bonus share (0.4 = +40%) of active boosters on a planet for one resource, at a time.
     */
    public function productionShare(int $userId, int $planetId, string $resource, int $time): float
    {
        $share = 0.0;
        foreach ($this->activeAt($userId, $time) as $activation) {
            if ($activation->planet_id === $planetId && ($activation->kind === 'production_booster:' . $resource || $activation->kind === 'production_booster:all')) {
                $share += $this->value($activation->item_ref) / 100;
            }
        }

        return $share;
    }

    /**
     * Energy production bonus share of an active Energy Booster on a planet, at a time.
     */
    public function energyShare(int $userId, int $planetId, int $time): float
    {
        $share = 0.0;
        foreach ($this->activeAt($userId, $time) as $activation) {
            if ($activation->planet_id === $planetId && $activation->kind === 'energy_booster:energy') {
                $share += $this->value($activation->item_ref) / 100;
            }
        }

        return $share;
    }

    /**
     * Extra slots or percent of an active account item of a kind ('fleet_slots', 'expedition_slots',
     * 'expedition_resource_booster'), at a time (now by default).
     */
    public function accountValue(int $userId, string $category, int|null $time = null): int
    {
        $value = 0;
        foreach ($this->activeAt($userId, $time ?? (int)Date::now()->timestamp) as $activation) {
            if ($activation->planet_id === null && $activation->kind === $category . ':') {
                $value += $this->value($activation->item_ref);
            }
        }

        return $value;
    }

    /**
     * Factor on expedition resource finds from an active Expedition Resource Booster at a time (assumed to multiply).
     */
    public function expeditionResourceFactor(int $userId, int|null $time = null): float
    {
        return 1 + $this->accountValue($userId, 'expedition_resource_booster', $time) / 100;
    }

    /**
     * Expiry times of the player's items between two times (to split resource accrual there), ascending.
     *
     * @return array<int, int>
     */
    public function expiriesBetween(int $userId, int $from, int $to): array
    {
        $times = [];
        foreach ($this->activations($userId) as $activation) {
            if ($activation->expires_at !== null && $activation->expires_at > $from && $activation->expires_at < $to) {
                $times[] = $activation->expires_at;
            }
        }
        $times = array_values(array_unique($times));
        sort($times);

        return $times;
    }

    /**
     * The player's running timed items, for the inventory page.
     *
     * @return array<int, ItemActivation>
     */
    public function running(int $userId): array
    {
        $now = (int)Date::now()->timestamp;

        return array_values(array_filter($this->activeAt($userId, $now), fn (ItemActivation $a): bool => $a->expires_at !== null));
    }

    /**
     * What a resource package gives: the production per hour of all the player's planets times its hours (a day
     * unless the package names fewer), of the resource(s) it is for.
     */
    public function packageResources(PlayerService $player, string $ref): Resources
    {
        $type = ItemService::types()[ItemService::items()[$ref]['type']];
        $hours = (int)($type['value'] ?? 24);
        $resource = $type['resource'];
        $metal = $crystal = $deuterium = 0.0;
        foreach ($player->planets->all() as $planet) {
            if (!$planet->isPlanet()) {
                continue;
            }
            $metal += $planet->getMetalProductionPerHour();
            $crystal += $planet->getCrystalProductionPerHour();
            $deuterium += $planet->getDeuteriumProductionPerHour();
        }

        return new Resources(
            in_array($resource, ['metal', 'all'], true) ? (int)floor($metal * $hours) : 0,
            in_array($resource, ['crystal', 'all'], true) ? (int)floor($crystal * $hours) : 0,
            in_array($resource, ['deuterium', 'all'], true) ? (int)floor(max(0.0, $deuterium) * $hours) : 0,
            0
        );
    }

    private function apply(PlayerService $player, PlanetService $body, string $ref): string
    {
        $item = ItemService::items()[$ref];
        $type = ItemService::types()[$item['type']];
        $now = (int)Date::now()->timestamp;
        $title = __('t_items.' . $item['type'] . '.title');
        $done = __('t_items.activation.activated', ['item' => $title]);

        if (in_array($type['category'], self::TIMED, true)) {
            $this->startTimed($player->getId(), in_array($type['category'], self::ACCOUNT, true) ? null : $body->getPlanetId(), $ref, $type['category'] . ':' . ($type['resource'] ?? ''), (int)$item['duration'], $now);

            return $done;
        }

        // Items a module registered (e.g. Orion's boosters) are activated by the module.
        $activate = ItemService::registeredActivation($item['type']);
        if ($activate !== null) {
            $activate($player->getId(), $item['type'], (int)$item['duration']);

            return $done;
        }

        switch ($type['category']) {
            case 'resource_package':
                // Live: a day of the production of all the player's planets (or the hours the package names, e.g.
                // "Metal Package (20 h)"), onto this planet; only what its storage can hold, surpluses are lost.
                $package = $this->packageResources($player, $ref);
                $body->updateResourceStorageStats(false);
                $body->addResources(new Resources(
                    min($package->metal->get(), max(0, $body->metalStorage()->get() - $body->metal()->get())),
                    min($package->crystal->get(), max(0, $body->crystalStorage()->get() - $body->crystal()->get())),
                    min($package->deuterium->get(), max(0, $body->deuteriumStorage()->get() - $body->deuterium()->get())),
                    0
                ));

                return $done;
            case 'planet_fields':
            case 'moon_fields':
                DB::table('planets')->where('id', $body->getPlanetId())->increment('item_fields', (int)$type['value']);
                $body->reloadPlanet();

                return $done;
            case 'artefact_package':
                // Nothing is added at the artefact cap: the package is kept.
                if (resolve(Lifeforms::class)->grantArtefacts($player->getId(), (int)$type['value']) === 0) {
                    throw new RuntimeException(__('t_items.activation.error_artefact_cap'));
                }

                return $done;
            case 'scrap_merchant_offer':
                $key = 'scrap_merchant_' . $body->getPlanetId();
                $session = cache()->get($key, ['offer_percentage' => 35, 'bargain_count' => 0]);
                if ($session['offer_percentage'] >= (int)$type['value']) {
                    throw new RuntimeException(__('t_items.activation.error_offer_not_better'));
                }
                $session['offer_percentage'] = (int)$type['value'];
                cache()->forever($key, $session);

                return $done;
            case 'time_reduction':
                $this->reduceTime($player, $body, (string)$type['resource'], (int)$type['value'], $now);

                return $done;
            case 'character_class':
                $class = match ((string)$type['resource']) {
                    'collector' => CharacterClass::COLLECTOR,
                    'general' => CharacterClass::GENERAL,
                    default => CharacterClass::DISCOVERER,
                };
                $user = User::query()->whereKey($player->getId())->lockForUpdate()->firstOrFail();
                $this->characterClassService->selectClassByItem($user, $class);

                return $done;
        }

        throw new RuntimeException(__('t_items.activation.error_not_built'));
    }

    private function startTimed(int $userId, int|null $planetId, string $ref, string $kind, int $duration, int $now): void
    {
        $running = ItemActivation::query()->where('user_id', $userId)->where('kind', $kind)
            ->where(fn ($q) => $planetId === null ? $q->whereNull('planet_id') : $q->where('planet_id', $planetId))
            ->where('expires_at', '>', $now)->lockForUpdate()->first();
        if ($running !== null) {
            if ((ItemService::items()[$running->item_ref]['type'] ?? null) !== ItemService::items()[$ref]['type']) {
                throw new RuntimeException(__('t_items.activation.error_other_active'));
            }
            $running->expires_at = (int)$running->expires_at + $duration;
            $running->save();

            return;
        }
        ItemActivation::query()->create([
            'user_id' => $userId,
            'planet_id' => $planetId,
            'item_ref' => $ref,
            'kind' => $kind,
            'activated_at' => $now,
            'expires_at' => $now + $duration,
        ]);
    }

    private function reduceTime(PlayerService $player, PlanetService $body, string $queue, int $seconds, int $now): void
    {
        if ($queue === 'building') {
            $item = BuildingQueue::query()->where('planet_id', $body->getPlanetId())->where('processed', 0)->where('canceled', 0)
                ->where('building', 1)->where('time_end', '>', $now)->lockForUpdate()->first();
            if ($item === null) {
                throw new RuntimeException(__('t_items.activation.error_no_building'));
            }
            $oldEnd = (int)$item->time_end;
            $item->time_end = max($now, $oldEnd - $seconds);
            $item->save();
            // Orders queued behind it move up as well (as when a building is completed with Dark Matter).
            $this->halvingService->updateFutureBuildingQueueItems($body->getPlanetId(), $oldEnd, (int)$item->time_end);

            return;
        }
        if ($queue === 'lifeform_building' || $queue === 'lifeform_research') {
            $kind = $queue === 'lifeform_building' ? LifeformQueueKind::Building : LifeformQueueKind::Research;
            if (!resolve(Lifeforms::class)->reduceQueueTime($body, $kind, $seconds, $now)) {
                throw new RuntimeException(__($queue === 'lifeform_building' ? 't_items.activation.error_no_building' : 't_items.activation.error_no_research'));
            }

            return;
        }
        if ($queue === 'research') {
            $items = ResearchQueue::query()->whereIn('planet_id', $player->planets->allIds())->where('processed', 0)->where('canceled', 0)
                ->where('building', 1)->where('time_end', '>', $now)->lockForUpdate()->get();
            if ($items->isEmpty()) {
                throw new RuntimeException(__('t_items.activation.error_no_research'));
            }
            foreach ($items as $item) {
                $item->time_end = max($now, (int)$item->time_end - $seconds);
                $item->save();
            }

            return;
        }
        // DETROID works on the planet's Shipyard; its Mecha Shipyard variant on the Mecha Shipyard (live).
        $item = UnitQueue::query()->where('planet_id', $body->getPlanetId())
            ->where('shipyard', $queue === 'mecha_shipyard' ? UnitQueueService::MECHA_SHIPYARD : UnitQueueService::SHIPYARD)
            ->where('processed', 0)->where('time_start', '<=', $now)
            ->where('time_end', '>', $now)->orderBy('time_start')->lockForUpdate()->first();
        if ($item === null) {
            throw new RuntimeException(__('t_items.activation.error_no_shipyard'));
        }
        $machineName = ObjectService::getUnitObjectById($item->object_id)->machine_name;
        $this->halvingService->shortenUnitItem($item, $seconds, $body, $machineName, $now);
    }

    private function value(string $ref): int
    {
        return (int)(ItemService::types()[ItemService::items()[$ref]['type']]['value'] ?? 0);
    }

    /**
     * @return array<int, ItemActivation>
     */
    private function activeAt(int $userId, int $time): array
    {
        return array_values(array_filter(
            $this->activations($userId),
            fn (ItemActivation $a): bool => $a->activated_at <= $time && ($a->expires_at === null || $a->expires_at > $time)
        ));
    }

    /**
     * @return array<int, ItemActivation>
     */
    private function activations(int $userId): array
    {
        return $this->cache[$userId] ??= ItemActivation::query()->where('user_id', $userId)->get()->all();
    }

    /**
     * Forget cached activations (after changes made outside this service).
     */
    public function flush(): void
    {
        $this->cache = [];
    }
}
