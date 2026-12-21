# Mobile layout module: plan

An optional module (`Modules/MobileLayout`), off by default, that makes the in-game
pages usable on phones. It is an OGameX extra, not live parity: live's in-game
pages are desktop-only.

## Rules

- **Only phones change.** Every mobile style sits inside
  `@media (max-width: 899px)`. On a desktop browser nothing matches, so the page is
  exactly as today, even with the module on.
- **Touch changes only on touch devices.** Tap behaviour depends on
  `@media (pointer: coarse)`, so a touchscreen laptop with a mouse keeps hover.
- **No user-agent detection** on the server.
- **"Desktop view" opt-out.** A link in the mobile menu switches that browser back
  to the full desktop layout (saved in `localStorage`); a link in the footer switches
  back.
- **Core stays untouched** apart from two new module slots. The original OGame CSS
  and JS are not edited, so upstream merges stay clean.
- **Admin Panel is excluded**: it has its own layout.

## What the current layout looks like

- `resources/views/ingame/layouts/main.blade.php` (2,067 lines) builds every
  in-game page: `#siteHeader`, `#pageContent` (fixed **990 px**), `#top` /
  `#bar` / `#resourcesbarcomponent`, `#commandercomponent`, `#links` (left menu),
  `#middle` (page content, ~654–670 px), `#rechts` (planet list, 137 px),
  `#siteFooter`.
- **No viewport meta tag.** Phones render the page at ~980 px and zoom out, so
  media queries never trigger. The module must add
  `<meta name="viewport" content="width=device-width, initial-scale=1">`.
- The main stylesheet (`469500b3…css`, 41k lines) has **892 fixed widths of
  100 px or more**, **467 absolute positions** and no media queries.
- `<body>` is hard-coded `class="… no-touch"`. The original CSS already has
  `.touch` / `.no-touch` rules, so these classes only need setting correctly.
- `tooltips.js` already handles touch: the first tap shows a tooltip, a second
  tap clicks. Tooltips need positioning inside the screen, not a rewrite.
- About 40 views are AJAX partials (overlays, dialogs, event list, merchant,
  directives, ACS invites, item panels). They open in jQuery UI dialogs with fixed
  widths.
- Modules already add HTML through `@moduleSlot(...)` /
  `ModuleSlotService::register()`, but no slot reaches `<head>` or the end of
  `<body>`.

## Approach

Two techniques, chosen per area:

1. **Reflow** the frame: header, resource bar, menus, planet list, event list,
   dialogs, simple lists and tables. These become full-width, stacked or
   scrollable.
2. **Fit-to-width** for pages drawn as pixel-exact scenes: building/research/
   shipyard tile grids, the galaxy table, the Orion scanner and tracks, the
   lifeform tiles and the combat report. Here `#middle`'s content box keeps its
   desktop width and is scaled down with CSS `zoom` (supported in all current
   browsers) to the screen width. One rule covers dozens of pages without
   rebuilding them, and taps still land on the right element, which a
   `transform: scale()` would get wrong.

Areas where scaling makes text unreadable (under ~360 px wide) can be moved to
reflow later, page by page.

## Stages

### 0. Core hooks (small, in core)
- Add `ingame.head` and `ingame.body.end` to `ModuleSlotService::SLOTS` and place
  `@moduleSlot('ingame.head')` / `@moduleSlot('ingame.body.end')` in
  `main.blade.php`.
- Test: with no module registered the layout output is unchanged.

### 1. Module skeleton and the frame
- `Modules/MobileLayout` copied from the HelloWorld skeleton: `module.json`,
  service provider, its own built `mobile.css` / `mobile.js`, served the way the
  CombatSimulator serves its assets.
- `ingame.head` adds the viewport meta tag, the stylesheet and a tiny inline
  script that sets `html.ogx-desktop-view` from `localStorage` before the page is
  painted (no flash). The script also swaps the viewport meta to `width=1000` for
  desktop view.
- Mobile styles are written as
  `@media (max-width: 899px) { html:not(.ogx-desktop-view) … }`.
- The frame:
  - `#pageContent` 100% wide; `#links` and `#rechts` hidden;
  - a fixed top bar with a ☰ button (left menu as a slide-in drawer), the current
    planet's name and picture (planet list as a second drawer) and the event-list
    toggle;
  - resource bar on two compact rows (metal, crystal, deuterium, energy, then
    Dark Matter, food/population, Lithium when Orion is on), with tooltips on tap;
  - officers bar and admin bar collapsed into the menu drawer;
  - fleet event list full width, rows wrapped;
  - footer and chat bar out of the way of the content;
  - "Desktop view" link in the drawer.

### 2. Main pages
Overview, Resources, Facilities, Research, Shipyard, Defence, Fleet dispatch
(three steps), Galaxy, Messages, Alliance, Highscore, Options, Shop/Inventory,
Merchant.
- Fit-to-width for the tile grids and the galaxy table.
- Reflow for the details panel under a tile (costs, time, build buttons, +5/+10)
  so the buttons are full-size and tappable.
- Messages: tabs scroll sideways, message list full width, reports fit-to-width.
- Fleet dispatch: ship grid fit-to-width, step 2/3 forms reflowed, the mission
  icons wrap.

### 3. Touch
- Set `touch` instead of `no-touch` on `<body>` for `pointer: coarse` devices,
  so the original touch CSS applies.
- Keep tooltips inside the screen (max width 100vw − 16 px, flipped above/below).
- Tap outside closes a tooltip or drawer.
- Minimum 40 px tap targets for menu entries, planet list, build buttons.

### 4. Dialogs and overlays
jQuery UI dialogs and the overlay windows (directives, merchant, ACS invites,
jump gate, item panel, notes, buddies, share, expedition templates): full screen
below 900 px, close button kept in reach, content scrolls inside.

### 5. Module pages
Lifeform (buildings, research, lifeforms), Orion (scanner, missions, production,
Control Centre), Empire, Universe Rewards, Artefact Shop, Directives, Combat
Simulator (own app: only checked, adjusted if needed).

### 6. Login and registration (optional)
The outgame pages use their own layout and stylesheet; same approach, small.

## Checks for every stage

- In the browser pane at 375 × 812 (phone), 768 × 1024 (tablet upright) and
  desktop: desktop pixel-identical to before, phone and tablet usable.
- Feature tests: the head slot adds the viewport meta and stylesheet only when
  the module is on; the layout is unchanged with the module off.
- Rector, Pint, PHPStan, full suite; `npm run build` for the module assets.

## Open choices

- Breakpoint: 900 px (tablets upright get the mobile layout) or 768 px.
- Galaxy view: fit-to-width first (fast), or a real reflowed list per position
  (more work, readable on small phones).
- Whether the module should be on by default once finished.
