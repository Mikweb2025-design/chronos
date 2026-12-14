# Changelog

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
