"""Request models for the Chronos Engine public contract.

Only the fields the renderer actually consumes are modelled. Unknown fields are
ignored on purpose: the Nextcloud app may grow additive fields without breaking
an older engine container.

SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
"""

from __future__ import annotations

from typing import Any, Literal

from pydantic import BaseModel, ConfigDict, Field

Style = Literal["cinema", "energy", "nostalgia"]
TransitionName = Literal["cut", "crossfade", "dipToBlack", "zoomPunch", "lightLeak"]
OverlayType = Literal["title", "chapter", "credits"]


class _Model(BaseModel):
    model_config = ConfigDict(populate_by_name=True)


class Canvas(_Model):
    w: int = Field(default=1920, gt=0)
    h: int = Field(default=1080, gt=0)
    fps: int = Field(default=30, gt=0, le=120)


class MotionPoint(_Model):
    x: float = 0.5
    y: float = 0.5
    scale: float = Field(default=1.0, gt=0.0)


class Motion(_Model):
    type: str = "kenburns"
    from_: MotionPoint = Field(alias="from")
    to: MotionPoint
    ease: str = "linear"


class Focus(_Model):
    x: float = 0.5
    y: float = 0.5


class TransitionIn(_Model):
    type: TransitionName = "crossfade"
    durationMs: int = Field(default=0, ge=0)


class VideoInfo(_Model):
    inPointMs: int = Field(default=0, ge=0)


class Clip(_Model):
    id: str | None = None
    fileId: int = Field(gt=0)
    kind: Literal["image", "video"]
    startMs: int = Field(ge=0)
    durationMs: int = Field(ge=300)
    motion: Motion
    focus: Focus | None = None
    transitionIn: TransitionIn | None = None
    video: VideoInfo | None = None
    alt: str | None = None


class Overlay(_Model):
    type: OverlayType
    text: str = ""
    subtitle: str | None = None
    startMs: int = Field(ge=0)
    durationMs: int = Field(default=3000, ge=0)
    anim: str = "fade"


class Music(_Model):
    trackId: str
    startMs: int = Field(default=0, ge=0)
    gainDb: float = 0.0


class Grade(_Model):
    lut: str | None = None
    grain: float = 0.0
    vignette: float = 0.0
    warmth: float = 0.0


class Storyboard(_Model):
    version: Literal[1]
    canvas: Canvas = Canvas()
    style: Style = "cinema"
    music: Music | None = None
    clips: list[Clip] = Field(min_length=1)
    overlays: list[Overlay] = Field(default_factory=list)
    grade: Grade | None = None
    meta: dict[str, Any] | None = None


class FilmOptions(_Model):
    outputFormat: Literal["mp4"] = "mp4"
    musicPath: str | None = None
    fontPath: str | None = None
    workDir: str | None = None
    # fileId -> absolute local path, filled by the Nextcloud side.
    files: dict[str, str] = Field(default_factory=dict)


class FilmRequest(_Model):
    storyboard: Storyboard
    options: FilmOptions = FilmOptions()


class TimelapseTransform(_Model):
    cropX: float = 0.0
    cropY: float = 0.0
    cropW: float = Field(gt=0)
    cropH: float = Field(gt=0)
    scale: float = Field(default=1.0, gt=0)


class TimelapseFrame(_Model):
    fileId: int = Field(gt=0)
    transform: TimelapseTransform
    takenAt: int | None = None
    age: str | None = None
    label: str | None = None
    index: int | None = None
    precise: bool | None = None
    score: float | None = None


class TimelapsePlan(_Model):
    version: int = 1
    type: str | None = None
    canvas: Canvas | None = None
    frames: list[TimelapseFrame] = Field(min_length=1)
    holdMs: int | None = Field(default=None, ge=1)
    interval: str | None = None
    precise: bool | None = None
    skipped: int | None = None
    birthdayTs: int | None = None
    generatedAt: int | None = None


class TimelapseOptions(_Model):
    outW: int = Field(default=1080, gt=0)
    outH: int = Field(default=1350, gt=0)
    holdMs: int = Field(default=400, ge=50)
    musicPath: str | None = None
    outputPath: str | None = None
    fontPath: str | None = None
    workDir: str | None = None
    files: dict[str, str] = Field(default_factory=dict)


class TimelapseRequest(_Model):
    plan: TimelapsePlan
    options: TimelapseOptions = TimelapseOptions()


class StillOptions(_Model):
    style: Style = "cinema"
    fontPath: str | None = None
    workDir: str | None = None
    files: dict[str, str] = Field(default_factory=dict)
    atMs: float | None = Field(default=None, ge=0)
    outputFormat: str | None = None


class StillRequest(_Model):
    clip: Clip
    options: StillOptions = StillOptions()
