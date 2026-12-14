#!/usr/bin/env python3
"""Rebuild the bundled Chronos music beds and their beat maps.

    python3 scripts/build-music.py            # synthesise music/*.ogg + music/*.beats.json
    python3 scripts/build-music.py --verify   # only check the committed output

Requires python3 (standard library only) and the `ffmpeg`/`ffprobe` binaries
on PATH. Everything is synthesised from scratch with sine/triangle oscillators
and ffmpeg (aecho reverb, gentle lowpass, limiter); no samples, no downloads,
no external assets. Output is licensed CC0-1.0.

The render is deterministic: same script + same ffmpeg build => same files.
"""

from __future__ import annotations

import array
import json
import math
import os
import shutil
import subprocess
import sys

SR = 44100
TARGET_PEAK = 0.72          # ~ -2.9 dBFS before the ffmpeg limiter
LIMIT = 0.85                # limiter ceiling, -1.4 dBFS
MIX_GAIN = 1.45             # post-reverb lift, limiter catches the peaks
FADE_IN = 1.5
FADE_OUT = 4.0

HERE = os.path.dirname(os.path.abspath(__file__))
MUSIC_DIR = os.path.normpath(os.path.join(HERE, "..", "music"))

TBL = 2048


# --------------------------------------------------------------------------
# wavetables
# --------------------------------------------------------------------------
def _table(harmonics):
    tbl = [0.0] * TBL
    for i in range(TBL):
        ph = 2.0 * math.pi * i / TBL
        v = 0.0
        for k, a in harmonics:
            v += a * math.sin(k * ph)
        tbl[i] = v
    peak = max(abs(v) for v in tbl) or 1.0
    return [v / peak for v in tbl]


TABLE_SINE = _table([(1, 1.0)])
TABLE_TRI = _table([(1, 1.0), (3, -1.0 / 9.0), (5, 1.0 / 25.0), (7, -1.0 / 49.0), (9, 1.0 / 81.0)])
TABLE_SOFT = _table([(1, 1.0), (2, 0.22), (3, 0.10), (4, 0.04)])
TABLE_PLUCK = _table([(1, 1.0), (2, 0.30), (3, 0.16), (4, 0.09), (5, 0.05), (6, 0.03)])

TABLES = {"sine": TABLE_SINE, "tri": TABLE_TRI, "soft": TABLE_SOFT, "pluck": TABLE_PLUCK}


def midi_to_hz(note: float) -> float:
    return 440.0 * (2.0 ** ((note - 69.0) / 12.0))


# --------------------------------------------------------------------------
# note rendering
# --------------------------------------------------------------------------
def pan_gains(pan: float):
    """pan in [-1, 1] -> constant power gain pair."""
    theta = (max(-1.0, min(1.0, pan)) + 1.0) * (math.pi / 4.0)
    return math.cos(theta), math.sin(theta)


def env_pad(n: int, attack: float, release: float):
    env = array.array("f", bytes(4 * n))
    a = max(1, min(n, int(attack * SR)))
    r = max(1, min(n - a if n > a else 0, int(release * SR)))
    for k in range(n):
        if k < a:
            x = k / a
            e = x * x * (3.0 - 2.0 * x)
        elif r and k >= n - r:
            x = (n - 1 - k) / r
            e = x * x * (3.0 - 2.0 * x)
        else:
            e = 1.0
        env[k] = e
    return env


def env_pluck(n: int, attack: float, tau: float):
    env = array.array("f", bytes(4 * n))
    a = max(1, min(n, int(attack * SR)))
    decay = math.exp(-1.0 / (tau * SR))
    tail = max(1, min(n, int(0.02 * SR)))
    e = 1.0
    for k in range(n):
        if k < a:
            x = k / a
            e = 1.0
            env[k] = x * x * (3.0 - 2.0 * x)
            continue
        if k >= n - tail:
            e *= decay
            x = (n - 1 - k) / tail
            env[k] = e * x
            continue
        e *= decay
        env[k] = e
    return env


def render(bus_l, bus_r, start: int, freq: float, amp: float,
           env, table, pan: float, vib_cents: float = 0.0, vib_hz: float = 5.0):
    """Add one note to the stereo buses, clamped to the buffer."""
    n = min(len(env), len(bus_l) - start)
    if n <= 0 or amp <= 0.0:
        return
    gl, gr = pan_gains(pan)
    step = freq * TBL / SR
    vib = vib_cents / 100.0
    ph = 0.0
    if vib:
        w = 2.0 * math.pi * vib_hz / SR
        for k in range(n):
            idx = int(ph)
            f = ph - idx
            i2 = idx % TBL
            v = table[i2] + (table[(i2 + 1) % TBL] - table[i2]) * f
            s = v * env[k] * amp
            j = start + k
            bus_l[j] += s * gl
            bus_r[j] += s * gr
            ph += step * (1.0 + vib * math.sin(w * k))
    else:
        for k in range(n):
            idx = int(ph)
            f = ph - idx
            i2 = idx % TBL
            v = table[i2] + (table[(i2 + 1) % TBL] - table[i2]) * f
            s = v * env[k] * amp
            j = start + k
            bus_l[j] += s * gl
            bus_r[j] += s * gr
            ph += step


# --------------------------------------------------------------------------
# track specs
# --------------------------------------------------------------------------
# chords are midi notes, one entry per bar of the I-V-vi-IV style cycle.
TRACKS = [
    {
        "id": "golden-hour",
        "title": "Golden Hour",
        "bpm": 92,
        "seconds": 95.0,
        "mood": "warm",
        "chords": [
            [50, 57, 62, 66, 64],   # D  add9   (I)
            [45, 52, 57, 61, 64],   # A         (V)
            [47, 54, 59, 62, 61],   # Bm add9   (vi)
            [43, 50, 55, 59, 62],   # G         (IV)
        ],
        "pad": {"level": 0.045, "attack": 1.10, "release": 1.30, "extend": 0.55,
                "table": "tri", "pan": 0.62, "shimmer": 0.016},
        "bass": {"level": 0.075, "octave": -12, "start_beat": 0.0, "beats": 3.6,
                 "attack": 0.22, "tau": 1.40, "table": "soft"},
        "arp": {
            "grid": 8, "octave": 12, "level": 0.095, "attack": 0.010, "tau": 0.62,
            "table": "pluck",
            "bars": [
                {0: 0, 3: 1, 4: 2, 6: 3},
                {0: 2, 2: 1, 5: 3, 7: 1},
                {0: 0, 2: 3, 4: 1, 6: 2},
                {0: 1, 3: 2, 4: 4, 6: 0},
            ],
        },
        "melody": {
            "level": 0.075, "attack": 0.055, "tau": 1.00, "table": "pluck",
            "notes": [
                (0, 2.0, 66, 1.2, 1.0),
                (0, 3.0, 69, 1.2, 0.85),
                (1, 1.5, 74, 1.8, 0.95),
                (1, 3.0, 71, 1.0, 0.8),
                (2, 2.0, 69, 1.2, 0.9),
                (2, 3.0, 66, 1.2, 0.75),
                (3, 1.5, 62, 2.0, 0.9),
            ],
        },
    },
    {
        "id": "quiet-morning",
        "title": "Quiet Morning",
        "bpm": 72,
        "seconds": 110.0,
        "mood": "calm",
        "chords": [
            [48, 55, 60, 64, 62],   # C  add9   (I)
            [43, 50, 55, 59, 62],   # G         (V)
            [45, 52, 57, 60, 64],   # Am7       (vi)
            [41, 48, 53, 57, 60],   # Fmaj7     (IV)
        ],
        "pad": {"level": 0.047, "attack": 1.70, "release": 1.90, "extend": 0.70,
                "table": "tri", "pan": 0.55, "shimmer": 0.013},
        "bass": {"level": 0.058, "octave": -12, "start_beat": 0.0, "beats": 3.8,
                 "attack": 0.40, "tau": 1.80, "table": "soft"},
        "arp": {
            "grid": 8, "octave": 12, "level": 0.070, "attack": 0.016, "tau": 0.85,
            "table": "pluck",
            "bars": [
                {2: 0},
                {2: 2},
                {2: 1, 6: 3},
                {2: 0},
            ],
        },
        "melody": {
            "level": 0.068, "attack": 0.085, "tau": 1.30, "table": "pluck",
            "notes": [
                (0, 3.0, 76, 1.6, 0.85),
                (1, 2.0, 79, 2.0, 0.95),
                (2, 1.0, 76, 1.6, 0.8),
                (2, 3.0, 74, 1.2, 0.75),
                (3, 2.0, 72, 2.0, 0.9),
            ],
        },
    },
    {
        "id": "paper-lanterns",
        "title": "Paper Lanterns",
        "bpm": 104,
        "seconds": 85.0,
        "mood": "gentle motion",
        "chords": [
            [43, 50, 55, 59, 57],   # G  add9   (I)
            [50, 57, 62, 66, 64],   # D         (V)
            [40, 47, 52, 55, 59],   # Em7       (vi)
            [48, 55, 60, 64, 62],   # C         (IV)
        ],
        "pad": {"level": 0.034, "attack": 0.80, "release": 1.00, "extend": 0.45,
                "table": "tri", "pan": 0.65, "shimmer": 0.014},
        "bass": {"level": 0.062, "octave": -12, "start_beat": 0.0, "beats": 1.7,
                 "attack": 0.14, "tau": 0.85, "table": "soft",
                 "repeat_beats": [0.0, 2.0]},
        "arp": {
            "grid": 8, "octave": 12, "level": 0.078, "attack": 0.008, "tau": 0.42,
            "table": "pluck",
            "bars": [
                {0: 0, 1: 1, 2: 2, 3: 3, 4: 4, 5: 3, 6: 2, 7: 1},
                {0: 2, 1: 3, 2: 4, 3: 3, 4: 2, 5: 1, 6: 0, 7: 1},
                {0: 0, 1: 2, 2: 4, 3: 2, 4: 1, 5: 3, 6: 4, 7: 3},
                {0: 1, 1: 0, 2: 2, 3: 4, 4: 3, 5: 2, 6: 1, 7: 0},
            ],
        },
        "melody": {
            "level": 0.062, "attack": 0.040, "tau": 0.70, "table": "pluck",
            "notes": [
                (0, 1.0, 74, 0.6, 0.8),
                (0, 2.5, 76, 0.6, 0.7),
                (1, 1.5, 79, 1.0, 0.95),
                (2, 1.0, 76, 0.6, 0.75),
                (2, 2.0, 74, 0.6, 0.7),
                (3, 1.5, 71, 1.0, 0.85),
                (3, 3.0, 74, 1.0, 0.8),
            ],
        },
    },
]


# --------------------------------------------------------------------------
# synthesis
# --------------------------------------------------------------------------
def synthesise(spec):
    seconds = spec["seconds"]
    bpm = spec["bpm"]
    beat_s = 60.0 / bpm
    bar_s = 4.0 * beat_s
    n_total = int(round(seconds * SR))
    bus_l = array.array("f", bytes(4 * n_total))
    bus_r = array.array("f", bytes(4 * n_total))

    chords = spec["chords"]
    n_bars = int(math.ceil(seconds / bar_s)) + 1

    pad = spec["pad"]
    pad_table = TABLES[pad["table"]]
    bass = spec["bass"]
    arp = spec["arp"]
    melody = spec["melody"]
    arp_table = TABLES[arp["table"]]
    mel_table = TABLES[melody["table"]]

    for bar in range(n_bars):
        t0 = bar * bar_s
        if t0 >= seconds:
            break
        start = int(round(t0 * SR))
        if start >= n_total - 1:
            break
        chord = chords[bar % len(chords)]

        # --- pad: whole bar, overlapping release into the next chord ---------
        pad_dur = bar_s + pad["extend"]
        for i, note in enumerate(chord):
            dur = pad_dur
            if i == len(chord) - 1:
                dur = pad_dur + 0.4
            env = env_pad(min(int(dur * SR), n_total - start), pad["attack"], pad["release"])
            pan = (i / max(1, len(chord) - 1) - 0.5) * 2.0 * pad["pan"]
            render(bus_l, bus_r, start, midi_to_hz(note), pad["level"], env,
                   pad_table, pan)

        # --- soft shimmer an octave above the top voice ----------------------
        if pad.get("shimmer"):
            env = env_pad(min(int((bar_s + 0.2) * SR), n_total - start),
                          pad["attack"] * 1.4, pad["release"])
            render(bus_l, bus_r, start, midi_to_hz(chord[-1] + 12),
                   pad["shimmer"], env, TABLE_SINE,
                   0.22 if bar % 2 else -0.22, vib_cents=6.0, vib_hz=4.2)

        # --- bass ------------------------------------------------------------
        starts = bass.get("repeat_beats") or [bass["start_beat"]]
        for b in starts:
            s0 = start + int(round(b * beat_s * SR))
            if s0 >= n_total:
                continue
            n = min(int(bass["beats"] * beat_s * SR), n_total - s0)
            if n <= 0:
                continue
            env = env_pluck(n, bass["attack"], bass["tau"])
            render(bus_l, bus_r, s0, midi_to_hz(chord[0] + bass["octave"]),
                   bass["level"], env, TABLES[bass["table"]], 0.0)

        # --- arpeggio / plucks ----------------------------------------------
        pattern = arp["bars"][bar % len(arp["bars"])]
        step_beats = 4.0 / arp["grid"]
        upper = [n + arp["octave"] for n in chord] + [chord[0] + 2 * arp["octave"]]
        for slot, tone_idx in sorted(pattern.items()):
            s0 = start + int(round(slot * step_beats * beat_s * SR))
            if s0 >= n_total:
                continue
            dur = 2.4 if arp["tau"] > 0.6 else 1.4
            n = min(int(dur * SR), n_total - s0)
            if n <= 0:
                continue
            env = env_pluck(n, arp["attack"], arp["tau"])
            accent = 1.0 if slot % 4 == 0 else 0.72
            note = upper[tone_idx % len(upper)]
            pan = ((tone_idx % 3) - 1) * 0.45
            render(bus_l, bus_r, s0, midi_to_hz(note),
                   arp["level"] * accent, env, arp_table, pan)

        # --- melody -----------------------------------------------------------
        cycle = bar % len(chords)
        for (mbar, beat, note, beats, vel) in melody["notes"]:
            if mbar != cycle:
                continue
            s0 = start + int(round(beat * beat_s * SR))
            if s0 >= n_total:
                continue
            n = min(int((beats * beat_s + 1.2) * SR), n_total - s0)
            if n <= 0:
                continue
            env = env_pluck(n, melody["attack"], melody["tau"])
            render(bus_l, bus_r, s0, midi_to_hz(note),
                   melody["level"] * vel, env, mel_table, 0.0,
                   vib_cents=9.0, vib_hz=4.6)

    # --- normalise -----------------------------------------------------------
    peak = 0.0
    for v in bus_l:
        a = abs(v)
        if a > peak:
            peak = a
    for v in bus_r:
        a = abs(v)
        if a > peak:
            peak = a
    gain = (TARGET_PEAK / peak) if peak > 0 else 1.0

    pcm = array.array("h", bytes(4 * n_total))
    j = 0
    for i in range(n_total):
        pcm[j] = int(max(-1.0, min(1.0, bus_l[i] * gain)) * 32767)
        pcm[j + 1] = int(max(-1.0, min(1.0, bus_r[i] * gain)) * 32767)
        j += 2
    return pcm


def encoder_args():
    """Prefer libvorbis; fall back to ffmpeg's native vorbis encoder."""
    encoders = subprocess.run(["ffmpeg", "-hide_banner", "-encoders"],
                              capture_output=True, text=True).stdout
    if "libvorbis" in encoders:
        return ["-c:a", "libvorbis", "-q:a", "6"]
    return ["-c:a", "vorbis", "-strict", "-2", "-q:a", "9"]


def encode_ogg(pcm, out_path, seconds, codec):
    fade_start = max(0.0, seconds - FADE_OUT)
    filters = ",".join([
        "highpass=f=28:p=1",
        "lowpass=f=8000:p=1",
        "aecho=0.78:0.72:210|430|760:0.30|0.20|0.12",
        f"volume={MIX_GAIN}",
        f"alimiter=limit={LIMIT}:attack=6:release=70:level=false",
        # aecho keeps its delay line alive past the input, so trim to length
        f"atrim=duration={seconds:.3f}",
        f"afade=t=in:st=0:d={FADE_IN}",
        f"afade=t=out:st={fade_start:.3f}:d={FADE_OUT}",
    ])
    cmd = [
        "ffmpeg", "-hide_banner", "-loglevel", "error", "-y",
        "-f", "s16le", "-ar", str(SR), "-ac", "2", "-i", "-",
        "-af", filters,
        *codec, "-ar", str(SR), "-ac", "2",
        "-map_metadata", "-1", "-fflags", "+bitexact", out_path,
    ]
    proc = subprocess.run(cmd, input=pcm.tobytes())
    if proc.returncode != 0:
        raise SystemExit(f"ffmpeg failed for {out_path}")


# --------------------------------------------------------------------------
# beat map
# --------------------------------------------------------------------------
def beat_map(spec):
    bpm = float(spec["bpm"])
    duration_ms = int(round(spec["seconds"] * 1000))
    interval = 60000.0 / bpm
    count = int(math.floor(duration_ms / interval)) + 1
    beats = [int(round(i * interval)) for i in range(count)]
    return {
        "id": spec["id"],
        "title": spec["title"],
        "bpm": spec["bpm"],
        "durationMs": duration_ms,
        "license": "CC0-1.0",
        "source": "generated",
        "mood": spec["mood"],
        "beats": beats,
    }


def write_beat_map(spec):
    data = beat_map(spec)
    path = os.path.join(MUSIC_DIR, spec["id"] + ".beats.json")
    with open(path, "w", encoding="utf-8") as fh:
        json.dump(data, fh, indent=1, ensure_ascii=False)
        fh.write("\n")
    return data


# --------------------------------------------------------------------------
# build / verify
# --------------------------------------------------------------------------
def build():
    os.makedirs(MUSIC_DIR, exist_ok=True)
    codec = encoder_args()
    for spec in TRACKS:
        pcm = synthesise(spec)
        out = os.path.join(MUSIC_DIR, spec["id"] + ".ogg")
        print(f"  synthesising {spec['id']} ({spec['seconds']:.0f}s @ {spec['bpm']} bpm) ...",
              end="", flush=True)
        encode_ogg(pcm, out, spec["seconds"], codec)
        write_beat_map(spec)
        print(" done")


def probe_duration(path):
    out = subprocess.run(
        ["ffprobe", "-v", "error", "-show_entries", "format=duration",
         "-of", "default=nw=1:nk=1", path],
        capture_output=True, text=True, check=True,
    ).stdout.strip()
    return float(out)


def probe_peak(path):
    proc = subprocess.run(
        ["ffmpeg", "-hide_banner", "-nostats", "-i", path,
         "-af", "volumedetect", "-f", "null", "-"],
        capture_output=True, text=True,
    )
    for line in proc.stderr.splitlines():
        if "max_volume:" in line:
            return float(line.split("max_volume:")[1].replace("dB", "").strip())
    return float("nan")


def verify():
    ok = True
    rows = []
    for spec in TRACKS:
        audio = os.path.join(MUSIC_DIR, spec["id"] + ".ogg")
        meta = os.path.join(MUSIC_DIR, spec["id"] + ".beats.json")
        problems = []
        if not os.path.isfile(audio):
            problems.append("audio missing")
            dur = float("nan")
            peak = float("nan")
            size = 0
        else:
            dur = probe_duration(audio)
            peak = probe_peak(audio)
            size = os.path.getsize(audio)
            if abs(dur - spec["seconds"]) > 1.0:
                problems.append(f"duration {dur:.2f}s")
            if not (peak <= -1.0):
                problems.append(f"peak {peak:.1f} dBFS")
        if not os.path.isfile(meta):
            problems.append("beat map missing")
            nbeats, expected = 0, 0
        else:
            with open(meta, encoding="utf-8") as fh:
                data = json.load(fh)
            expected_keys = {"id", "title", "bpm", "durationMs", "license", "source", "mood", "beats"}
            if set(data) != expected_keys:
                problems.append("keys")
            nbeats = len(data.get("beats", []))
            expected = int(math.floor(spec["seconds"] * 1000 / (60000.0 / spec["bpm"]))) + 1
            if nbeats != expected:
                problems.append(f"beats {nbeats}!={expected}")
            if data.get("beats", [None])[0] != 0:
                problems.append("first beat != 0")
            if data.get("durationMs") != int(spec["seconds"] * 1000):
                problems.append("durationMs")
        if problems:
            ok = False
        rows.append((spec["id"], f"{dur:.2f}", f"{spec['seconds']:.0f}",
                     str(nbeats), str(expected), f"{peak:.1f}", f"{size / 1024:.0f}K",
                     "OK" if not problems else "FAIL: " + ", ".join(problems)))

    head = ("track", "dur s", "target", "beats", "expect", "peak dB", "size", "status")
    widths = [max(len(str(r[i])) for r in rows + [head]) for i in range(len(head))]
    line = "  ".join(str(head[i]).ljust(widths[i]) for i in range(len(head)))
    print(line)
    print("-" * len(line))
    for r in rows:
        print("  ".join(str(r[i]).ljust(widths[i]) for i in range(len(r))))
    return ok


def main(argv):
    for binary in ("ffmpeg", "ffprobe"):
        if shutil.which(binary) is None:
            raise SystemExit(f"{binary} not found on PATH")
    if "--verify" in argv:
        ok = verify()
    else:
        build()
        print()
        ok = verify()
    print()
    print("result:", "PASS" if ok else "FAIL")
    return 0 if ok else 1


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
