# Admin guide

## Day to day

Chronos has one background job that matters: the media index. It runs nightly
and on every file event. The first full index can be started from the personal
settings or from the command line:

```bash
occ chronos:index --all
occ chronos:index --user alice
```

The job is time budgeted: a large instance indexes in several passes instead of
blocking one request. Progress is visible in the app (Home → server status).

## ffmpeg

Films and timelapses are rendered with `ffmpeg` when a binary is configured:

```bash
occ config:app:set chronos ffmpegPath --value=/usr/bin/ffmpeg
```

Leave the value empty to disable server rendering. The app then keeps the
browser preview and the capsule features; nothing fails.

Requirements: `ffmpeg` with `libx264`, `aac`, `zoompan`, `xfade` and
`drawtext`. Distribution packages satisfy this.

Rendered files are written to the user's `filmFolder` (default
`/Chronos/Filme`) as regular Nextcloud files, so they inherit sharing, versions
and quotas.

## Chronos Engine (optional ExApp)

The optional ExApp renders on a separate container. Configure URL and token in
the admin settings. Chronos posts the storyboard plus absolute file paths to the
engine; the engine rejects URLs. If the engine is unreachable, the local
renderer is used again — the setting degrades, it does not break.

## Backups

Back up these three things together:

1. the database,
2. `config.php` (or at least its `secret`),
3. `appdata_<instance>/chronos/` (the vault).

The capsule key envelopes are encrypted with a key derived from the instance
secret. A database restore without the matching secret cannot open sealed
capsules.

## Integrity

```bash
occ chronos:capsules:verify          # read every chunk, report broken capsules
occ chronos:capsules:verify --repair # mark broken capsules as broken
```

A broken capsule stays visible to its owner with a clear warning, but it is
never served to public visitors.

## Quotas and limits

- Each capsule is capped (default 2 GB, 200 items) and each item is capped at
  512 MB. The limits live in `CapsuleService`.
- Films are capped by available user quota: the render writes a normal file.
- Public capsule downloads are throttled with `IThrottler` and Nextcloud's
  brute-force protection.

## Troubleshooting

| Symptom | Cause | Fix |
| --- | --- | --- |
| Films stay "preview only" | no `ffmpegPath` or binary not executable | set the path, check `sudo -u www-data ffmpeg -version` |
| Render fails with `drawtext` | ffmpeg built without freetype | install a full ffmpeg build |
| Timelapse is empty | Recognize not installed or no face cluster | install Recognize, run its face recognition |
| Index never finishes | very large library | let the nightly passes run, or use `--user` |
| "The seal is broken" | vault chunk failed authentication | restore vault + database from backup |
| Public link 404 | revoked or capsule broken | create a new link; verify the vault |

Logs: `occ log:tail` or `data/nextcloud.log`, app `chronos`.
