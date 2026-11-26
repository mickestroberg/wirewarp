# WireWarp

A vector flight game in the browser: an endless wireframe city at night, yellow holes to fly through, a world that flips upside down, wormholes between levels, and new challenges on every level.

## Files

```
index.html        the whole game (HTML, CSS, JS in one file)
music/menu.mp3    start screen theme (intro + loop, loop points in code: MENU_LS / MENU_LE)
music/pads.mp3    flight loop, pads/synths stem   } 32-bar loop, 113 BPM, F minor
music/bass.mp3    flight loop, bass stem          } all three start in sync and
music/drums.mp3   flight loop, drums stem         } loop at LOOP_START..LOOP_START+LOOP_LEN
music/wormhole.mp3  one-shot played during a warp
```

Music made in Suno (Pro plan). Sound effects are synthesized live with Web Audio, so there are no SFX files.

## Run locally

The music is loaded with `fetch`, which does not work from `file://`. Serve the folder:

```
python -m http.server 8000      # then open http://localhost:8000
# or
npx serve .
```

## Publish

Hosted on GitHub Pages (repo `mickestroberg/wirewarp`, branch `main`, root folder) at https://wirewarp.strobergs.se.
The `CNAME` file sets the custom domain; DNS at One.com has `wirewarp CNAME mickestroberg.github.io`.

To publish a new version:

```
.\publish.ps1 "what changed"
```

The share address is set in `index.html`: `const SITE='wirewarp.strobergs.se';`

## Dependencies

- three.js r128 from cdnjs (one `<script>` tag)
- VT323 font from Google Fonts

## Where things live in index.html

- `lvlCfg(L)` – difficulty and which challenges each level unlocks
- `buildCity(L)` – city generation (seeded; daily run = same seed for everyone)
- `sfx` – synthesized sound effects + adaptive music mixer (`MIX` table per game state)
- `frame(t)` – main loop: dive intro, flight, warp tunnel, exit, collisions
- `shareImage()` / `resultText()` – share card and Wordle-style result text

## Controls

Arrows/WASD, mouse (desktop) or drag (touch). Left/right click = rotate the world 90°.
F = fullscreen, M = sound on/off.

## Ideas parked for later

- AI agent league via MCP (headless sim, fixed seeds, replays)
- Attract mode / screensaver with autopilot
- Online high-score list
