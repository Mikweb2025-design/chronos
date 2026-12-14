# Chronos Engine - AppAPI ExApp renderer (ffmpeg)
# SPDX-FileCopyrightText: 2026 Chronos contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
FROM python:3.12-slim

ENV PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    APP_HOST=0.0.0.0 \
    APP_PORT=8080

RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg fonts-dejavu \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY requirements.txt ./
RUN pip install --no-cache-dir -r requirements.txt

COPY chronos_engine ./chronos_engine
COPY appinfo ./appinfo
COPY entrypoint.sh /usr/local/bin/chronos-engine-entrypoint
RUN chmod +x /usr/local/bin/chronos-engine-entrypoint

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD python -c "import os,urllib.request; urllib.request.urlopen('http://127.0.0.1:' + os.environ.get('APP_PORT','8080') + '/health', timeout=4)"

ENTRYPOINT ["/usr/local/bin/chronos-engine-entrypoint"]
