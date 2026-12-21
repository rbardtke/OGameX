<?php

namespace OGame\Services;

use InvalidArgumentException;

/**
 * Service for module view slot injection.
 *
 * A core Blade view renders a named slot with @moduleSlot('slot.name'). Module
 * providers register a renderer callable for that slot, which receives the data
 * array the view passes (documented per slot below, empty when none) and returns
 * an HTML string. Core views are only ever modified at
 * these explicit, documented boundaries.
 *
 * Slots are additive and renderer output is plain HTML appended at a fixed
 * position. No slot may inject JavaScript or replace arbitrary core markup,
 * except the four layout asset slots (ingame.head, ingame.body.end, outgame.head,
 * outgame.body.end), which exist for a module's <meta>, <link> and <script> tags.
 *
 * Available slot names:
 *   admin.modules — a module's admin controls, rendered on the Modules admin page
 *   admin.menu    — extra links in the classic admin bar; each renderer returns one or more <li> items
 *   ingame.menu   — extra entries at the end of the game's left menu, as <li> items in the menu's markup
 *   ingame.menu.facilities — extra left menu entries right after Facilities (same <li> markup as ingame.menu)
 *   ingame.menu.research — extra left menu entries right after Research (same <li> markup as ingame.menu)
 *   ingame.menu.shop     — extra left menu entries right after the Shop (same <li> markup as ingame.menu)
 *   ingame.commanderbar  — extra icons at the start of the commander bar (left of the class icon), each a
 *                          `<div class="fleft">`; data: planet (PlanetService, the current planet or moon)
 *   overview.buildings   — extra boxes under the overview page's buildings box; data: planet (PlanetService)
 *   overview.research    — extra boxes under the overview page's research box; data: planet (PlanetService)
 *   resources.settings   — extra <tr> rows (7 columns) at the top of the resource settings table
 *   messages.espionage.actions — extra footer buttons of an espionage report (each a <gradient-button sq28>), after
 *                   its API button; data: api_key (string), message_id (int).
 *   ingame.head      — extra tags at the end of the in-game layout's <head> (<meta>, <link>, <script>)
 *   ingame.body.end  — extra markup and <script> tags at the end of the in-game layout's <body>
 *   outgame.head     — the same for the login/registration layout's <head>
 *   outgame.body.end — the same for the end of the login/registration layout's <body>
 *   alliance.tabs — extra tabs on the player's own alliance page; data: alliance (Alliance), member (AllianceMember|null).
 *                   A tab is an <li> whose link has the core `navi` class and a `rel` URL returning the tab's HTML.
 */
class ModuleSlotService
{
    /**
     * Core-owned extension points. Modules may append content only at these
     * explicit boundaries; this keeps core views and module upgrades safe.
     */
    public const SLOTS = [
        'admin.modules',
        'admin.menu',
        'alliance.tabs',
        'ingame.menu',
        'ingame.menu.facilities',
        'ingame.menu.research',
        'ingame.menu.shop',
        'ingame.commanderbar',
        'overview.buildings',
        'overview.research',
        'resources.settings',
        'messages.espionage.actions',
        'ingame.head',
        'ingame.body.end',
        'outgame.head',
        'outgame.body.end',
    ];

    /** @var array<string, array<callable>> */
    private static array $slots = [];

    /**
     * Register a renderer callable for a named slot.
     *
     * @param string   $slot     The slot name, e.g. 'admin.modules'
     * @param callable $renderer Receives array $data, returns HTML string
     */
    public static function register(string $slot, callable $renderer): void
    {
        if (!in_array($slot, self::SLOTS, true)) {
            throw new InvalidArgumentException(sprintf(
                'Unknown module view slot [%s]. Supported slots: %s.',
                $slot,
                implode(', ', self::SLOTS),
            ));
        }

        self::$slots[$slot][] = $renderer;
    }

    /**
     * Render all registered callables for a slot and return concatenated HTML.
     *
     * @param string               $slot
     * @param array<string, mixed> $data
     * @return string
     */
    public static function render(string $slot, array $data = []): string
    {
        $html = '';
        foreach (self::$slots[$slot] ?? [] as $renderer) {
            $html .= $renderer($data);
        }

        return $html;
    }

    /**
     * Returns true if at least one renderer is registered for the slot.
     */
    public static function hasSlot(string $slot): bool
    {
        return !empty(self::$slots[$slot]);
    }

    /**
     * Clear all registered slot renderers. Intended for use in tests only.
     */
    public static function resetSlots(): void
    {
        self::$slots = [];
    }
}
