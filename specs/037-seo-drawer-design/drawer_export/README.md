# SEO Editor Drawer — Design package

Standalone export of the redesigned post SEO editor side drawer.

## Run it
Open `Editor Drawer.html` in a browser. The drawer opens by default; close and re-open it via the button.

## Files
- `Editor Drawer.html` — demo host that mounts the drawer over a blank page.
- `editor-drawer.jsx` — the drawer component + five tab components (General, Social, Advanced, Schema, AI).
- `styles.css` — all drawer styles plus base design tokens.
- `icons.jsx` — inline SVG icon set used by the drawer.
- `components.jsx` — shared primitives (Pill, DotPill, Toggle, Ring, Bar, Tag, Field, Avatar, etc.).
- `data.jsx` — mock data (only `SCORE` is read by the drawer).

## Integration into your plugin
1. Mount `<EditorDrawer post={post} onClose={...}/>` whenever the user clicks a post row.
2. Pass `post = { id, title, url }` as a minimum; the drawer's internal state defaults are placeholder — wire each tab's `useState` to your REST endpoints.
3. The drawer uses these CSS variables: `--accent`, `--surface`, `--surface-2`, `--ink`, `--ink-2`, `--ink-3`, `--line`, `--line-2`, `--green`, `--gold`, `--red`, `--radius`. Drop these into your existing token set or import the relevant block from `styles.css`.
4. Strip the demo `<Demo/>` mount in `Editor Drawer.html` — that's just to view it.
