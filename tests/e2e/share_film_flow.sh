#!/usr/bin/env bash
# E2E for "Share a film" against a DISPOSABLE Nextcloud in Docker (sqlite) with chronos enabled
# and ffmpeg installed in the container (apt-get install -y ffmpeg). It fabricates a small rendered
# film (mp4 + project row), then exercises the public link: no login, password, expiry, revoke,
# view limit, Range requests, neutral 404s, other users, cap of 20 links, cascade, rate limit.
#
# Usage: NC=http://localhost:8485 CT=nc-chr-otd OWNER_PASS='...' OTHER_PASS='...' tests/e2e/share_film_flow.sh
set -uo pipefail
NC=${NC:-http://localhost:8485}; CT=${CT:-nc-chr-otd}
OWNER=${OWNER:-tester}; OWNER_PASS=${OWNER_PASS:?set OWNER_PASS}
OTHER=${OTHER:-other}; OTHER_PASS=${OTHER_PASS:?set OTHER_PASS}
CLIENT_IP=${CLIENT_IP:-172.17.0.1}
API="$NC/ocs/v2.php/apps/chronos/api/v1"
T=$(mktemp -d)
PASS=0; FAILN=0
ok(){ echo "ok   - $*"; PASS=$((PASS+1)); }
bad(){ echo "FAIL - $*"; FAILN=$((FAILN+1)); }
eq(){ if [ "$1" = "$2" ]; then ok "$3"; else bad "$3 (got '$1', want '$2')"; fi; }
has(){ if printf '%s' "$1" | grep -qiF -- "$2"; then ok "$3"; else bad "$3 (missing '$2')"; fi; }
hasnt(){ if printf '%s' "$1" | grep -qiF -- "$2"; then bad "$3 (found '$2')"; else ok "$3"; fi; }

oapi(){ local u=$1 p=$2 m=$3 rp=$4 d=${5:-}
  if [ -n "$d" ]; then curl -s -u "$u:$p" -H 'OCS-APIRequest: true' -H 'Accept: application/json' -H 'Content-Type: application/json' -X "$m" "$API$rp" -d "$d"
  else curl -s -u "$u:$p" -H 'OCS-APIRequest: true' -H 'Accept: application/json' -X "$m" "$API$rp"; fi; }
own(){ oapi "$OWNER" "$OWNER_PASS" "$@"; }
oth(){ oapi "$OTHER" "$OTHER_PASS" "$@"; }
jq_(){ python3 -c "import sys,json
d=json.load(sys.stdin)
try: print(eval(sys.argv[1], {'d': d.get('ocs',{}).get('data', d), 'full': d}))
except Exception as e: print('ERR', e)" "$1"; }
sql(){ docker exec "$CT" php -r '$d=new PDO("sqlite:/var/www/html/data/nc.db"); $s=$d->query($argv[1]); if($s){foreach($s as $r){echo $r[0],"\n";}}' "$1"; }
occ(){ docker exec -u www-data "$CT" php occ "$@"; }
clear_rl(){ [ "${RL_TEST:-0}" = 1 ] || { sql "delete from oc_ratelimit_entries" >/dev/null; occ security:bruteforce:reset "$CLIENT_IP" >/dev/null 2>&1; }; }
tok_of(){ printf '%s' "${1##*/}"; }
status(){ jq_ "full['ocs']['meta']['statuscode']"; }
# public requests: sets CODE, BODY, HDR
pub(){ clear_rl; CODE=$(curl -s -o "$T/body" -D "$T/hdr" -w '%{http_code}' "$@"); BODY=$(head -c 30000 "$T/body" | tr -d '\0'); HDR=$(cat "$T/hdr"); }
post(){ local url=$1 d=$2; pub -X POST -H 'Content-Type: application/json' -d "$d" "$url"; }

# ---------------------------------------------------------------- fixture: a finished film
docker exec "$CT" sh -c 'ffmpeg -y -loglevel error -f lavfi -i testsrc=duration=20:size=640x360:rate=25 -f lavfi -i sine=frequency=440:duration=20 -pix_fmt yuv420p -c:v libx264 -c:a aac -movflags +faststart /tmp/e2e-film.mp4' >/dev/null 2>&1
SIZE=$(docker exec "$CT" stat -c %s /tmp/e2e-film.mp4 2>/dev/null || echo 0)
if [ "$SIZE" -gt 1000 ]; then ok "fixture film made ($SIZE bytes)"; else bad "no ffmpeg in the container"; exit 1; fi
for U in "$OWNER" "$OTHER"; do
  docker exec "$CT" sh -c "mkdir -p /var/www/html/data/$U/files/Chronos/Filme && cp /tmp/e2e-film.mp4 /var/www/html/data/$U/files/Chronos/Filme/e2e-film.mp4 && cp /tmp/e2e-film.mp4 /var/www/html/data/$U/files/e2e-secret.txt && chown -R www-data:www-data /var/www/html/data/$U/files" >/dev/null
  occ files:scan "$U" >/dev/null 2>&1
done
fid(){ sql "select fileid from oc_filecache where path='files/$2' and storage=(select numeric_id from oc_storages where id='home::$1')"; }
FILM_O=$(fid "$OWNER" Chronos/Filme/e2e-film.mp4); FILM_X=$(fid "$OTHER" Chronos/Filme/e2e-film.mp4); SECRET=$(fid "$OWNER" e2e-secret.txt)
now=$(date +%s)
sql "delete from oc_chronos_projects where title like 'E2E share%'" >/dev/null
for spec in "$OWNER|$FILM_O|E2E share film" "$OWNER|$FILM_O|E2E share film 2" "$OTHER|$FILM_X|E2E share other" "$OWNER||E2E share draft"; do
  IFS='|' read -r U F TITLE <<<"$spec"
  ST=done; OUT=$F; if [ -z "$F" ]; then ST=draft; OUT=NULL; fi
  docker exec "$CT" php -r '$d=new PDO("sqlite:/var/www/html/data/nc.db"); $q=$d->prepare("insert into oc_chronos_projects (user_id,type,title,template,params_json,storyboard_json,status,progress,output_file_id,output_format,created_at,updated_at) values (?,?,?,?,?,?,?,?,?,?,?,?)"); $q->execute([$argv[1],"film",$argv[2],"year","{}","{}",$argv[3],100,$argv[4]==="NULL"?null:(int)$argv[4],"mp4",(int)$argv[5],(int)$argv[5]]);' "$U" "$TITLE" "$ST" "$OUT" "$now"
done
P1=$(sql "select id from oc_chronos_projects where title='E2E share film'"); P2=$(sql "select id from oc_chronos_projects where title='E2E share film 2'")
PX=$(sql "select id from oc_chronos_projects where title='E2E share other'"); PD=$(sql "select id from oc_chronos_projects where title='E2E share draft'")
ok "projects $P1 $P2 (owner) $PX (other) $PD (draft)"

# ---------------------------------------------------------------- create / owner rules
R=$(own POST /projects/$P1/shares '{}'); URL=$(echo "$R" | jq_ "d['url']"); TOK=$(tok_of "$URL"); LID=$(echo "$R" | jq_ "d['id']")
eq "${#TOK}" 43 "token is 43 base64url characters (256 bit)"
has "$URL" "/apps/chronos/f/" "link points to the public route"
eq "$(echo "$R" | jq_ "d['state']")" active "new link is active"
eq "$(echo "$R" | jq_ "d['expiresAt']-d['createdAt']")" 604800 "default expiry is 7 days"
eq "$(sql "select count(*) from oc_chronos_film_links where token_hash='$TOK'")" 0 "plain token is not in the database"
eq "$(sql "select length(token_hash) from oc_chronos_film_links where id=$LID")" 64 "only a sha256 hash is stored"
eq "$(own POST /projects/$PD/shares '{}' | status)" 400 "a draft film cannot be shared"
eq "$(oth POST /projects/$P1/shares '{}' | status)" 404 "other user cannot share my film"
eq "$(oth GET /projects/$P1/shares | status)" 404 "other user cannot list my links"
eq "$(oth DELETE /projects/$P1/shares/$LID | status)" 404 "other user cannot revoke my link"
eq "$(own GET /projects/$P1/shares | jq_ "len(d['links'])")" 1 "owner lists the link"
eq "$(own POST /projects/$P1/shares '{"days":5}' | status)" 400 "only 1/7/30/never are accepted"
eq "$(own POST /projects/$P1/shares '{"password":"ab"}' | status)" 400 "a short password is refused"

# ---------------------------------------------------------------- public page, no login
pub "$NC/apps/chronos/f/$TOK"
eq "$CODE" 200 "public page opens without login"
has "$HDR" "x-content-type-options: nosniff" "nosniff header"
has "$HDR" "no-store" "Cache-Control no-store"
has "$HDR" "x-robots-tag: noindex" "noindex header"
has "$BODY" 'name="robots"' "robots meta tag"
hasnt "$BODY" "/var/www" "page shows no server path"
V=$(curl -s -X POST -H 'Content-Type: application/json' -d '{}' "$NC/apps/chronos/f/$TOK/start"); SRC=$NC$(echo "$V" | jq_ "d['src']")
has "$SRC" "/f/$TOK/video?t=" "start returns a ticketed video address"
eq "$(sql "select views from oc_chronos_film_links where id=$LID")" 1 "starting counts one view"
pub "$SRC" -r 0-99
eq "$CODE" 206 "Range request gives 206"
has "$HDR" "content-range: bytes 0-99/$SIZE" "Content-Range is right"
has "$HDR" "accept-ranges: bytes" "Accept-Ranges"
has "$HDR" "video/mp4" "mp4 content type"
eq "$(wc -c < "$T/body" | tr -d ' ')" 100 "206 body is 100 bytes"
pub "$SRC" -r "$((SIZE-10))-"; eq "$CODE" 206 "open-ended range"
pub "$SRC" -r "$((SIZE+500))-"; eq "$CODE" 416 "range beyond the file is 416"
pub "$SRC"; eq "$CODE" 200 "no Range gives the whole file"; eq "$(wc -c < "$T/body" | tr -d ' ')" "$SIZE" "full body size"
pub "${SRC%t=*}t=bogus"; eq "$CODE" 404 "forged ticket is refused"
pub "$NC/apps/chronos/f/$TOK/video"; eq "$CODE" 404 "no ticket is refused"

# ---------------------------------------------------------------- only that project's file
sql "update oc_chronos_projects set output_file_id=$SECRET where id=$P1" >/dev/null
pub "$SRC"; eq "$CODE" 404 "a project pointing at a non-film file is not served"
sql "update oc_chronos_projects set output_file_id=$FILM_X where id=$P1" >/dev/null
pub "$SRC"; eq "$CODE" 404 "a file of another user is not served"
sql "update oc_chronos_projects set output_file_id=$FILM_O where id=$P1" >/dev/null
pub "$SRC"; eq "$CODE" 200 "the right file is served again"

# ---------------------------------------------------------------- neutral 404s
pub "$NC/apps/chronos/f/$(python3 -c 'print("A"*43)')"
eq "$CODE" 404 "unknown token is 404"; has "$BODY" "not available" "neutral page"; NONE_LEN=$(echo "$BODY" | sed 's/nonce="[^"]*"//g;s/requesttoken[^,]*//g' | wc -c | tr -d ' ')
sql "update oc_chronos_film_links set expires_at=$((now-10)) where id=$LID" >/dev/null
pub "$NC/apps/chronos/f/$TOK"; eq "$CODE" 404 "expired link is 404"
eq "$(echo "$BODY" | sed 's/nonce="[^"]*"//g;s/requesttoken[^,]*//g' | wc -c | tr -d ' ')" "$NONE_LEN" "expired and unknown pages are identical in size"
pub "$SRC"; eq "$CODE" 404 "expired link stops the stream"
eq "$(own GET /projects/$P1/shares | jq_ "d['links'][0]['state']")" expired "owner sees it as expired"
sql "update oc_chronos_film_links set expires_at=$((now+3600)) where id=$LID" >/dev/null
pub "$NC/apps/chronos/f/$TOK"; eq "$CODE" 200 "valid again"

# ---------------------------------------------------------------- revoke
eq "$(own DELETE /projects/$P1/shares/$LID | status)" 200 "owner revokes"
pub "$NC/apps/chronos/f/$TOK"; eq "$CODE" 404 "revoked page is 404"
pub "$SRC"; eq "$CODE" 404 "revoked link stops a running stream at once"

# ---------------------------------------------------------------- password
R=$(own POST /projects/$P1/shares '{"password":"correct horse"}'); TOK2=$(tok_of "$(echo "$R" | jq_ "d['url']")"); L2=$(echo "$R" | jq_ "d['id']")
eq "$(echo "$R" | jq_ "d['hasPassword']")" True "link has a password"
HASH=$(sql "select password_hash from oc_chronos_film_links where id=$L2")
hasnt "$HASH" "correct horse" "password is not stored in clear"; has "$HASH" 'argon2id' "password is an argon2id hash"
pub "$NC/apps/chronos/f/$TOK2"; hasnt "$BODY" "E2E share film" "title is hidden before the password"
post "$NC/apps/chronos/f/$TOK2/start" '{"password":"nope nope"}'; eq "$CODE" 403 "wrong password is 403"
post "$NC/apps/chronos/f/$TOK2/start" '{}'; eq "$CODE" 403 "missing password is 403"
eq "$(sql "select views from oc_chronos_film_links where id=$L2")" 0 "wrong passwords cost no view"
post "$NC/apps/chronos/f/$TOK2/start" '{"password":"correct horse"}'; eq "$CODE" 200 "right password works"
hasnt "$BODY" "correct horse" "answer does not echo the password"

# ---------------------------------------------------------------- view limit
R=$(own POST /projects/$P1/shares '{"maxViews":2}'); TOK3=$(tok_of "$(echo "$R" | jq_ "d['url']")")
for i in 1 2; do post "$NC/apps/chronos/f/$TOK3/start" '{}'; eq "$CODE" 200 "view $i of 2"; done
post "$NC/apps/chronos/f/$TOK3/start" '{}'; eq "$CODE" 404 "third start is refused"
pub "$NC/apps/chronos/f/$TOK3"; eq "$CODE" 404 "used-up link page is 404"

# ---------------------------------------------------------------- cap, cascade
sql "delete from oc_chronos_film_links" >/dev/null
for i in $(seq 1 20); do own POST /projects/$P2/shares '{}' >/dev/null; done
eq "$(sql "select count(*) from oc_chronos_film_links where owner_id='$OWNER'")" 20 "20 active links created"
eq "$(own POST /projects/$P2/shares '{}' | status)" 400 "21st link is refused"
own DELETE /projects/$P2 >/dev/null
eq "$(sql "select count(*) from oc_chronos_film_links where project_id=$P2")" 0 "deleting the film deletes its links"
R=$(own POST /projects/$P1/shares '{}'); TOK4=$(tok_of "$(echo "$R" | jq_ "d['url']")")
sql "update oc_chronos_projects set status='failed' where id=$P1" >/dev/null
pub "$NC/apps/chronos/f/$TOK4"; eq "$CODE" 404 "a film that is no longer done is 404"
sql "update oc_chronos_projects set status='done' where id=$P1" >/dev/null

# ---------------------------------------------------------------- rate limit (last: it really uses the limiter up)
RL_TEST=1
sql "delete from oc_ratelimit_entries" >/dev/null; occ security:bruteforce:reset "$CLIENT_IP" >/dev/null 2>&1
GOT=""; for i in $(seq 1 70); do c=$(curl -s -o /dev/null -w '%{http_code}' "$NC/apps/chronos/f/$(python3 -c 'import secrets;print(secrets.token_urlsafe(32))')"); GOT="$GOT $c"; done
has "$GOT" 429 "page requests are rate limited per IP"
sql "delete from oc_ratelimit_entries" >/dev/null; occ security:bruteforce:reset "$CLIENT_IP" >/dev/null 2>&1
R=$(own POST /projects/$P1/shares '{"password":"correct horse"}'); TOK5=$(tok_of "$(echo "$R" | jq_ "d['url']")")
GOT=""; for i in $(seq 1 15); do c=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'Content-Type: application/json' -d "{\"password\":\"guess$i\"}" "$NC/apps/chronos/f/$TOK5/start"); GOT="$GOT $c"; done
has "$GOT" 429 "wrong passwords are throttled (brute force protection)"
sql "delete from oc_ratelimit_entries" >/dev/null; occ security:bruteforce:reset "$CLIENT_IP" >/dev/null 2>&1

echo "----"; echo "passed: $PASS, failed: $FAILN"
[ "$FAILN" = 0 ]
