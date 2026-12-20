<?php

return [
    // Species names as live OGame (English) shows them.
    'species' => [
        'none'    => 'No lifeforms',
        'humans'  => 'Humans',
        // TODO: verify against original OGame text (live may write the apostrophe as an acute accent).
        'rocktal' => 'Rock\'tal',
        'mechas'  => 'Mechas',
        'kaelesh' => 'Kaelesh',
    ],

    // TODO: verify against original OGame text (functional messages of the lifeform page).
    'error' => [
        // Written to fit (live: the lifeform cannot be deactivated while the Mecha Shipyard builds).
        'mecha_shipyard_busy' => 'The lifeform cannot be changed while the Mecha Shipyard is building.',
        'disabled'      => 'Lifeforms are not enabled in this universe.',
        'not_a_planet'  => 'Lifeforms can only live on planets.',
        'no_species'    => 'This planet has no lifeform yet.',
        // AI-TRANSLATED: verify against original OGame text
        'unknown_object' => 'This technology is not available on this planet.',
        'wrong_species' => 'This building belongs to another lifeform.',
        'queue_full'    => 'Maximum number of items already in queue.',
        'research_not_in_slot' => 'This research is not in one of the planet\'s research slots.',
        'wrong_slot'    => 'This research does not fit this slot.',
        'slot_busy'     => 'The research in this slot is in the research queue.',
        'slot_not_empty' => 'Single technologies cannot be changed. Reset the tier to choose again.',
        'species_not_discovered' => 'You have not discovered this lifeform yet.',
        'not_enough_artefacts' => 'You do not have enough artefacts.',
        'nothing_to_reset' => 'No tech to reset.',
        'nothing_to_restore' => 'There is no previous choice to restore.',
        'reset_cooldown'     => 'The next free reset of this tier is not possible yet.',
        'reset_paid_unavailable' => 'A reset for Dark Matter is not available.',
        'reset_dark_matter'  => 'There is not enough dark matter available',
        'xp_out_of_range' => 'The experience level must be between 0 and :max.',
        'vacation_mode' => 'You cannot do this while in vacation mode.',
        // TODO: verify against original OGame text
        'not_enough_resources' => 'Not enough resources.',
        // TODO: verify against original OGame text
        'population_too_low' => 'The population of this research tier is too low for this slot.',
    ],

    // Lifeforms page (select / deactivate the planet's lifeform). Labels and the notice as live shows them.
    'settings' => [
        'notice'      => 'Once the lifeform has been resettled on this planet, you have the option to settle one of the previously discovered lifeforms.',
        'notice_list' => [
            'Population will be reset.',
            'Food will be reset.',
            'All active lifeform construction queues will be cancelled and the raw materials reclaimed.',
            'Exploration ships dispatched from this planet will abort their flights.',
            'If no research for discovering lifeforms is available after deactivating, all exploration ships from all planets will abort their flights.',
            'All building and research levels will be restored on reactivation.',
        ],
        'description' => 'Description',
        'usage'       => 'Usage:',
        'level_xp'    => 'Level :level: :xp/:next XP',
        'level_max'   => 'Level :level',
        'tech_bonus'  => 'Lifeform tech bonus: :bonus %',
        'select'      => 'Select',
        'deactivate'  => 'Deactivate',
        // AI-TRANSLATED: verify against original OGame text
        'deactivate_question' => 'Do you really want to deactivate the lifeform of this planet?',
        // AI-TRANSLATED: verify against original OGame text
        'select_question' => 'Do you really want to settle :species on this planet?',
        // Written for OGameX, not the original OGame text: replace with the live descriptions.
        'species_text' => [
            'humans' => [
                'description' => 'Humans spread across the universe after mastering hyperdrive travel and are now the most common lifeform in this part of the galaxy. They are versatile traders and researchers who adapt quickly to new worlds.',
                'usage'       => 'A balanced lifeform: steady food production and population growth, and research that raises resource production on all planets. Humans do not enhance any class bonus.',
            ],
            'rocktal' => [
                'description' => 'The Rock\'tal come from planetoids close to their sun, where only mineral-eating life survives. Their stony bodies made them masters of mining and of building with little material and energy.',
                'usage'       => 'Mining specialists: cheaper and more efficient construction and resource extraction, but slower population growth and less food. Rock\'tal enhance the Collector class bonus.',
            ],
            'mechas' => [
                'description' => 'The Mechas are machine intelligences linked by a shared neural network. Free of emotion, they copy themselves faster than any other lifeform and constantly look for new opportunities.',
                'usage'       => 'Mechas grow their population quickly and build and repair fleets fast. They enhance the General class bonus.',
            ],
            'kaelesh' => [
                'description' => 'The Kaelesh are born between the folds of space and time and roam the universe until they choose a world to settle. Their travels gave them deep knowledge of the galaxy\'s secrets.',
                'usage'       => 'Research and exploration specialists: shorter research and expedition times, more successful expeditions with fewer lost fleets, and little need for food. Kaelesh enhance the Discoverer class bonus.',
            ],
        ],
    ],

    // TODO: verify against original OGame text (labels of the plain lifeform page).
    'page' => [
        'title'           => 'Lifeform',
        'species'         => 'Lifeform',
        'switch_hint'     => 'Changing the lifeform keeps all levels; running lifeform constructions and research are cancelled and refunded.',
        'no_species_hint' => 'Choose a lifeform for this planet.',
        'buildings'       => 'Lifeform Buildings',
        'research'        => 'Lifeform Research',
        'queue'           => 'Queue',
        'queue_empty'     => 'Nothing in the queue.',
        'waiting'         => 'Waiting',
        'name'            => 'Name',
        'level'           => 'Level',
        'costs_next'      => 'Costs (metal / crystal / deuterium)',
        'duration'        => 'Duration',
        'energy'          => 'Energy use',
        'improve'         => 'Improve',
        'research_button' => 'Research',
        'cancel'          => 'Cancel',
        // AI-TRANSLATED: verify against original OGame text
        'cancel_question'   => 'Do you really want to cancel :title level :level?',
        // AI-TRANSLATED: verify against original OGame text
        'halve_question'    => 'Do you want to reduce the time of the current order by 50% of its total time for <span style="font-weight: bold;">:cost Dark Matter</span>?',
        // AI-TRANSLATED: verify against original OGame text
        'complete_question' => 'Do you want to immediately complete the current order for <span style="font-weight: bold;">:cost Dark Matter</span>?',
        'slot'            => 'Slot',
        'tier'            => 'Tier',
        'experience'      => 'Experience',
        'set'             => 'Set',
        // Live text of the Lifeforms page on a moon.
        'management_not_possible' => 'Lifeform management not possible.',
        // TODO: verify against original OGame text
        'development'     => 'Lifeform Development',
        // TODO: verify against original OGame text
        'lifeforms'       => 'Lifeforms',
        // TODO: verify against original OGame text
        'tier_research'   => 'Tier :tier Research',
        // TODO: verify against original OGame text
        'inactive'        => 'Inactive',
        // TODO: verify against original OGame text
        'population_warning' => 'Research is deactivated if the population falls below the required number.',
        // TODO: verify against original OGame text
        'tier_population'    => 'Population',
        // TODO: verify against original OGame text
        'population_required' => 'Population required',
        // TODO: verify against original OGame text
        'reset_tier'         => 'Reset Tier :tier',
        // Live: artefacts_collected, select_technology, no_tech_to_reset; the rest written to fit.
        'artefacts_collected' => 'Artefacts collected: :amount/:cap',
        'select_technology'  => 'Select technology for the slot: :slot',
        'no_tech_to_reset'   => 'No tech to reset.',
        'reset_tier_confirm' => 'Reset this tier? Its technologies have to be chosen again; the levels are kept. You can restore the previous choice within 60 minutes.',
        'restore_tier'       => 'Restore previous choice',
        'reset_tier_paid'    => 'Reset Tier :tier (:price DM)',
        'free_reset_in'      => 'Next free reset in :time',
        'reset_cooldown_hint' => 'A free reset blocks the next free reset of the tier for :hours hours per selected technology.',
        'free'               => 'free',
        'artefacts_cost'     => ':amount artefacts',
        'choose'             => 'Choose',
        'random_technology'  => 'Random technology of a discovered lifeform',
        // TODO: verify against original OGame text
        'research_slot_hint' => 'Click a research to see its costs. To choose other technologies, reset their tier.',
    ],

    // All Lifeform Player Bonuses page (texts from a live screenshot).
    // TODO: verify against original OGame text
    'bonuses' => [
        'button'                 => 'Lifeform Player Bonuses',
        'title'                  => 'All Lifeform Player Bonuses',
        'resource_settings'      => 'Resource settings',
        'xp_title'               => 'Lifeform experience level bonus',
        'level'                  => 'Level',
        'bonus'                  => 'Bonus',
        'global_title'           => 'Global Lifeform Tech Bonus',
        'resource_group'         => 'Resource bonuses',
        'metal'                  => 'Metal',
        'crystal'                => 'Crystal',
        'deuterium'              => 'Deuterium',
        'storage'                => 'Storage capacity',
        'expedition_group'       => 'Expedition Technology',
        'expedition_dark_matter' => 'Dark Matter Discovery Bonus',
        'expedition_resources'   => 'Resource Discovery Bonus',
        'expedition_ships'       => 'Ship Wreck Amount Bonus',
        'total'                  => 'Total',
        'ships_title'            => 'Ship bonuses',
        'defenses_title'         => 'Defensive bonuses',
        'structural_integrity'   => 'Structural Integrity',
        'shield'                 => 'Shield Strength',
        'weapon'                 => 'Attack Strength',
        'speed'                  => 'Speed',
        'cargo'                  => 'Cargo Capacity',
        'fuel'                   => 'Fuel consumption',
        'max'                    => 'Max.',
        'reductions_title'       => 'Cost and time reduction',
        'cost'                   => 'Cost',
        'time'                   => 'Time',
        'classes_title'          => 'Character class bonuses',
        'misc_title'             => 'Misc.',
        'exploration_speed'      => 'Exploration Flight Fleet Speed Bonus',
        'slot'                   => 'Slot',
        'no_bonus'               => 'No lifeform research adds to this bonus.',
    ],

    // Overview boxes (live OGame text).
    'overview' => [
        'buildings_title'        => 'Lifeform Buildings',
        'buildings_idle'         => 'No buildings in construction.',
        'buildings_idle_tooltip' => 'The lifeforms are not currently constructing any buildings. Click here to view buildings.',
        'buildings_link'         => 'View Buildings',
        'research_title'         => 'Lifeform Research',
        'research_idle'          => 'There is no research in progress at the moment.',
        'research_idle_tooltip'  => 'There is currently no research in progress. Click here to view lifeform techs.',
        'research_link'          => 'View Lifeform Development',
    ],

    // Lifeform building and research names (live OGame English names as public tools list them).
    // TODO: verify against original OGame text (spelling of hyphens, apostrophes and brackets).
    'objects' => [
        // Buildings
        'lf_residential_sector'                    => 'Residential Sector',
        'lf_biosphere_farm'                        => 'Biosphere Farm',
        'lf_research_centre'                       => 'Research Centre',
        'lf_academy_of_sciences'                   => 'Academy of Sciences',
        'lf_neuro_calibration_centre'              => 'Neuro-Calibration Centre',
        'lf_high_energy_smelting'                  => 'High Energy Smelting',
        'lf_food_silo'                             => 'Food Silo',
        'lf_fusion_powered_production'             => 'Fusion-Powered Production',
        'lf_skyscraper'                            => 'Skyscraper',
        'lf_biotech_lab'                           => 'Biotech Lab',
        'lf_metropolis'                            => 'Metropolis',
        'lf_planetary_shield'                      => 'Planetary Shield',
        // Research
        'lf_intergalactic_envoys'                  => 'Intergalactic Envoys',
        'lf_high_performance_extractors'           => 'High-Performance Extractors',
        'lf_fusion_drives'                         => 'Fusion Drives',
        'lf_stealth_field_generator'               => 'Stealth Field Generator',
        'lf_orbital_den'                           => 'Orbital Den',
        'lf_research_ai'                           => 'Research AI',
        'lf_high_performance_terraformer'          => 'High-Performance Terraformer',
        'lf_enhanced_production_technologies'      => 'Enhanced Production Technologies',
        'lf_light_fighter_mk_ii'                   => 'Light Fighter Mk II',
        'lf_cruiser_mk_ii'                         => 'Cruiser Mk II',
        'lf_improved_lab_technology'               => 'Improved Lab Technology',
        'lf_plasma_terraformer'                    => 'Plasma Terraformer',
        'lf_low_temperature_drives'                => 'Low-Temperature Drives',
        'lf_bomber_mk_ii'                          => 'Bomber Mk II',
        'lf_destroyer_mk_ii'                       => 'Destroyer Mk II',
        'lf_battlecruiser_mk_ii'                   => 'Battlecruiser Mk II',
        'lf_robot_assistants'                      => 'Robot Assistants',
        'lf_supercomputer'                         => 'Supercomputer',
        'lf_meditation_enclave'                    => 'Meditation Enclave',
        'lf_crystal_farm'                          => 'Crystal Farm',
        'lf_rune_technologium'                     => 'Rune Technologium',
        'lf_rune_forge'                            => 'Rune Forge',
        'lf_oriktorium'                            => 'Oriktorium',
        'lf_magma_forge'                           => 'Magma Forge',
        'lf_disruption_chamber'                    => 'Disruption Chamber',
        'lf_megalith'                              => 'Megalith',
        'lf_crystal_refinery'                      => 'Crystal Refinery',
        'lf_deuterium_synthesiser'                 => 'Deuterium Synthesiser',
        'lf_mineral_research_centre'               => 'Mineral Research Centre',
        'lf_advanced_recycling_plant'              => 'Advanced Recycling Plant',
        'lf_volcanic_batteries'                    => 'Volcanic Batteries',
        'lf_acoustic_scanning'                     => 'Acoustic Scanning',
        'lf_high_energy_pump_systems'              => 'High Energy Pump Systems',
        'lf_cargo_hold_expansion_civilian_ships'   => 'Cargo Hold Expansion (Civilian Ships)',
        'lf_magma_powered_production'              => 'Magma-Powered Production',
        'lf_geothermal_power_plants'               => 'Geothermal Power Plants',
        'lf_depth_sounding'                        => 'Depth Sounding',
        'lf_ion_crystal_enhancement_heavy_fighter' => 'Ion Crystal Enhancement (Heavy Fighter)',
        'lf_improved_stellarator'                  => 'Improved Stellarator',
        'lf_hardened_diamond_drill_heads'          => 'Hardened Diamond Drill Heads',
        'lf_seismic_mining_technology'             => 'Seismic Mining Technology',
        'lf_magma_powered_pump_systems'            => 'Magma-Powered Pump Systems',
        'lf_ion_crystal_modules'                   => 'Ion Crystal Modules',
        'lf_optimised_silo_construction_method'    => 'Optimised Silo Construction Method',
        'lf_diamond_energy_transmitter'            => 'Diamond Energy Transmitter',
        'lf_obsidian_shield_reinforcement'         => 'Obsidian Shield Reinforcement',
        'lf_rune_shields'                          => 'Rune Shields',
        'lf_rocktal_collector_enhancement'         => 'Rock\'tal Collector Enhancement',
        'lf_assembly_line'                         => 'Assembly Line',
        'lf_fusion_cell_factory'                   => 'Fusion Cell Factory',
        'lf_robotics_research_centre'              => 'Robotics Research Centre',
        'lf_update_network'                        => 'Update Network',
        'lf_quantum_computer_centre'               => 'Quantum Computer Centre',
        'lf_automatised_assembly_centre'           => 'Automatised Assembly Centre',
        'lf_high_performance_transformer'          => 'High-Performance Transformer',
        'lf_microchip_assembly_line'               => 'Microchip Assembly Line',
        'lf_production_assembly_hall'              => 'Production Assembly Hall',
        'lf_high_performance_synthesiser'          => 'High-Performance Synthesiser',
        'lf_chip_mass_production'                  => 'Chip Mass Production',
        'lf_nano_repair_bots'                      => 'Nano Repair Bots',
        'lf_catalyser_technology'                  => 'Catalyser Technology',
        'lf_plasma_drive'                          => 'Plasma Drive',
        'lf_efficiency_module'                     => 'Efficiency Module',
        'lf_depot_ai'                              => 'Depot AI',
        'lf_general_overhaul_light_fighter'        => 'General Overhaul (Light Fighter)',
        'lf_automated_transport_lines'             => 'Automated Transport Lines',
        'lf_improved_drone_ai'                     => 'Improved Drone AI',
        'lf_experimental_recycling_technology'     => 'Experimental Recycling Technology',
        'lf_general_overhaul_cruiser'              => 'General Overhaul (Cruiser)',
        'lf_slingshot_autopilot'                   => 'Slingshot Autopilot',
        'lf_high_temperature_superconductors'      => 'High-Temperature Superconductors',
        'lf_general_overhaul_battleship'           => 'General Overhaul (Battleship)',
        'lf_artificial_swarm_intelligence'         => 'Artificial Swarm Intelligence',
        'lf_general_overhaul_battlecruiser'        => 'General Overhaul (Battlecruiser)',
        'lf_general_overhaul_bomber'               => 'General Overhaul (Bomber)',
        'lf_general_overhaul_destroyer'            => 'General Overhaul (Destroyer)',
        'lf_experimental_weapons_technology'       => 'Experimental Weapons Technology',
        'lf_mechan_general_enhancement'            => 'Mechan General Enhancement',
        'lf_sanctuary'                             => 'Sanctuary',
        'lf_antimatter_condenser'                  => 'Antimatter Condenser',
        'lf_vortex_chamber'                        => 'Vortex Chamber',
        'lf_halls_of_realisation'                  => 'Halls of Realisation',
        'lf_forum_of_transcendence'                => 'Forum of Transcendence',
        'lf_antimatter_convector'                  => 'Antimatter Convector',
        'lf_cloning_laboratory'                    => 'Cloning Laboratory',
        'lf_chrysalis_accelerator'                 => 'Chrysalis Accelerator',
        'lf_bio_modifier'                          => 'Bio Modifier',
        'lf_psionic_modulator'                     => 'Psionic Modulator',
        'lf_ship_manufacturing_hall'               => 'Ship Manufacturing Hall',
        'lf_supra_refractor'                       => 'Supra Refractor',
        'lf_heat_recovery'                         => 'Heat Recovery',
        'lf_sulphide_process'                      => 'Sulphide Process',
        'lf_psionic_network'                       => 'Psionic Network',
        'lf_telekinetic_tractor_beam'              => 'Telekinetic Tractor Beam',
        'lf_enhanced_sensor_technology'            => 'Enhanced Sensor Technology',
        'lf_neuromodal_compressor'                 => 'Neuromodal Compressor',
        'lf_neuro_interface'                       => 'Neuro-Interface',
        'lf_interplanetary_analysis_network'       => 'Interplanetary Analysis Network',
        'lf_overclocking_heavy_fighter'            => 'Overclocking (Heavy Fighter)',
        'lf_telekinetic_drive'                     => 'Telekinetic Drive',
        'lf_sixth_sense'                           => 'Sixth Sense',
        'lf_psychoharmoniser'                      => 'Psychoharmoniser',
        'lf_efficient_swarm_intelligence'          => 'Efficient Swarm Intelligence',
        'lf_overclocking_large_cargo'              => 'Overclocking (Large Cargo)',
        'lf_gravitation_sensors'                   => 'Gravitation Sensors',
        'lf_overclocking_battleship'               => 'Overclocking (Battleship)',
        'lf_psionic_shield_matrix'                 => 'Psionic Shield Matrix',
        'lf_kaelesh_discoverer_enhancement'        => 'Kaelesh Discoverer Enhancement',
    ],
    // Descriptions of the lifeform buildings and research (details panel, "more details" and tech tree tooltips), by
    // machine name; an empty text is not shown. The short descriptions are written for OGameX, not the original OGame
    // text: verify against original OGame text.
    'descriptions' => [
        // ---- Humans: buildings ----
        'lf_residential_sector' => [ // Residential Sector
            'description'      => 'The Residential Sector provides accommodation for T1 Humans. Each level increases living space and the population growth rate on the planet.',
            'description_long' => '',
        ],
        'lf_biosphere_farm' => [ // Biosphere Farm
            'description'      => 'The Biosphere Farm increases food storage capacity and food production per second with each level.',
            'description_long' => '',
        ],
        'lf_research_centre' => [ // Research Centre
            'description'      => 'The Research Centre unlocks the Human technology tree. Each level reduces the cost and duration of researching Human technologies.',
            'description_long' => '',
        ],
        'lf_academy_of_sciences' => [ // Academy of Sciences
            'description'      => 'At the Academy of Sciences, T1 Humans are trained up into T2 Humans. Each level increases the number of T2 individuals that can be trained.',
            'description_long' => '',
        ],
        'lf_neuro_calibration_centre' => [ // Neuro-Calibration Centre
            'description'      => 'T2 Humans are trained up into T3 Humans in the Neuro-Calibration Centre. Each level increases the number of T3 individuals that can be trained.',
            'description_long' => '',
        ],
        'lf_high_energy_smelting' => [ // High Energy Smelting
            'description'      => 'High Energy Smelting increases the planet\'s metal production with each level.',
            'description_long' => '',
        ],
        'lf_food_silo' => [ // Food Silo
            'description'      => 'The Food Silo allows food to be distributed more efficiently. Each level increases the maximum food storage, reduces food consumption of T1 Humans, and increases the growth speed of all Human tiers.',
            'description_long' => '',
        ],
        'lf_fusion_powered_production' => [ // Fusion-Powered Production
            'description'      => 'Fusion-Powered Production increases crystal and deuterium production on the planet with each level.',
            'description_long' => '',
        ],
        'lf_skyscraper' => [ // Skyscraper
            'description'      => 'The Skyscraper provides accommodation for numerous individuals. Each level increases the maximum number of Humans on the planet and the growth speed of all Human tiers.',
            'description_long' => '',
        ],
        'lf_biotech_lab' => [ // Biotech Lab
            'description'      => 'The Biotech Lab increases the planet\'s food production with each level.',
            'description_long' => '',
        ],
        'lf_metropolis' => [ // Metropolis
            'description'      => 'The Metropolis improves all technologies on this planet. Each level increases the technology bonus.',
            'description_long' => '',
        ],
        'lf_planetary_shield' => [ // Planetary Shield
            'description'      => 'The Planetary Shield protects some of the people on the planet in the event of an attack. Each level increases the percentage of the population protected.',
            'description_long' => '',
        ],
        // ---- Humans: research ----
        'lf_intergalactic_envoys' => [ // Intergalactic Envoys
            'description'      => 'Intergalactic Envoys are capable of detecting extra-terrestrial civilisations. They also reduce the duration of exploration flights to detect other lifeforms in the Galaxy view with each level.',
            'description_long' => '',
        ],
        'lf_high_performance_extractors' => [ // High-Performance Extractors
            'description'      => 'High-Performance Extractors increase the production of metal, crystals and deuterium on all planets with each level.',
            'description_long' => '',
        ],
        'lf_fusion_drives' => [ // Fusion Drives
            'description'      => 'This advancement in drive technology makes civilian ships faster. Each level increases the speed.',
            'description_long' => '',
        ],
        'lf_stealth_field_generator' => [ // Stealth Field Generator
            'description'      => 'Stealth Field Generators reduce the costs and duration of researching spy tech.',
            'description_long' => '',
        ],
        'lf_orbital_den' => [ // Orbital Den
            'description'      => 'A portion of the resource supplies will be stored here safe from plundering. Each level increases the storage capacity.',
            'description_long' => '',
        ],
        'lf_research_ai' => [ // Research AI
            'description'      => 'The Research AI allows research projects to be completed much faster. Each level increases the speed of research.',
            'description_long' => '',
        ],
        'lf_high_performance_terraformer' => [ // High-Performance Terraformer
            'description'      => 'The High-Performance Terraformer reduces the costs, energy required and duration of building the Terraformer with each level.',
            'description_long' => '',
        ],
        'lf_enhanced_production_technologies' => [ // Enhanced Production Technologies
            'description'      => 'Enhanced Production Technologies increase the production of metal, crystals and deuterium on all planets with each level.',
            'description_long' => '',
        ],
        'lf_light_fighter_mk_ii' => [ // Light Fighter Mk II
            'description'      => 'Researching the Light Fighter Mk II increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Light Fighters with each level.',
            'description_long' => '',
        ],
        'lf_cruiser_mk_ii' => [ // Cruiser Mk II
            'description'      => 'Researching the Cruiser Mk II increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Cruisers with each level.',
            'description_long' => '',
        ],
        'lf_improved_lab_technology' => [ // Improved Lab Technology
            'description'      => 'With Improved Lab Technology, research projects can be completed much faster. Each level increases the speed of research.',
            'description_long' => '',
        ],
        'lf_plasma_terraformer' => [ // Plasma Terraformer
            'description'      => 'Researching the Plasma Terraformer reduces the costs, energy required and duration of building the Terraformer with each level.',
            'description_long' => '',
        ],
        'lf_low_temperature_drives' => [ // Low-Temperature Drives
            'description'      => 'Low-Temperature Drives reduce the costs and duration of researching espionage technology.',
            'description_long' => '',
        ],
        'lf_bomber_mk_ii' => [ // Bomber Mk II
            'description'      => 'Researching the Bomber Mk II increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Bombers with each level.',
            'description_long' => '',
        ],
        'lf_destroyer_mk_ii' => [ // Destroyer Mk II
            'description'      => 'Researching the Destroyer Mk II increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Destroyers with each level.',
            'description_long' => '',
        ],
        'lf_battlecruiser_mk_ii' => [ // Battlecruiser Mk II
            'description'      => 'Researching the Battlecruiser Mk II increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Battlecruisers with each level.',
            'description_long' => '',
        ],
        'lf_robot_assistants' => [ // Robot Assistants
            'description'      => 'With Robot Assistants, research projects can be completed much faster. Each level increases the speed of research.',
            'description_long' => '',
        ],
        'lf_supercomputer' => [ // Supercomputer
            'description'      => 'With the Supercomputer, astrophysics research projects can be completed much faster. Each level increases the speed of research.',
            'description_long' => '',
        ],
        // ---- Rock'tal: buildings ----
        'lf_meditation_enclave' => [ // Meditation Enclave
            'description'      => 'The Meditation Enclave provides accommodation for T1 Rock\'tal. Each level increases the living space and growth rate on the planet.',
            'description_long' => '',
        ],
        'lf_crystal_farm' => [ // Crystal Farm
            'description'      => 'With each level, the expansion of the Crystal Farm increases the storage capacity and amount of food produced per second.',
            'description_long' => '',
        ],
        'lf_rune_technologium' => [ // Rune Technologium
            'description'      => 'The Rune Technologium unlocks the tech tree for the Rock\'tal. Each level reduces the cost and duration of research for new technologies.',
            'description_long' => '',
        ],
        'lf_rune_forge' => [ // Rune Forge
            'description'      => 'In the Rune Forge, T1 Rock\'tal are reshaped into T2 Rock\'tal. Each level increases the number of trained Rock\'tal.',
            'description_long' => '',
        ],
        'lf_oriktorium' => [ // Oriktorium
            'description'      => 'At the Oriktorium, T2 Rock\'tal are trained to become T3 Rock\'tal. Each level increases the number of trained Rock\'tal.',
            'description_long' => '',
        ],
        'lf_magma_forge' => [ // Magma Forge
            'description'      => 'The Magma Forge increases the planet\'s metal production with each level.',
            'description_long' => '',
        ],
        'lf_disruption_chamber' => [ // Disruption Chamber
            'description'      => 'The Disruption Chamber makes it possible to produce and distribute energy more efficiently. Each level increases energy production and reduces energy consumption on the planet.',
            'description_long' => '',
        ],
        'lf_megalith' => [ // Megalith
            'description'      => 'The Megalith reduces the costs and construction time for Rock\'tal-specific buildings with each level.',
            'description_long' => '',
        ],
        'lf_crystal_refinery' => [ // Crystal Refinery
            'description'      => 'The Crystal Refinery increases the planet\'s crystal production with each level.',
            'description_long' => '',
        ],
        'lf_deuterium_synthesiser' => [ // Deuterium Synthesiser
            'description'      => 'The Deuterium Synthesiser increases the production of deuterium on the planet with each level.',
            'description_long' => '',
        ],
        'lf_mineral_research_centre' => [ // Mineral Research Centre
            'description'      => 'The Mineral Research Centre reduces the construction costs for all resource production buildings with each level.',
            'description_long' => '',
        ],
        'lf_advanced_recycling_plant' => [ // Advanced Recycling Plant
            'description'      => 'The Advanced Recycling Plant makes it possible to gain resources from the debris field created following an attack. Each level increases the amount of resources gained.',
            'description_long' => '',
        ],
        // ---- Rock'tal: research ----
        'lf_volcanic_batteries' => [ // Volcanic Batteries
            'description'      => 'Volcanic Batteries increase the production of energy on all planets with each level.',
            'description_long' => '',
        ],
        'lf_acoustic_scanning' => [ // Acoustic Scanning
            'description'      => 'Researching Acoustic Scanning increases the crystal production on all planets with each level.',
            'description_long' => '',
        ],
        'lf_high_energy_pump_systems' => [ // High Energy Pump Systems
            'description'      => 'High Energy Pump Systems increase the production of deuterium on all planets with each level.',
            'description_long' => '',
        ],
        'lf_cargo_hold_expansion_civilian_ships' => [ // Cargo Hold Expansion (Civilian Ships)
            'description'      => 'The Cargo Hold Expansion increases the cargo capacity of civilian ships on all planets with each level.',
            'description_long' => '',
        ],
        'lf_magma_powered_production' => [ // Magma-Powered Production
            'description'      => 'Magma-Powered Production increases the production of metal, crystals and deuterium on all planets with each level.',
            'description_long' => '',
        ],
        'lf_geothermal_power_plants' => [ // Geothermal Power Plants
            'description'      => 'Geothermal Power Plants increase the production of energy on all planets with each level.',
            'description_long' => '',
        ],
        'lf_depth_sounding' => [ // Depth Sounding
            'description'      => 'Researching Depth Sounding increases the metal production on all planets with each level.',
            'description_long' => '',
        ],
        'lf_ion_crystal_enhancement_heavy_fighter' => [ // Ion Crystal Enhancement (Heavy Fighter)
            'description'      => 'Researching the Ion Crystal Enhancement increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Heavy Fighters with each level.',
            'description_long' => '',
        ],
        'lf_improved_stellarator' => [ // Improved Stellarator
            'description'      => 'Researching the Improved Stellarator reduces the costs and research time of plasma technology with each level.',
            'description_long' => '',
        ],
        'lf_hardened_diamond_drill_heads' => [ // Hardened Diamond Drill Heads
            'description'      => 'Hardened Diamond Drill Heads increase the metal production on all planets with each level.',
            'description_long' => '',
        ],
        'lf_seismic_mining_technology' => [ // Seismic Mining Technology
            'description'      => 'Researching Seismic Mining Technology increases the crystal production on all planets with each level.',
            'description_long' => '',
        ],
        'lf_magma_powered_pump_systems' => [ // Magma-Powered Pump Systems
            'description'      => 'Magma-Powered Pump Systems increase the production of deuterium on all planets with each level.',
            'description_long' => '',
        ],
        'lf_ion_crystal_modules' => [ // Ion Crystal Modules
            'description'      => 'With each level, Ion Crystal Modules reduce the Crawler\'s energy consumption and increase its efficiency.',
            'description_long' => '',
        ],
        'lf_optimised_silo_construction_method' => [ // Optimised Silo Construction Method
            'description'      => 'Researching the Optimised Silo Construction Method reduces the costs and research time of missile silos with each level.',
            'description_long' => '',
        ],
        'lf_diamond_energy_transmitter' => [ // Diamond Energy Transmitter
            'description'      => 'Diamond Energy Transmitters reduce the costs and research time of energy technology with each level.',
            'description_long' => '',
        ],
        'lf_obsidian_shield_reinforcement' => [ // Obsidian Shield Reinforcement
            'description'      => 'Researching the Obsidian Shield Reinforcement increases the structural integrity, shield strength as well as attack strength of defensive structures.',
            'description_long' => '',
        ],
        'lf_rune_shields' => [ // Rune Shields
            'description'      => 'Researching Rune Shields reduces the costs and duration of researching Armour Technology with each level.',
            'description_long' => '',
        ],
        'lf_rocktal_collector_enhancement' => [ // Rock'tal Collector Enhancement
            'description'      => 'The class bonuses as Collector increase with each level. All Collector bonuses increase except Crawler overloading and building acceleration discount.',
            'description_long' => '',
        ],
        // ---- Mechas: buildings ----
        'lf_assembly_line' => [ // Assembly Line
            'description'      => 'The Assembly Line provides accommodation for T1 Mechas. Each level increases the living space and growth rate on the planet.',
            'description_long' => '',
        ],
        'lf_fusion_cell_factory' => [ // Fusion Cell Factory
            'description'      => 'With each level, the expansion of the Fusion Cell Factory increases the storage capacity and amount of food produced per second.',
            'description_long' => '',
        ],
        'lf_robotics_research_centre' => [ // Robotics Research Centre
            'description'      => 'The Robotics Research Centre unlocks the tech tree for Mechas. Each level reduces the cost and duration for researching new technologies.',
            'description_long' => '',
        ],
        'lf_update_network' => [ // Update Network
            'description'      => 'T1 Mechas are trained up to become T2 Mechas via the Update Network. Each level increases the number of trained Mechas.',
            'description_long' => '',
        ],
        'lf_quantum_computer_centre' => [ // Quantum Computer Centre
            'description'      => 'At the Quantum Computer Centre, T2 Mechas are trained up to become T3 Mechas. Each level increases the number of trained Mechas.',
            'description_long' => '',
        ],
        'lf_automatised_assembly_centre' => [ // Automatised Assembly Centre
            'description'      => 'The Automatised Assembly Centre reduces the construction time of ships.',
            'description_long' => '',
        ],
        'lf_high_performance_transformer' => [ // High-Performance Transformer
            'description'      => 'Each level of the High-Performance Transformer increases energy production on the planet as well as the technology bonus.',
            'description_long' => '',
        ],
        'lf_microchip_assembly_line' => [ // Microchip Assembly Line
            'description'      => 'Improved microchips allow the Mechas to be more efficient. Each level increases food production on the planet and increases the speed at which T1, T2, and T3 Mechas grow.',
            'description_long' => '',
        ],
        'lf_production_assembly_hall' => [ // Production Assembly Hall
            'description'      => 'New Mechas can now be assembled even faster in the Production Assembly Hall. Each level increases the maximum number of Mechas on the planet and the speed at which T1, T2, and T3 Mechas grow.',
            'description_long' => '',
        ],
        'lf_high_performance_synthesiser' => [ // High-Performance Synthesiser
            'description'      => 'The High-Performance Synthesiser increases the production of deuterium on the planet with each level.',
            'description_long' => '',
        ],
        'lf_chip_mass_production' => [ // Chip Mass Production
            'description'      => 'Chip Mass Production increases the technology bonus on this planet with every level.',
            'description_long' => '',
        ],
        'lf_nano_repair_bots' => [ // Nano Repair Bots
            'description'      => 'Each level of Nano Repair Bots increases the number of ships which are left in the wreckage after a battle.',
            'description_long' => '',
        ],
        // ---- Mechas: research ----
        'lf_catalyser_technology' => [ // Catalyser Technology
            'description'      => 'Researching Catalyser Technology increases the production of deuterium on all planets with each level.',
            'description_long' => '',
        ],
        'lf_plasma_drive' => [ // Plasma Drive
            'description'      => 'Researching the Plasma Drive increases the speed of all ships (excluding Deathstars) with each level.',
            'description_long' => '',
        ],
        'lf_efficiency_module' => [ // Efficiency Module
            'description'      => 'The Efficiency Module decreases the fuel consumption of all ships with each level.',
            'description_long' => '',
        ],
        'lf_depot_ai' => [ // Depot AI
            'description'      => 'The Depot AI reduces the costs and construction time for the Alliance Depot with each level.',
            'description_long' => '',
        ],
        'lf_general_overhaul_light_fighter' => [ // General Overhaul (Light Fighter)
            'description'      => 'The general overhaul of the Light Fighter increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Light Fighters with each level.',
            'description_long' => '',
        ],
        'lf_automated_transport_lines' => [ // Automated Transport Lines
            'description'      => 'Researching Automated Transport Lines increases the production of metal, crystals and deuterium on all planets with each level.',
            'description_long' => '',
        ],
        'lf_improved_drone_ai' => [ // Improved Drone AI
            'description'      => 'Improved Drone AI reduces the costs and research time of spy technology with each level.',
            'description_long' => '',
        ],
        'lf_experimental_recycling_technology' => [ // Experimental Recycling Technology
            'description'      => 'Researching the Experimental Recycling Technology increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Recyclers with each level.',
            'description_long' => '',
        ],
        'lf_general_overhaul_cruiser' => [ // General Overhaul (Cruiser)
            'description'      => 'The general overhaul of the Cruiser increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Cruisers with each level.',
            'description_long' => '',
        ],
        'lf_slingshot_autopilot' => [ // Slingshot Autopilot
            'description'      => 'Researching the Slingshot Autopilot makes it possible to reclaim fuel when recalling the fleet. Each level increases the amount of fuel reclaimed.',
            'description_long' => '',
        ],
        'lf_high_temperature_superconductors' => [ // High-Temperature Superconductors
            'description'      => 'Researching High-Temperature Superconductors reduces the costs and research time of energy technology with each level.',
            'description_long' => '',
        ],
        'lf_general_overhaul_battleship' => [ // General Overhaul (Battleship)
            'description'      => 'The general overhaul of the Battleship increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Battleships with each level.',
            'description_long' => '',
        ],
        'lf_artificial_swarm_intelligence' => [ // Artificial Swarm Intelligence
            'description'      => 'Researching Artificial Swarm Intelligence increases the production of metal, crystals and deuterium on all planets with each level.',
            'description_long' => '',
        ],
        'lf_general_overhaul_battlecruiser' => [ // General Overhaul (Battlecruiser)
            'description'      => 'The general overhaul of the Battlecruiser increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Battlecruisers with each level.',
            'description_long' => '',
        ],
        'lf_general_overhaul_bomber' => [ // General Overhaul (Bomber)
            'description'      => 'The general overhaul of the Bomber increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Bombers with each level.',
            'description_long' => '',
        ],
        'lf_general_overhaul_destroyer' => [ // General Overhaul (Destroyer)
            'description'      => 'The general overhaul of the Destroyer increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Destroyers with each level.',
            'description_long' => '',
        ],
        'lf_experimental_weapons_technology' => [ // Experimental Weapons Technology
            'description'      => 'Researching Experimental Weapons Technology reduces the costs and research time of weapons technology with each level.',
            'description_long' => '',
        ],
        'lf_mechan_general_enhancement' => [ // Mechan General Enhancement
            'description'      => 'The class bonuses as General increase with each level. All General bonuses increase except: small chance to destroy a Deathstar with a Light Fighter, wreckage transport, detailed fleet speed settings, and shipyard acceleration discount.',
            'description_long' => '',
        ],
        // ---- Kaelesh: buildings ----
        'lf_sanctuary' => [ // Sanctuary
            'description'      => 'The Sanctuary provides accommodation for T1 Kaelesh. Each level increases the living space and growth rate on the planet.',
            'description_long' => '',
        ],
        'lf_antimatter_condenser' => [ // Antimatter Condenser
            'description'      => 'With each level, the expansion of the Antimatter Condenser increases the storage capacity and amount of food produced per second.',
            'description_long' => '',
        ],
        'lf_vortex_chamber' => [ // Vortex Chamber
            'description'      => 'The Vortex Chamber unlocks the tech tree for the Kaelesh. Each level reduces the cost and duration of research for new technologies.',
            'description_long' => '',
        ],
        'lf_halls_of_realisation' => [ // Halls of Realisation
            'description'      => 'Within the Halls of Realisation, T1 Kaelesh are trained up into T2 Kaelesh. Each level increases the number of trained Kaelesh.',
            'description_long' => '',
        ],
        'lf_forum_of_transcendence' => [ // Forum of Transcendence
            'description'      => 'In the Forum of Transcendence, T2 Kaelesh are trained up into T3 Kaelesh. Each level increases the number of trained Kaelesh.',
            'description_long' => '',
        ],
        'lf_antimatter_convector' => [ // Antimatter Convector
            'description'      => 'The Antimatter Convector reduces the food consumption on this planet.',
            'description_long' => '',
        ],
        'lf_cloning_laboratory' => [ // Cloning Laboratory
            'description'      => 'The Cloning Laboratory increases the speed at which T1, T2, and T3 Kaelesh grow.',
            'description_long' => '',
        ],
        'lf_chrysalis_accelerator' => [ // Chrysalis Accelerator
            'description'      => 'Each level, the Chrysalis Accelerator increases the maximum number of Kaelesh on the planet and the speed at which T1, T2, and T3 Kaelesh grow.',
            'description_long' => '',
        ],
        'lf_bio_modifier' => [ // Bio Modifier
            'description'      => 'The Bio Modifier increases the number of planet fields on the planet with each level.',
            'description_long' => '',
        ],
        'lf_psionic_modulator' => [ // Psionic Modulator
            'description'      => 'Each level of the Psionic Modulator reduces the requirements for all technology slots on the planet.',
            'description_long' => '',
        ],
        'lf_ship_manufacturing_hall' => [ // Ship Manufacturing Hall
            'description'      => 'The Ship Manufacturing Hall reduces the construction time of ships with each level.',
            'description_long' => '',
        ],
        'lf_supra_refractor' => [ // Supra Refractor
            'description'      => 'With each level, the Supra Refractor increases the chance of a moon being created around a planet, as well as the size of that moon (max. 9,400 fields).',
            'description_long' => '',
        ],
        // ---- Kaelesh: research ----
        'lf_heat_recovery' => [ // Heat Recovery
            'description'      => 'Researching Heat Recovery decreases the fuel consumption of all ships with each level.',
            'description_long' => '',
        ],
        'lf_sulphide_process' => [ // Sulphide Process
            'description'      => 'Researching the Sulphide Process increases the production of deuterium on all planets with each level.',
            'description_long' => '',
        ],
        'lf_psionic_network' => [ // Psionic Network
            'description'      => 'Strengthening the Psionic Network reduces the chance of losing ships on expeditions with every level.',
            'description_long' => '',
        ],
        'lf_telekinetic_tractor_beam' => [ // Telekinetic Tractor Beam
            'description'      => 'Increases the number of ships which are found on expeditions.',
            'description_long' => '',
        ],
        'lf_enhanced_sensor_technology' => [ // Enhanced Sensor Technology
            'description'      => 'Researching Enhanced Sensor Technology increases the amount of resources that can be earned on expeditions with each level.',
            'description_long' => '',
        ],
        'lf_neuromodal_compressor' => [ // Neuromodal Compressor
            'description'      => 'Researching the Neuromodal Compressor increases the cargo capacity of civilian ships on all planets with each level.',
            'description_long' => '',
        ],
        'lf_neuro_interface' => [ // Neuro-Interface
            'description'      => 'With the Neuro-Interface, research projects can be completed much faster. Each level increases the speed of research.',
            'description_long' => '',
        ],
        'lf_interplanetary_analysis_network' => [ // Interplanetary Analysis Network
            'description'      => 'Enhancing the Interplanetary Analysis Network increases the range of all phalanx scans.',
            'description_long' => '',
        ],
        'lf_overclocking_heavy_fighter' => [ // Overclocking (Heavy Fighter)
            'description'      => 'Overclocking the Heavy Fighter systems increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Heavy Fighters with each level.',
            'description_long' => '',
        ],
        'lf_telekinetic_drive' => [ // Telekinetic Drive
            'description'      => 'Developing the Telekinetic Drive increases fleet speed on expeditions with every level.',
            'description_long' => '',
        ],
        'lf_sixth_sense' => [ // Sixth Sense
            'description'      => 'Sharpening the Sixth Sense increases the amount of resources that can be earned on expeditions with each level.',
            'description_long' => '',
        ],
        'lf_psychoharmoniser' => [ // Psychoharmoniser
            'description'      => 'Researching the Psychoharmoniser increases the production of metal, crystals and deuterium on all planets with each level.',
            'description_long' => '',
        ],
        'lf_efficient_swarm_intelligence' => [ // Efficient Swarm Intelligence
            'description'      => 'Efficient Swarm Intelligence allows regular and lifeform research projects to be completed much faster. Each level increases the speed of research.',
            'description_long' => '',
        ],
        'lf_overclocking_large_cargo' => [ // Overclocking (Large Cargo)
            'description'      => 'Overclocking Large Cargo ships increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Large Cargo ships with each level.',
            'description_long' => '',
        ],
        'lf_gravitation_sensors' => [ // Gravitation Sensors
            'description'      => 'Gravitation Sensors increase the amount of Dark Matter that can be earned on expeditions with each level.',
            'description_long' => '',
        ],
        'lf_overclocking_battleship' => [ // Overclocking (Battleship)
            'description'      => 'Overclocking the Battleship increases the structural integrity, shield strength, firepower, cargo capacity and basic speed of Battleships with each level.',
            'description_long' => '',
        ],
        'lf_psionic_shield_matrix' => [ // Psionic Shield Matrix
            'description'      => 'Enhancing the Psionic Shield Matrix reduces the costs and research time of shield technology with each level.',
            'description_long' => '',
        ],
        'lf_kaelesh_discoverer_enhancement' => [ // Kaelesh Discoverer Enhancement
            'description'      => 'The class bonuses as Discoverer increase with each level. All Discoverer bonuses increase except: debris fields on expeditions visible in Galaxy view, loot from inactive players, and research acceleration discount.',
            'description_long' => '',
        ],
    ],
];
