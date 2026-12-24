<?php

namespace OGame\Services;

use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\Enums\DarkMatterTransactionType;
use OGame\GameConstants\AuctionConstants;
use OGame\Models\ImportExportOffer;
use OGame\Models\User;
use Random\Randomizer;
use RuntimeException;

/**
 * Import / Export: a container of known quality and unknown contents a day, bought with resources; its contents can be
 * exchanged twice for Dark Matter, then taken into the inventory (see AuctionConstants).
 */
class ImportExportService
{
    private Randomizer $randomizer;

    public function __construct(
        private ItemService $itemService,
        private SettingsService $settingsService,
        private TraderPaymentService $paymentService,
        private DarkMatterService $darkMatterService,
        private ItemActivationService $activationService,
        Randomizer|null $randomizer = null,
    ) {
        $this->randomizer = $randomizer ?? new Randomizer();
    }

    /**
     * The player's container of the day, created on first sight. A container bought on an earlier day and not taken
     * goes into the inventory then.
     */
    public function offer(int $userId, int|null $now = null): ImportExportOffer
    {
        $day = $this->day($now);
        $offer = ImportExportOffer::query()->where('user_id', $userId)->where('day', $day)->first();
        if ($offer !== null) {
            return $offer;
        }

        foreach (ImportExportOffer::query()->where('user_id', $userId)->where('day', '<', $day)->whereNotNull('bought_at')->whereNull('taken_at')->pluck('id') as $id) {
            DB::transaction(function () use ($id, $now): void {
                $old = ImportExportOffer::query()->whereKey($id)->whereNull('taken_at')->lockForUpdate()->first();
                if ($old !== null && $old->item_ref !== null) {
                    $old->taken_at = $now ?? (int)Date::now()->timestamp;
                    $old->save();
                    $this->itemService->add($old->user_id, $old->item_ref);
                }
            });
        }

        $rarity = $this->pickRarity();
        [$low, $high] = AuctionConstants::CONTAINER_PRICES[$rarity];
        try {
            return ImportExportOffer::query()->create([
                'user_id' => $userId,
                'day' => $day,
                'rarity' => $rarity,
                'price' => $this->randomizer->getInt($low, $high),
            ]);
        } catch (QueryException) {
            // Created by a parallel request.
            return ImportExportOffer::query()->where('user_id', $userId)->where('day', $day)->firstOrFail();
        }
    }

    /**
     * Buy the container with the resources given (planet or moon id => metal/crystal/deuterium, "honor" => honour
     * points); only what the price needs is taken. Its contents are then known.
     *
     * @param array<mixed> $sources
     */
    public function buy(PlayerService $player, array $sources, int|null $now = null): ImportExportOffer
    {
        $offer = $this->offer($player->getId(), $now);
        $perBody = $this->paymentService->sanitize($player, $sources);
        $honour = $this->paymentService->honour($sources);

        return DB::transaction(function () use ($player, $offer, $perBody, $honour, $now): ImportExportOffer {
            $this->paymentService->lockBodies($player, $perBody);
            $offer = ImportExportOffer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            if ($offer->bought_at !== null) {
                throw new RuntimeException(__('t_merchant.import.no_offer'));
            }
            // Honour points first, then metal, crystal and deuterium, only as much as the price needs.
            $honour = min($honour, (int)ceil($offer->price / AuctionConstants::HONOUR_VALUE));
            $rest = max(0, $offer->price - $honour * AuctionConstants::HONOUR_VALUE);
            $payment = $this->paymentService->capToValue($perBody, $rest);
            if ($this->paymentService->value($payment) < $rest) {
                throw new RuntimeException(__('t_merchant.import.error_not_enough'));
            }
            $this->paymentService->deduct($player, $payment);
            $this->paymentService->deductHonour($player->getId(), $honour);
            $offer->item_ref = $this->pickItem($offer->rarity, null);
            $offer->bought_at = $now ?? (int)Date::now()->timestamp;
            $offer->save();

            return $offer;
        });
    }

    /**
     * Exchange the bought container's contents for another random item of the same quality, for Dark Matter.
     */
    public function exchange(PlayerService $player, int|null $now = null): ImportExportOffer
    {
        $offer = $this->offer($player->getId(), $now);

        return DB::transaction(function () use ($player, $offer): ImportExportOffer {
            $offer = ImportExportOffer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            if ($offer->bought_at === null || $offer->taken_at !== null || $offer->exchanges >= AuctionConstants::CONTAINER_EXCHANGES) {
                throw new RuntimeException(__('t_merchant.import.error_no_exchange'));
            }
            $user = User::query()->findOrFail($player->getId());
            try {
                $this->darkMatterService->debit($user, $this->exchangeCost($offer), DarkMatterTransactionType::MERCHANT->value, 'Import / Export exchange');
            } catch (Exception) {
                throw new RuntimeException(__('t_merchant.import.error_dark_matter'));
            }
            $offer->item_ref = $this->pickItem($offer->rarity, $offer->item_ref);
            $offer->exchanges++;
            $offer->save();

            return $offer;
        });
    }

    /**
     * Put the bought container's contents into the inventory.
     */
    public function take(PlayerService $player, int|null $now = null): ImportExportOffer
    {
        $offer = $this->offer($player->getId(), $now);

        return DB::transaction(function () use ($offer, $now): ImportExportOffer {
            $offer = ImportExportOffer::query()->whereKey($offer->id)->lockForUpdate()->firstOrFail();
            if ($offer->bought_at === null || $offer->taken_at !== null || $offer->item_ref === null) {
                throw new RuntimeException(__('t_merchant.import.error_nothing_to_take'));
            }
            $offer->taken_at = $now ?? (int)Date::now()->timestamp;
            $offer->save();
            $this->itemService->add($offer->user_id, $offer->item_ref);

            return $offer;
        });
    }

    /**
     * Dark Matter cost of exchanging the container's contents.
     */
    public function exchangeCost(ImportExportOffer $offer): int
    {
        return AuctionConstants::CONTAINER_EXCHANGE_COSTS[$offer->rarity] ?? AuctionConstants::CONTAINER_EXCHANGE_COSTS['common'];
    }

    /**
     * Items a container can hold: those of the Auctioneer's pool that have an effect in this universe.
     *
     * @return array<int, string>
     */
    private function pool(): array
    {
        return $this->activationService->usable($this->settingsService->auctionItemPool());
    }

    private function pickRarity(): string
    {
        $present = [];
        foreach ($this->pool() as $ref) {
            $present[ItemService::items()[$ref]['rarity']] = true;
        }
        $weights = array_intersect_key(AuctionConstants::RARITY_WEIGHTS, $present) ?: ['common' => 1];
        $roll = $this->randomizer->getInt(1, (int)array_sum($weights));
        foreach ($weights as $rarity => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $rarity;
            }
        }

        return 'common';
    }

    private function pickItem(string $rarity, string|null $not): string
    {
        $candidates = array_values(array_filter($this->pool(), fn (string $ref): bool => ItemService::items()[$ref]['rarity'] === $rarity));
        if ($candidates === []) {
            $candidates = $this->pool();
        }
        if ($candidates === []) {
            throw new RuntimeException(__('t_merchant.import.no_offer'));
        }
        $others = array_values(array_filter($candidates, fn (string $ref): bool => $ref !== $not));
        $choice = $others === [] ? $candidates : $others;

        return $choice[$this->randomizer->getInt(0, count($choice) - 1)];
    }

    private function day(int|null $now): string
    {
        return Date::createFromTimestamp($now ?? (int)Date::now()->timestamp, (string)config('app.timezone'))->format('Y-m-d');
    }
}
