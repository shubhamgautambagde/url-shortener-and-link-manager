#!/usr/bin/env bash
# HTTP smoke test: php -S on port 1834 + curl cookie jar.
# Usage: bash tests/smoke.sh   (uses a temp SQLite DB, cleans up)
set -u
cd "$(dirname "$0")/.."
PORT=1834; BASE="http://127.0.0.1:$PORT"
TMP=$(mktemp -d); JAR="$TMP/cookies.txt"; PASS=0; FAIL=0
APP_SQLITE_PATH="$TMP/demo.sqlite" php -S 127.0.0.1:$PORT -t public >"$TMP/server.log" 2>&1 &
SRV=$!; trap 'kill $SRV 2>/dev/null; rm -rf "$TMP"' EXIT
for i in $(seq 1 30); do curl -sf "$BASE/" >/dev/null && break; sleep 0.3; done
check(){ if echo "$2" | grep -q "$3"; then PASS=$((PASS+1)); echo "PASS $1"; else FAIL=$((FAIL+1)); echo "FAIL $1"; fi; }
csrf(){ curl -s -b "$JAR" -c "$JAR" "$BASE/?r=$1" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }

HOME=$(curl -s -c "$JAR" "$BASE/")
check "home loads" "$HOME" "Short links with honest analytics"
check "demo banner" "$HOME" "DEMO MODE"
T=$(csrf register)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "csrf=$T&name=Smoke&email=smoke@test.local&password=password123" "$BASE/?r=register"
check "register+dashboard" "$(curl -s -b "$JAR" "$BASE/?r=dashboard")" "Dashboard"
T=$(csrf new)
LOC=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -w '%{redirect_url}' -d "csrf=$T&destination=https://example.com/landing&slug=smokelink&title=Smoke" "$BASE/?r=new")
check "create link redirects to view" "$LOC" "r=view"
HDRS=$(curl -s -o /dev/null -D - "$BASE/?r=go&s=smokelink")
check "go redirects 302" "$HDRS" "302"
check "go destination" "$HDRS" "Location: https://example.com/landing"
ID=$(echo "$LOC" | sed 's/.*id=//')
AN=$(curl -s -b "$JAR" "$BASE/?r=view&id=$ID")
check "click recorded in analytics" "$AN" "Total clicks"
check "analytics count 1" "$AN" "<h3>1</h3>"
# API: generate token via profile, then create+stats via API
T=$(csrf profile)
PROF=$(curl -s -b "$JAR" -c "$JAR" -d "csrf=$T&action=token_create&token_name=smoke" "$BASE/?r=profile")
TOKEN=$(echo "$PROF" | grep -o 'lp_[a-f0-9]*' | head -1)
check "api token generated" "$TOKEN" "lp_"
API=$(curl -s -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' -d '{"destination":"https://example.com/api","slug":"apilink"}' "$BASE/?r=api&action=create")
check "api create" "$API" "apilink"
STATS=$(curl -s -H "Authorization: Bearer $TOKEN" "$BASE/?r=api&action=stats&slug=smokelink")
check "api stats total_clicks 1" "$STATS" '"total_clicks":1'
BAD=$(curl -s -o /dev/null -w '%{http_code}' -H "Authorization: Bearer lp_wrong" "$BASE/?r=api&action=list")
check "api rejects bad token 401" "$BAD" "401"
# Report flow (public)
T=$(curl -s -b "$JAR" -c "$JAR" "$BASE/?r=report" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//')
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "csrf=$T&slug=smokelink&reason=spam&detail=test" "$BASE/?r=report"
check "admin sees report" "$(curl -s -b "$JAR" "$BASE/?r=admin_reports")" "smokelink"
T=$(csrf dashboard)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "csrf=$T" "$BASE/?r=logout"
AFTER=$(curl -s -b "$JAR" -o /dev/null -w '%{http_code} %{redirect_url}' "$BASE/?r=dashboard")
check "logout blocks dashboard" "$AFTER" "r=login"
T=$(csrf login)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "csrf=$T&email=smoke@test.local&password=password123" "$BASE/?r=login"
check "login again" "$(curl -s -b "$JAR" "$BASE/?r=dashboard")" "Dashboard"
echo ""; echo "smoke: $PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
