# OGame client code

Gameforge's in-game client script, split by feature. It used to be one 41,000-line file,
`resources/js/ingame/e7c74974620fa35b197315ebdbb8c2.js`; each file here is a continuous part of it, unchanged.

- **Load order = file name order.** The build (`vite.config.js`, `ogameClientFiles()`) joins these files in name
  order, in place of the old file, into the one classic `ingame` script. Numbers go in steps of 10 so a new file can
  sit between two existing ones.
- **`vendor-*` files** are third-party jQuery plugins that came embedded in the bundle (cookie, markItUp,
  mousewheel, tablesorter, validationEngine, wipetouch, mCustomScrollbar, select2, Spinners, Tipped).
- **Load-order check.** Everything is still one script, so function declarations work from anywhere. Variables,
  objects, prototype methods and jQuery plugins only exist once their file has run. `scripts/check-js-load-order.mjs`
  runs with every build and fails it when code that runs while loading uses something a later file defines.
- **Upstream changes.** Upstream still has the single file. `node scripts/ogame-client-upstream.mjs upstream/main`
  lists each upstream change to it with the file here it belongs to. `split-map.json` records which lines of the
  original each file holds.
