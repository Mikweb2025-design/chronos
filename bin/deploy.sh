#!/usr/bin/env bash
# Packs and installs Chronos into a Nextcloud AIO container over ssh.
# Usage: bin/deploy.sh user@host [container]   (COMPOSER_BIN=... if composer is not on PATH)
set -euo pipefail
cd "$(dirname "$0")/.."
HOST="${1:?ssh target}"; C="${2:-nextcloud-aio-nextcloud}"
TGZ="$(bin/pack.sh | tail -n1)"
scp -q "$TGZ" "$HOST:/root/chronos-app.tgz"
ssh "$HOST" "set -e; docker cp /root/chronos-app.tgz $C:/tmp/chronos-app.tgz; rm -f /root/chronos-app.tgz
docker exec $C sh -c 'cd /var/www/html/custom_apps && rm -rf chronos && tar xzf /tmp/chronos-app.tgz && chown -R www-data:www-data chronos && rm /tmp/chronos-app.tgz'
if docker exec -u www-data $C php occ status --output=json | grep -q '\"needsDbUpgrade\":true'; then docker exec -u www-data $C php occ upgrade >/dev/null 2>&1 || true; fi
docker exec -u www-data $C php occ app:enable chronos >/dev/null && docker exec -u www-data $C php occ app:list | grep -E '^  - chronos'"
