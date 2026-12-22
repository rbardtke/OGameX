# OGame main stylesheet

Gameforge's main in-game stylesheet, split by what it styles. It used to be one 41,475-line file,
`resources/css/ingame/469500b3cd5158332fb20a56b14b2c.css`; each file here is a continuous part of it, unchanged, and
joined in name order they are identical to the old file.

- **Order matters.** In CSS a later rule wins over an earlier one of the same weight, so these files must stay in
  name order. `resources/css/ingame.css` imports them one by one in that order; a new file needs its own `@import`
  line at its place. Numbers go in steps of 10 so a new file can sit between two existing ones.
- **Names** come from the selectors each part mostly styles (e.g. `#galaxyContent` → `galaxy-content`).
- The built stylesheet is the same as before the split, apart from one jQuery UI licence comment that the bundler now
  keeps at the top.
