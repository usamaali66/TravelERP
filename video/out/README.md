# Your Flight Hub Ltd promo video

Everything for the promo video lives in this `video/` folder. The app itself is not touched: recordings run against a **separate database** (`yourflights_video`) filled with clearly fake demo data.

All commands run from `video/` in a terminal where Node and PHP are on the PATH (Laragon terminal), for example:

```bash
cd D:\laragon\www\newportal\video
```

## Outputs (`out/`)

| File | What |
|---|---|
| `YourFlightHub_Promo_Main.mp4` | Main video, 3:08, 1920x1080, 30 fps, H.264 |
| `YourFlightHub_Promo_45s.mp4` | 45-second highlights cut |
| `YourFlightHub_Promo_Vertical.mp4` | 9:16 teaser, 20 s, 1080x1920 |
| `YourFlightHub_Promo_Main.srt` | Subtitles (voice-over lines) for the main video |
| `poster.png` | 1920x1080 thumbnail |
| `script.md` | Scene-by-scene script with timecodes and voice-over lines |
| `REPORT.md` | Coverage, QA evidence and notes |

## Change text or timing (no code)

1. Edit `scenes.json`: each scene has `duration` (seconds), `headline`, `sub`, `chips`, `voiceover`, `card` (text-card corner: `bl`, `br`, `tl`, `tr`), `clips` (which recording, `from` = start second inside it, optional `duration`) and optional `zoom` (`at` second, `hold` seconds, `x`/`y` point on the 1920x1080 page, `scale`).
   `brand`, `tagline` and `contactLine` (empty = clean end card) are at the top. `cuts.highlights` and `cuts.vertical` list the scenes and lengths of the short cuts.
2. Colours, font, logo and text sizes are in `theme.json`.
3. Re-render:

```bash
npm run render
```

Other renders: `npm run render:highlights`, `npm run render:vertical`, `npm run render:poster`, or all four with `npm run render:all`. Preview and scrub in the browser with `npm run studio`.

## Use your own logo

Put the file in `public/brand/` (for example `public/brand/logo.png`, ideally a transparent PNG or SVG that works on a light background) and set `"logo": "brand/logo.png"` in `theme.json`, then render again. Until then the app's own plane mark (`public/brand/mark.svg`) is used.

## Re-record the screens

1. Start the app against the video database (leave it running in its own terminal):

```bash
npm run app:serve
```

2. Record everything. This rebuilds the video database first (fresh schema, base seed, `DemoSeeder`, `tools/demo-extras.php`, then the app's reminder and alert commands once), signs the demo roles in off-camera, and writes `public/clips/*.mp4`:

```bash
npm run record
```

Record only some clips (no database reset): `node record/scenes.mjs dashboard payments`. Clip names and their on-camera steps are in `record/scenes.mjs`. Recording uses the installed Google Chrome in headless mode and captures at 2880x1620 so zooms stay sharp.

Video database settings (test values only) are in `.env.video` (git-ignored). It points the app at `yourflights_video` on `http://127.0.0.1:8090`, sets a generated demo password and turns off outgoing mail and Discord.

## Add a voice-over or music

- Music: put a track you hold a licence for at `public/music.mp3`, then in `src/Cut.jsx` add `<Audio src={staticFile('music.mp3')} volume={0.6} />` (import `Audio` from `remotion`) inside the `Cut` component, and render again. The current renders are silent.
- Voice-over: record the lines from `script.md` (one file per scene, or one long file timed to the timecodes), save as `public/voiceover.mp3`, and add it the same way.

## Folder map

```
video/
  scenes.json        all text, timings, clip windows, zooms, short cuts
  theme.json         colours, font, logo, sizes
  src/               Remotion compositions (Root.jsx, Cut.jsx, timeline.js)
  record/            Playwright recorder: lib.mjs (capture, cursor, blur), scenes.mjs (one entry per clip), auth.mjs
  tools/             app.mjs (runs the app on the video DB), reset-db.mjs, demo-extras.php, check-clips.mjs, captions.mjs
  public/clips/      recorded clips (generated)
  public/fonts/      Manrope (the app's own font, OFL)
  public/brand/      logo
  out/               final files
  qa/                QA frames and contact sheets
```

## Licences

- Remotion is free for individuals and companies with up to 3 employees; larger companies need a Remotion company licence (remotion.dev/license).
- Manrope font: SIL Open Font License. No stock footage, music or third-party images are used.
