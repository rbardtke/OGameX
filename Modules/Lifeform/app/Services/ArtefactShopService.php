<?php

namespace Modules\Lifeform\Services;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Lifeform\GameConstants\ArtefactShopConstants;
use Modules\Lifeform\Models\ArtefactShopClaim;
use OGame\Models\User;
use OGame\Services\ItemActivationService;
use OGame\Services\ItemService;
use OGame\Services\PlayerService;
use OGame\Services\SettingsService;
use RuntimeException;

/**
 * The Artefact Shop: an event with reward tiers bought with artefacts (see ArtefactShopConstants). The event and its
 * tiers are set up by an admin (setting "artefact_shop").
 */
class ArtefactShopService
{
    public function __construct(
        private SettingsService $settingsService,
        private ItemService $itemService,
        private ItemActivationService $activationService,
    ) {
    }

    /**
     * The shop's setup: event id (claims belong to one event), start and end (null: no event), artefact cap and tiers.
     *
     * @return array{event_id: int, start: int|null, end: int|null, cap: int, bonus_per_day: int, bonus_artefact_chance: int, tiers: array<int, array{price: int, items: array<int, array{ref: string, amount: int}>, bonus: array<int, array{ref: string, amount: int}>}>}
     */
    public function config(): array
    {
        $raw = $this->settingsService->get('artefact_shop', '');
        $config = $raw === '' ? null : json_decode($raw, true);
        $default = ['event_id' => 1, 'start' => null, 'end' => null, 'cap' => ArtefactShopConstants::DEFAULT_ARTEFACT_CAP,
            'bonus_per_day' => ArtefactShopConstants::DEFAULT_BONUS_MISSIONS_PER_DAY, 'bonus_artefact_chance' => ArtefactShopConstants::DEFAULT_BONUS_ARTEFACT_CHANCE,
            'tiers' => $this->cleanTiers(ArtefactShopConstants::DEFAULT_TIERS)];
        if (!is_array($config)) {
            return $default;
        }

        return [
            'event_id' => (int)($config['event_id'] ?? 1),
            'start' => isset($config['start']) ? (int)$config['start'] : null,
            'end' => isset($config['end']) ? (int)$config['end'] : null,
            'cap' => max(0, (int)($config['cap'] ?? ArtefactShopConstants::DEFAULT_ARTEFACT_CAP)),
            'bonus_per_day' => max(0, (int)($config['bonus_per_day'] ?? ArtefactShopConstants::DEFAULT_BONUS_MISSIONS_PER_DAY)),
            'bonus_artefact_chance' => min(100, max(0, (int)($config['bonus_artefact_chance'] ?? ArtefactShopConstants::DEFAULT_BONUS_ARTEFACT_CHANCE))),
            'tiers' => $this->cleanTiers(is_array($config['tiers'] ?? null) ? $config['tiers'] : []),
        ];
    }

    /**
     * Store a new setup. A changed start begins a new event, so everyone starts again at tier 1.
     *
     * @param array{start: int|null, end: int|null, cap: int, tiers: array<mixed>, bonus_per_day?: int, bonus_artefact_chance?: int} $setup
     */
    public function saveConfig(array $setup): void
    {
        $current = $this->config();
        $eventId = $setup['start'] !== $current['start'] ? $current['event_id'] + 1 : $current['event_id'];
        $this->settingsService->set('artefact_shop', (string)json_encode([
            'event_id' => $eventId,
            'start' => $setup['start'],
            'end' => $setup['end'],
            'cap' => max(0, $setup['cap']),
            'bonus_per_day' => max(0, $setup['bonus_per_day'] ?? $current['bonus_per_day']),
            'bonus_artefact_chance' => min(100, max(0, $setup['bonus_artefact_chance'] ?? $current['bonus_artefact_chance'])),
            'tiers' => $this->cleanTiers($setup['tiers']),
        ]));
    }

    public function isActive(int|null $now = null): bool
    {
        $config = $this->config();
        $now ??= (int)Date::now()->timestamp;

        return $config['start'] !== null && $config['end'] !== null && $config['start'] <= $now && $now < $config['end'];
    }

    public function artefacts(int $userId): int
    {
        return (int)(User::query()->whereKey($userId)->value('artefacts') ?? 0);
    }

    /**
     * Add artefacts; returns how many were added. Live: nothing is added once the player is at the cap, but a single
     * find may pass it (3,565 + 500 = 4,065).
     */
    public function addArtefacts(int $userId, int $amount): int
    {
        return DB::transaction(function () use ($userId, $amount): int {
            $user = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
            $added = (int)$user->artefacts >= $this->config()['cap'] ? 0 : max(0, $amount);
            $user->artefacts = (int)$user->artefacts + $added;
            $user->save();

            return $added;
        });
    }

    /**
     * Discovery bonus missions the player has left in the running event: 100 a day of the event (they add up), less
     * the ones used. None without an event.
     */
    public function bonusMissionsLeft(User $user, int|null $now = null): int
    {
        $now ??= (int)Date::now()->timestamp;
        $config = $this->config();
        if (!$this->isActive($now)) {
            return 0;
        }
        $days = intdiv($now - (int)$config['start'], 86400) + 1;
        $used = (int)$user->discovery_bonus_event_id === $config['event_id'] ? (int)$user->discovery_bonus_used : 0;

        return max(0, $days * $config['bonus_per_day'] - $used);
    }

    /**
     * Use one bonus mission (the user row must be locked by the caller).
     */
    public function useBonusMission(User $user): void
    {
        $eventId = $this->config()['event_id'];
        if ((int)$user->discovery_bonus_event_id !== $eventId) {
            $user->discovery_bonus_event_id = $eventId;
            $user->discovery_bonus_used = 0;
        }
        $user->discovery_bonus_used = (int)$user->discovery_bonus_used + 1;
    }

    /**
     * The tier the player buys next (tiers + 1 when all are bought).
     */
    public function currentTier(int $userId): int
    {
        $config = $this->config();

        return 1 + ArtefactShopClaim::query()->where('user_id', $userId)->where('event_id', $config['event_id'])->where('slot', 'standard')->count();
    }

    /**
     * Whether a tier has opened: tier n on day n of the event (assumed).
     */
    public function tierUnlocked(int $tier, int|null $now = null): bool
    {
        $config = $this->config();
        $now ??= (int)Date::now()->timestamp;

        return $config['start'] !== null && $now >= $config['start'] + ($tier - 1) * 86400;
    }

    /**
     * Buy a tier's standard item with artefacts; the player then moves on to the next tier.
     */
    public function buy(PlayerService $player, int $tier, int $index, int|null $now = null): void
    {
        $now ??= (int)Date::now()->timestamp;
        $config = $this->config();
        $reward = $config['tiers'][$tier - 1]['items'][$index] ?? null;
        if ($reward === null) {
            throw new RuntimeException(__('t_items.artefact_shop.error_unknown'));
        }
        $refusal = $this->activationService->universeRefusal($reward['ref']);
        if ($refusal !== null) {
            throw new RuntimeException($refusal);
        }
        $this->checkOpen($tier, $now);

        DB::transaction(function () use ($player, $tier, $index, $reward, $config, $now): void {
            $user = User::query()->whereKey($player->getId())->lockForUpdate()->firstOrFail();
            if ($this->currentTier($user->id) !== $tier) {
                throw new RuntimeException(__('t_items.artefact_shop.error_tier'));
            }
            $price = $config['tiers'][$tier - 1]['price'];
            if ((int)$user->artefacts < $price) {
                throw new RuntimeException(__('t_items.artefact_shop.error_artefacts'));
            }
            $user->artefacts = (int)$user->artefacts - $price;
            $user->save();
            ArtefactShopClaim::query()->create([
                'user_id' => $user->id, 'event_id' => $config['event_id'], 'tier' => $tier, 'slot' => 'standard',
                'item_index' => $index, 'item_ref' => $reward['ref'], 'claimed_at' => $now,
            ]);
            $this->itemService->add($user->id, $reward['ref'], $reward['amount']);
        });
    }

    /**
     * Take a tier's bonus items (Commanding Staff only), free and all together, once the player has reached the tier.
     */
    public function claimBonus(PlayerService $player, int $tier, int|null $now = null): void
    {
        $now ??= (int)Date::now()->timestamp;
        $config = $this->config();
        $rewards = $config['tiers'][$tier - 1]['bonus'] ?? [];
        if ($rewards === []) {
            throw new RuntimeException(__('t_items.artefact_shop.error_unknown'));
        }
        if (!$player->hasCommandingStaff()) {
            throw new RuntimeException(__('t_items.artefact_shop.error_staff'));
        }
        $this->checkOpen($tier, $now);

        DB::transaction(function () use ($player, $tier, $rewards, $config, $now): void {
            User::query()->whereKey($player->getId())->lockForUpdate()->firstOrFail();
            if ($tier > $this->currentTier($player->getId())) {
                throw new RuntimeException(__('t_items.artefact_shop.error_tier'));
            }
            $claimed = ArtefactShopClaim::query()->where('user_id', $player->getId())->where('event_id', $config['event_id'])
                ->where('tier', $tier)->where('slot', 'bonus')->exists();
            if ($claimed) {
                throw new RuntimeException(__('t_items.artefact_shop.error_claimed'));
            }
            ArtefactShopClaim::query()->create([
                'user_id' => $player->getId(), 'event_id' => $config['event_id'], 'tier' => $tier, 'slot' => 'bonus',
                'item_index' => 0, 'item_ref' => $rewards[0]['ref'], 'claimed_at' => $now,
            ]);
            foreach ($rewards as $reward) {
                $this->itemService->add($player->getId(), $reward['ref'], $reward['amount']);
            }
        });
    }

    /**
     * The page's view of the shop for a player.
     *
     * @return array<string, mixed>
     */
    public function state(PlayerService $player, int|null $now = null): array
    {
        $now ??= (int)Date::now()->timestamp;
        $config = $this->config();
        $claims = ArtefactShopClaim::query()->where('user_id', $player->getId())->where('event_id', $config['event_id'])->get();
        $current = 1 + $claims->where('slot', 'standard')->count();
        $staff = $player->hasCommandingStaff();
        $tiers = [];
        foreach ($config['tiers'] as $i => $tier) {
            $number = $i + 1;
            $standard = $claims->first(fn (ArtefactShopClaim $c): bool => $c->tier === $number && $c->slot === 'standard');
            $items = [];
            foreach ($tier['items'] as $index => $reward) {
                $items[] = $this->rewardView($reward, $tier['price']) + ['index' => $index, 'claimed' => $standard !== null && $standard->item_index === $index];
            }
            $bonus = null;
            if ($tier['bonus'] !== []) {
                $bonusClaimed = $claims->contains(fn (ArtefactShopClaim $c): bool => $c->tier === $number && $c->slot === 'bonus');
                $bonus = [
                    'items' => array_map(fn (array $reward): array => $this->rewardView($reward, 0), $tier['bonus']),
                    'claimed' => $bonusClaimed,
                    'available' => !$bonusClaimed && $staff && $number <= $current && $this->tierUnlocked($number, $now) && $this->isActive($now),
                ];
            }
            $tiers[] = [
                'tier' => $number,
                'price' => $tier['price'],
                'unlocked' => $this->tierUnlocked($number, $now),
                'bought' => $standard !== null,
                'buyable' => $standard === null && $number === $current && $this->tierUnlocked($number, $now) && $this->isActive($now),
                'items' => $items,
                'bonus' => $bonus,
            ];
        }

        $user = User::query()->findOrFail($player->getId());
        $allowance = resolve(DiscoveryService::class)->allowance($user, $now);

        return [
            'discoveries' => $allowance,
            'bonus_left' => $this->bonusMissionsLeft($user, $now),
            'active' => $this->isActive($now),
            'remaining' => $config['end'] === null ? 0 : max(0, $config['end'] - $now),
            'artefacts' => $this->artefacts($player->getId()),
            'cap' => $config['cap'],
            'current_tier' => min($current, max(1, count($tiers))),
            'staff' => $staff,
            'tiers' => $tiers,
        ];
    }

    private function checkOpen(int $tier, int $now): void
    {
        if (!$this->isActive($now)) {
            throw new RuntimeException(__('t_items.artefact_shop.error_no_event'));
        }
        if (!$this->tierUnlocked($tier, $now)) {
            throw new RuntimeException(__('t_items.artefact_shop.error_locked'));
        }
    }

    /**
     * @param array{ref: string, amount: int} $reward
     * @return array<string, mixed>
     */
    private function rewardView(array $reward, int $price): array
    {
        $item = $this->itemService->get($reward['ref']);

        return [
            'ref' => $reward['ref'],
            'amount' => $reward['amount'],
            'title' => $item['title'],
            'rarity' => $item['rarity'],
            // Set: the item cannot be activated in this universe, so it cannot be bought.
            'refusal' => $this->activationService->universeRefusal($reward['ref']),
            'tooltip' => $this->itemService->tooltip($reward['ref'], 0) . '<br />' . __('t_items.artefact_shop.tooltip', ['price' => number_format($price, 0, ',', ','), 'amount' => $reward['amount']]),
        ];
    }

    /**
     * Keep only well-formed tiers with known items and positive amounts.
     *
     * @param array<mixed> $tiers
     * @return array<int, array{price: int, items: array<int, array{ref: string, amount: int}>, bonus: array<int, array{ref: string, amount: int}>}>
     */
    private function cleanTiers(array $tiers): array
    {
        $clean = [];
        foreach ($tiers as $tier) {
            if (!is_array($tier)) {
                continue;
            }
            $items = [];
            foreach ((array)($tier['items'] ?? []) as $reward) {
                $reward = $this->cleanReward($reward);
                if ($reward !== null) {
                    $items[] = $reward;
                }
            }
            if ($items === []) {
                continue;
            }
            // Bonus items: a list; a single item (the earlier format) counts as a list of one.
            $bonus = $tier['bonus'] ?? [];
            $bonus = is_array($bonus) && isset($bonus['ref']) ? [$bonus] : (array)$bonus;
            $clean[] = [
                'price' => max(0, (int)($tier['price'] ?? 0)),
                'items' => array_slice($items, 0, ArtefactShopConstants::ITEMS_PER_TIER),
                'bonus' => array_slice(array_values(array_filter(array_map(fn ($reward): array|null => $this->cleanReward($reward), $bonus))), 0, ArtefactShopConstants::MAX_BONUS_ITEMS),
            ];
        }

        return $clean;
    }

    /**
     * @return array{ref: string, amount: int}|null
     */
    private function cleanReward(mixed $reward): array|null
    {
        if (!is_array($reward) || !isset(ItemService::items()[(string)($reward['ref'] ?? '')])) {
            return null;
        }

        return ['ref' => (string)$reward['ref'], 'amount' => max(1, (int)($reward['amount'] ?? 1))];
    }
}
