<?php

namespace OGame\Services;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use OGame\GameConstants\AuctionConstants;
use OGame\Models\Auction;
use OGame\Models\AuctionBid;
use OGame\Models\User;
use Random\Randomizer;
use RuntimeException;

/**
 * The Auctioneer: one auction an hour from 06:00 to 23:00, bids in resources that add up and are never refunded,
 * the highest bid at the end wins the item (see AuctionConstants).
 *
 * Auctions start and finish lazily when the page is used, and every minute through the scheduler.
 */
class AuctionService
{
    private Randomizer $randomizer;

    public function __construct(
        private ItemService $itemService,
        private SettingsService $settingsService,
        private TraderPaymentService $paymentService,
        private ItemActivationService $activationService,
        Randomizer|null $randomizer = null,
    ) {
        $this->randomizer = $randomizer ?? new Randomizer();
    }

    /**
     * Finish auctions that have ended (the item goes to the highest bidder) and start this hour's auction when it
     * is due.
     */
    public function sync(int|null $now = null): void
    {
        $now ??= (int)Date::now()->timestamp;

        foreach (Auction::query()->whereNull('finished_at')->where('ends_at', '<=', $now)->pluck('id') as $id) {
            DB::transaction(function () use ($id): void {
                $auction = Auction::query()->whereKey($id)->whereNull('finished_at')->lockForUpdate()->first();
                if ($auction === null) {
                    return;
                }
                $auction->finished_at = $auction->ends_at;
                $auction->save();
                if ($auction->highest_user_id !== null) {
                    $this->itemService->add($auction->highest_user_id, $auction->item_ref);
                }
            });
        }

        $hourStart = $this->hourStart($now);
        $hour = (int)$this->time($now)->format('G');
        if ($hour < AuctionConstants::FIRST_HOUR || $hour > AuctionConstants::LAST_HOUR) {
            return;
        }
        if (Auction::query()->where('starts_at', $hourStart)->exists()) {
            return;
        }
        $item = $this->pickItem();
        if ($item === null) {
            return;
        }
        try {
            Auction::query()->create([
                'item_ref' => $item,
                'starts_at' => $hourStart,
                'ends_at' => $hourStart + $this->randomizer->getInt(AuctionConstants::DURATION_MIN, AuctionConstants::DURATION_MAX),
            ]);
        } catch (QueryException) {
            // Another request started this hour's auction first.
        }
    }

    /**
     * The running auction, or null between auctions.
     */
    public function running(int|null $now = null): Auction|null
    {
        $now ??= (int)Date::now()->timestamp;

        return Auction::query()->whereNull('finished_at')->where('starts_at', '<=', $now)->where('ends_at', '>', $now)
            ->latest('starts_at')->first();
    }

    /**
     * The auction the page shows: the running one, else the last finished one.
     */
    public function shown(int|null $now = null): Auction|null
    {
        return $this->running($now) ?? Auction::query()->whereNotNull('finished_at')->latest('starts_at')->first();
    }

    /**
     * When the next auction starts, as a timestamp.
     */
    public function nextStart(int|null $now = null): int
    {
        $now ??= (int)Date::now()->timestamp;
        $next = $this->hourStart($now) + 3600;
        for ($i = 0; $i < 24; $i++) {
            $hour = (int)$this->time($next)->format('G');
            if ($hour >= AuctionConstants::FIRST_HOUR && $hour <= AuctionConstants::LAST_HOUR) {
                break;
            }
            $next += 3600;
        }

        return $next;
    }

    /**
     * The smallest total bid that leads the auction.
     */
    public function minimumBid(Auction $auction): int
    {
        return $auction->bids > 0 ? $auction->sum + AuctionConstants::BID_STEP : AuctionConstants::BID_STEP;
    }

    /**
     * A player's total bid in an auction.
     */
    public function playerBid(Auction $auction, int $userId): int
    {
        return (int)(AuctionBid::query()->where('auction_id', $auction->id)->where('user_id', $userId)->value('sum') ?? 0);
    }

    /**
     * Raise the player's bid in the running auction by the resources given (planet or moon id => metal/crystal/
     * deuterium, and "honor" => honour points). The new total must reach the minimum bid. What is bid is gone whatever
     * the outcome.
     *
     * @param array<mixed> $sources
     */
    public function bid(PlayerService $player, array $sources, int|null $now = null): Auction
    {
        $now ??= (int)Date::now()->timestamp;
        $perBody = $this->paymentService->sanitize($player, $sources);
        $honour = $this->paymentService->honour($sources);
        $value = $this->paymentService->value($perBody) + $honour * AuctionConstants::HONOUR_VALUE;
        if ($value <= 0) {
            throw new RuntimeException(__('t_merchant.auction.error_no_resources'));
        }

        return DB::transaction(function () use ($player, $perBody, $honour, $value, $now): Auction {
            $this->paymentService->lockBodies($player, $perBody);
            $auction = Auction::query()->whereNull('finished_at')->where('starts_at', '<=', $now)->where('ends_at', '>', $now)
                ->lockForUpdate()->first();
            if ($auction === null) {
                throw new RuntimeException(__('t_merchant.auction.error_no_auction'));
            }
            $userId = $player->getId();
            $bid = AuctionBid::query()->where('auction_id', $auction->id)->where('user_id', $userId)->lockForUpdate()->first()
                ?? new AuctionBid(['auction_id' => $auction->id, 'user_id' => $userId, 'sum' => 0]);
            $total = $bid->sum + $value;
            if ($total < $this->minimumBid($auction)) {
                throw new RuntimeException(__('t_merchant.auction.error_bid_too_low'));
            }
            $this->paymentService->deduct($player, $perBody);
            $this->paymentService->deductHonour($userId, $honour);
            $bid->sum = $total;
            $bid->save();
            $auction->sum = $total;
            $auction->highest_user_id = $userId;
            $auction->bids++;
            $auction->save();

            return $auction;
        });
    }

    /**
     * The page's state for a player (also sent to the page every few seconds).
     *
     * @return array<string, mixed>
     */
    public function state(int $userId, int|null $now = null): array
    {
        $now ??= (int)Date::now()->timestamp;
        $auction = $this->shown($now);
        if ($auction === null) {
            return ['running' => false, 'auctionId' => 0, 'item' => null, 'sum' => 0, 'bids' => 0, 'player' => null,
                'price' => 0, 'playerBid' => 0, 'info' => $this->nextAuctionInfo($now), 'nextAuction' => $this->nextStart($now) - $now];
        }
        $running = $auction->finished_at === null && $auction->ends_at > $now;
        $highest = $auction->highest_user_id === null ? null : User::query()->find($auction->highest_user_id);

        return [
            'running' => $running,
            'auctionId' => $auction->id,
            'item' => $this->itemView($auction->item_ref, $userId),
            'sum' => $auction->sum,
            'bids' => $auction->bids,
            'player' => $highest === null ? null : ['id' => $highest->id, 'name' => $highest->username],
            'price' => $running ? $this->minimumBid($auction) : 0,
            'playerBid' => $running ? $this->playerBid($auction, $userId) : 0,
            'info' => $running ? $this->timeLeftInfo($auction->ends_at - $now) : $this->nextAuctionInfo($now),
            'nextAuction' => $running ? 0 : $this->nextStart($now) - $now,
        ];
    }

    /**
     * Finished auctions, newest first.
     *
     * @return array<int, array{item: array<string, mixed>, sum: int, player: string|null, time: string}>
     */
    public function history(int $userId): array
    {
        $rows = [];
        $auctions = Auction::query()->whereNotNull('finished_at')->latest('starts_at')->limit(AuctionConstants::HISTORY_LENGTH)->get();
        foreach ($auctions as $auction) {
            $winner = $auction->highest_user_id === null ? null : User::query()->find($auction->highest_user_id);
            $rows[] = [
                'item' => $this->itemView($auction->item_ref, $userId),
                'sum' => $auction->sum,
                'player' => $winner?->username,
                'time' => $this->time((int)$auction->finished_at)->format('H:i:s'),
            ];
        }

        return $rows;
    }

    /**
     * An item as the page shows it, with how many the player holds.
     *
     * @return array<string, mixed>
     */
    public function itemView(string $ref, int $userId): array
    {
        if (!$this->itemService->exists($ref)) {
            return ['ref' => $ref, 'title' => $ref, 'description' => '', 'rarity' => 'common', 'image' => '', 'amount' => 0, 'tooltip' => $ref, 'pictures' => []];
        }
        $item = $this->itemService->get($ref);
        $amount = $this->itemService->count($userId, $ref);

        return $item + ['amount' => $amount, 'tooltip' => $this->itemService->tooltip($ref, $amount), 'pictures' => $this->itemService->pictures($ref)];
    }

    private function pickItem(): string|null
    {
        $pool = $this->activationService->usable($this->settingsService->auctionItemPool());
        if ($pool === []) {
            return null;
        }
        $total = 0;
        foreach ($pool as $ref) {
            $total += AuctionConstants::RARITY_WEIGHTS[ItemService::items()[$ref]['rarity']];
        }
        $roll = $this->randomizer->getInt(1, $total);
        foreach ($pool as $ref) {
            $roll -= AuctionConstants::RARITY_WEIGHTS[ItemService::items()[$ref]['rarity']];
            if ($roll <= 0) {
                return $ref;
            }
        }

        return $pool[array_key_last($pool)];
    }

    private function timeLeftInfo(int $seconds): string
    {
        $minutes = (int)(ceil(max(1, $seconds) / AuctionConstants::TIME_LEFT_STEP) * AuctionConstants::TIME_LEFT_STEP / 60);
        $colour = $minutes >= 15 ? '#99CC00' : '#FFA500';

        return __('t_merchant.auction.time_left', ['colour' => $colour, 'minutes' => $minutes]);
    }

    private function nextAuctionInfo(int $now): string
    {
        return __('t_merchant.auction.next_auction', ['seconds' => $this->nextStart($now) - $now]);
    }

    private function hourStart(int $timestamp): int
    {
        return (int)$this->time($timestamp)->startOfHour()->timestamp;
    }

    private function time(int $timestamp): Carbon
    {
        return Date::createFromTimestamp($timestamp, (string)config('app.timezone'));
    }
}
