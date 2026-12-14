"""Filesystem, ffmpeg and filter-graph helpers.

Security note: this module only ever accepts absolute local paths. Anything
that looks like a URL/scheme is rejected before a subprocess is spawned, so the
engine can never be used as an SSRF proxy by the Nextcloud side.

SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
"""

from __future__ import annotations

import json
import math
import os
import shutil
import subprocess
import tempfile
import uuid
from pathlib import Path

from fastapi import HTTPException

DEFAULT_FONT_CANDIDATES = (
    "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
    "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf",
    "/usr/share/fonts/dejavu/DejaVuSans-Bold.ttf",
)

# xfade transition names exposed by ffmpeg for the storyboard transition types.
XFADE = {
    "cut": None,  # rendered with a 1ms xfade so the chain maths stays uniform
    "crossfade": "fade",
    "dipToBlack": "fadeblack",
    "zoomPunch": "zoomin",
    "lightLeak": "fadewhite",
}


def ffmpeg_available() -> bool:
    return shutil.which("ffmpeg") is not None


def ensure_ffmpeg() -> str:
    binary = shutil.which("ffmpeg")
    if binary is None:
        raise HTTPException(status_code=503, detail="ffmpeg is not installed in the engine container")
    return binary


def local_path(raw: str | None, label: str) -> Path:
    """Turn a client supplied value into a validated absolute local file path."""
    if raw is None:
        raise HTTPException(status_code=400, detail=f"{label} is required")
    value = str(raw).strip()
    if value == "":
        raise HTTPException(status_code=400, detail=f"{label} is empty")
    if "://" in value or value.startswith("//"):
        raise HTTPException(status_code=400, detail=f"{label} must be a local path, remote URLs are not allowed")
    path = Path(value)
    if not path.is_absolute():
        raise HTTPException(status_code=400, detail=f"{label} must be an absolute path")
    if not path.exists():
        raise HTTPException(status_code=400, detail=f"{label} does not exist")
    if not path.is_file():
        raise HTTPException(status_code=400, detail=f"{label} is not a file")
    return path


def optional_path(raw: str | None, label: str) -> Path | None:
    if raw is None or str(raw).strip() == "":
        return None
    return local_path(raw, label)


def resolve_file(files: dict[str, str], file_id: int, label: str = "files") -> Path:
    raw = files.get(str(file_id))
    if raw is None:
        raise HTTPException(
            status_code=400,
            detail=f"no local path provided for fileId {file_id} in options.{label}",
        )
    return local_path(raw, f"options.{label}['{file_id}']")


def prepare_workdir(raw: str | None) -> tuple[Path, bool]:
    """Return (directory, is_temporary)."""
    if raw is None or str(raw).strip() == "":
        return Path(tempfile.mkdtemp(prefix="chronos-engine-")), True
    path = Path(str(raw).strip())
    if "://" in str(raw) or path.is_absolute() is False:
        raise HTTPException(status_code=400, detail="options.workDir must be an absolute local path")
    try:
        path.mkdir(parents=True, exist_ok=True)
    except OSError as exc:
        raise HTTPException(status_code=400, detail=f"cannot create workDir: {exc}") from exc
    if not os.access(path, os.W_OK):
        raise HTTPException(status_code=400, detail="options.workDir is not writable")
    return path, False


def resolve_output(raw: str | None, workdir: Path, default_name: str) -> Path:
    if raw is None or str(raw).strip() == "":
        return workdir / f"{uuid.uuid4().hex}-{default_name}"
    value = str(raw).strip()
    if "://" in value:
        raise HTTPException(status_code=400, detail="options.outputPath must be a local path")
    path = Path(value)
    if not path.is_absolute():
        raise HTTPException(status_code=400, detail="options.outputPath must be an absolute path")
    try:
        path.parent.mkdir(parents=True, exist_ok=True)
    except OSError as exc:
        raise HTTPException(status_code=400, detail=f"cannot create output directory: {exc}") from exc
    return path


def font_path(raw: str | None) -> Path | None:
    path = optional_path(raw, "options.fontPath")
    if path is not None:
        return path
    for candidate in DEFAULT_FONT_CANDIDATES:
        if Path(candidate).is_file():
            return Path(candidate)
    return None


def escape_filter_value(value: str) -> str:
    """Escape a path/textfile value for use inside a filtergraph argument."""
    return (
        value.replace("\\", "\\\\")
        .replace("'", "\\'")
        .replace(":", "\\:")
        .replace(",", "\\,")
        .replace("[", "\\[")
        .replace("]", "\\]")
        .replace(";", "\\;")
    )


def probe_size(path: Path) -> tuple[int, int]:
    binary = shutil.which("ffprobe") or "ffprobe"
    try:
        proc = subprocess.run(
            [
                binary,
                "-v",
                "error",
                "-select_streams",
                "v:0",
                "-show_entries",
                "stream=width,height",
                "-of",
                "json",
                str(path),
            ],
            capture_output=True,
            text=True,
            timeout=60,
            check=False,
        )
    except OSError as exc:
        raise HTTPException(status_code=503, detail=f"ffprobe is not available: {exc}") from exc
    if proc.returncode != 0:
        raise HTTPException(status_code=400, detail=f"cannot decode input {path.name}")
    try:
        streams = json.loads(proc.stdout).get("streams") or []
        width = int(streams[0]["width"])
        height = int(streams[0]["height"])
    except (IndexError, KeyError, TypeError, ValueError) as exc:
        raise HTTPException(status_code=400, detail=f"cannot read input size for {path.name}") from exc
    if width <= 0 or height <= 0:
        raise HTTPException(status_code=400, detail=f"invalid input size for {path.name}")
    return width, height


def run_ffmpeg(args: list[str], timeout: int) -> None:
    binary = ensure_ffmpeg()
    command = [binary, "-y", "-hide_banner", "-loglevel", "error", *args]
    try:
        proc = subprocess.run(command, capture_output=True, text=True, timeout=timeout, check=False)
    except subprocess.TimeoutExpired as exc:
        raise HTTPException(status_code=504, detail="ffmpeg timed out") from exc
    if proc.returncode != 0:
        tail = (proc.stderr or "").strip().splitlines()[-8:]
        raise HTTPException(status_code=500, detail="ffmpeg failed: " + " | ".join(tail))


def clamp(value: float, low: float, high: float) -> float:
    return max(low, min(high, value))


def textfile(workdir: Path, name: str, text: str) -> Path:
    path = workdir / name
    path.write_text(text, encoding="utf-8")
    return path


def drawtext(
    text_path: Path,
    font: Path,
    size: int,
    x: str,
    y: str,
    *,
    enable: str | None = None,
    alpha: str | None = None,
    box: bool = False,
    line_spacing: int = 8,
) -> str:
    parts = [
        f"fontfile='{escape_filter_value(str(font))}'",
        f"textfile='{escape_filter_value(str(text_path))}'",
        f"fontsize={size}",
        "fontcolor=white",
        "shadowcolor=black@0.65",
        "shadowx=3",
        "shadowy=3",
        f"x={x}",
        f"y={y}",
        f"line_spacing={line_spacing}",
    ]
    if box:
        parts += ["box=1", "boxcolor=black@0.35", "boxborderw=20"]
    if enable:
        parts.append(f"enable='{enable}'")
    if alpha:
        parts.append(f"alpha='{alpha}'")
    return "drawtext=" + ":".join(parts)


def fade_alpha(start: float, end: float, fade: float = 0.5) -> str:
    return (
        f"if(lt(t,{start}),0,"
        f"if(lt(t,{start + fade}),(t-{start})/{fade},"
        f"if(gt(t,{end - fade}),max(0,({end}-t)/{fade}),1)))"
    )


def resolve_fades(
    durations: list[float],
    transitions: list[tuple[str | None, float]],
) -> list[float]:
    """Compute the effective fade length into every clip, index 0 excluded."""
    fades = [0.0]
    current_duration = durations[0]
    for index in range(1, len(durations)):
        name, requested = transitions[index]
        if name in (None, "cut") or requested <= 0:
            duration = 0.0
        else:
            duration = max(0.001, min(requested, current_duration * 0.4, durations[index] * 0.4))
        fades.append(duration)
        current_duration = current_duration - duration + durations[index]
    return fades


def xfade_chain(
    labels: list[str],
    durations: list[float],
    transitions: list[tuple[str | None, float]],
    fades: list[float],
) -> tuple[str, str, float]:
    """Chain clip labels with xfade.

    ``transitions[i]`` describes the fade INTO clip i (index 0 unused).
    Returns (extra filter fragments, final label, total duration).
    """
    current = labels[0]
    current_duration = durations[0]
    fragments: list[str] = []
    for index in range(1, len(labels)):
        name, _requested = transitions[index]
        target = XFADE.get(name or "crossfade") or "fade"
        duration = max(0.001, fades[index])
        offset = max(0.0, current_duration - duration)
        label = f"x{index}"
        fragments.append(
            f"[{current}][{labels[index]}]xfade=transition={target}:duration={duration:.3f}:offset={offset:.3f}[{label}]"
        )
        current_duration = current_duration - duration + durations[index]
        current = label
    return ";".join(fragments), current, current_duration


def music_filter(index: int, total: float, gain_db: float = 0.0) -> tuple[str, float, float]:
    fade_in = min(0.8, total / 3)
    fade_out = min(2.5, total / 3)
    fade_start = max(0.0, total - fade_out)
    volume = 10 ** (gain_db / 20.0)
    chain = (
        f"[{index}:a]atrim=0:{total:.3f},asetpts=PTS-STARTPTS,"
        f"volume={volume:.4f},"
        f"afade=t=in:st=0:d={fade_in:.3f},"
        f"afade=t=out:st={fade_start:.3f}:d={fade_out:.3f}[aout]"
    )
    return chain, fade_start, fade_out


def vignette_angle(strength: float) -> float:
    strength = clamp(strength, 0.0, 1.0)
    return math.pi / 6.0 + strength * (math.pi / 3.2 - math.pi / 6.0)
