#!/usr/bin/env bash
# Builds dist/chronos-<version>.tar.gz (top level folder "chronos") for custom_apps/ and the App Store.
# Usage: bin/pack.sh [output-dir]
set -euo pipefail
cd "$(dirname "$0")/.."
ROOT="$(pwd)"
OUT="${1:-$ROOT/dist}"; mkdir -p "$OUT"; OUT="$(cd "$OUT" && pwd)"
VERSION="$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' appinfo/info.xml | head -n1)"
[ -n "$VERSION" ] || { echo "cannot read version" >&2; exit 1; }

# refuse to pack broken code or failing tests
npm run --silent build >/dev/null
npm run --silent ts:check >/dev/null
npm run --silent lint >/dev/null
find lib appinfo templates -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
"${COMPOSER_BIN:-composer}" test >/dev/null

python3 - <<'PY' || exit 1
import re, sys
x = open('appinfo/info.xml', encoding='utf-8').read()
bad = [len(m.strip()) for m in re.findall(r'<summary[^>]*>(.*?)</summary>', x, re.S) if len(m.strip()) > 128]
if bad: print('summary longer than 128 characters:', bad, file=sys.stderr); sys.exit(1)
PY
XSD="$(mktemp)"
curl -fsS --retry 2 -m 20 -o "$XSD" https://apps.nextcloud.com/schema/apps/info.xsd || { echo "cannot fetch info.xsd" >&2; exit 1; }
xmllint --noout --schema "$XSD" appinfo/info.xml; rm -f "$XSD"

STAGE="$(mktemp -d)"; trap 'rm -rf "$STAGE"' EXIT
DEST="$STAGE/chronos"; mkdir -p "$DEST"
for item in appinfo lib l10n js css img templates fonts music schemas composer.json LICENSE THIRD_PARTY.md THIRD_PARTY.deps.md README.md CHANGELOG.md; do
	[ -e "$item" ] && cp -R "$item" "$DEST/"
done
# no source maps in the package (they would ship the full sources twice)
find "$DEST" \( -name '.DS_Store' -o -name '*.map' \) -delete

# hygiene: no personal names, hosts or keys in the package
REPO_URL="https://github.com/Mikweb2025-design/chronos"
DONATE="info(@|%40)$(printf 'dan%s-mich%s' iele elin).com"
PATTERN="$(printf 'dan%s|mich%s|mik%s|strato%s' iele elin web server)"
LEAK=0
while IFS= read -r -d '' f; do
	# the donate address the owner published in the README is the one allowed exception
	if LC_ALL=C sed -E -e "s#$REPO_URL##g" -e "s#$DONATE##g" "$f" | grep -qiaE "$PATTERN"; then echo "forbidden reference in: $f" >&2; LEAK=1; fi
	case "$f" in *.key|*.csr|*.zip) echo "forbidden file: $f" >&2; LEAK=1;; esac
done < <(find "$DEST" -type f -print0)
[ "$LEAK" = 0 ] || exit 1

TGZ="$OUT/chronos-$VERSION.tar.gz"; rm -f "$TGZ"
TAR_OPTS=""; if tar --version 2>/dev/null | grep -qi bsdtar; then TAR_OPTS="--no-xattrs --no-mac-metadata"; fi
(cd "$STAGE" && COPYFILE_DISABLE=1 tar $TAR_OPTS -czf "$TGZ" chronos)
echo "$TGZ"
