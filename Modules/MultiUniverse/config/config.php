<?php

return [
    'name' => 'MultiUniverse',

    // Database that holds the lobby: accounts, the universe list and the login sessions.
    // Defaults to the first universe's database name with "_lobby" appended.
    'lobby_database' => env('MULTIUNIVERSE_LOBBY_DATABASE'),
];
