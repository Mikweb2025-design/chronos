"""Chronos Engine - optional AppAPI ExApp renderer.

Contract (v1):
  * every request except GET /health must send ``EX-APP-AUTH`` with the shared
    token from ``CHRONOS_ENGINE_TOKEN``;
  * GET  /health            -> {"status": "ok", "ffmpeg": bool, "version": "1.0.0"}
  * POST /render/film       -> video/mp4 attachment
  * POST /render/timelapse  -> video/mp4 attachment
  * POST /render/still      -> image/jpeg attachment

SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
"""

from __future__ import annotations

import hmac
import os
import shutil
from pathlib import Path

from fastapi import APIRouter, Depends, FastAPI, Header, HTTPException
from fastapi.responses import FileResponse
from starlette.background import BackgroundTask

from . import media, rendering
from .models import FilmRequest, StillRequest, TimelapseRequest

VERSION = "1.0.0"


def require_token(ex_app_auth: str | None = Header(default=None, alias="EX-APP-AUTH")) -> None:
    """Shared secret check for every non-health route."""
    expected = os.environ.get("CHRONOS_ENGINE_TOKEN", "")
    if not expected:
        raise HTTPException(
            status_code=401,
            detail="CHRONOS_ENGINE_TOKEN is not configured on the engine",
            headers={"WWW-Authenticate": "EX-APP-AUTH"},
        )
    if ex_app_auth is None or not hmac.compare_digest(ex_app_auth, expected):
        raise HTTPException(
            status_code=401,
            detail="invalid or missing EX-APP-AUTH header",
            headers={"WWW-Authenticate": "EX-APP-AUTH"},
        )


app = FastAPI(
    title="Chronos Engine",
    version=VERSION,
    docs_url=None,
    redoc_url=None,
    openapi_url=None,
)

protected = APIRouter(dependencies=[Depends(require_token)])


@app.get("/health")
def health() -> dict[str, object]:
    return {
        "status": "ok",
        "ffmpeg": media.ffmpeg_available(),
        "version": VERSION,
    }


@protected.get("/heartbeat")
def heartbeat() -> dict[str, str]:
    # AppAPI lifecycle probe. Requires EX-APP-AUTH like every other route.
    return {"status": "ok"}


@protected.post("/init")
def init() -> dict[str, object]:
    return {"progress": 100}


@protected.put("/enabled")
def enabled() -> dict[str, object]:
    return {"enabled": True}


def _error_cleanup(workdir: Path, temporary: bool) -> None:
    if temporary:
        shutil.rmtree(workdir, ignore_errors=True)


def _file_response(
    output: Path,
    *,
    media_type: str,
    filename: str,
    workdir: Path,
    temporary: bool,
) -> FileResponse:
    background = (
        BackgroundTask(lambda: shutil.rmtree(workdir, ignore_errors=True)) if temporary else None
    )
    return FileResponse(output, media_type=media_type, filename=filename, background=background)


@protected.post("/render/film")
def render_film(request: FilmRequest) -> FileResponse:
    storyboard = request.storyboard
    options = request.options

    # Resolve every input before ffmpeg (or a temp directory) is touched:
    # contract tests and the Nextcloud side get a clean 400 on missing files.
    sources = [media.resolve_file(options.files, clip.fileId) for clip in storyboard.clips]
    media.optional_path(options.musicPath, "options.musicPath")
    media.optional_path(options.fontPath, "options.fontPath")

    workdir, temporary = media.prepare_workdir(options.workDir)
    output = workdir / "chronos-film.mp4"
    try:
        rendering.render_film(storyboard, options, sources, workdir, output)
    except HTTPException:
        _error_cleanup(workdir, temporary)
        raise
    except Exception as exc:  # pragma: no cover - defensive
        _error_cleanup(workdir, temporary)
        raise HTTPException(status_code=500, detail=f"film render failed: {exc}") from exc

    if not output.is_file() or output.stat().st_size == 0:
        _error_cleanup(workdir, temporary)
        raise HTTPException(status_code=500, detail="renderer produced no output")

    return _file_response(
        output,
        media_type="video/mp4",
        filename="film.mp4",
        workdir=workdir,
        temporary=temporary,
    )


@protected.post("/render/timelapse")
def render_timelapse(request: TimelapseRequest) -> FileResponse:
    plan = request.plan
    options = request.options

    sources = [media.resolve_file(options.files, frame.fileId) for frame in plan.frames]
    media.optional_path(options.musicPath, "options.musicPath")
    media.optional_path(options.fontPath, "options.fontPath")

    workdir, temporary = media.prepare_workdir(options.workDir)
    output = media.resolve_output(options.outputPath, workdir, "timelapse.mp4")
    try:
        rendering.render_timelapse(plan, options, sources, workdir, output)
    except HTTPException:
        _error_cleanup(workdir, temporary)
        raise
    except Exception as exc:  # pragma: no cover - defensive
        _error_cleanup(workdir, temporary)
        raise HTTPException(status_code=500, detail=f"timelapse render failed: {exc}") from exc

    if not output.is_file() or output.stat().st_size == 0:
        _error_cleanup(workdir, temporary)
        raise HTTPException(status_code=500, detail="renderer produced no output")

    return _file_response(
        output,
        media_type="video/mp4",
        filename="timelapse.mp4",
        workdir=workdir,
        temporary=temporary,
    )


@protected.post("/render/still")
def render_still(request: StillRequest) -> FileResponse:
    clip = request.clip
    options = request.options

    source = media.resolve_file(options.files, clip.fileId)
    media.optional_path(options.fontPath, "options.fontPath")

    workdir, temporary = media.prepare_workdir(options.workDir)
    output = workdir / "chronos-still.jpg"
    try:
        rendering.render_still(clip, options, source, output)
    except HTTPException:
        _error_cleanup(workdir, temporary)
        raise
    except Exception as exc:  # pragma: no cover - defensive
        _error_cleanup(workdir, temporary)
        raise HTTPException(status_code=500, detail=f"still render failed: {exc}") from exc

    if not output.is_file() or output.stat().st_size == 0:
        _error_cleanup(workdir, temporary)
        raise HTTPException(status_code=500, detail="renderer produced no output")

    return _file_response(
        output,
        media_type="image/jpeg",
        filename="still.jpg",
        workdir=workdir,
        temporary=temporary,
    )


app.include_router(protected)
