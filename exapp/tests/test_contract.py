"""Contract tests for the Chronos Engine ExApp.

These tests never spawn ffmpeg: they cover authentication, /health shape and
request/file validation. Rendering itself is exercised by the manual smoke
commands in the README.

SPDX-FileCopyrightText: 2026 Chronos contributors
SPDX-License-Identifier: AGPL-3.0-or-later
"""

from __future__ import annotations

import os

import pytest
from fastapi.testclient import TestClient

TOKEN = "contract-test-token"
os.environ["CHRONOS_ENGINE_TOKEN"] = TOKEN

from chronos_engine.app import app  # noqa: E402  (env must be set first)

AUTH = {"EX-APP-AUTH": TOKEN}
client = TestClient(app, raise_server_exceptions=False)


def storyboard(file_id: int = 7) -> dict:
    return {
        "version": 1,
        "canvas": {"w": 1920, "h": 1080, "fps": 30},
        "style": "cinema",
        "music": None,
        "clips": [
            {
                "id": "clip-1",
                "fileId": file_id,
                "kind": "image",
                "startMs": 0,
                "durationMs": 1000,
                "motion": {
                    "type": "kenburns",
                    "from": {"x": 0.5, "y": 0.5, "scale": 1.0},
                    "to": {"x": 0.55, "y": 0.5, "scale": 1.08},
                    "ease": "linear",
                },
                "focus": {"x": 0.5, "y": 0.5},
                "transitionIn": {"type": "crossfade", "durationMs": 300},
                "video": None,
                "alt": "",
            }
        ],
        "overlays": [],
        "grade": {"lut": None, "grain": 0, "vignette": 0.3, "warmth": 0.2},
    }


def film_options(**overrides) -> dict:
    options = {
        "outputFormat": "mp4",
        "musicPath": None,
        "fontPath": None,
        "workDir": None,
        "files": {},
    }
    options.update(overrides)
    return options


def timelapse_plan(file_id: int = 11) -> dict:
    return {
        "version": 1,
        "type": "timelapse",
        "canvas": {"w": 1080, "h": 1350, "fps": 30},
        "frames": [
            {
                "fileId": file_id,
                "takenAt": 1700000000,
                "age": "3 anni",
                "label": "2023-11-14",
                "transform": {
                    "cropX": 100.0,
                    "cropY": 200.0,
                    "cropW": 1200.0,
                    "cropH": 1500.0,
                    "scale": 0.9,
                },
            }
        ],
        "holdMs": 400,
        "interval": "month",
        "precise": True,
        "skipped": 0,
        "birthdayTs": 1600000000,
        "generatedAt": 1700000000,
    }


def timelapse_options(**overrides) -> dict:
    options = {
        "outW": 1080,
        "outH": 1350,
        "holdMs": 400,
        "musicPath": None,
        "outputPath": None,
        "files": {},
    }
    options.update(overrides)
    return options


def clip(file_id: int = 7) -> dict:
    return storyboard(file_id)["clips"][0]


# --------------------------------------------------------------------------- #
# Authentication
# --------------------------------------------------------------------------- #


def test_health_does_not_require_auth():
    response = client.get("/health")
    assert response.status_code == 200


@pytest.mark.parametrize(
    ("path", "payload"),
    [
        ("/render/film", {"storyboard": storyboard(), "options": film_options()}),
        ("/render/timelapse", {"plan": timelapse_plan(), "options": timelapse_options()}),
        ("/render/still", {"clip": clip(), "options": {"files": {}}}),
    ],
)
def test_render_requires_auth(path: str, payload: dict):
    response = client.post(path, json=payload)
    assert response.status_code == 401
    assert "EX-APP-AUTH" in response.text


def test_render_rejects_wrong_token():
    response = client.post(
        "/render/film",
        json={"storyboard": storyboard(), "options": film_options()},
        headers={"EX-APP-AUTH": TOKEN + "-wrong"},
    )
    assert response.status_code == 401


def test_render_rejects_when_token_is_not_configured(monkeypatch):
    monkeypatch.delenv("CHRONOS_ENGINE_TOKEN", raising=False)
    response = client.post(
        "/render/still",
        json={"clip": clip(), "options": {"files": {}}},
        headers=AUTH,
    )
    assert response.status_code == 401


# --------------------------------------------------------------------------- #
# /health shape
# --------------------------------------------------------------------------- #


def test_health_shape():
    response = client.get("/health")
    assert response.status_code == 200
    body = response.json()
    assert set(body) == {"status", "ffmpeg", "version"}
    assert body["status"] == "ok"
    assert isinstance(body["ffmpeg"], bool)
    assert body["version"] == "1.0.0"
    assert response.headers["content-type"].startswith("application/json")


# --------------------------------------------------------------------------- #
# Request validation (never reaches ffmpeg)
# --------------------------------------------------------------------------- #


def test_film_rejects_empty_body():
    response = client.post("/render/film", json={}, headers=AUTH)
    assert response.status_code == 422


def test_film_rejects_invalid_storyboard():
    payload = {
        "storyboard": {
            "version": 1,
            "canvas": {"w": 1920, "h": 1080, "fps": 30},
            "clips": [],
        },
        "options": film_options(),
    }
    response = client.post("/render/film", json=payload, headers=AUTH)
    assert response.status_code == 422


def test_film_rejects_unsupported_output_format():
    payload = {
        "storyboard": storyboard(),
        "options": film_options(outputFormat="avi"),
    }
    response = client.post("/render/film", json=payload, headers=AUTH)
    assert response.status_code == 422


def test_film_rejects_missing_file_mapping_before_ffmpeg():
    response = client.post(
        "/render/film",
        json={"storyboard": storyboard(7), "options": film_options(files={})},
        headers=AUTH,
    )
    assert response.status_code == 400
    assert "fileId 7" in response.json()["detail"]


def test_film_rejects_remote_url():
    response = client.post(
        "/render/film",
        json={
            "storyboard": storyboard(7),
            "options": film_options(files={"7": "https://example.test/a.jpg"}),
        },
        headers=AUTH,
    )
    assert response.status_code == 400
    assert "remote URLs" in response.json()["detail"]


def test_film_rejects_relative_path():
    response = client.post(
        "/render/film",
        json={
            "storyboard": storyboard(7),
            "options": film_options(files={"7": "media/a.jpg"}),
        },
        headers=AUTH,
    )
    assert response.status_code == 400
    assert "absolute" in response.json()["detail"]


def test_film_rejects_missing_music_file(tmp_path):
    frame = tmp_path / "frame.jpg"
    frame.write_bytes(b"not-really-a-jpeg")
    response = client.post(
        "/render/film",
        json={
            "storyboard": storyboard(7),
            "options": film_options(
                files={"7": str(frame)},
                musicPath="/does/not/exist/music.mp3",
            ),
        },
        headers=AUTH,
    )
    assert response.status_code == 400
    assert "musicPath" in response.json()["detail"]


def test_timelapse_rejects_invalid_plan():
    response = client.post(
        "/render/timelapse",
        json={"plan": {"version": 1, "frames": [{"foo": "bar"}]}, "options": timelapse_options()},
        headers=AUTH,
    )
    assert response.status_code == 422


def test_timelapse_rejects_missing_file_mapping():
    response = client.post(
        "/render/timelapse",
        json={"plan": timelapse_plan(11), "options": timelapse_options(files={})},
        headers=AUTH,
    )
    assert response.status_code == 400
    assert "fileId 11" in response.json()["detail"]


def test_timelapse_rejects_relative_output_path(tmp_path):
    frame = tmp_path / "frame.jpg"
    frame.write_bytes(b"not-really-a-jpeg")
    response = client.post(
        "/render/timelapse",
        json={
            "plan": timelapse_plan(11),
            "options": timelapse_options(
                files={"11": str(frame)},
                outputPath="out.mp4",
            ),
        },
        headers=AUTH,
    )
    assert response.status_code == 400
    assert "outputPath" in response.json()["detail"]


def test_still_rejects_missing_clip():
    response = client.post("/render/still", json={"options": {}}, headers=AUTH)
    assert response.status_code == 422


def test_still_rejects_missing_file_mapping():
    response = client.post(
        "/render/still",
        json={"clip": clip(9), "options": {"files": {}}},
        headers=AUTH,
    )
    assert response.status_code == 400
    assert "fileId 9" in response.json()["detail"]


def test_still_rejects_clip_with_too_short_duration():
    bad_clip = clip()
    bad_clip["durationMs"] = 100
    response = client.post(
        "/render/still",
        json={"clip": bad_clip, "options": {"files": {}}},
        headers=AUTH,
    )
    assert response.status_code == 422
