<?php

namespace OGame\GameConstants;

/**
 * Auctioneer and Import / Export (merchant).
 *
 * Live (in-game texts and the page's own figures):
 * - Auctions start every full hour from 06:00 to 23:00 and end 30 to 45 minutes later; the end is shown only as
 *   "approx. Xm", in 5-minute steps. One item per auction.
 * - Bids are paid in metal, crystal and deuterium (crystal counts 1.5, deuterium 3), from any planets and moons, and add
 *   to the player's earlier bid. The minimum bid is the current bid + 1,000 (1,000 without bids). Bid resources are never
 *   refunded, won or lost. The highest bid at the end wins the item.
 * - Import / Export sells one container of a known quality and unknown contents a day for resources (same values as
 *   bids). After paying, the contents can be exchanged for another container of the same quality, at most twice, for
 *   500 / 1,500 / 4,500 / 13,500 Dark Matter (common / uncommon / rare / epic), then taken into the inventory.
 *
 * Honour points can be paid as well, 100 each. Not built: in-game messages.
 * Assumed (not found): the rarity weights of auctions and containers, the container prices, the daily reset at 00:00
 * server time and the Import / Export item pool (the Auctioneer's).
 */
final class AuctionConstants
{
    /**
     * Value of one unit of each resource in a bid or payment. Live.
     *
     * @var array{metal: float, crystal: float, deuterium: float}
     */
    public const array RESOURCE_VALUES = ['metal' => 1.0, 'crystal' => 1.5, 'deuterium' => 3.0];

    /** Value of one honour point in a bid or payment. Live. */
    public const int HONOUR_VALUE = 100;

    /** A bid must top the current one by this much; also the first minimum bid. Live. */
    public const int BID_STEP = 1000;

    /** First and last hour an auction starts in (server time). Live. */
    public const int FIRST_HOUR = 6;
    public const int LAST_HOUR = 23;

    /** An auction lasts this many seconds, rolled evenly. Live (30 to 45 minutes). */
    public const int DURATION_MIN = 1800;
    public const int DURATION_MAX = 2700;

    /** The time left is shown rounded up to this many seconds. Live (5-minute steps). */
    public const int TIME_LEFT_STEP = 300;

    /** Number of finished auctions shown in the history. Live (3 shown, more on request). */
    public const int HISTORY_LENGTH = 20;

    /**
     * Weight of each rarity when picking an auction's item or a container's quality. Assumed: live says only that
     * better items come up more rarely.
     *
     * @var array<string, int>
     */
    public const array RARITY_WEIGHTS = ['common' => 8, 'uncommon' => 5, 'rare' => 3, 'epic' => 1];

    /**
     * Items the Auctioneer offers unless the admin list says otherwise: those seen in live auctions (one-week metal,
     * crystal, deuterium and energy boosters of every quality; KRAKEN, DETROID and NEWTRON).
     *
     * @var array<int, string>
     */
    public const array DEFAULT_POOL = [
        'de922af379061263a56d7204d1c395cefcfb7d75', // Bronze Metal Booster
        'ba85cc2b8a5d986bbfba6954e2164ef71af95d4a', // Silver Metal Booster
        '05294270032e5dc968672425ab5611998c409166', // Gold Metal Booster
        'a83cfdc15b8dba27c82962d57e50d8101d263cfb', // Platinum Metal Booster
        '3c9f85221807b8d593fa5276cdf7af9913c4a35d', // Bronze Crystal Booster
        '422db99aac4ec594d483d8ef7faadc5d40d6f7d3', // Silver Crystal Booster
        '118d34e685b5d1472267696d1010a393a59aed03', // Gold Crystal Booster
        '35d96e441c21ef112a84c618934d9d0f026998fd', // Platinum Crystal Booster
        'd9fa5f359e80ff4f4c97545d07c66dbadab1d1be', // Bronze Deuterium Booster
        'e4b78acddfa6fd0234bcb814b676271898b0dbb3', // Silver Deuterium Booster
        '5560a1580a0330e8aadf05cb5bfe6bc3200406e2', // Gold Deuterium Booster
        '4b51d903560edd102467b110586000bd64fdb954', // Platinum Deuterium Booster
        '3f6f381dc9b92822406731a942c028adf8dc978f', // Energy Booster Bronze
        'c2bad58fcec374d709099d11d0549e59ea7e233e', // Energy Booster Silver
        '55b52cbfb148ec80cd4e5b0580f7bed01149d643', // Energy Booster Gold
        '77c36199102e074dca46f5f26ef57ce824d044dd', // Energy Booster Platinum
        '40f6c78e11be01ad3389b7dccd6ab8efa9347f3c', // KRAKEN Bronze
        '4a58d4978bbe24e3efb3b0248e21b3b4b1bfbd8a', // KRAKEN Silver
        '929d5e15709cc51a4500de4499e19763c879f7f7', // KRAKEN Gold
        'd3d541ecc23e4daa0c698e44c32f04afd2037d84', // DETROID Bronze
        '27cbcd52f16693023cb966e5026d8a1efbbfc0f9', // DETROID Silver
        '0968999df2fe956aa4a07aea74921f860af7d97f', // DETROID Gold
        'da4a2a1bb9afd410be07bc9736d87f1c8059e66d', // NEWTRON Bronze
        'd26f4dab76fdc5296e3ebec11a1e1d2558c713ea', // NEWTRON Silver
        '8a4f9e8309e1078f7f5ced47d558d30ae15b4a1b', // NEWTRON Gold
    ];

    /**
     * Import / Export container price range in resource value, by quality. Assumed from a few live offers (a common
     * container at 54,243, a rare one at 178,224, an epic one at 822,159) and players' ranges.
     *
     * @var array<string, array{0: int, 1: int}>
     */
    public const array CONTAINER_PRICES = [
        'common' => [35000, 60000],
        'uncommon' => [130000, 165000],
        'rare' => [170000, 450000],
        'epic' => [800000, 850000],
    ];

    /**
     * Dark Matter cost of exchanging a container's contents, by quality. Live.
     *
     * @var array<string, int>
     */
    public const array CONTAINER_EXCHANGE_COSTS = ['common' => 500, 'uncommon' => 1500, 'rare' => 4500, 'epic' => 13500];

    /** Exchanges allowed per daily offer. Live. */
    public const int CONTAINER_EXCHANGES = 2;
}
