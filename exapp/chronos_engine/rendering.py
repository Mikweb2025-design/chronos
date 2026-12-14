"""Film, timelapse and still rendering.

Every renderer builds one ffmpeg invocation with an explicit filtergraph;
nothing depends on ffmpeg's default bitrates or on remote resources.

SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
"""

from __future__ import annotations

import os
from pathlib import Path

from fastapi import HTTPException

from . import media
from .models import Clip, FilmOptions, Grade, StillOptions, Storyboard, TimelapsePlan, TimelapseOptions

WIDTH = 1920
HEIGHT = 1080
FPS = 30
STILL_SCALE = 2  # render the Ken Burns source at 2x for zoom headroom

# style -> (saturation, contrast, warmth 0..1, vignette 0..1)
STYLE_PRESETS: dict[str, tuple[float, float, float, float]] = {
    "cinema": (0.94, 1.04, 0.14, 0.30),
    "energy": (1.16, 1.09, 0.04, 0.16),
    "nostalgia": (0.82, 0.96, 0.36, 0.42),
}


def _timeout() -> int:
    try:
        return max(10, int(os.environ.get("CHRONOS_ENGINE_FFMPEG_TIMEOUT", "3600")))
    except ValueError:
        return 3600


def grade_filters(style: str, grade: Grade | None) -> list[str]:
    saturation, contrast, warmth, vignette = STYLE_PRESETS.get(style, STYLE_PRESETS["cinema"])
    if grade is not None:
        if grade.warmth:
            warmth = grade.warmth
        if grade.vignette:
            vignette = grade.vignette
    filters = [f"eq=saturation={saturation:.3f}:contrast={contrast:.3f}"]
    if warmth:
        filters.append(
            f"colorbalance=rs={warmth * 0.14:.3f}:gs={warmth * 0.02:.3f}:bs={-warmth * 0.10:.3f}"
        )
    if vignette:
        filters.append(f"vignette=angle={media.vignette_angle(vignette):.4f}")
    return filters


def _motion_expressions(clip: Clip, frames: int) -> tuple[str, str, str]:
    denominator = max(1, frames - 1)
    start = clip.motion.from_
    end = clip.motion.to
    from_scale = media.clamp(start.scale, 1.0, 4.0)
    to_scale = media.clamp(end.scale, 1.0, 4.0)
    from_x = media.clamp(start.x, 0.0, 1.0)
    to_x = media.clamp(end.x, 0.0, 1.0)
    from_y = media.clamp(start.y, 0.0, 1.0)
    to_y = media.clamp(end.y, 0.0, 1.0)
    zoom = f"{from_scale:.5f}+({to_scale - from_scale:.5f})*on/{denominator}"
    x = f"(iw-iw/zoom)*({from_x:.5f}+({to_x - from_x:.5f})*on/{denominator})"
    y = f"(ih-ih/zoom)*({from_y:.5f}+({to_y - from_y:.5f})*on/{denominator})"
    return zoom, x, y


def _image_clip_filter(index: int, clip: Clip, frames: int, label: str) -> str:
    zoom, x, y = _motion_expressions(clip, frames)
    source_w, source_h = WIDTH * 2, HEIGHT * 2
    return (
        f"[{index}:v]scale={source_w}:{source_h}:force_original_aspect_ratio=increase,"
        f"crop={source_w}:{source_h},"
        f"zoompan=z='{zoom}':x='{x}':y='{y}':d={frames}:s={WIDTH}x{HEIGHT}:fps={FPS},"
        f"setsar=1,setpts=PTS-STARTPTS[{label}]"
    )


def _video_clip_filter(index: int, clip: Clip, duration: float, label: str) -> str:
    in_point = (clip.video.inPointMs if clip.video else 0) / 1000.0
    return (
        f"[{index}:v]trim=start={in_point:.3f}:duration={duration + 0.5:.3f},"
        f"setpts=PTS-STARTPTS,fps={FPS},"
        f"scale={WIDTH}:{HEIGHT}:force_original_aspect_ratio=increase,"
        f"crop={WIDTH}:{HEIGHT},setsar=1,"
        f"tpad=stop_mode=clone:stop_duration={duration + 1.0:.3f},"
        f"trim=duration={duration:.3f},setpts=PTS-STARTPTS[{label}]"
    )


def _overlay_filters(
    storyboard: Storyboard,
    clips: list[Clip],
    clip_starts: list[float],
    workdir: Path,
    font: Path,
) -> list[str]:
    filters: list[str] = []
    for position, overlay in enumerate(storyboard.overlays):
        text = (overlay.text or "").strip()
        if text == "":
            continue
        # Map the storyboard timeline onto the rendered timeline: xfades pull
        # later clips earlier, so raw startMs would drift on long films.
        shift = 0.0
        for index, clip in enumerate(clips):
            if clip.startMs <= overlay.startMs:
                shift = clip_starts[index] - clip.startMs / 1000.0
        start = max(0.0, overlay.startMs / 1000.0 + shift)
        end = max(start + 0.2, start + overlay.durationMs / 1000.0)
        enable = f"between(t,{start:.3f},{end:.3f})"
        alpha = media.fade_alpha(start, end)
        text_file = media.textfile(workdir, f"overlay-{position}.txt", text)
        if overlay.type == "title":
            filters.append(
                media.drawtext(
                    text_file, font, 96, "(w-text_w)/2", "(h-text_h)/2-60",
                    enable=enable, alpha=alpha,
                )
            )
            if overlay.subtitle:
                subtitle_file = media.textfile(workdir, f"overlay-{position}-sub.txt", overlay.subtitle)
                filters.append(
                    media.drawtext(
                        subtitle_file, font, 44, "(w-text_w)/2", "(h-text_h)/2+80",
                        enable=enable, alpha=alpha,
                    )
                )
        elif overlay.type == "chapter":
            filters.append(
                media.drawtext(
                    text_file, font, 60, "120", "h-text_h-180",
                    enable=enable, alpha=alpha, box=True,
                )
            )
        else:  # credits
            filters.append(
                media.drawtext(
                    text_file, font, 46, "(w-text_w)/2", "(h-text_h)/2",
                    enable=enable, alpha=alpha, line_spacing=14,
                )
            )
    return filters


def render_film(
    storyboard: Storyboard,
    options: FilmOptions,
    sources: list[Path],
    workdir: Path,
    output: Path,
) -> Path:
    media.ensure_ffmpeg()
    clips = storyboard.clips
    inputs: list[str] = []
    durations: list[float] = []
    labels: list[str] = []
    fragments: list[str] = []

    for index, clip in enumerate(clips):
        path = sources[index]
        inputs += ["-i", str(path)]
        duration = clip.durationMs / 1000.0
        durations.append(duration)
        label = f"c{index}"
        labels.append(label)
        if clip.kind == "image":
            frames = max(2, round(duration * FPS))
            fragments.append(_image_clip_filter(index, clip, frames, label))
        else:
            fragments.append(_video_clip_filter(index, clip, duration, label))

    transitions: list[tuple[str | None, float]] = [("cut", 0.0)]
    for index in range(1, len(clips)):
        transition = clips[index].transitionIn
        if transition is None:
            transitions.append(("cut", 0.0))
        else:
            transitions.append((transition.type, transition.durationMs / 1000.0))

    all_cut = all(name in (None, "cut") or duration <= 0 for name, duration in transitions[1:])
    fades = media.resolve_fades(durations, transitions)
    if len(clips) == 1:
        current = labels[0]
        total = durations[0]
    elif all_cut:
        fragments.append(
            "".join(f"[{label}]" for label in labels)
            + f"concat=n={len(labels)}:v=1:a=0[joined]"
        )
        current = "joined"
        total = sum(durations)
    else:
        chain, current, total = media.xfade_chain(labels, durations, transitions, fades)
        if chain:
            fragments.append(chain)

    tail = grade_filters(storyboard.style, storyboard.grade)

    font = media.optional_path(options.fontPath, "options.fontPath")
    if font is not None and storyboard.overlays:
        clip_starts: list[float] = [0.0]
        running = durations[0]
        for index in range(1, len(clips)):
            fade = 0.0 if all_cut else fades[index]
            running = running - fade + durations[index]
            clip_starts.append(running - durations[index])
        tail += _overlay_filters(storyboard, clips, clip_starts, workdir, font)

    tail.append("format=yuv420p")
    fragments.append(f"[{current}]" + ",".join(tail) + "[vout]")

    audio_chain: str | None = None
    music = media.optional_path(options.musicPath, "options.musicPath")
    if music is not None:
        music_index = len(clips)
        inputs += ["-stream_loop", "-1", "-i", str(music)]
        gain = storyboard.music.gainDb if storyboard.music else 0.0
        audio_chain, _, _ = media.music_filter(music_index, total, gain)

    if audio_chain:
        fragments.append(audio_chain)

    graph = ";".join(fragments)
    args = [*inputs, "-filter_complex", graph, "-map", "[vout]"]
    if audio_chain:
        args += ["-map", "[aout]", "-c:a", "aac", "-b:a", "192k"]
    else:
        args += ["-an"]
    args += [
        "-c:v",
        "libx264",
        "-preset",
        os.environ.get("CHRONOS_ENGINE_X264_PRESET", "medium"),
        "-crf",
        os.environ.get("CHRONOS_ENGINE_X264_CRF", "20"),
        "-pix_fmt",
        "yuv420p",
        "-r",
        str(FPS),
        "-movflags",
        "+faststart",
        "-t",
        f"{total:.3f}",
        str(output),
    ]
    media.run_ffmpeg(args, _timeout())
    return output


def _crop_rect(frame_width: int, frame_height: int, transform) -> tuple[int, int, int, int]:
    x = int(round(media.clamp(transform.cropX, 0.0, max(0, frame_width - 2))))
    y = int(round(media.clamp(transform.cropY, 0.0, max(0, frame_height - 2))))
    width = int(round(media.clamp(transform.cropW, 2.0, frame_width - x)))
    height = int(round(media.clamp(transform.cropH, 2.0, frame_height - y)))
    return x, y, width, height


def render_timelapse(
    plan: TimelapsePlan,
    options: TimelapseOptions,
    sources: list[Path],
    workdir: Path,
    output: Path,
) -> Path:
    media.ensure_ffmpeg()
    out_w, out_h = options.outW, options.outH
    hold = max(0.1, options.holdMs / 1000.0)
    font = media.font_path(options.fontPath)
    frames = plan.frames

    inputs: list[str] = []
    fragments: list[str] = []
    labels: list[str] = []
    durations: list[float] = []

    for index, frame in enumerate(frames):
        path = sources[index]
        source_w, source_h = media.probe_size(path)
        x, y, width, height = _crop_rect(source_w, source_h, frame.transform)
        inputs += ["-loop", "1", "-framerate", str(FPS), "-t", f"{hold:.3f}", "-i", str(path)]
        chain = [
            f"crop={width}:{height}:{x}:{y}",
            f"scale={out_w}:{out_h}",
            "setsar=1",
            f"fps={FPS}",
        ]
        label = f"t{index}"
        if font is not None:
            label_text = (frame.age or "").strip() or (frame.label or "").strip()
            if label_text:
                text_file = media.textfile(workdir, f"frame-{index}.txt", label_text)
                chain.append(
                    media.drawtext(
                        text_file, font, 42, "(w-text_w)/2", "h-text_h-70",
                        box=True,
                    )
                )
        chain += [f"trim=duration={hold:.3f}", "setpts=PTS-STARTPTS"]
        fragments.append(f"[{index}:v]" + ",".join(chain) + f"[{label}]")
        labels.append(label)
        durations.append(hold)

    crossfade = min(0.12, hold * 0.4)
    transitions: list[tuple[str | None, float]] = [("cut", 0.0)] + [
        ("crossfade", crossfade) for _ in range(1, len(frames))
    ]
    fades = media.resolve_fades(durations, transitions)

    if len(frames) == 1:
        current = labels[0]
        total = durations[0]
    else:
        chain, current, total = media.xfade_chain(labels, durations, transitions, fades)
        if chain:
            fragments.append(chain)

    fragments.append(f"[{current}]format=yuv420p[vout]")

    audio_chain: str | None = None
    music = media.optional_path(options.musicPath, "options.musicPath")
    if music is not None:
        music_index = len(frames)
        inputs += ["-stream_loop", "-1", "-i", str(music)]
        audio_chain, _, _ = media.music_filter(music_index, total)

    if audio_chain:
        fragments.append(audio_chain)

    graph = ";".join(fragments)
    args = [*inputs, "-filter_complex", graph, "-map", "[vout]"]
    if audio_chain:
        args += ["-map", "[aout]", "-c:a", "aac", "-b:a", "192k"]
    else:
        args += ["-an"]
    args += [
        "-c:v",
        "libx264",
        "-preset",
        os.environ.get("CHRONOS_ENGINE_X264_PRESET", "medium"),
        "-crf",
        os.environ.get("CHRONOS_ENGINE_X264_CRF", "20"),
        "-pix_fmt",
        "yuv420p",
        "-r",
        str(FPS),
        "-movflags",
        "+faststart",
        "-t",
        f"{total:.3f}",
        str(output),
    ]
    media.run_ffmpeg(args, _timeout())
    return output


def render_still(clip: Clip, options: StillOptions, source: Path, output: Path) -> Path:
    media.ensure_ffmpeg()
    at_ms = options.atMs if options.atMs is not None else clip.durationMs / 2.0
    args: list[str] = []
    if clip.kind == "image":
        frames = max(2, round(clip.durationMs / 1000.0 * FPS))
        progress = media.clamp(at_ms / max(1.0, clip.durationMs), 0.0, 1.0)
        start = clip.motion.from_
        end = clip.motion.to
        scale = media.clamp(start.scale + (end.scale - start.scale) * progress, 1.0, 4.0)
        pos_x = media.clamp(start.x + (end.x - start.x) * progress, 0.0, 1.0)
        pos_y = media.clamp(start.y + (end.y - start.y) * progress, 0.0, 1.0)
        z = f"{scale:.5f}"
        x = f"(iw-iw/zoom)*{pos_x:.5f}"
        y = f"(ih-ih/zoom)*{pos_y:.5f}"
        source_w, source_h = WIDTH * 2, HEIGHT * 2
        chain = [
            f"scale={source_w}:{source_h}:force_original_aspect_ratio=increase",
            f"crop={source_w}:{source_h}",
            f"zoompan=z='{z}':x='{x}':y='{y}':d=1:s={WIDTH}x{HEIGHT}:fps={FPS}",
            "setsar=1",
        ]
        args += ["-i", str(source)]
    else:
        in_point = ((clip.video.inPointMs if clip.video else 0) + at_ms) / 1000.0
        chain = [
            f"scale={WIDTH}:{HEIGHT}:force_original_aspect_ratio=increase",
            f"crop={WIDTH}:{HEIGHT}",
            "setsar=1",
        ]
        args += ["-ss", f"{in_point:.3f}", "-i", str(source)]

    chain += grade_filters(options.style, None)
    chain.append("format=yuvj420p")
    args += [
        "-vf",
        ",".join(chain),
        "-frames:v",
        "1",
        "-q:v",
        "2",
        "-update",
        "1",
        str(output),
    ]
    media.run_ffmpeg(args, min(_timeout(), 300))
    return output
