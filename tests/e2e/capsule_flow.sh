#!/usr/bin/env bash
# E2E: capsule lifecycle against a running Nextcloud with chronos enabled.
# Usage: NC=http://localhost:8090 NC_USER=admin NC_PASS=<app-password> tests/e2e/capsule_flow.sh
set -euo pipefail
NC=${NC:-http://localhost:8090}; U=${NC_USER:-admin}; P=${NC_PASS:?set NC_PASS}
API="$NC/ocs/v2.php/apps/chronos/api/v1"
H=(-s -u "$U:$P" -H 'OCS-APIRequest: true' -H 'Accept: application/json')
fail(){ echo "FAIL: $*"; exit 1; }
ok(){ echo "ok  - $*"; }
WAIT=${WAIT:-70}
AT=$(date -u -v+${WAIT}S '+%Y-%m-%dT%H:%M:%S' 2>/dev/null || date -u -d "+${WAIT} seconds" '+%Y-%m-%dT%H:%M:%S')
SECRET="geheimer-brief-$RANDOM"

ID=$(curl "${H[@]}" -X POST "$API/capsules" -H 'Content-Type: application/json' \
  -d "{\"title\":\"E2E Kapsel\",\"unlockAt\":\"$AT\",\"tz\":\"UTC\"}" | python3 -c 'import sys,json;print(json.load(sys.stdin)["ocs"]["data"]["id"])') || fail create
ok "create capsule $ID (unlock $AT UTC)"

curl "${H[@]}" -X POST "$API/capsules/$ID/letter" -H 'Content-Type: application/json' -d "{\"text\":\"$SECRET\"}" | grep -q '"status":"ok"' || fail letter
ok "add letter"

printf 'payload-%s' "$SECRET" > /tmp/chronos_e2e.txt
curl "${H[@]}" -X POST "$API/capsules/$ID/upload" -F "file=@/tmp/chronos_e2e.txt" | grep -q '"status":"ok"' || fail upload
ok "upload file"

code=$(curl "${H[@]}" -o /dev/null -w '%{http_code}' -X POST "$API/capsules/$ID/seal" -H 'Content-Type: application/json' -d '{}')
[ "$code" != 200 ] || fail "seal without confirm accepted"
ok "seal without confirm rejected ($code)"

curl "${H[@]}" -X POST "$API/capsules/$ID/seal" -H 'Content-Type: application/json' -d '{"confirm":true}' | grep -q '"state":"sealed"' || fail seal
ok "sealed"

LINK=$(curl "${H[@]}" -X POST "$API/capsules/$ID/link" -H 'Content-Type: application/json' -d '{"password":"pw-e2e-123"}')
TOKEN=$(echo "$LINK" | python3 -c 'import sys,json,re;d=json.load(sys.stdin)["ocs"]["data"];print(d.get("token") or re.search(r"/s/([^/?#]+)",d.get("url","")).group(1))') || fail "link: $LINK"
ok "public link created"

# --- before unlock: nothing may leak
for path in "capsules/$ID" "capsules/$ID/open" "capsules"; do
  body=$(curl "${H[@]}" "$API/$path")
  echo "$body" | grep -q "$SECRET" && fail "secret leaked via $path"
done
code=$(curl "${H[@]}" -o /dev/null -w '%{http_code}' "$API/capsules/$ID/open"); [ "$code" = 403 ] || fail "open before unlock = $code"
ok "open before unlock -> 403, no leak in show/list"
pub=$(curl -s "$NC/apps/chronos/s/$TOKEN"); echo "$pub" | grep -q "$SECRET" && fail "public page leaks"
pinfo=$(curl -s -H 'OCS-APIRequest: true' -H 'Accept: application/json' "$API/public/$TOKEN"); echo "$pinfo" | grep -q "$SECRET" && fail "public info leaks"
code=$(curl -s -o /dev/null -w '%{http_code}' -H 'OCS-APIRequest: true' -H 'Accept: application/json' -X POST "$API/public/$TOKEN/unlock" -H 'Content-Type: application/json' -d '{"password":"pw-e2e-123"}')
[ "$code" = 200 ] && fail "public unlock before date returned 200"
ok "public page/info/unlock leak nothing before date ($code)"
# client-sent fake time must not matter
code=$(curl "${H[@]}" -o /dev/null -w '%{http_code}' -H "Date: Tue, 01 Jan 2099 00:00:00 GMT" "$API/capsules/$ID/open?now=4070908800"); [ "$code" = 403 ] || fail "client time honoured"
ok "client-side fake time ignored"

echo "waiting ${WAIT}s for unlock..."; sleep $((WAIT+3))

body=$(curl "${H[@]}" "$API/capsules/$ID/open"); echo "$body" | grep -q "$SECRET" || fail "letter missing after unlock: ${body:0:300}"
ok "open after unlock shows letter"
ITEM=$(echo "$body" | python3 -c 'import sys,json;d=json.load(sys.stdin)["ocs"]["data"];print([i["id"] for i in d["items"] if i.get("kind")=="file"][0])')
dl=$(curl -s -u "$U:$P" "$NC/apps/chronos/download/$ID/$ITEM"); [ "$dl" = "payload-$SECRET" ] || fail "download mismatch: ${dl:0:100}"
ok "decrypted file matches original"

code=$(curl -s -o /dev/null -w '%{http_code}' -H 'OCS-APIRequest: true' -H 'Accept: application/json' -X POST "$API/public/$TOKEN/unlock" -H 'Content-Type: application/json' -d '{"password":"wrong"}')
[ "$code" = 200 ] && fail "wrong password accepted"
ok "public unlock wrong password rejected ($code)"
pub=$(curl -s -c /tmp/chronos_pub.jar -H 'OCS-APIRequest: true' -H 'Accept: application/json' -X POST "$API/public/$TOKEN/unlock" -H 'Content-Type: application/json' -d '{"password":"pw-e2e-123"}')
echo "$pub" | grep -q "$SECRET" || fail "public unlock after date: ${pub:0:300}"
ok "public unlock with password after date shows letter"
echo "ALL PASSED"
