# Chronos Engine (AppAPI ExApp)

Optional render engine for the [Chronos](../README.md) Nextcloud app. It is a
small FastAPI service (Python 3.12) that shells out to `ffmpeg` to render:

- **films** — 1920x1080 / 30 fps, Ken Burns `zoompan` driven by
  `motion.from`/`motion.to`, crossfades between clips, optional
  title/chapter/credits `drawtext` overlays, per-style grade
  (saturation/warmth/vignette) and optional music with fade-out;
- **face-aligned timelapses** — cropped frames from a timelapse plan, held for
  `holdMs` each with a 120 ms crossfade, optional age labels;
- **stills** — one composited film frame as JPEG (used for SSIM comparison).

It only reads **absolute local paths** supplied by Nextcloud in
`options.files` / `options.musicPath` / `options.fontPath`. Remote URLs are
rejected before any subprocess starts, so the engine cannot be used as an SSRF
proxy.

## Contract

Every route except `GET /health` requires the header:

```
EX-APP-AUTH: $CHRONOS_ENGINE_TOKEN
```

Missing/wrong token → `401`. If the env var is empty the engine fails closed.

### `GET /health`

```json
{"status": "ok", "ffmpeg": true, "version": "1.0.0"}
```

### `POST /render/film`

```json
{
  "storyboard": { "version": 1, "canvas": {"w": 1920, "h": 1080, "fps": 30}, "style": "cinema",
                  "clips": [ ... ], "overlays": [ ... ], "grade": { ... }, "music": null },
  "options": {
    "outputFormat": "mp4",
    "musicPath": null,
    "fontPath": null,
    "workDir": null,
    "files": {"7": "/absolute/path/photo.jpg"}
  }
}
```

Response: `video/mp4` attachment (`film.mp4`). `files` maps every
`storyboard.clips[].fileId` to a local path. Overlays are burned in only when
`fontPath` is set; music (`musicPath`) is looped/trimmed and faded out.

### `POST /render/timelapse`

```json
{
  "plan": { "version": 1, "frames": [
    {"fileId": 11, "age": "3 anni", "label": "2023-11-14",
     "transform": {"cropX": 100, "cropY": 200, "cropW": 1200, "cropH": 1500, "scale": 0.9}}
  ]},
  "options": {
    "outW": 1080, "outH": 1350, "holdMs": 400,
    "musicPath": null, "outputPath": null, "fontPath": null,
    "files": {"11": "/absolute/path/frame.jpg"}
  }
}
```

Response: `video/mp4` attachment (`timelapse.mp4`). Each frame is cropped with
its alignment transform, scaled to `outW`x`outH`, held for `holdMs` and joined
with a 120 ms crossfade. `age` (fallback `label`) is burned in when a font is
available. `outputPath` writes the file to an absolute server path as well.

### `POST /render/still`

```json
{"clip": { ...storyboard clip... }, "options": {"files": {"7": "/absolute/path/photo.jpg"}, "style": "cinema", "atMs": 500}}
```

Response: `image/jpeg` attachment (`still.jpg`, 1920x1080), composited with the
same crop/motion/grade as the film renderer.

Lifecycle routes for AppAPI (`GET /heartbeat`, `POST /init`, `PUT /enabled`) are
implemented too; they also require `EX-APP-AUTH`.

## Environment variables

| Variable | Required | Default | Purpose |
| --- | --- | --- | --- |
| `CHRONOS_ENGINE_TOKEN` | yes | — | Shared secret compared with `EX-APP-AUTH` (fail closed when empty) |
| `CHRONOS_ENGINE_FFMPEG_TIMEOUT` | no | `3600` | ffmpeg timeout in seconds |
| `CHRONOS_ENGINE_X264_PRESET` | no | `medium` | libx264 preset |
| `CHRONOS_ENGINE_X264_CRF` | no | `20` | libx264 CRF |
| `APP_HOST` / `APP_PORT` | no | `0.0.0.0` / `8080` | TCP listen address (AppAPI sets both) |
| `HP_SHARED_KEY` / `APP_ID` | no | — | When both are set (HaRP), the entrypoint listens on `/tmp/exapp.sock` |

The token must be the same value configured in Chronos for the ExApp renderer.

## Build and run

```bash
cd exapp
docker build -t ghcr.io/chronos-app/chronos_engine:1.0.0 .

docker run --rm -p 8080:8080 \
  -e CHRONOS_ENGINE_TOKEN='change-me' \
  -e APP_PORT=8080 \
  -v /srv/chronos-media:/srv/chronos-media:ro \
  ghcr.io/chronos-app/chronos_engine:1.0.0

curl -s http://127.0.0.1:8080/health
```

The container includes `ffmpeg` (Debian) and `fonts-dejavu`; the default
DejaVu font is used for timelapse age labels. For film overlays pass an explicit
`fontPath` (for example `/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf`).

### Register with AppAPI

```bash
# inside the Nextcloud container / on the server
occ app_api:app:register chronos_engine <daemon-name> \
  --info-xml /path/to/exapp/appinfo/info.xml
```

The info.xml declares `chronos_engine` v1.0.0, Nextcloud 33–35, the image
`ghcr.io/chronos-app/chronos_engine:1.0.0`, and the `/health` + `/render/*`
routes. The placeholder registry/image must be replaced when publishing.

## Local development and tests

```bash
cd exapp
python3 -m venv .venv
.venv/bin/pip install -r requirements.txt
CHRONOS_ENGINE_TOKEN=dev-token .venv/bin/uvicorn chronos_engine.app:app --reload --port 8080

# contract tests (no ffmpeg execution)
.venv/bin/python -m pytest -q
```

`tests/test_contract.py` covers auth rejection (missing, wrong and unconfigured
token), the `/health` shape, storyboard/plan/clip validation, missing file
mappings, relative paths and remote URL rejection.

Manual smoke render (requires ffmpeg on the host):

```bash
mkdir -p /tmp/chronos-smoke
ffmpeg -y -f lavfi -i color=c=red:s=1600x1200 -frames:v 1 /tmp/chronos-smoke/a.jpg
ffmpeg -y -f lavfi -i color=c=blue:s=1600x1200 -frames:v 1 /tmp/chronos-smoke/b.jpg

curl -s -o /tmp/chronos-smoke/film.mp4 \
  -H "EX-APP-AUTH: dev-token" -H "Content-Type: application/json" \
  -d '{"storyboard":{"version":1,"style":"cinema","clips":[
       {"fileId":1,"kind":"image","startMs":0,"durationMs":1500,
        "motion":{"from":{"x":0.5,"y":0.5,"scale":1.0},"to":{"x":0.5,"y":0.5,"scale":1.08}},
        "transitionIn":{"type":"crossfade","durationMs":400}},
       {"fileId":2,"kind":"image","startMs":1500,"durationMs":1500,
        "motion":{"from":{"x":0.5,"y":0.5,"scale":1.05},"to":{"x":0.5,"y":0.5,"scale":1.0}},
        "transitionIn":{"type":"crossfade","durationMs":400}}]},
      "options":{"outputFormat":"mp4","files":{"1":"/tmp/chronos-smoke/a.jpg","2":"/tmp/chronos-smoke/b.jpg"}}}' \
  http://127.0.0.1:8080/render/film

ffprobe -v error -show_entries stream=width,height,r_frame_rate -of default=nw=1 /tmp/chronos-smoke/film.mp4
```

## Licenses

Python dependencies (see `requirements.txt`):

- FastAPI — MIT
- Uvicorn — BSD-3-Clause
- Pydantic / pydantic-core — MIT
- Starlette — BSD-3-Clause
- HTTPX — BSD-3-Clause (tests only)
- pytest — MIT (tests only)

All are Apache-2.0 compatible. The engine source itself is
AGPL-3.0-or-later, matching the Chronos Nextcloud app.

The Docker image installs Debian's `ffmpeg` and `fonts-dejavu`. Debian's ffmpeg
build is GPL-2.0-or-later (it includes libx264); it is invoked as a separate
process and is not linked into this service. `fonts-dejavu` is distributed under
the Bitstream Vera / DejaVu license (permissive). If you need an
Apache-2.0-only distribution, build ffmpeg without GPL components
(`--disable-gpl`, no libx264 and use another encoder) and adjust the command
array in `chronos_engine/rendering.py`.
