<?php

namespace OGame\Contracts;

/**
 * The universes offered on the login and registration pages.
 *
 * Core binds OGame\Services\SingleLoginUniverse (this server's one universe); the MultiUniverse module binds its own
 * implementation with every universe of the lobby. Both login designs (the classic page and the Lobby module) read
 * the list from here, so they always offer the same universes.
 */
interface LoginUniverses
{
    /**
     * Every universe, in display order. Each entry:
     * - slug: string, the value posted as "uni"
     * - name: string, display name
     * - open: bool, whether new players can register there
     * - economy, fleet, players: int|null, the economy speed, fleet speed and player count when known cheaply
     *   (null when reading them would cost a query per universe)
     *
     * @return list<array{slug: string, name: string, open: bool, economy: int|null, fleet: int|null, players: int|null}>
     */
    public function universes(): array;

    /**
     * Slug of the universe preselected in the forms.
     */
    public function selected(): string;
}
