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

Hosted on the One.com web space at https://wirewarp.strobergs.se (subdomain `wirewarp`, PHP needed for the
top list). The source also lives on GitHub (`mickestroberg/wirewarp`) as a backup; GitHub Pages is turned off for the repo.

To publish a new version (commits + pushes to GitHub, then uploads with scp; you type the SFTP password):

```
.\publish.ps1 "what changed"            # index.html + api/
.\publish.ps1 "what changed" -Music     # also the music folder
```

The SFTP host, user and remote folder are parameters at the top of `publish.ps1`.

The share address is set in `index.html`: `const SITE='wirewarp.strobergs.se';`

## Shared daily top list (PHP)

`api/scores.php` keeps today's top list for the Daily run (one JSON file per day in `api/data/`,
blocked from the web by `api/data/.htaccess`). Needs PHP 7.4+, no database. GitHub Pages cannot run
PHP, which is why the whole site lives on One.com. The game calls `api/scores.php` on its own host
(`const API=` in `index.html`). If the game is ever served from another domain, set `API` to the full URL and
add that domain to `ALLOWED_ORIGINS` in `scores.php`.

The `api/data/` folder must be writable by PHP (it is created automatically if missing).
If the API cannot be reached, the game just hides the list.

In the game: after a Daily run that makes today's top 10, the crash screen asks for 1–3 initials
(letters/digits, remembered on the device). Every posted score counts for three lists: **today**, **this week**
(ISO week, UTC, `scores-week-2026-W48.json`) and **all time** (`scores-all.json`); `?board=week|all` reads them.
The crash screen and the start screen (top 3) have TODAY / WEEK / ALL TIME tabs.
**Ghost:** every Daily run records its flight (10 samples/s per level: position, attitude, score). When a run takes
first place, that recording is posted with the score and saved as `api/data/ghost-DAY.json`. Later Daily runs show
it as a red wire plane with a translucent hull with the leader's initials and a trail, plus `GHOST ABC · YOU +/-N` in the HUD
(toggle on the start screen). Code: `recStep()` / `ghostStep()` in `index.html`, `clean_ghost()` in `scores.php`.

Limits in `scores.php`: top 10 shown, 50 kept per day, at most 60 posts per visitor and day,
files older than 60 days are deleted. Scores come from the browser, so a determined cheater can post fake ones.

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
F = fullscreen, M = sound on/off, Esc/P = pause, C = chase camera / cockpit view (`placeCamera()`).
Brake for tight turns: hold Space/Shift, tap the screen (short burst) or hold a second finger. Braking costs speed
(and points), and the level-6 hunter gains on you.

Buildings have dark opaque walls (`matFill`, holes cut out by `fillGeo()`), so a near building hides the wires
behind it. Every wall has floor lines every `BAND` metres, and every roof has a brighter outline with a glowing dot
on each corner, so even a wall that fills the screen is visible. `buildCity()` also makes sure there is never a
blind wall right behind a hole: the next building in line from a tunnel exit gets its own hole at about the same
height (a chain to thread) or is cut down below the hole's floor. The building your current line will hit within `WARN_S` seconds flashes white (`aheadHit()`), and the
one you crash into turns red.

From level 6 a crimson hunter flies your exact route `st.chase.d` metres behind (breadcrumbs every 2 m,
`huntStep()`), shown in a rear-view mirror at the top of the screen (`renderRear()`).

## Party mode

Behind the start menu, and in the PARTY MODE event (from level 2, 9 s, score ×2), the city turns into a spectrum
meter: an `AnalyserNode` on the music bus (`sfx.bands()`, auto-levelled per band) drives the height of every plain
building, each column of the city is one band, colours run through the rainbow, the floor lines light up like LED
segments, and the roof dots hang on as falling peak markers. Buildings with a hole stay still; a bar never grows up
into you from below. Without music (sound not unlocked yet) it dances to a built-in 113 BPM beat.
Code: `partyStep()` and the city loop in `frame()`.

## How to play (demo)

The start screen has no page of rules. **▶ HOW TO PLAY** runs a ~90 s autopiloted demo instead: short scenes, each a
hard cut with one caption (steer, fly low, holes, brake, flip, 90° turn, wormhole and warp, then one scene per level's
new thing). It also starts by itself after 40 s with nothing happening on the start screen (attract mode); any tap or
key ends it. The real game runs underneath with `st.demo` set: `demoPilot()` replaces the controls (it follows the
streets at x = 0, ±160… and z = 0, ±200…), crashes are off, and events are forced with `st.forceEv`. The scenes are
the `SCENES` list in `index.html`.

## Ideas parked for later

- AI agent league via MCP (headless sim, fixed seeds, replays)
