<?php

namespace Modules\Lifeform\GameConstants;

/**
 * Artefact Shop (live, December 2026): during an event, players buy one item per reward tier with artefacts and move on
 * to the next tier; with the Commanding Staff they also take the tier's bonus item for free.
 *
 * Assumed: tier n opens on day n of the event (the live page numbers the tiers by event day).
 * Live: during the event each player gets 100 discovery bonus missions a day with a higher artefact chance; they turn
 * into regular missions when the event ends.
 * Not built: items from the shop expiring a week after they were taken.
 */
final class ArtefactShopConstants
{
    /** Discovery bonus missions per event day. Live (event tooltip): 100. */
    public const int DEFAULT_BONUS_MISSIONS_PER_DAY = 100;

    /**
     * Artefact chance (percent) of a bonus mission while the event runs. Assumed: live says only "an increased chance";
     * regular missions have 25%.
     */
    public const int DEFAULT_BONUS_ARTEFACT_CHANCE = 50;

    /** Artefact cap. Live page: 3,600. */
    public const int DEFAULT_ARTEFACT_CAP = 3600;

    /** Standard items per tier. Live. */
    public const int ITEMS_PER_TIER = 3;

    /** The most Commanding Staff bonus items an admin can give one tier (not in live, which has one). */
    public const int MAX_BONUS_ITEMS = 10;

    /**
     * Reward tiers of the live event (December 2026): artefact price, three items (reference, amount) and the
     * Commanding Staff bonus item (live has one; the admin can set several, all taken together).
     *
     * @var array<int, array{price: int, items: array<int, array{ref: string, amount: int}>, bonus: array<int, array{ref: string, amount: int}>}>
     */
    public const array DEFAULT_TIERS = [
        // Tier 1: Bronze Fleet Slots, Gold Deuterium Booster, DETROID Silver; bonus KRAKEN Silver.
        ['price' => 235, 'items' => [['ref' => '355d8d9ffb26331f78d3198a58d94e2a0aeaa1bd', 'amount' => 2], ['ref' => 'c866f0b8eb58c29fa4edcf2e019b06601d33fcb4', 'amount' => 2], ['ref' => 'b164df5ff176fe6b5b5c6fd4f16ed654fbbb6ed3', 'amount' => 3]], 'bonus' => [['ref' => 'c44c49d55fc23e4860123349f3e8afae8b65d838', 'amount' => 2]]],
        // Tier 2: KRAKEN Gold (Lifeforms), Expedition Computer Bronze, Bronze Planet Fields; bonus NEWTRON Gold (Lifeforms).
        ['price' => 470, 'items' => [['ref' => '76aa2255a6abd6d9dc8c5952f24631d89714003e', 'amount' => 3], ['ref' => '615beac7f493e7724db5f6ef4f182e3be8d9545c', 'amount' => 1], ['ref' => '9845924a6706b1905f04a4de3b17d61d97bfce1e', 'amount' => 2]], 'bonus' => [['ref' => '90ac8e43a62b6993eab6e24fbfc155ac6640ab05', 'amount' => 2]]],
        // Tier 3: Silver Fleet Slots, Expedition Turbo, Silver Moon Fields; bonus Resource Booster (30%) Bronze.
        ['price' => 700, 'items' => [['ref' => '4cf9f3295052adcc2e05cf880e1091ef8158ec7f', 'amount' => 1], ['ref' => '3a5c377b2caee7110f6e2ce8072d60510f2ef131', 'amount' => 1], ['ref' => '3a881b3c53cd7e745969ee6c8ad2e1229abb00cd', 'amount' => 1]], 'bonus' => [['ref' => 'c2448fc38c14bbf92ef5f072ff73117301d604e9', 'amount' => 2]]],
        // Tier 4: Deuterium Package (16 h), Platinum Crystal Booster, Gold Expedition Slots; bonus Artefact Package (2,000).
        ['price' => 940, 'items' => [['ref' => 'c09d1af0c457a9299a9870cdb2e2f3f8f52aeb03', 'amount' => 3], ['ref' => '0caff125d60bd917158a1ab6c45e51487150552e', 'amount' => 1], ['ref' => '3c54f452e6e1cfc6c340028131bcffc04d4bb80f', 'amount' => 1]], 'bonus' => [['ref' => '1b8bf68ced43071a63fa1b324bc589f5a9f47976', 'amount' => 1]]],
        // Tier 5: Gold Fleet Slots, Complete Resource Package, Lifeform Experience (40,000); bonus General.
        ['price' => 1180, 'items' => [['ref' => '9b1d42eb8ed4513de244f8bd5e969598e112c637', 'amount' => 1], ['ref' => '4760ab92b523487d064790b0b230b1d64b08096e', 'amount' => 3], ['ref' => 'c0b7dcb0f3af9ae92a552aa0a8a49d645ebbbcc1', 'amount' => 1]], 'bonus' => [['ref' => '1035927443ac3ed0c3a6fd105175de3477a0976b', 'amount' => 1]]],
        // Tier 6: DETROID Platinum (Mecha Shipyard), Metal Package (20 h), Platinum Metal Booster; bonus Collector.
        ['price' => 1410, 'items' => [['ref' => '900b09793eaca75bfc71bad9c821fdffd22af4fb', 'amount' => 4], ['ref' => 'c8fb5bbcef926b0233b8158a0b0539878369a85c', 'amount' => 4], ['ref' => 'a31648d2fbaa981f8756fa27e92322371a594e8d', 'amount' => 2]], 'bonus' => [['ref' => '8ec027a1386d21e5fd9454d010fc8531cf046a7d', 'amount' => 1]]],
        // Tier 7: Resource Booster (40%) Bronze, Energy Booster Platinum, KRAKEN Platinum; bonus Discoverer.
        ['price' => 1650, 'items' => [['ref' => 'babda88faa3befeb7d63660b0302b8a836885d33', 'amount' => 2], ['ref' => '36689a8e3d1a2e056a1f30250471da04daf2a1eb', 'amount' => 5], ['ref' => 'e6d48652adb869762e60544da747c42eb7e7b7e1', 'amount' => 5]], 'bonus' => [['ref' => 'f98bf0389d2ced4b378838a76f62a9169d5a2874', 'amount' => 1]]],
        // Tier 8: Expedition Resource Booster (35%) Bronze, Artefact Package (1,000), Scrap Merchant Offer: 85%; bonus [Item] Robotics Factory+.
        ['price' => 1880, 'items' => [['ref' => '23c859c9f8b4ea7c562719ac829bfc9799250b33', 'amount' => 1], ['ref' => 'a218b1e6375520bec2a657e4af2946237f880f82', 'amount' => 1], ['ref' => '65fbbd02fe93239d410e8e11aa4d56b082f63b52', 'amount' => 1]], 'bonus' => [['ref' => '402145f4a3950f54d49f6ecdf034da11bba85aa7', 'amount' => 1]]],
    ];
}
