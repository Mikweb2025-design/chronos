#!/bin/sh
# Chronos Engine entrypoint.
#
# HaRP injects HP_SHARED_KEY and expects the ExApp on a unix socket; a plain
# `manual-install` daemon passes APP_HOST/APP_PORT and expects TCP.
# SPDX-FileCopyrightText: 2026 Chronos contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
set -eu

if [ -n "${HP_SHARED_KEY:-}" ] && [ -n "${APP_ID:-}" ]; then
    exec uvicorn chronos_engine.app:app --uds /tmp/exapp.sock --log-level info
fi

exec uvicorn chronos_engine.app:app \
    --host "${APP_HOST:-0.0.0.0}" \
    --port "${APP_PORT:-8080}" \
    --log-level info
