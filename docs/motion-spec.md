# Motion spec

The storyboard is the contract. Selection writes it, the browser preview and
every renderer read it, and nothing else decides how a film looks.

## Time base

- All times are integer milliseconds from the start of the film.
- `clip.startMs` is the first visible millisecond of the clip.
- A clip lasts `clip.durationMs`; the next clip starts at `startMs + durationMs`.
- `transitionIn.durationMs` is the part of a clip that overlaps the previous one,
  starting at `clip.startMs`. `cut` means 0 ms.

## Ken Burns

Each clip moves a virtual camera over the image:

```
p(t) = from + (to - from) * ease(t / durationMs)
```

- `from`/`to` are `{x, y, scale}`, `x`/`y` in 0..1 of the image, `scale` ≥ 1.
- The browser samples `t` from the injected clock; ffmpeg uses `zoompan`.
- The renderer must apply exactly the same easing from
  `src/motion/tokens.ts` / `lib/Render/FfmpegGraphBuilder.php`.
- `ease` is one of `linear`, `easeInOutCubic`, `easeOutQuint`, `easeInQuad`.

Cover fit: the image is scaled so both dimensions fill the canvas, then the
transform is applied. No letterboxing on a clip.

## Transitions

| type | preview | renderer |
| --- | --- | --- |
| `crossfade` | `mix(previous, current, t)` | two `xfade` inputs |
| `dip` | fade to the ink colour, then in | `fade` out + `fade` in |
| `cut` | instant | concatenation |

The preview and the renderer both compute the mix from the same
`transitionIn.durationMs`, so the SSIM comparison is meaningful.

## Grade

Per style, defined in `StoryboardService::grade()` and mirrored by
`src/webgl/Compositor.ts`:

- `warmth` moves channels toward `(1.06, 1.0, 0.92)`.
- `vignette` darkens beyond 32% of the diagonal, fully by 82%.
- `grain` is temporal noise, disabled when reduced motion is on.

## Overlays

`overlays[]` carry `type` (`title`, `chapter`, `credits`), `text`, optional
`subtitle`, and a `startMs`/`durationMs` window. The browser renders them as
HTML on top of the canvas; ffmpeg burns them with `drawtext` using the bundled
Fraunces font. Text is never part of the image, so localisation stays possible
until the last render.

## Reduced motion

When the OS prefers reduced motion, or the user enabled it in the personal
settings:

- the preview jumps from clip to clip and shows `from` only (no zoom);
- transitions become cuts;
- grain and particles are off;
- the rendered film is unchanged (the setting is a viewer preference).

## Music

`music.trackId` points at a CC0 track in `music/`. `startMs` is where the film
starts inside the track, `gainDb` the gain applied by the player and the
renderer. Beat grids live next to the track as `<id>.beats.json`; the selector
cuts clips on beats, the renderer only needs the audio file.

## Verification

`tests/php/unit/FfmpegGraphBuilderTest.php` pins the filter graph, and the
SSIM check in `tests/php/integration/SsimTest.php` renders one storyboard frame
with the local renderer and compares it to a preview screenshot (target ≥ 0.9).
