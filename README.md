# Chronos

[![Donate with PayPal](https://img.shields.io/badge/Donate-PayPal-0070BA?style=for-the-badge&logo=paypal&logoColor=white)](https://www.paypal.com/donate/?business=info%40daniele-michelin.com&currency_code=EUR&no_recurring=1)

If this project helps you, you can support it with a **one-time donation** via PayPal (info@daniele-michelin.com). No subscription.

Time capsules, retrospective films and face-aligned timelapses for Nextcloud.
Everything stays on your server: no external service, no CDN, no cloud face
recognition.

- **Time capsule** — seal letters, photos, videos and films that only open on a
  chosen date. For yourself or for someone else, with an optional public link
  and password. Friends and family can leave a message, photos and short videos
  through the link; you review everything before sealing. The guest page works
  on phones: take a photo or record a video in place, and large photos are
  resized in the browser before they are uploaded. Occasion templates
  (wedding, baptism, anniversary, birthday, graduation) theme the capsule,
  guest page and seal/unseal ceremony.
- **Memory calendar** — a year of your photos and videos on twelve month grids: every
  day with memories is shaded by how many there are, the busiest day is one click away,
  and picking a day opens its best thumbnails.
- **Then & now** — photos you took at the same place years apart, lined up and laid over
  each other with a line you can drag. Walk through the years of a place, fine-tune the
  alignment, or compare any two photos by hand.
- **Life in weeks** — every week of your life as one tile in the colour of its best photo, the weeks your
  sealed capsules will open, and a poster to download.
- **Tapestry** — the colours of your life as one woven cloth: a row per year, a thread per week in the real colours
  of its photos, your bluest summer, when your year turns green, and a poster to print.
- **One day** — every photo of all your years on one 24 hour dial: turn the hand, play the day from morning
  to night, see the hours you have never photographed, make a film of it.
- **Journeys** — every time you left home, found in your photos and drawn around it in its true direction, with
  distances, a logbook, a replay and a film of each trip.
- **Traditions** — what comes back every year, found in your photos: a wheel of your years, a countdown to
  the next time, and one click to a capsule or a film through the years.
- **Echoes** — open a capsule and see your own photos and videos from the same day in
  other years, only yours, only after it is open.
- **Retrospective film** — turn a year, a period, a person, a place or a folder
  into a film with music. Tune the storyboard in the browser, then let the
  server render exactly what you saw.
- **Timelapse** — collect photos of one person over the years, align them by the
  eyes and let a face grow up frame by frame.

## A look inside

| Capsules with occasion themes | Pick a theme while creating |
| --- | --- |
| ![Capsule list with wedding, baptism, birthday and graduation themes](docs/screenshots/capsules.png) | ![Occasion picker with six illustrated themes](docs/screenshots/capsules-new-picker.png) |

| Themed public link | Guest page on a phone |
| --- | --- |
| ![Public capsule page with wedding ornaments and tagline](docs/screenshots/public-capsule-wedding.png) | ![Mobile guest page with birthday theme, camera and video buttons](docs/screenshots/contribute-birthday-mobile.png) |

## Requirements

- Nextcloud 33–35
- PHP 8.3 or newer
- Optional: `ffmpeg` on the server for rendered films and timelapses. Without
  it, capsules work fully and films stay browser previews.
- Optional: [Recognize](https://github.com/nextcloud/recognize) for face
  clusters and [Memories](https://github.com/pulsejet/memories) for extra
  metadata. Chronos works without both.

## Install

```bash
cd /var/www/nextcloud/custom_apps
git clone https://github.com/Mikweb2025-design/chronos.git
cd chronos
composer install --no-dev --classmap-authoritative
cd ../..
occ app:enable chronos
occ chronos:index --all
```

The shipped `js/` bundle is prebuilt, so no Node.js is needed on the server.

For development:

```bash
npm ci
npm run dev
~/bin/composer test
npm run ts:check
npm run build
```

## Configuration

Administration → Chronos:

- `ffmpeg` binary (absolute path or a name from `PATH`)
- folder for rendered films
- optional Chronos Engine (AppAPI ExApp) URL and token

Personal settings hold the film length, the motion preference and the index
rebuild button.

## Commands

```bash
occ chronos:index [--user <uid>] [--all]   # metadata index for films
occ chronos:capsules:verify [--repair]     # integrity check of every vault
occ chronos:render <projectId>             # render one film/timelapse
occ chronos:yearfilm [<uid>] [--state]     # automatic year film: run the job now / one user
```

## Privacy

- Capsule contents are encrypted with libsodium `secretstream` before they touch
  the disk. The owner cannot read a sealed capsule before its unlock date, and
  neither can an administrator through the app (see `docs/security.md` for the
  honest limits).
- The media index stores metadata only. No pixels leave the instance.
- Then & now uses the location of a photo only on the server, to group photos. The
  browser never receives a position, no map service is called, and saved comparisons
  carry no metadata of the photos.
- Public capsule links use 192 bit tokens; only their SHA-256 hash is stored.

## Documentation

- `docs/security.md` — threat model, vault format, public links
- `docs/admin.md` — operations, backups, ffmpeg, troubleshooting
- `docs/motion-spec.md` — the storyboard contract shared by preview and renderer
- `docs/decisions.md` — architecture decisions and their reasons
- `THIRD_PARTY.md` — every bundled asset and dependency
- `schemas/storyboard.v1.json` — the machine-readable storyboard schema

## License

AGPL-3.0-or-later. See `LICENSE`.
