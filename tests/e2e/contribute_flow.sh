#!/usr/bin/env bash
# E2E for "Collect memories" against a DISPOSABLE Nextcloud in Docker (sqlite) with chronos enabled.
# It creates users and capsules, reads the sqlite database and the data folder through
# docker exec, and finally uses up the anonymous rate limit of the contribute endpoint.
#
# Usage: NC=http://localhost:8463 CT=nc-chr-contrib OWNER_PASS='...' ADMIN_PASS='...' tests/e2e/contribute_flow.sh
set -uo pipefail
NC=${NC:-http://localhost:8463}; CT=${CT:-nc-chr-contrib}
OWNER=${OWNER:-tester}; OWNER_PASS=${OWNER_PASS:?set OWNER_PASS}
ADMIN=${ADMIN:-admin}; ADMIN_PASS=${ADMIN_PASS:?set ADMIN_PASS}
WAIT=${WAIT:-150}
CLIENT_IP=${CLIENT_IP:-172.17.0.1}   # address the container sees for curl (Docker gateway)
API="$NC/ocs/v2.php/apps/chronos/api/v1"
T=$(mktemp -d); trap 'rm -f "$T"/*; rmdir "$T" 2>/dev/null' EXIT
PASS=0; FAILN=0
ok(){ echo "ok   - $*"; PASS=$((PASS+1)); }
bad(){ echo "FAIL - $*"; FAILN=$((FAILN+1)); }
eq(){ if [ "$1" = "$2" ]; then ok "$3"; else bad "$3 (got '$1', want '$2')"; fi; }
has(){ if printf '%s' "$1" | grep -qF -- "$2"; then ok "$3"; else bad "$3 (missing '$2')"; fi; }
hasnt(){ if printf '%s' "$1" | grep -qF -- "$2"; then bad "$3 (found '$2')"; else ok "$3"; fi; }

oapi(){ # user pass METHOD path [json]
  local u=$1 p=$2 m=$3 path=$4 d=${5:-}
  if [ -n "$d" ]; then curl -s -u "$u:$p" -H 'OCS-APIRequest: true' -H 'Accept: application/json' -H 'Content-Type: application/json' -X "$m" "$API$path" -d "$d"
  else curl -s -u "$u:$p" -H 'OCS-APIRequest: true' -H 'Accept: application/json' -X "$m" "$API$path"; fi
}
own(){ oapi "$OWNER" "$OWNER_PASS" "$@"; }
adm(){ oapi "$ADMIN" "$ADMIN_PASS" "$@"; }
jq_(){ python3 -c "import sys,json
d=json.load(sys.stdin)
try:
  print(eval(sys.argv[1], {'d': d.get('ocs',{}).get('data', d), 'full': d}))
except Exception as e:
  print('ERR', e)" "$1"; }
sql(){ docker exec "$CT" php -r '$f="/var/www/html/data/nc.db"; if(!filesize($f) && file_exists($f.".db")) $f.=".db"; $d=new PDO("sqlite:".$f); $s=$d->query($argv[1]); if($s){foreach($s as $r){echo $r[0],"\n";}}' "$1"; }
dexec(){ docker exec "$CT" sh -c "$1" 2>&1; }
occ(){ docker exec -u www-data "$CT" php occ "$@"; }

submit(){ # token, then curl args -> sets CODE and BODY
  local tok=$1; shift
  # The functional checks send far more than 20 requests per hour; clear the limiter's counters
  # first so they do not interfere. The rate limit section sets RL_TEST=1 and tests it for real.
  [ "${RL_TEST:-0}" = 1 ] || sql "delete from oc_ratelimit_entries" >/dev/null
  CODE=$(curl -s -o "$T/body" -w '%{http_code}' -H 'Accept: application/json' "$@" "$NC/apps/chronos/contribute/$tok"); BODY=$(cat "$T/body")
}
code_of(){ python3 -c "import sys,json
try: print(json.load(sys.stdin).get('code',''))
except Exception: print('')"; }
DIR(){ echo "/var/www/html/data/$OWNER/files/Chronos/Contributions/$1"; }

# ---------------------------------------------------------------- fixtures
python3 - "$T" <<'PY'
import base64, sys, zlib, struct
t = sys.argv[1]
jpeg = base64.b64decode("/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2ODApLCBxdWFsaXR5ID0gOTAK/9sAQwADAgIDAgIDAwMDBAMDBAUIBQUEBAUKBwcGCAwKDAwLCgsLDQ4SEA0OEQ4LCxAWEBETFBUVFQwPFxgWFBgSFBUU/9sAQwEDBAQFBAUJBQUJFA0LDRQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQU/8AAEQgAMABAAwERAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8A5KvxQ/qgKACgAoA/Pz4m/wDJSfFn/YWu/wD0c9fr2B/3Wl/hj+SP5szb/kYYj/HL/wBKZzVdp5QUAFAH6UV+KH9UBQAUAFAH5+fE3/kpPiz/ALC13/6Oev17A/7rS/wx/JH82Zt/yMMR/jl/6Uzmq7TygoAKAP0or8UP6oCgAoAKAPz8+Jv/ACUnxZ/2Frv/ANHPX69gf91pf4Y/kj+bM2/5GGI/xy/9KZzVdp5QUAFAHS/8LN8Yf9DZrn/gxm/+Kri+o4X/AJ9R/wDAV/ker/a2Yf8AQRP/AMCl/mH/AAs3xh/0Nmuf+DGb/wCKo+o4X/n1H/wFf5B/a2Yf9BE//Apf5h/ws3xh/wBDZrn/AIMZv/iqPqOF/wCfUf8AwFf5B/a2Yf8AQRP/AMCl/mH/AAs3xh/0Nmuf+DGb/wCKo+o4X/n1H/wFf5B/a2Yf9BE//Apf5nPXV1Ne3MtxcSvcXEzmSSWVizuxOSxJ5JJ5ya64xUUoxVkjzZzlUk5zd29W3u2R1RAUAFABQAUAFABQAUAFABQAUAFABQAUAFABQAUAFABQB//Z")
exif = b"Exif\0\0GPSLatitude=48.137 GPSLongitude=11.575 SerialNumber=SECRET123"
gps = jpeg[:2] + b"\xff\xe1" + struct.pack(">H", len(exif) + 2) + exif + jpeg[2:]
open(t + "/gps.jpg", "wb").write(gps)
open(t + "/plain.jpg", "wb").write(jpeg)
open(t + "/trailer.jpg", "wb").write(jpeg + b"<?php system($_GET['evilcmd']); ?>")
def png(w, h):
    raw = b"".join(b"\0" + bytes([200, 80, 40]) * w for _ in range(h))
    def chunk(k, d): return struct.pack(">I", len(d)) + k + d + struct.pack(">I", zlib.crc32(k + d) & 0xffffffff)
    return b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", w, h, 8, 2, 0, 0, 0)) + chunk(b"IDAT", zlib.compress(raw)) + chunk(b"IEND", b"")
open(t + "/pic.png", "wb").write(png(40, 30))
open(t + "/fake.jpg", "wb").write(b"<html><script>alert(1)</script></html>")
open(t + "/evil.png", "wb").write(b'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')
open(t + "/shell.jpg", "wb").write(b"<?php system($_GET['c']); ?>")
open(t + "/header.gif", "wb").write(b"GIF89a" + b"\0" * 30)
open(t + "/big.jpg", "wb").write(jpeg + b"\0" * (16 * 1024 * 1024))
open(t + "/clip.mp4", "wb").write(b"\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" + b"\0" * 64)
open(t + "/fake.mp4", "wb").write(b"<html><script>alert(1)</script></html>")
PY

# ---------------------------------------------------------------- setup
occ security:bruteforce:reset "$CLIENT_IP" >/dev/null 2>&1
AT=$(date -u -v+${WAIT}S '+%Y-%m-%dT%H:%M:%S' 2>/dev/null || date -u -d "+${WAIT} seconds" '+%Y-%m-%dT%H:%M:%S')
CAP=$(own POST /capsules "{\"title\":\"E2E <b>Hochzeit</b>\",\"unlockAt\":\"$AT\",\"tz\":\"UTC\"}" | jq_ "d['id']")
own POST /capsules/$CAP/letter '{"text":"OWNER-LETTER-LINE"}' >/dev/null
ST=$(own POST /capsules/$CAP/contribute '{}')
URL=$(echo "$ST" | jq_ "d['url']"); TOK=${URL##*/}
eq "$(echo "$ST" | jq_ "d['enabled']")" True "link enabled for draft capsule $CAP"
[ ${#TOK} -ge 43 ] && ok "token has ${#TOK} chars (>= 43 = 256 bit base64url)" || bad "token too short: $TOK"
eq "$(echo "$ST" | jq_ "d['maxPending']")" 50 "default max pending 50"
EXP=$(echo "$ST" | jq_ "d['expiresAt']"); NOW=$(date +%s)
eq "$(( (EXP - NOW + 3600) / 86400 ))" 30 "default expiry 30 days"
eq "$(sql "select count(*) from oc_chronos_contrib_links where token_hash='$TOK'")" 0 "plain token is not in the database"
eq "$(sql "select count(*) from oc_chronos_contrib_links where token_hash='$(printf %s "$TOK" | shasum -a 256 | cut -d' ' -f1)'")" 1 "sha256 of the token is"
eq "$(sql "select count(*) from oc_chronos_contrib_links where token_enc like '%$TOK%'")" 0 "encrypted copy does not contain the token"

# ---------------------------------------------------------------- public page
PAGE=$(curl -s -o "$T/page" -w '%{http_code}' "$NC/apps/chronos/contribute/$TOK"); eq "$PAGE" 200 "public page 200 without login"
has "$(cat "$T/page")" 'initial-state-chronos-contribute' "page carries its initial state"
has "$(cat "$T/page")" 'chronos-contribute' "page mounts the contribute view"
hasnt "$(cat "$T/page")" "$TOK" "token is not echoed into the page"
hasnt "$(cat "$T/page")" '<b>Hochzeit' "capsule title is not injected as raw html"

# ---------------------------------------------------------------- valid contributions
submit "$TOK" -F name='Anna Rossi' --form-string text='Auguri <b>Anna</b> & Luca!' -F photo0=@$T/gps.jpg
eq "$CODE" 201 "valid contribution with photo accepted"
FILES=$(dexec "ls -a $(DIR $CAP)")
has "$FILES" '.jpg' "photo stored in owner storage Chronos/Contributions/<capsule>/"
has "$FILES" '.nomedia' ".nomedia marker present (media index and Memories skip it)"
NAME=$(echo "$FILES" | grep -E '^[a-f0-9]{32}\.jpg$' | head -1)
[ -n "$NAME" ] && ok "random 128 bit file name $NAME" || bad "file name not random hex"
STORED=$(dexec "cat $(DIR $CAP)/$NAME" | strings)
hasnt "$STORED" 'GPSLatitude' "EXIF GPS stripped from the stored photo"
hasnt "$STORED" 'SECRET123' "EXIF serial stripped from the stored photo"
submit "$TOK" -F name=Bruno -F photo0=@$T/pic.png; eq "$CODE" 201 "png only accepted"
submit "$TOK" -F name=Carla --form-string text='Nur Text, ä ö ü 😀'; eq "$CODE" 201 "text only accepted"
submit "$TOK" -F name=Trailer -F photo0=@$T/trailer.jpg; eq "$CODE" 201 "jpeg with appended php accepted (re-encoded)"
TR=$(dexec "cd $(DIR $CAP) && cat \$(ls -t *.jpg | head -1)" | strings)
hasnt "$TR" 'evilcmd' "appended payload dropped by re-encoding"
EXTS=$(dexec "ls $(DIR $CAP)" | grep -vE '^[a-f0-9]{32}\.(jpg|png|webp|gif|heic)$' || true)
eq "$EXTS" "" "no file with a suspicious name or extension"

# ---------------------------------------------------------------- refused contributions
PEND0=$(sql "select count(*) from oc_chronos_contribs where capsule_id=$CAP")
submit "$TOK" -F name=X -F photo0=@$T/big.jpg; eq "$CODE/$(echo "$BODY" | code_of)" "413/file_too_large" "16 MB photo refused (413)"
submit "$TOK" -F name=X -F photo0=@$T/fake.jpg; eq "$CODE/$(echo "$BODY" | code_of)" "400/not_image" "html named .jpg refused"
submit "$TOK" -F name=X -F photo0=@$T/evil.png; eq "$CODE/$(echo "$BODY" | code_of)" "400/not_image" "svg named .png refused"
submit "$TOK" -F name=X -F photo0=@$T/shell.jpg; eq "$CODE/$(echo "$BODY" | code_of)" "400/not_image" "php named .jpg refused"
submit "$TOK" -F name=X -F photo0=@$T/header.gif; eq "$CODE/$(echo "$BODY" | code_of)" "400/not_image" "gif header + zeros refused"
submit "$TOK" -F name=X -F "photo0=@$T/plain.jpg;type=text/plain" -F "photo1=@$T/fake.jpg;type=image/jpeg"; eq "$CODE/$(echo "$BODY" | code_of)" "400/not_image" "client mime type is ignored (html sent as image/jpeg)"
ARGS=(); for i in 0 1 2 3 4 5; do ARGS+=(-F "photo$i=@$T/plain.jpg"); done
submit "$TOK" -F name=X "${ARGS[@]}"; eq "$CODE/$(echo "$BODY" | code_of)" "400/too_many_files" "6 photos refused"
ARGS=(); for i in 0 1 2 3 4; do ARGS+=(-F "photo$i=@$T/plain.jpg"); done
submit "$TOK" -F name=Five "${ARGS[@]}"; eq "$CODE" 201 "exactly 5 photos accepted"
submit "$TOK" --form-string text=hi; eq "$CODE/$(echo "$BODY" | code_of)" "400/name_required" "name is required"
submit "$TOK" --form-string name="$(python3 -c 'print("n"*61)')" --form-string text=hi; eq "$CODE/$(echo "$BODY" | code_of)" "400/name_too_long" "61 char name refused"
submit "$TOK" -F name=X --form-string text="$(python3 -c 'print("t"*2001)')"; eq "$CODE/$(echo "$BODY" | code_of)" "400/text_too_long" "2001 char text refused"
submit "$TOK" -F name=Long --form-string text="$(python3 -c 'print("t"*2000)')"; eq "$CODE" 201 "2000 char text accepted"
submit "$TOK" -F name=X; eq "$CODE/$(echo "$BODY" | code_of)" "400/empty" "nothing to send refused"
PEND1=$(sql "select count(*) from oc_chronos_contribs where capsule_id=$CAP")
eq "$((PEND1 - PEND0))" 2 "refused contributions left no rows (only Five and Long)"
NFILES=$(dexec "ls $(DIR $CAP)" | grep -cE '^[a-f0-9]{32}\.')
eq "$NFILES" 8 "refused uploads left no orphan files (Anna 1 + Bruno 1 + Trailer 1 + Five 5)"

# ---------------------------------------------------------------- password
own POST /capsules/$CAP/contribute '{"password":"pw12"}' >/dev/null
submit "$TOK" -F name=Pat --form-string text=hi; eq "$CODE/$(echo "$BODY" | code_of)" "403/password" "password link: no password -> 403"
submit "$TOK" -F name=Pat --form-string text=hi -F password=nope; eq "$CODE/$(echo "$BODY" | code_of)" "403/password" "password link: wrong password -> 403"
submit "$TOK" -F name=Pat --form-string text=hi -F password=pw12; eq "$CODE" 201 "password link: right password accepted"
eq "$(sql "select count(*) from oc_chronos_contrib_links where capsule_id=$CAP and password_hash like '\$argon2%'")" 1 "password stored as argon2 hash"
ST=$(own POST /capsules/$CAP/contribute '{"password":""}'); eq "$(echo "$ST" | jq_ "d['hasPassword']")" False "password removed"
eq "$(echo "$ST" | jq_ "d['url']")" "$URL" "settings change keeps the same link"

# ---------------------------------------------------------------- limit of pending
ST=$(own POST /capsules/$CAP/contribute '{"maxPending":1}'); eq "$(echo "$ST" | jq_ "d['maxPending']")" 1 "max pending can be lowered"
submit "$TOK" -F name=Late --form-string text=late; eq "$CODE/$(echo "$BODY" | code_of)" "409/full" "pending limit reached -> 409"
ST=$(own POST /capsules/$CAP/contribute '{"maxPending":9999,"days":9999}')
eq "$(echo "$ST" | jq_ "d['maxPending']")" 200 "max pending capped at 200"
EXP=$(echo "$ST" | jq_ "d['expiresAt']"); eq "$(( (EXP - $(date +%s) + 3600) / 86400 ))" 365 "expiry capped at 365 days"

# ---------------------------------------------------------------- owner review
ST=$(own GET /capsules/$CAP/contribute)
has "$(echo "$ST" | jq_ "[p['name'] for p in d['pending']]")" 'Anna Rossi' "owner sees pending contributions"
has "$(echo "$ST" | jq_ "[p['text'] for p in d['pending']]")" '<b>Anna</b>' "text is returned verbatim as data (escaped by the UI, never rendered as HTML)"
ANNA=$(echo "$ST" | jq_ "[p['id'] for p in d['pending'] if p['name']=='Anna Rossi'][0]")
BRUNO=$(echo "$ST" | jq_ "[p['id'] for p in d['pending'] if p['name']=='Bruno'][0]")
CARLA=$(echo "$ST" | jq_ "[p['id'] for p in d['pending'] if p['name']=='Carla'][0]")
PURL=$(echo "$ST" | jq_ "[p['photos'][0]['url'] for p in d['pending'] if p['name']=='Anna Rossi'][0]")
curl -s -D "$T/h" -o "$T/photo" -u "$OWNER:$OWNER_PASS" "$NC$PURL"; HDR=$(tr 'A-Z' 'a-z' < "$T/h")
has "$HDR" ' 200' "owner can load a pending photo"
has "$HDR" 'content-type: image/jpeg' "served as image/jpeg"
has "$HDR" 'x-content-type-options: nosniff' "nosniff header"
has "$HDR" "default-src 'none'" "CSP default-src 'none' on the photo"
eq "$(curl -s -o "$T/thumb" -w '%{http_code}' -u "$OWNER:$OWNER_PASS" "$NC$PURL?thumb=1")" 200 "thumbnail loads"
eq "$(curl -s -o /dev/null -w '%{http_code}' -u "$ADMIN:$ADMIN_PASS" "$NC$PURL")" 404 "another user gets 404 for the photo"
[ "$(curl -s -o /dev/null -w '%{http_code}' "$NC$PURL")" != 200 ] && ok "anonymous cannot load the photo" || bad "anonymous loaded photo"
eq "$(adm GET /capsules/$CAP/contribute | jq_ "full['ocs']['meta']['statuscode']")" 404 "another user: status 404"
eq "$(adm POST /capsules/$CAP/contributions/$ANNA/approve | jq_ "full['ocs']['meta']['statuscode']")" 404 "another user: approve 404"
eq "$(adm POST /capsules/$CAP/contributions/$ANNA/reject | jq_ "full['ocs']['meta']['statuscode']")" 404 "another user: reject 404"
eq "$(adm POST /capsules/$CAP/contribute '{}' | jq_ "full['ocs']['meta']['statuscode']")" 404 "another user: enable 404"

SEAL=$(own POST /capsules/$CAP/seal '{"confirm":true}'); has "$SEAL" 'pending memories' "sealing with pending memories is refused"

R=$(own POST /capsules/$CAP/contributions/$ANNA/approve); eq "$(echo "$R" | jq_ "(d['photos'], d['letter'])")" "(1, True)" "approve: 1 photo + letter"
CT_=$(own GET /capsules/$CAP)
has "$(echo "$CT_" | jq_ "[i['name'] for i in d['items']]")" 'Anna Rossi - 1.jpg' "approved photo is an item named after the contributor"
has "$(echo "$CT_" | jq_ "[i.get('text','') for i in d['items'] if i['kind']=='letter'][0]")" 'OWNER-LETTER-LINE' "owner's own letter text is kept"
has "$(echo "$CT_" | jq_ "[i.get('text','') for i in d['items'] if i['kind']=='letter'][0]")" '— Anna Rossi' "approved text appended under the contributor's name"
eq "$(sql "select count(*) from oc_chronos_contribs where id=$ANNA")" 0 "approved: pending row deleted"
eq "$(dexec "ls $(DIR $CAP)" | grep -c "^$NAME\$")" 0 "approved: pending file deleted"

BRUNOFILE=$(sql "select files_json from oc_chronos_contribs where id=$BRUNO" | python3 -c "import sys,json;print(json.load(sys.stdin)[0]['name'])")
own POST /capsules/$CAP/contributions/$BRUNO/reject >/dev/null
eq "$(sql "select count(*) from oc_chronos_contribs where id=$BRUNO")" 0 "rejected: row deleted"
eq "$(dexec "ls $(DIR $CAP)" | grep -c "^$BRUNOFILE\$")" 0 "rejected: file deleted"
eq "$(dexec "find /var/www/html/data/$OWNER/files_trashbin -name '$BRUNOFILE*' 2>/dev/null | wc -l" | tr -d ' ')" 0 "rejected: file is not in the trash bin either"
eq "$(own POST /capsules/$CAP/contributions/$BRUNO/reject | jq_ "full['ocs']['meta']['statuscode']")" 404 "rejecting twice is a 404"
own POST /capsules/$CAP/contributions/$CARLA/approve >/dev/null

for id in $(sql "select id from oc_chronos_contribs where capsule_id=$CAP"); do own POST /capsules/$CAP/contributions/$id/reject >/dev/null; done
eq "$(sql "select count(*) from oc_chronos_contribs where capsule_id=$CAP")" 0 "no pending rows left"
eq "$(dexec "ls $(DIR $CAP)" | grep -cE '^[a-f0-9]{32}\.')" 0 "no pending files left"

# ---------------------------------------------------------------- unusable links look the same
norm(){ sed -e 's/nonce="[^"]*"//g' -e 's/data-requesttoken="[^"]*"//g' -e 's/requesttoken[^ ]*//g' -e 's/nc_pageLoad=[0-9]*//' | tr -s ' \n\t' ' '; }
FAKE=$(python3 -c "import base64,os;print(base64.urlsafe_b64encode(os.urandom(32)).decode().rstrip('='))")
curl -s "$NC/apps/chronos/contribute/$FAKE" | norm > "$T/unknown.html"
has "$(cat "$T/unknown.html")" 'no longer available' "unknown token: neutral text"
unavailable(){ # label token
  curl -s "$NC/apps/chronos/contribute/$2" | norm > "$T/x.html"
  eq "$(curl -s -o /dev/null -w '%{http_code}' "$NC/apps/chronos/contribute/$2")" 404 "$1: page 404"
  if diff -q "$T/unknown.html" "$T/x.html" >/dev/null; then ok "$1: page identical to the unknown-token page (no oracle)"; else bad "$1: page differs from the unknown-token page"; fi
  submit "$2" -F name=X --form-string text=hi; eq "$CODE/$(echo "$BODY" | code_of)" "404/unavailable" "$1: submit 404"
}
submit "$FAKE" -F name=X --form-string text=hi; UB=$BODY
unavailable "unknown token" "$FAKE"
own DELETE /capsules/$CAP/contribute >/dev/null; unavailable "disabled link" "$TOK"
eq "$BODY" "$UB" "disabled and unknown tokens give byte-identical JSON"
sql "update oc_chronos_contrib_links set enabled=1, expires_at=$(( $(date +%s) - 10 )) where capsule_id=$CAP" >/dev/null
unavailable "expired link" "$TOK"
ST=$(own GET /capsules/$CAP/contribute); eq "$(echo "$ST" | jq_ "(d['enabled'], d['expired'])")" "(False, True)" "owner sees the link as expired"
ST=$(own POST /capsules/$CAP/contribute '{}'); URL2=$(echo "$ST" | jq_ "d['url']"); TOK2=${URL2##*/}
[ "$TOK2" != "$TOK" ] && ok "turning on again issues a new token" || bad "token reused"
unavailable "old token after rotation" "$TOK"
submit "$TOK2" -F name=Zed --form-string text='last words'; eq "$CODE" 201 "new token works"
own POST /capsules/$CAP/contributions/$(sql "select max(id) from oc_chronos_contribs")/approve >/dev/null

# ---------------------------------------------------------------- seal, then the link is gone
SEAL=$(own POST /capsules/$CAP/seal '{"confirm":true}'); has "$SEAL" '"state":"sealed"' "capsule sealed (all memories reviewed)"
unavailable "sealed capsule" "$TOK2"
eq "$(sql "select count(*) from oc_chronos_contrib_links where capsule_id=$CAP")" 0 "sealing removes the link row"
eq "$(own GET /capsules/$CAP/contribute | jq_ "(d['available'], d['enabled'])")" "(False, False)" "owner sees: not available for a sealed capsule"
eq "$(own POST /capsules/$CAP/contribute '{}' | jq_ "full['ocs']['meta']['statuscode']")" 403 "cannot enable a link on a sealed capsule"

# ---------------------------------------------------------------- capsule deletion and user deletion clean up
mk(){ # user pass -> globals C_ID C_TOK, two pending contributions with files
  C_ID=$(oapi "$1" "$2" POST /capsules "{\"title\":\"cleanup\",\"unlockAt\":\"$AT\",\"tz\":\"UTC\"}" | jq_ "d['id']")
  C_TOK=$(oapi "$1" "$2" POST /capsules/$C_ID/contribute '{}' | jq_ "d['url']"); C_TOK=${C_TOK##*/}
  submit "$C_TOK" -F name=A -F photo0=@$T/pic.png; submit "$C_TOK" -F name=B -F photo0=@$T/plain.jpg --form-string text=x
}
mk "$OWNER" "$OWNER_PASS"
eq "$(sql "select count(*) from oc_chronos_contribs where capsule_id=$C_ID")" 2 "cleanup capsule has 2 pending"
own DELETE /capsules/$C_ID >/dev/null
eq "$(sql "select count(*) from oc_chronos_contribs where capsule_id=$C_ID")" 0 "capsule deleted: pending rows gone"
eq "$(sql "select count(*) from oc_chronos_contrib_links where capsule_id=$C_ID")" 0 "capsule deleted: link gone"
eq "$(dexec "ls $(DIR $C_ID)" | grep -c 'No such file')" 1 "capsule deleted: contribution folder gone"
unavailable "deleted capsule" "$C_TOK"

docker exec -e OC_PASS='Tmp-pw-0815!x' -u www-data "$CT" php occ user:add --password-from-env --display-name=Temp2 temp2 >/dev/null 2>&1
mk temp2 'Tmp-pw-0815!x'
eq "$(sql "select count(*) from oc_chronos_contribs where owner_id='temp2'")" 2 "temp2 has 2 pending"
occ user:delete temp2 >/dev/null 2>&1
eq "$(sql "select count(*) from oc_chronos_contribs where owner_id='temp2'")" 0 "user deleted: pending rows gone"
eq "$(sql "select count(*) from oc_chronos_contrib_links where owner_id='temp2'")" 0 "user deleted: link gone"
unavailable "deleted user" "$C_TOK"

# ---------------------------------------------------------------- videos and occasions
CAPV=$(own POST /capsules "{\"title\":\"Video test\",\"unlockAt\":\"$AT\",\"tz\":\"UTC\",\"occasion\":\"wedding\"}" | jq_ "d['id']")
eq "$(own GET /capsules/$CAPV | jq_ "d['capsule']['occasion']")" wedding "occasion stored on create"
own PATCH /capsules/$CAPV '{"occasion":"baptism"}' >/dev/null
eq "$(own GET /capsules/$CAPV | jq_ "d['capsule']['occasion']")" baptism "occasion can be changed on a draft"
own PATCH /capsules/$CAPV '{"occasion":"<script>evil</script>"}' >/dev/null
eq "$(own GET /capsules/$CAPV | jq_ "d['capsule']['occasion']")" classic "unknown occasion falls back to classic"
TOKV=$(own POST /capsules/$CAPV/contribute '{}' | jq_ "d['url']"); TOKV=${TOKV##*/}
submit "$TOKV" -F name=Vid -F photo0=@$T/clip.mp4; eq "$CODE" 201 "video upload accepted"
submit "$TOKV" -F name=Vid -F photo0=@$T/fake.mp4; eq "$CODE/$(echo "$BODY" | code_of)" "400/not_image" "html named .mp4 refused"
submit "$TOKV" -F name=Two -F photo0=@$T/clip.mp4 -F photo1=@$T/clip.mp4; eq "$CODE" 201 "two videos accepted"
ARGS=(); for i in 0 1 2; do ARGS+=(-F "photo$i=@$T/clip.mp4"); done
submit "$TOKV" -F name=Three "${ARGS[@]}"; eq "$CODE/$(echo "$BODY" | code_of)" "400/too_many_videos" "three videos refused"
VST=$(own GET /capsules/$CAPV/contribute)
eq "$(echo "$VST" | jq_ "d['occasion']")" classic "owner review status carries occasion"
has "$(echo "$VST" | jq_ "[(p['name'], p['photos'][0]['kind']) for p in d['pending']]")" "('Vid', 'video')" "pending video is reported as video"
VID=$(echo "$VST" | jq_ "[p['id'] for p in d['pending'] if p['name']=='Vid'][0]")
VURL=$(echo "$VST" | jq_ "[p['photos'][0]['url'] for p in d['pending'] if p['name']=='Vid'][0]")
curl -s -D "$T/vh" -o "$T/vout" -u "$OWNER:$OWNER_PASS" "$NC$VURL"; VHDR=$(tr 'A-Z' 'a-z' < "$T/vh")
has "$VHDR" ' 200' "owner can stream a pending video"
has "$VHDR" 'content-type: video/mp4' "pending video served as video/mp4"
has "$VHDR" 'x-content-type-options: nosniff' "pending video has nosniff"
eq "$(cmp -s "$T/clip.mp4" "$T/vout" && echo same || echo diff)" same "pending video bytes are served unchanged"
own POST /capsules/$CAPV/contributions/$VID/approve >/dev/null
has "$(own GET /capsules/$CAPV | jq_ "[(i['name'], i['kind']) for i in d['items']]")" "('Vid - 1.mp4', 'video')" "approved video becomes a video item"

# ---------------------------------------------------------------- brute force on the password (per IP)
CAP3=$(own POST /capsules "{\"title\":\"bruteforce\",\"unlockAt\":\"$AT\",\"tz\":\"UTC\"}" | jq_ "d['id']")
TOKB=$(own POST /capsules/$CAP3/contribute '{"password":"right-pw"}' | jq_ "d['url']"); TOKB=${TOKB##*/}
CODES=""
for i in $(seq 1 14); do submit "$TOKB" -F name=Eve --form-string text=guess -F password="guess$i"; CODES="$CODES $CODE"; done
has "$CODES" '403' "wrong passwords answer 403 first"
has "$CODES" '429' "then the brute force protection answers 429:$CODES"
submit "$TOKB" -F name=Eve --form-string text=guess -F password=right-pw; eq "$CODE" 429 "even the right password is refused while blocked"
occ security:bruteforce:reset "$CLIENT_IP" >/dev/null 2>&1
submit "$TOKB" -F name=Eve --form-string text=guess -F password=right-pw; eq "$CODE" 201 "after the block is lifted the right password works"

# ---------------------------------------------------------------- rate limit (anonymous, per IP)
RL_TEST=1; sql "delete from oc_ratelimit_entries" >/dev/null   # from here on the limiter is left alone
CAP2=$(own POST /capsules "{\"title\":\"ratelimit\",\"unlockAt\":\"$AT\",\"tz\":\"UTC\"}" | jq_ "d['id']")
TOK3=$(own POST /capsules/$CAP2/contribute '{}' | jq_ "d['url']"); TOK3=${TOK3##*/}
GOT429=0; N=0
for i in $(seq 1 40); do
  N=$i; submit "$TOK3" -F name=Spam --form-string text="spam $i"
  if [ "$CODE" = 429 ]; then GOT429=1; break; fi
done
[ $GOT429 = 1 ] && ok "anonymous rate limit answered 429 on request $N" || bad "no 429 after 40 submits"
eq "$N" 21 "429 starts with request 21 (limit: 20 per hour per IP)"
eq "$(sql "select count(*) from oc_chronos_contribs where capsule_id=$CAP2")" "$((N-1))" "requests beyond the limit stored nothing"

# ---------------------------------------------------------------- open the sealed capsule: contributed items survive sealing
epoch(){ date -u -j -f '%Y-%m-%dT%H:%M:%S' "$1" +%s 2>/dev/null || date -u -d "$1" +%s; }
echo "waiting for the unlock date..."; while [ "$(date -u +%s)" -lt "$(epoch "$AT")" ]; do sleep 3; done; sleep 4
OPEN=$(own GET /capsules/$CAP/open)
LETTER=$(echo "$OPEN" | jq_ "d['letter']['text']")
has "$LETTER" 'OWNER-LETTER-LINE' "after opening: owner letter present"
has "$LETTER" '— Anna Rossi' "after opening: Anna's approved text present"
has "$LETTER" 'Nur Text' "after opening: Carla's approved text present"
has "$LETTER" 'last words' "after opening: Zed's approved text present"
IT=$(echo "$OPEN" | jq_ "[i['id'] for i in d['items'] if i['name'].startswith('Anna Rossi')][0]")
curl -s -u "$OWNER:$OWNER_PASS" -o "$T/dl.jpg" "$NC/apps/chronos/download/$CAP/$IT"
if [ "$(head -c 2 "$T/dl.jpg" 2>/dev/null | xxd -p)" = ffd8 ]; then
  ok "after opening: Anna's photo decrypts to a JPEG"
  hasnt "$(strings "$T/dl.jpg")" 'GPSLatitude' "after opening: photo has no GPS"
else bad "photo did not decrypt"; fi
occ security:bruteforce:reset "$CLIENT_IP" >/dev/null 2>&1

echo
echo "passed: $PASS  failed: $FAILN"
[ $FAILN = 0 ]
