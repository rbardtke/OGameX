<?php

// Admin texts of the MultiUniverse module; OGame has no admin pages, so they are OGameX's own.
return [
    'title' => 'Universes',
    'not_installed' => 'The lobby is not installed yet. Run this command once to make it and to import this universe and its players:',
    'lobby' => 'Lobby database: :database. Every universe below has its own database and its own server settings.',
    'col_id' => 'Id',
    'col_name' => 'Name',
    'col_database' => 'Database',
    'col_players' => 'Players',
    'col_host' => 'Own address',
    'col_open' => 'Open',
    'col_sort' => 'Order',
    'save' => 'Save',
    'saved' => 'Changes saved!',
    'host_placeholder' => 'optional, e.g. s2.example.com',
    'settings_hint' => 'The name and all game settings of a universe are set on its Server settings page while playing in it. Closed universes accept no new players.',
    'new_universe' => 'New universe',
    'create' => 'Create',
    'creating' => 'Creating...',
    'create_hint' => 'Creates the database and runs every migration; this takes up to a minute.',
    'created' => 'Universe :name is ready.',
    'universe_closed' => 'This universe accepts no new players.',
    // AI-TRANSLATED: verify against original OGame text
    'host_invalid' => 'The own address must be a host name such as s2.example.com, with a port if needed (s2.example.com:8080), but without https:// or a path.',
    // AI-TRANSLATED: verify against original OGame text
    'host_taken' => 'Another universe already uses this address.',
    // AI-TRANSLATED: verify against original OGame text
    'email_taken' => 'Another player of this universe already uses this email address.',
];
