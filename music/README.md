# Chronos bundled music

Three instrumental beds used by the Chronos film/storyboard player.

- **License:** [CC0-1.0](https://creativecommons.org/publicdomain/zero/1.0/) (public domain dedication). No attribution required.
- **Source:** `generated` — synthesised from scratch by `scripts/build-music.py` with sine/triangle oscillators and ffmpeg (`aecho` reverb, gentle lowpass, limiter). No samples, no recordings, no downloads, no third-party assets, so the files are free of any upstream rights.
- **Format:** Ogg Vorbis, 44.1 kHz stereo, ~64 kbps, peak ≤ −1 dBFS.
- **Duration:** 95 s / 110 s / 85 s, seamlessly loop-friendly DJ beds (fade in/out are trimmed into the track, the last 4 s fade to silence).

| id | title | bpm | duration | mood |
| --- | --- | --- | --- | --- |
| `golden-hour` | Golden Hour | 92 | 95 s | warm |
| `quiet-morning` | Quiet Morning | 72 | 110 s | calm |
| `paper-lanterns` | Paper Lanterns | 104 | 85 s | gentle motion |

Each track is a I–V–vi–IV progression in a major key (D, C, G), played by soft
triangle/sine pads, a low sine-ish bass, soft plucked chord tones and a sparse
melody line. `golden-hour` is the warmest/fullest, `quiet-morning` the slowest
and sparsest, `paper-lanterns` adds gentle eighth-note motion.

## Rebuilding

Only Python 3 (standard library) and `ffmpeg`/`ffprobe` on `PATH` are needed:

```sh
python3 scripts/build-music.py            # rebuild all .ogg + .beats.json
python3 scripts/build-music.py --verify   # verify committed files only
```

The script prints a verification table (duration, beat count, peak level) and
exits non-zero if anything is off. Rendering is deterministic: the same script
and the same ffmpeg build produce byte-identical files, so the beat maps always
match the audio. If the local ffmpeg has `libvorbis` it is used, otherwise the
script falls back to ffmpeg's native Vorbis encoder; both write `.ogg`.

## Beat map format

The app reads `<id>.beats.json` next to each audio file, so previews and
renders cut on exactly the same beats without analysing audio at runtime.
One file per track, e.g. `golden-hour.beats.json`:

```json
{
 "id": "golden-hour",
 "title": "Golden Hour",
 "bpm": 92,
 "durationMs": 95000,
 "license": "CC0-1.0",
 "source": "generated",
 "mood": "warm",
 "beats": [0, 652, 1304, 1957, ...]
}
```

| key | type | meaning |
| --- | --- | --- |
| `id` | string | stable track id, matches the audio file name (`<id>.ogg`) |
| `title` | string | display title |
| `bpm` | int | tempo, beats per minute |
| `durationMs` | int | track length in milliseconds (exact) |
| `license` | string | always `CC0-1.0` |
| `source` | string | always `generated` |
| `mood` | string | short mood tag for the UI |
| `beats` | int[] | ascending onsets in ms, evenly spaced by `60000 / bpm`, starting at `0`, last value ≤ `durationMs` |

Timestamps are `round(i * 60000 / bpm)`, so the grid is exact to ±0.5 ms (and
one step never drifts). The audio is rendered from the same tempo, so pads and
plucks land on these positions.
