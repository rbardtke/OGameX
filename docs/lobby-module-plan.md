# Lobby module: plan

An optional module (`Modules/Lobby`), off by default, that replaces the login, registration and password pages with
a new, responsive design. Switched off, the current pages stay exactly as they are. Concept screenshots:
desktop and phone (sent in the session); the concept HTML is the starting point for the stylesheet.

## Design (concept 3)

The layout of today's live OGame start page, with OGameX's own content and background:

- Slim top bar: OGameX wordmark (chrome text with a gold X), links to News / Universes / Rules and the language;
  on phones the wordmark centred with a menu button.
- One card in the middle with **Log in** / **Register** tabs (active tab light blue, the other dark), a blue gradient
  body in a dark metal frame, white input fields with bold labels, the universe picker, "Stay logged in",
  "Forgot your password?" and a big green button (Log in / Register).
- Side panels in the same metal frame: left a short OGameX pitch, right News and Links (board, Discord, rules,
  GitHub). On tablets and phones they stack under the card.
- **3D background:** one WebGL fragment shader renders the scene: parallax layers of twinkling stars, a nebula with
  dust lanes, a distant sun, and a slowly rotating **lava planet** modelled on the reference image: bulging dark
  basalt plates (cellular noise with domain warping) separated by glowing lava cracks of varying width, finer veins
  inside the plates, a molten flow on one side, and a deep turquoise crater lake with a hot orange-magenta rim. The
  lava glows on the night side too. A small cratered moon orbits it, and about a dozen tumbling asteroids drift
  through the scene in front of and behind the planet. Mouse movement (tilt on phones) shifts the layers by
  different amounts, plus a slow sway, so the scene feels alive. No images or libraries; ~70 % resolution, paused
  when the tab is hidden, a still frame with `prefers-reduced-motion`, a CSS gradient without WebGL.
- Not taken over from live: the games bar, Facebook / Google sign-up, and any of Gameforge's artwork.
- Concept files: `concept3.html` (layout) and `concept5.html` (layout with this background).

## Status (built)

Built: stages 1 to 3 plus a universe panel.

- Core: `OGame\Contracts\OutgamePages` (login, register, forgot, reset) resolved per request by Fortify, with
  `ClassicOutgamePages` as the default; `OGame\Contracts\LoginUniverses` gives both designs the same universe list
  (`SingleLoginUniverse`, or MultiUniverse's `LobbyLoginUniverses` with speeds and player counts cached for 5
  minutes). `/register`, `/forgot-password` and `/reset-password/{token}` now work with the classic page too, and the
  missing `password_reset_tokens` table is added, so password resets work for the first time.
- Module: the card with Log in / Register tabs (links without JS, no reload with JS), errors, ban and status
  messages, "Stay logged in", the forgot / reset cards, a Universes panel (speeds, players, closed), Rules and source
  code links, legal texts in a dialog, language links, phone menu. MobileLayout's classic-page styles stay off it.
- Assets: lobby.css 2.6 KB, lobby.js 1.3 KB, space.js 5 KB gzipped (8.7 KB together).
- Tests: classic pages and reset flow, Lobby pages and sign-in, failed registration reopening the Register tab,
  module off, and every MultiUniverse test again with the Lobby on plus a reset reaching the lobby account.

Not built yet (later):

- The 3D scene needs another pass (agreed). It has only been run under software rendering here; check speed on
  real phones and GPUs.
- News block, hero texts and their admin settings (settings are per universe under MultiUniverse; decide where
  Lobby settings live first). About section, password reveal.
- Two-factor and confirm-password pages: OGameX has no in-game page to switch on two-factor, so they are not part
  of the contract.

## How it plugs in

1. **Core hook (small):** `app/Contracts/OutgamePages.php` with `login()`, `register()`, `forgotPassword()`,
   `resetPassword(Request)` returning views. Core binds `DefaultOutgamePages` (today's `outgame.login`, and proper
   register / forgot / reset views, which also fixes today's 500 on `/register` and `/forgot-password`).
   `FortifyServiceProvider` asks the contract instead of naming `outgame.login`.
2. **Module:** binds `LobbyOutgamePages` when enabled; its own Blade views under `lobby::`, one layout.
3. **Same sign-in:** forms post to Fortify's existing routes (`login`, `register`, `password.email`,
   `password.update`) with the same field names (`email`, `password`, `uni`, `remember`), so sessions, CSRF, bans and
   validation keep working. Errors and the ban message show inside the card.
4. **MultiUniverse:** the universe list comes from the same `$loginUniverses` data the current page uses; each
   universe shows name, open/closed, economy and fleet speed, lifeforms on/off and player count. Only open universes
   appear under Register. Subdomain setups preselect their universe.

## Pages

- `/login`: card with Log in / Register tabs (no reload), universe picker, "Stay logged in", "Forgot your password?".
- `/register`: same card on the Register tab (direct link works).
- `/forgot-password` and `/reset-password/{token}`: single-purpose cards in the same layout.
- Sections linked from the header: About (feature cards), Universes (all universes with their settings, like
  today's "universe characteristics" overlay), News, Rules / Legal (the existing rules and legal texts).
- Footer: version, Rules, Legal, Privacy, language switcher (the same languages as today).

## Admin settings (Admin Panel and classic server settings)

- News entries (title, date, text; newest three on the page).
- Hero texts (title, lead) with the defaults above.
- Which universes are listed, and a "featured" universe preselected for new players.
- Show/hide the feature cards and the news block.

## Assets and size

- Plain CSS, the WebGL background (~5 KB gzipped) and a few lines of vanilla JS (tabs, login panel, password reveal). No
  jQuery, no outgame bundle on these pages.
- Served like MobileLayout's assets (one CSS and one JS file, version from mtimes, gzip by nginx), target well
  under 20 KB compressed in total, against ~131 KB (outgame JS + CSS) today.
- Accessible: real labels, focus outlines, works without JS (tabs fall back to two sections; universe cards to a
  `<select>`).

## Texts

All text through `t_lobby.php` in the module (`__('lobby::t_lobby.…')`). The texts are OGameX's own, not OGame
strings, so English is written fresh; other languages start as marked AI placeholders.

## Stages

1. Core contract + default pages (including fixed register / forgot / reset views) + tests that the current login
   still renders and the Fortify routes work.
2. Module skeleton, layout, stylesheet from the concept, login + register card wired to Fortify; module on/off tests.
3. Forgot / reset password pages, universe cards with MultiUniverse data, errors and ban message.
4. About / Universes / News / Rules sections, admin settings.
5. Phone and tablet pass, no-JS fallbacks, accessibility check; browser checks at 375 / 768 / 1280 / 1920.

## Checks

- Feature tests: login with valid and wrong credentials, banned account, registration with and without
  MultiUniverse, password reset mail and reset; all with the module on and off.
- Browser: each page at four sizes, no console errors, keyboard-only login.
- Tool chain and full suite.

## Open choices

- Module on by default once finished, or keep the classic pages as default.
- Hero texts and feature list wording (defaults above).
- Planet style (colours, ring, a second moon or a burning planet like today's art), and whether the background can
  be switched off in the options for slow devices.
