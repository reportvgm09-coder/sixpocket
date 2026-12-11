# Design reference

These files show what the approved design looks like. They are not app code.

- `prototype/sixpocket-mobile.html` is the clickable phone prototype that was signed off. It needs no other files, so you can open it in any browser. Use it as the visual reference for the customer site. Its live statuses and times are made-up examples, with the clock fixed at Thu 10 Dec, 7:42 PM.
- `prototype/mobile-src.html` is the source of the prototype. `build_mock.py` inlines the fonts and assets into one file:
  `python3 build_mock.py mobile-src.html sixpocket-mobile.html <@fontsource dir> ../assets`
  The fonts come from the npm packages `@fontsource/saira-condensed` and `@fontsource/saira`.
- `assets/` holds the baked images the customer site uses:
  - Table tops, wood and balls, cut from the client's snooker and pool 3D models.
  - Sprite sheets of the character, rendered from the client's character model. `man.json` holds the frame sizes and anchor points.
- `asset-pipeline/` holds the scripts that made those images:
  - `make_assets.py <models dir> <out dir>` bakes the cloth, wood and ball images. The models dir needs the unzipped `snooker/` and `pool/` archives.
  - `render/pose.html` together with `render/run.js` poses the character with Three.js in headless Chromium and saves the frames. Before running it, put `hero.fbx` (from `source/hero.zip` in the character archive) and `man_t256.png` in `render/assets/`, then run `npm i` in `render/`.
  - `make_sprites.py <frames dir> <out dir>` packs the frames into WebP sprite sheets and writes `man.json`.

The 3D model files themselves (about 350 MB) are not in the repo and are never served to visitors. Before launch, check that their licences allow commercial use (see the design doc, section 12).
