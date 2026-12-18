<?php

// Item titles and descriptions as shown in the live shop.
return [
    // Tooltip lines.
    'duration' => 'Duration: :duration',
    'duration_now' => 'now',
    'duration_permanent' => 'Permanent',
    'duration_moon' => 'Permanent or rather until the moon is destroyed',
    'price' => 'Price: :price',
    'price_dark_matter' => ':price Dark Matter',
    'in_inventory' => 'In Inventory: :amount',
    // Resource package details. Live: package_all, storage_warning; the single-resource and hours lines are written to fit.
    'package_all' => 'You receive a complete daily production of all resources from all your planets: :metal Metal, :crystal Crystal and :deuterium Deuterium.',
    'package_one' => 'You receive a complete daily production of :resource from all your planets: :amount :resource_title.',
    'package_hours' => 'You receive :hours hours of :resource production from all your planets: :amount :resource_title.',
    'storage_warning' => 'Attention: You have insufficient storage capacity. If you activate this package, you only receive as many resources as your storage can hold. Surpluses are lost!',
    'resource_metal' => 'Metal',
    'resource_crystal' => 'Crystal',
    'resource_deuterium' => 'Deuterium',
    // Live (artefact shop tooltips).
    'expires_in' => 'Expires in: :time',

    // Shop. Live: buy_activate ("Buy & Activate"), not_enough_dark_matter; the rest is written to fit.
    'shop' => [
        'buy' => 'Buy',
        'buy_activate' => 'Buy & Activate',
        'buy_for' => 'Buy for:',
        'not_enough_dark_matter' => 'There is not enough dark matter available',
        'bought' => 'You have bought :item.',
        'error_dark_matter' => 'There is not enough dark matter available',
        'error_not_sold' => 'This item cannot be bought.',
        'group_all' => 'all',
        'group_resources' => 'Resources',
        'group_construction' => 'Construction',
        'group_fleet' => 'Fleet and expeditions',
        'group_orion' => 'Orion',
        'group_classes' => 'Classes',
        'group_avatars' => 'Avatars',
    ],

    // Admin page for the shop and inventory categories (not in live; written to fit).
    'shop_categories' => [
        'admin_title' => 'Shop Categories',
        'admin_intro' => 'Categories of the shop and the inventory, in order. Rename a category by giving it a label, choose where it shows, add your own, and move items to another category. Items shown green have been moved from their live category.',
        'admin_categories' => 'Categories',
        'admin_order' => 'Order',
        'admin_key' => 'Key',
        'admin_label' => 'Label',
        'admin_in_shop' => 'Shop',
        'admin_in_inventory' => 'Inventory',
        'admin_delete' => 'Delete',
        'admin_new' => 'New',
        'admin_key_hint' => 'from the label',
        'admin_all_note' => '"all" is always shown last on both tabs and lists every item.',
        'admin_items' => 'Items',
        'admin_filter' => 'Filter items',
        'admin_item' => 'Item',
        'admin_duration' => 'Duration',
        'admin_price' => 'Price',
        'admin_category' => 'Category',
        'admin_only_all' => '(only under all)',
        'admin_save' => 'Save',
        'admin_reset' => 'Reset to live',
        'admin_reset_confirm' => 'Reset all categories and item places to live?',
        'admin_reset_done' => 'Categories reset to live.',
        'admin_saved' => 'Categories saved.',
        'admin_bad_key' => 'The new category needs a key of letters, digits and underscores that is not used yet.',
    ],

    // Inventory categories. Live: all labels.
    'inventory_group' => [
        'special_offers' => 'Special offers',
        'time_limited' => 'Time-Limited Items',
        'class_selection' => 'Class Selection',
        'construction' => 'Construction',
        'resources' => 'Resources',
        'booster_30' => 'Booster (30 Days)',
        'booster_90' => 'Booster (90 Days)',
        'profile' => 'Profile',
        'all' => 'all',
    ],

    // Artefact Shop. Live: title, artefacts, discoveries, discoveries_bonus, bonus_tooltip, event_duration, tier_rewards,
    // buy_with_artefacts, bonus_header, info, info_staff, tooltip; the rest is written to fit.
    'artefact_shop' => [
        'title' => 'Artefact Shop',
        'artefacts' => 'Artefacts: :amount/:cap',
        'discoveries' => 'Discoveries : :used/:total',
        'discoveries_bonus' => 'Discoveries with Bonus: :amount',
        'bonus_tooltip' => 'Bonus Missions | Each player receives :amount discovery missions per day which provide an increased chance of finding artefacts.</br></br>The bonus missions only provide a higher chance during the event, and revert to regular missions once the event ends.',
        'event_duration' => 'Event Duration',
        'tier' => 'Tier :tier',
        'tier_rewards' => 'Tier :tier Rewards',
        'buy_with_artefacts' => 'Buy with Artefacts',
        'bonus_header' => 'Commanding Staff Bonus Item',
        'info' => 'You can only buy one item per reward tier. Once you have purchased an item, you automatically progress to the next reward tier.',
        'info_staff' => 'If you have hired the Commanding Staff, you have access to one additional item per reward rank.',
        'tooltip' => 'Price: :price Artefacts<br />Amount: :amount',
        'buy' => 'Buy',
        'take' => 'Take',
        'locked' => 'Opens on day :day of the event',
        'no_event' => 'There is no Artefact Shop event at the moment.',
        'claimed' => 'The item has been put in your inventory.',
        'error_unknown' => 'This reward does not exist.',
        'error_tier' => 'You can only buy from your current reward tier.',
        'error_artefacts' => 'You do not have enough artefacts.',
        'error_staff' => 'Bonus items need the Commanding Staff.',
        'error_claimed' => 'You have already taken this item.',
        'error_no_event' => 'There is no Artefact Shop event at the moment.',
        'error_locked' => 'This reward tier is not open yet.',
        'admin_intro' => 'Set the event time, the artefact cap and the reward tiers. A new start time begins a new event: everyone starts again at tier 1. Players get artefacts from discovery missions, Artefact Packages and admins.',
        'admin_start' => 'Event start',
        'admin_end' => 'Event end',
        'admin_cap' => 'Artefact cap',
        'admin_bonus_per_day' => 'Discovery bonus missions per day',
        'admin_bonus_chance' => 'Artefact chance of bonus missions (%)',
        'admin_bonus_chance_desc' => 'Regular discovery missions find artefacts 25% of the time. Live gives bonus missions an increased chance without saying how much; 50 is a guess.',
        'admin_price' => 'Price (artefacts)',
        'admin_item' => 'Item :n',
        'admin_bonus' => 'Bonus item (Commanding Staff)',
        'admin_amount' => 'Amount',
        'admin_none' => '(none)',
        'admin_not_in_shop' => 'not in the shop',
        'admin_save' => 'Save',
        'admin_reset' => 'Reset the tiers to the live event',
        'admin_saved' => 'The Artefact Shop has been saved.',
        'admin_grant' => 'Give artefacts',
        'admin_username' => 'Player',
        'admin_no_user' => 'Player not found.',
        'admin_granted' => ':amount artefacts given to :user (up to the cap).',
    ],

    // Activation. Live texts: error_planet, error_no_building, error_no_shipyard, error_no_research; the rest are
    // written to fit (live texts not found).
    'activation' => [
        'activate' => 'Activate',
        'activated' => ':item has been activated.',
        'error_unknown' => 'This item does not exist.',
        'error_none' => 'You do not have this item.',
        'error_planet' => 'You cannot activate this item on a planet!',
        'error_moon' => 'You cannot activate this item on a moon!',
        'error_not_built' => 'This item cannot be activated in this universe.',
        'error_other_active' => 'An item of this kind is already active.',
        'error_no_building' => 'There is no facility currently being built whose construction time can be shortened.',
        'error_no_shipyard' => 'There is no spaceship currently being built whose construction time can be shortened.',
        'error_no_research' => 'There is no research in progress at the moment.',
        'error_class_active' => 'This class is already selected.',
        'error_class_fleets' => 'Cannot change character class while fleet missions are active. Please wait for all fleets to return.',
        'inventory_empty' => 'Your inventory is empty.',
        'active_items' => 'Active items',
        'time_left' => ':time left',
        'on_body' => 'on :name',
    ],

    'complete_resource_package' => [
        'title' => 'Complete Resource Package',
        'description' => 'Upon activation you receive a daily production of all resources.',
    ],
    'deuterium_package' => [
        'title' => 'Deuterium Package',
        'description' => 'Upon activation you receive a daily production of deuterium.',
    ],
    'collector' => [
        'title' => 'Collector',
        'description' => 'Increased Production (+25% mine production), Increased Energy Production (+10% energy production), Rapid Transporters (+100% speed for Transporters), Expanded Cargo Bays (+25% cargo bay for Transporters), Increased Crawler Bonus (+50% Crawler bonus), Increased Maximum Number of Crawlers (+10% more usable Crawlers with Geologist), Overload Crawler (Overload the Crawlers up to 150%), Discount on Acceleration (buildings) (+10% discount on acceleration (building))',
    ],
    'metal_package' => [
        'title' => 'Metal Package',
        'description' => 'Upon activation you receive a daily production of metal.',
    ],
    'general' => [
        'title' => 'General',
        'description' => 'Faster Combat Ships (+100% speed for combat ships), Rapid Recyclers (+100% speed for Recyclers), Economical Ships (-50% deuterium consumption for all ships), Expanded Cargo Bays (+20% cargo bay for Recyclers and Pathfinders), Hamill Manoeuvre (A small chance to immediately destroy a Deathstar once in a battle using a light fighter.), Wreckage at attack (Wreckage at attack (transport to starting planet)), More Combat Research Levels (+2 combat research levels), Additional Fleet Slots (+2 fleet slots), Additional Moon Fields (+5 additional Moon Fields), Five-percent increments for fleet speed (Detailed fleet speed settings), Discount on Acceleration (shipyard) (+10% discount on acceleration (shipyard))',
    ],
    'platinum_metal_booster' => [
        'title' => 'Platinum Metal Booster',
        'description' => '+40% more Metal Mine extraction on one planet',
    ],
    'crystal_package' => [
        'title' => 'Crystal Package',
        'description' => 'Upon activation you receive a daily production of crystal.',
    ],
    'discoverer' => [
        'title' => 'Discoverer',
        'description' => 'Research Bonus (-25% research time), Expedition Bonus (Increased gain on successful expeditions), Planet Size (+10% larger planets on colonisation), Expedition Debris Fields (Debris fields created on expeditions will be visible in the Galaxy view.), More Expeditions (+2 expeditions), Fewer Expedition Enemies (-50% chance of expedition enemies), Increased Phalanx Range (+20% phalanx range), Increased Inactive Plunder (75% loot from inactive players), Discount on Acceleration (research) (+10% discount on acceleration (research))',
    ],
    'gold_metal_booster' => [
        'title' => 'Gold Metal Booster',
        'description' => '+30% more Metal Mine extraction on one planet',
    ],
    'silver_metal_booster' => [
        'title' => 'Silver Metal Booster',
        'description' => '+20% more Metal Mine extraction on one planet',
    ],
    'silver_crystal_booster' => [
        'title' => 'Silver Crystal Booster',
        'description' => '+20% more Crystal Mine production on one planet',
    ],
    'silver_deuterium_booster' => [
        'title' => 'Silver Deuterium Booster',
        'description' => '+20% more Deuterium Synthesizer harvest on one planet',
    ],
    'platinum_crystal_booster' => [
        'title' => 'Platinum Crystal Booster',
        'description' => '+40% more Crystal Mine production on one planet',
    ],
    'platinum_deuterium_booster' => [
        'title' => 'Platinum Deuterium Booster',
        'description' => '+40% more Deuterium Synthesizer harvest on one planet',
    ],
    'platinum_planet_fields' => [
        'title' => 'Platinum Planet Fields',
        'description' => '+20 additional fields on a planet.',
    ],
    'gold_crystal_booster' => [
        'title' => 'Gold Crystal Booster',
        'description' => '+30% more Crystal Mine production on one planet',
    ],
    'gold_deuterium_booster' => [
        'title' => 'Gold Deuterium Booster',
        'description' => '+30% more Deuterium Synthesizer harvest on one planet',
    ],
    'gold_planet_fields' => [
        'title' => 'Gold Planet Fields',
        'description' => '+15 additional fields on a planet.',
    ],
    'silver_planet_fields' => [
        'title' => 'Silver Planet Fields',
        'description' => '+9 additional fields on a planet.',
    ],
    'gold_moon_fields' => [
        'title' => 'Gold Moon Fields',
        'description' => '+6 additional fields on a moon',
    ],
    'gold_m_o_o_n_s' => [
        'title' => 'Gold M.O.O.N.S.',
        'description' => 'Start an attack on your planet to create a moon.',
    ],
    'bronze_planet_fields' => [
        'title' => 'Bronze Planet Fields',
        'description' => '+4 additional fields on a planet.',
    ],
    'silver_moon_fields' => [
        'title' => 'Silver Moon Fields',
        'description' => '+4 additional fields on a moon',
    ],
    'silver_m_o_o_n_s' => [
        'title' => 'Silver M.O.O.N.S.',
        'description' => 'Start an attack on your planet to create a moon.',
    ],
    'platinum_moon_fields' => [
        'title' => 'Platinum Moon Fields',
        'description' => '+8 additional fields on a moon',
    ],
    'bronze_moon_fields' => [
        'title' => 'Bronze Moon Fields',
        'description' => '+2 additional fields on a moon',
    ],
    'bronze_m_o_o_n_s' => [
        'title' => 'Bronze M.O.O.N.S.',
        'description' => 'Start an attack on your planet to create a moon.',
    ],
    'energy_booster_silver' => [
        'title' => 'Energy Booster Silver',
        'description' => '+40% more energy production on a planet',
    ],
    'energy_booster_gold' => [
        'title' => 'Energy Booster Gold',
        'description' => '+60% more energy production on a planet',
    ],
    'energy_booster_platinum' => [
        'title' => 'Energy Booster Platinum',
        'description' => '+80% more energy production on a planet',
    ],
    'bronze_expedition_slots' => [
        'title' => 'Bronze Expedition Slots',
        'description' => '+1 additional Expedition slots',
    ],
    'silver_expedition_slots' => [
        'title' => 'Silver Expedition Slots',
        'description' => '+2 additional Expedition slots',
    ],
    'gold_expedition_slots' => [
        'title' => 'Gold Expedition Slots',
        'description' => '+3 additional Expedition slots',
    ],
    'bronze_fleet_slots' => [
        'title' => 'Bronze Fleet Slots',
        'description' => '+2 additional Fleet slots',
    ],
    'silver_fleet_slots' => [
        'title' => 'Silver Fleet Slots',
        'description' => '+4 additional Fleet slots',
    ],
    'gold_fleet_slots' => [
        'title' => 'Gold Fleet Slots',
        'description' => '+6 additional Fleet slots',
    ],
    'researchers_alliance' => [
        'title' => 'Researchers (Alliance)',
        'description' => '+10% speed to expedition destination
+5% larger planets on colonisation
Access to system phalanx: for 40,000 deuterium this can be used to scan fleet movements in whole systems, as long as these are within range.',
    ],
    'avatar_laser_cat' => [
        'title' => 'Avatar: Laser Cat',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'avatar_weightless' => [
        'title' => 'Avatar: Weightless',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'traders_alliance' => [
        'title' => 'Traders (Alliance)',
        'description' => '+10% speed for transporters
+5% production on resources and energy
+10% storage capacity on moons and planets',
    ],
    'avatar_little_alien' => [
        'title' => 'Avatar: Little Alien',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'avatar_ice_cold' => [
        'title' => 'Avatar: Ice Cold',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'warriors_alliance' => [
        'title' => 'Warriors (Alliance)',
        'description' => '+10% speed for ships flying between alliance members
+1 combat research levels
+1 espionage research levels
Access to espionage system: sends the selected number of espionage probes out to scan a whole system. You can set the type of celestial body to research, the time since the last espionage attack or desired player activity.',
    ],
    'avatar_augmented' => [
        'title' => 'Avatar: Augmented',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'avatar_cyberspace' => [
        'title' => 'Avatar: Cyberspace',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'avatar_retro_kitties' => [
        'title' => 'Avatar: Retro Kitties',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'avatar_fate' => [
        'title' => 'Avatar: Fate',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'expedition_resource_booster_10_bronze' => [
        'title' => 'Expedition Resource Booster (10%) Bronze',
        'description' => '+10% expedition resources',
    ],
    'avatar_warbringer' => [
        'title' => 'Avatar: Warbringer',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'avatar_burning_rage' => [
        'title' => 'Avatar: Burning Rage',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'expedition_resource_booster_15_bronze' => [
        'title' => 'Expedition Resource Booster (15%) Bronze',
        'description' => '+15% expedition resources',
    ],
    'avatar_commander_kitty' => [
        'title' => 'Avatar: Commander Kitty',
        'description' => 'Select this avatar in your player profile to apply it and give your profile a personal touch. This item will be unlocked for all universes on your account. Please note that the synchronisation between universes may take some time.',
    ],
    'expedition_computer_bronze' => [
        'title' => 'Expedition Computer Bronze',
        'description' => 'Increased chance of better expedition results',
    ],
    'expedition_resource_booster_20_bronze' => [
        'title' => 'Expedition Resource Booster (20%) Bronze',
        'description' => '+20% expedition resources',
    ],
    'expedition_resource_booster_25_bronze' => [
        'title' => 'Expedition Resource Booster (25%) Bronze',
        'description' => '+25% expedition resources',
    ],
    'expedition_resource_booster_40_bronze' => [
        'title' => 'Expedition Resource Booster (40%) Bronze',
        'description' => '+40% expedition resources',
    ],
    'scrap_merchant_offer_81' => [
        'title' => 'Scrap Merchant Offer: 81%',
        'description' => '81% offer at the Scrap Merchant',
    ],
    'expedition_resource_booster_30_bronze' => [
        'title' => 'Expedition Resource Booster (30%) Bronze',
        'description' => '+30% expedition resources',
    ],
    'scrap_merchant_offer_77' => [
        'title' => 'Scrap Merchant Offer: 77%',
        'description' => '77% offer at the Scrap Merchant',
    ],
    'scrap_merchant_offer_83' => [
        'title' => 'Scrap Merchant Offer: 83%',
        'description' => '83% offer at the Scrap Merchant',
    ],
    'expedition_resource_booster_35_bronze' => [
        'title' => 'Expedition Resource Booster (35%) Bronze',
        'description' => '+35% expedition resources',
    ],
    'scrap_merchant_offer_79' => [
        'title' => 'Scrap Merchant Offer: 79%',
        'description' => '79% offer at the Scrap Merchant',
    ],
    'scrap_merchant_offer_85' => [
        'title' => 'Scrap Merchant Offer: 85%',
        'description' => '85% offer at the Scrap Merchant',
    ],
    'resource_booster_15_bronze' => [
        'title' => 'Resource Booster (15%) Bronze',
        'description' => '+15% more resource production (Metal/Crystal/Deuterium) on a planet',
    ],
    'resource_booster_20_bronze' => [
        'title' => 'Resource Booster (20%) Bronze',
        'description' => '+20% more resource production (Metal/Crystal/Deuterium) on a planet',
    ],
    'resource_booster_25_bronze' => [
        'title' => 'Resource Booster (25%) Bronze',
        'description' => '+25% more resource production (Metal/Crystal/Deuterium) on a planet',
    ],
    'resource_booster_40_bronze' => [
        'title' => 'Resource Booster (40%) Bronze',
        'description' => '+40% more resource production (Metal/Crystal/Deuterium) on a planet',
    ],
    'resource_booster_30_bronze' => [
        'title' => 'Resource Booster (30%) Bronze',
        'description' => '+30% more resource production (Metal/Crystal/Deuterium) on a planet',
    ],
    'anomaly_computer_gold' => [
        'title' => 'Anomaly Computer Gold (100% – 140%)',
        'description' => 'Improves the level of your anomaly missions.',
    ],
    'lithium_production_epic_x2' => [
        'title' => 'Lithium Production Epic x2',
        'description' => 'Increases your Lithium production.',
    ],
    'orion_resource_booster_10' => [
        'title' => 'Orion Resource Booster Bronze +10%',
        'description' => 'Increases the metal, crystal and deuterium you receive from Orion missions.',
    ],
    'orion_resource_booster_15' => [
        'title' => 'Orion Resource Booster Silver +15%',
        'description' => 'Increases the metal, crystal and deuterium you receive from Orion missions.',
    ],
    'orion_resource_booster_20' => [
        'title' => 'Orion Resource Booster Silver +20%',
        'description' => 'Increases the metal, crystal and deuterium you receive from Orion missions.',
    ],
    'orion_resource_booster_25' => [
        'title' => 'Orion Resource Booster Gold +25%',
        'description' => 'Increases the metal, crystal and deuterium you receive from Orion missions.',
    ],
    'orion_resource_booster_30' => [
        'title' => 'Orion Resource Booster Gold +30%',
        'description' => 'Increases the metal, crystal and deuterium you receive from Orion missions.',
    ],
    'orion_resource_booster_35' => [
        'title' => 'Orion Resource Booster Epic +35%',
        'description' => 'Increases the metal, crystal and deuterium you receive from Orion missions.',
    ],
    'orion_resource_booster_40' => [
        'title' => 'Orion Resource Booster Epic +40%',
        'description' => 'Increases the metal, crystal and deuterium you receive from Orion missions.',
    ],
    'orion_ship_booster_10' => [
        'title' => 'Orion Ship Booster Bronze +10%',
        'description' => 'Increases the number of ships you receive from Orion missions.',
    ],
    'orion_ship_booster_15' => [
        'title' => 'Orion Ship Booster Silver +15%',
        'description' => 'Increases the number of ships you receive from Orion missions.',
    ],
    'orion_ship_booster_20' => [
        'title' => 'Orion Ship Booster Silver +20%',
        'description' => 'Increases the number of ships you receive from Orion missions.',
    ],
    'orion_ship_booster_25' => [
        'title' => 'Orion Ship Booster Gold +25%',
        'description' => 'Increases the number of ships you receive from Orion missions.',
    ],
    'orion_ship_booster_30' => [
        'title' => 'Orion Ship Booster Gold +30%',
        'description' => 'Increases the number of ships you receive from Orion missions.',
    ],
    'orion_ship_booster_35' => [
        'title' => 'Orion Ship Booster Epic +35%',
        'description' => 'Increases the number of ships you receive from Orion missions.',
    ],
    'orion_ship_booster_40' => [
        'title' => 'Orion Ship Booster Epic +40%',
        'description' => 'Increases the number of ships you receive from Orion missions.',
    ],
    'bronze_metal_booster' => [
        'title' => 'Bronze Metal Booster',
        'description' => '+10% more Metal Mine extraction on one planet',
    ],
    'bronze_crystal_booster' => [
        'title' => 'Bronze Crystal Booster',
        'description' => '+10% more Crystal Mine production on one planet',
    ],
    'bronze_deuterium_booster' => [
        'title' => 'Bronze Deuterium Booster',
        'description' => '+10% more Deuterium Synthesizer harvest on one planet',
    ],
    'energy_booster_bronze' => [
        'title' => 'Energy Booster Bronze',
        'description' => '+20% more energy production on a planet',
    ],
    'kraken_bronze' => [
        'title' => 'KRAKEN Bronze',
        'description' => 'Reduces the building time of buildings currently under construction by 30m.',
    ],
    'kraken_silver' => [
        'title' => 'KRAKEN Silver',
        'description' => 'Reduces the building time of buildings currently under construction by 2h.',
    ],
    'kraken_gold' => [
        'title' => 'KRAKEN Gold',
        'description' => 'Reduces the building time of buildings currently under construction by 6h.',
    ],
    'detroid_bronze' => [
        'title' => 'DETROID Bronze',
        'description' => 'Reduces the construction time of current shipyard-contracts by 30m.',
    ],
    'detroid_silver' => [
        'title' => 'DETROID Silver',
        'description' => 'Reduces the construction time of current shipyard-contracts by 2h.',
    ],
    'detroid_gold' => [
        'title' => 'DETROID Gold',
        'description' => 'Reduces the construction time of current shipyard-contracts by 6h.',
    ],
    'newtron_bronze' => [
        'title' => 'NEWTRON Bronze',
        'description' => 'Reduces research time for all research that is currently in progress by 30m.',
    ],
    'newtron_silver' => [
        'title' => 'NEWTRON Silver',
        'description' => 'Reduces research time for all research that is currently in progress by 2h.',
    ],
    'newtron_gold' => [
        'title' => 'NEWTRON Gold',
        'description' => 'Reduces research time for all research that is currently in progress by 6h.',
    ],
    'detroid_silver_artefact' => [
        'title' => 'DETROID Silver',
        'description' => 'Reduces the construction time of current Shipyard contracts on a planet by 2h.',
    ],
    'kraken_silver_artefact' => [
        'title' => 'KRAKEN Silver',
        'description' => 'Reduces the building time of buildings currently under construction on a planet by 2h.',
    ],
    'kraken_gold_lifeforms' => [
        'title' => 'KRAKEN Gold (Lifeforms)',
        'description' => 'Reduces the building time of buildings currently under construction on a planet by 6h.',
    ],
    'newtron_gold_lifeforms' => [
        'title' => 'NEWTRON Gold (Lifeforms)',
        'description' => 'Reduces the research time of research currently in progress on a planet by 6h.',
    ],
    'expedition_turbo' => [
        'title' => 'Expedition Turbo',
        'description' => 'Reduces expedition delays by 75%',
    ],
    'deuterium_package_16_h' => [
        'title' => 'Deuterium Package (16 h)',
        'description' => '+ Deuterium (16 hours of daily production)',
    ],
    'artefact_package_2_000' => [
        'title' => 'Artefact Package (2,000)',
        'description' => '+2,000 Artefacts',
    ],
    'lifeform_experience_40_000' => [
        'title' => 'Lifeform Experience (40,000)',
        'description' => '+40,000 lifeform experience (discovered lifeforms)',
    ],
    'detroid_platinum_mecha_shipyard' => [
        'title' => 'DETROID Platinum (Mecha Shipyard)',
        'description' => 'Reduces the construction time of current Shipyard contracts on a planet by 1d.',
    ],
    'metal_package_20_h' => [
        'title' => 'Metal Package (20 h)',
        'description' => '+ Metal (20 hours of daily production)',
    ],
    'kraken_platinum' => [
        'title' => 'KRAKEN Platinum',
        'description' => 'Reduces the building time of buildings currently under construction on a planet by 1d.',
    ],
    'artefact_package_1_000' => [
        'title' => 'Artefact Package (1,000)',
        'description' => '+1,000 Artefacts',
    ],
    'item_robotics_factory' => [
        'title' => '[Item] Robotics Factory+',
        'description' => 'Robotic factories provide construction robots to aid in the construction of buildings. Each level increases the speed of the upgrade of buildings.



Note: The item can only be activated if no building is under construction.',
    ],
];
