# Changelog

## 1.14.0 — 2027-01-02

- **New: Tapestry.** The colours of your life, woven from your own photos: one row per year, one thread per
  week, each in the colours its photos really have. Colours are grouped the way the eye sees them (OKLab), so
  a red coat in the snow stays red and white instead of turning pink. Weeks without photos stay bare warp.
- Pick a week (mouse, touch or arrow keys) to see the photos its colours come from. The cloth names your
  bluest summer, your brightest and most colourful week and when your year turns green; every answer, and
  every colour of your four season palettes, lights up the weeks behind it.
- "Download as poster" makes a print of 18 × 24 inches (46 × 61 cm) in your browser.
- Opening the page reads no photo. You start the weaving, it runs in short batches with real progress, can be
  paused and goes on where it stopped. Up to four photos a week are read, from small previews, and kept;
  photos you cannot open are left out. No external service, no database migration. New endpoints under
  `/api/v1/tapestry`; pure rules in `lib/Tapestry/`. Italian, German and English.

## 1.13.0 — 2026-12-30

- **New: Journeys.** Chronos finds every time you left home in your own photos and draws them all around it:
  each loop is one journey, in its true compass direction, the colour telling the year. See how many
  kilometres you travelled at least, how often that is around the Earth, your farthest and longest trip and a
  logbook by year. "Replay my journeys" draws them one after the other; one click makes a film of a journey.
- Home is the place with photos on the most days (a year in another place gets its own home). A journey is time
  more than 60 km away; distances are straight lines between the places photographed. Photos need a location.
- No coordinates in any answer, no map service, no external service, no database migration. New endpoints
  under `/api/v1/journeys`; pure rules in `lib/Journeys/`. Italian, German and English.
- On a phone the navigation is now a grid of three by three.
- The package check allows the project's own donation address in the README.

## 1.12.0 — 2026-12-26

- **New: One day.** A new page folds all your years into a single day: every photo sits on a 24 hour dial
  at the time on the camera clock, one bar per quarter hour in the colour of its photo. Turn the hand or
  press "Play the day" and your life runs from morning to night, one year after the other. The page names
  your busiest hour, your earliest morning, your latest night and the hours you have never photographed.
- "Another day" puts other photos in front, and one click makes a film that runs through the day with the
  hours as chapters.
- Only photos with a camera time count; the others are named, not guessed. No external service, no database
  migration. New endpoints under `/api/v1/oneday`; pure rules in `lib/OneDay/`. Italian, German and English.

## 1.11.0 — 2026-12-23

- **New: Life in weeks.** A new page shows every week as one tile — one row per year — in the colour taken
  from that week's best photo. Add your birth date (optional, only visible to you) and the rows become the
  years of your life. Sealed time capsules glow in the weeks ahead, and the page names your
  fullest week, your longest silence and how many weeks are left to the next capsule.
- Pick any week (mouse, touch or arrow keys) to see its photos, make a film of it, or seal a capsule that
  opens in a week still to come. The whole grid can be downloaded as a poster, made in your browser.
- Colours are read from previews a few seconds at a time when you open the page, then kept. No external
  service, no database migration. New endpoints under `/api/v1/weeks`; pure rules in `lib/Weeks/`.
  Italian, German and English.

## 1.10.0 — 2026-12-23

- **New: Traditions.** Chronos finds what you do again every year — the week at the lake every June, the
  same festival, Christmas at home — from the days and places of your own photos. A year wheel shows one
  ring per year with every day you took photos, and draws each tradition as a golden beam across the years.
  It counts the days to the next time, says which year was skipped and which traditions have lapsed.
- One click prepares a time capsule that opens on the next date, or a film with the best photos of every
  year. Traditions can be renamed, dismissed and brought back.
- A tradition needs at least three years; places you are at all the time claim nothing. Location stays on the
  server: no coordinates in any answer, no map service, no AI. No database migration. New endpoints under
  `/api/v1/traditions`; pure rules in `lib/Traditions/`. Italian, German and English.

## 1.9.0 — 2026-12-22

- **New: Then & now.** A new page finds photos you took at the same place at least a year apart and
  lays them over each other, with a line you drag by mouse, touch or arrow keys and the years large on both
  sides. Suggestions prefer the same framing (a small outline of the preview, computed on the server) and
  show each place once; a place with several years becomes a strip you can walk through. With Recognize,
  people with photos from different years are suggested too, and any two photos can be compared by hand.
- The two photos are lined up automatically when the match is clear. Shift, zoom and rotation can be
  fine-tuned and are remembered per pair. Pairs, places and people can be hidden, undone and brought back.
- Save a comparison as a picture (side by side or split, with or without the years) next to your films, or
  put it into a capsule that is not sealed yet.
- Location stays on the server: no coordinates in any answer, no map service, no metadata of the photos in a
  saved picture. No database migration. New endpoints under `/api/v1/thennow`; pure rules in
  `lib/ThenNow/`. Italian, German and English.
- The navigation stays on one row on phones, also with longer names.

## 1.8.1 — 2026-12-20

- **Fix: the Calendar tab showed "Something went wrong."** The memory calendar called a date method on the
  current time, which Nextcloud hands over as a plain number. It now loads the year. A test that runs the
  whole service now guards it.

## 1.8.0 — 2026-12-20

- **New: Memory calendar.** A new Calendar page lays one year of your photos and videos on
  twelve month grids (Monday first, days in your time zone). Each day with memories is
  shaded by how many it holds, the busiest day is one click away, and picking any day
  opens its best thumbnails (favourites and sharp photos first, video badge, original on
  click). Year navigation with "This year", index only and limited to the folders you
  chose for the index, never the film folder. New endpoint `GET /api/v1/calendar?year=`;
  pure rules in `lib/Calendar/CalendarRules.php`. Italian, German and English.

## 1.7.0 — 2026-12-20

- **New: Echoes.** When you open a capsule, a new section shows your own photos and videos from the same calendar day in
  other years — a calendar leaf with the day, a rail of years and a gallery per year (video badge, "and N more").
  Only for the owner of the capsule, only once it is open, and only from the media index and the folders you
  chose (never the capsule's own files, never the film folder). A sealed capsule shows nothing but an honest
  note. 29 February matches only 29 February. New endpoint `GET /api/v1/capsules/{id}/echoes`; the capsule
  payload now carries `role` (`owner` / `recipient`). Italian, German and English.

## 1.6.3 — 2026-12-20

- New headline picture for the Nextcloud App Store ("Seal it. Open it later.") and a new
  screenshot order. No code changes.

## 1.6.2 — 2026-12-18

- **A film opened on its own now plays.** Opening a video address directly
  showed an empty player: Nextcloud's default security policy blocked the player
  from loading the file it was opened on. The stream now allows media and
  pictures from this site only (still no scripts, frames or connections).

## 1.6.1 — 2026-12-18

- **Films and videos open as video again.** Opening a video address directly
  (for example from "open in a new tab") showed the raw bytes as text, because
  the server sent the video as a web page. The stream now declares its real type
  (video, audio or image; anything else is sent as a plain download), supports
  byte ranges so a player can seek in a large film, and never renders a stray
  file as a page.

## 1.6.0 — 2026-12-16

- **Better occasion themes.** Choosing an occasion is now a visual gallery
  instead of a dropdown, and every theme has its own illustrated emblem,
  palette, tagline and drifting particles. The theme carries through the
  capsule cards, the detail hero, the public link, the guest page and the
  seal/unseal ceremonies. Particles are generated deterministically (same
  capsule, same cloud on every device), animation stops under
  `prefers-reduced-motion`, and the decoration is hidden in forced-colors mode.
- **Guest uploads from a phone.** The public "collect memories" page has
  dedicated take-photo and record-video buttons on touch devices, and photos
  larger than 2.5k pixels or 1.2 MB are resized and re-compressed in the
  browser before upload (originals are kept when the browser cannot decode
  them, and PNG/GIF/video files are never touched). A "preparing photos…"
  state keeps the submit button disabled until the files are ready.
- **Screenshots in the README**, regenerated from a disposable Nextcloud:
  themed capsule list, occasion picker, public wedding page and the mobile
  birthday guest page.

## 1.5.0 — 2026-12-16

- **New: guest videos.** Friends and family can now leave short videos (MP4,
  WebM, MOV up to 100 MB each, at most 2 per contribution) through the public
  "collect memories" link, next to photos and a message. Videos are validated
  by signature and libmagic, never re-encoded, streamed straight into the
  owner's storage and become capsule items only after the owner approves them
  in the review panel. Video previews work in the guest picker, review list
  and capsule views; limits are 5 photos (15 MB each) + 2 videos (100 MB each)
  and 1 GB pending per capsule.
- **New: occasion templates.** Capsules can be created for an occasion:
  classic, wedding, baptism, anniversary, birthday or graduation. The
  occasion is a whitelisted id (unknown values fall back to classic) that
  gives capsule cards, the detail page, the guest contribution page and the
  seal/unseal ceremonies their own colours, wax-seal palette and animated
  particles, respecting `prefers-reduced-motion`. The occasion can be changed
  on a draft capsule.
- Needs a database migration (new `occasion` column): run `occ upgrade`.

## 1.4.0 — 2026-12-17

- **New: On this day.** The Home page shows a mosaic of what you photographed
  on this day in earlier years (one big year at a time, at least 3 items per
  year). Open it for all years side by side, step to the previous or next day
  and make a film of that day with one click (one film at a time, one per
  hour). Optional daily notification at a time you choose (off by default, at
  most one a day, only when there are memories) and days you can hide.
- **New: share a film.** From a rendered film create a public link that needs
  no account: expiry (1, 7 or 30 days, or never), optional password, optional
  view limit, instant revoke and a visit counter. The link serves only that
  film and is not indexed. Unknown, expired and revoked links look the same, a
  visit counts when the film starts (so crawlers do not use it up), and a
  revoked link stops even a stream that is already running. Wrong passwords and
  page loads are rate limited. At most 20 active links per user; deleting the
  film or the account deletes its links.
- Needs a database migration (new table for the links): run `occ upgrade`.

## 1.3.0 — 2026-12-17

- **New: film editor.** After "Build the film" a thumbnail strip shows every
  clip. Reorder by drag and drop or with the keyboard (Alt/Shift + arrows, or
  the move buttons), remove a clip, change its duration (1–15 s), edit the
  title card, pick or mute the music, undo and redo (Ctrl+Z / Ctrl+Y). The
  preview follows live, and "Render" renders exactly what you edited. The
  server rebuilds the storyboard from a whitelist and checks access to every
  file.
- **New: year in review.** Switch it on in your personal settings or on the
  Home page and Chronos makes your year film by itself every year (15
  December by default, adjustable), renders it in the background and sends a
  notification. It needs at least 12 photos or videos of that year, makes one
  film per user per year and never runs two renders at once. "Generate now",
  "Not this year" and an admin command `occ chronos:yearfilm` are included.
- **Better player.** Scrubber with clip and chapter ticks, time labels, full
  screen and keyboard shortcuts (space/k, j/l, arrows, F, M); the timelapse
  player has speed, loop and a scrubber.
- **More beautiful.** Opened capsules get a 2×2 photo mosaic cover, a broken
  seal has its own artwork, empty pages have animated illustrations (still when
  you prefer reduced motion), the seal and unseal ceremonies read better and
  the Films form is aligned.
- **Fix (important): files added to a capsule from Files could fail to
  decrypt.** Nextcloud streams return at most 8 KiB per read, so a file larger
  than about 8 KB could be stored with a broken vault ("Vault integrity check
  failed"). New capsules are fine; a capsule sealed with the old code stays
  unreadable for those files.
- Fix: every Chronos notification failed because its icon had a relative URL.
- Fix: year and range films no longer pick up Chronos' own rendered films.
- Fix: two preference saves at the same time no longer fail.
- Deleting an account now removes all of that user's film projects too.

## 1.2.0 — 2026-12-17

- **New: collect memories.** On a draft capsule you can switch on a public
  link where friends and family, without an account, leave a name, a short
  text and up to five photos. You approve or reject every memory in the
  capsule; approved text joins the letter and photos become items. The link
  has an optional password, an expiry (30 days by default), a limit of
  pending memories and a QR code. Photos are re-encoded (EXIF and hidden data
  are dropped), nothing identifying is stored, and sealing the capsule closes
  the link. You get at most one notification per capsule per day.
- **Better films.** A smoother Ken Burns movement (no more sub-pixel wobble),
  correct Rec.709 colour tags, music ducked under clips, loudness normalised
  to -16 LUFS with fades, and a render time budget. New options in the film
  form: Quality (720p fast, 1080p, 4K for films up to 90 seconds with big
  sources) and Format (16:9, vertical 9:16 for phones and stories, square).
  Films that do not use the options render exactly as before.
- **New look.** Cinematic home with film-strip edges and a turning aperture,
  stat tiles that count up, capsule cards with a countdown ring around the
  wax seal, lighter surfaces in the light theme, framed film stage and
  readable controls, and a mobile layout without horizontal scroll.
- Fix: rendering from the command line and from the background job failed
  because a project could not be loaded.
- The Films year select now starts on the newest year that has photos.

## 1.1.1 — 2026-12-14

- More cinematic films: a soft bloom makes the highlights glow like light on
  film (warm halation for "nostalgia"), and a warm light leak sweeps across
  the frame at the opening title and on every second transition.
- The opening title slowly grows while it is on screen, like a camera
  pushing in.
- The browser preview shows the same bloom and light leaks as the render.
- Fix: "undefined Clips" next to the storyboard, and the item count on the
  public capsule page, now use proper plurals.

## 1.1.0 — 2026-12-14

- New look: sticky glass navigation with an amber segmented control, larger
  page titles, softer cards and panels, modern inputs and file buttons,
  shimmering capsule covers and smoother page transitions.
- Confirmations (seal, break the seal) now use an in-app dialog instead of
  the browser's grey `confirm()` window.
- Fix: a draft whose unlock date had passed could no longer be sealed and the
  date could not be changed. Drafts now have an editable unlock date and a
  warning when it lies in the past.
- The countdown shows hours, minutes and seconds on the last day instead of
  "0 days"; "Open the capsule" is the primary action once it is due.
- The capsule list shows an error with a retry button instead of "No capsules
  yet" when loading fails.
- Saved films and timelapses are compact rows with translated status labels.
- Fix: pages with little content shrank to a narrow column.

## 1.0.9 — 2026-12-14

- Fix: the timelapse preview drew the crop on the thumbnail with the
  original photo's pixel numbers, so frames were cut off at the side; frames
  now carry the source size and the stage is centred.

## 1.0.8 — 2026-12-14

- Fix: a timelapse from a folder stayed empty without Recognize (it only
  took photos with a detected face). Without face data the centre of each
  photo is framed, so a folder becomes a "one photo per month" film.
- Fix: the timelapse showed "undefined Bilder" and an untranslated interval.

## 1.0.7 — 2026-12-14

- Fix: after an update a cached entry file could point at view chunks that no
  longer exist and the tabs stopped working; the app now reloads once.

## 1.0.6 — 2026-12-14

- Home screen: your own best photos play as a slow cinematic reel behind the
  title, photo and year counters count up, and a new "On this day" strip
  shows photos taken on today's date in earlier years. Cards lift on hover.
- Films open with a curtain (the black bars slide open from the middle) and
  end with credits over the final fade to black, in the preview and in the
  rendered file.
- Fix: a single video that ffmpeg cannot decode (truncated upload, odd
  codec) made the whole film render fail. Such clips are now skipped and the
  remaining shots are stretched to keep the film length.
- Films leave out low-resolution pictures (logos, thumbnails) when enough
  sharp photos are available, so nothing looks smeared at 1080p.
- Fix: the timelapse form defaulted to "a person" even without Recognize,
  where that source is disabled; it now starts on a folder.

## 1.0.5 — 2026-12-14

- Photo quality: gentler colour grade, almost no grain, a light sharpen after
  the Ken Burns move, higher-quality encode (CRF 17, up to 20 Mbit/s) and a
  2560 px preview so zooming never blurs the picture.
- Portrait and square photos are shown whole over a blurred copy of
  themselves instead of having heads and feet cropped away.
- More spectacular cuts: push/slide, zoom-through, iris and flash
  transitions mixed with dissolves and dips to black.

## 1.0.4 — 2026-12-14

- Fix: photos were upside down in the browser preview (WebGL texture rows).
- Cinematic films: dissolves between every shot (dip to black at chapter
  moments), eased Ken Burns moves that alternate push-in and pull-out,
  colour grade per style (cinema: teal & orange with soft film contrast;
  nostalgia: warm faded print; energy: punchy), 2.39:1 letterbox, moving film
  grain, vignette, fade up from and down to black. The browser preview uses
  the same grade, letterbox, transitions and fades.
- Every film opens with a title card; chapter labels (month) are burned in;
  the serif title font was not found by the renderer before.
- Use your own songs from Files as film music (listed first in the studio);
  music loops if the film is longer and fades out with the picture.

## 1.0.3 — 2026-12-14

- Fix: rendered films could land in Files as empty (0 byte) files; the output
  is now checked and written in one step, and an empty render fails visibly.
- Fix: photo clips rendered quadratically slow (zoompan received a looped
  input and emitted every frame for each input frame); renders are now many
  times faster.

## 1.0.2 — 2026-12-14

- Fix: creating a film failed with HTTP 400 for every template (the first
  clip started at a negative time and the storyboard was rejected).
- Fix: the "place" template crashed on Nextcloud 35 (`between()` is not part
  of the query builder there).
- Errors from the API now carry their message, so the app shows what went
  wrong instead of a bare status code.

## 1.0.1 — 2026-12-14

- Photo index starts on its own the first time Chronos is opened, and the
  "Update the index" button indexes for a few seconds right away instead of
  waiting for the next cron run; the home page shows live progress.
- Choose which folders to index (Nextcloud folder picker); new uploads outside
  them are ignored. Folders containing `.nomedia` or `.noimage` are skipped.
- Large folders no longer overrun the background job's time budget.

## 1.0.0 — 2026-12-14

First release.

- Time capsules: drafts, letters, files, recipients, sealing, public links with
  optional password, server-side unlock check, broken-seal handling.
- Retrospective films: templates for year, period, person, place and folder,
  storyboard builder, browser preview, ffmpeg render, saved projects.
- Face-aligned timelapses: Recognize clusters, one frame per week/month/year,
  eye alignment, age labels, browser preview and render.
- Optional integrations: Recognize, Memories, Contacts birthdays.
- Optional Chronos Engine ExApp renderer.
- Commands: `chronos:index`, `chronos:capsules:verify`, `chronos:render`.
- Languages: English, German, Italian.
