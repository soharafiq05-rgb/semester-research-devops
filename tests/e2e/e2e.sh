#!/usr/bin/env bash
# End-to-end checks for the whole platform (frontend + PHP API + ML service) over real HTTP.
# Usage: tests/e2e/e2e.sh            (defaults to the docker compose ports on localhost)
#        API_URL=http://<ec2-ip>:8080 WEB_URL=http://<ec2-ip> ORIGIN=http://<ec2-ip> tests/e2e/e2e.sh
set -uo pipefail

API="${API_URL:-http://localhost:8080}"
WEB="${WEB_URL:-http://localhost:4200}"
ORIGIN="${ORIGIN:-http://localhost:4200}"
FAILED=0

ok()  { echo "PASS  $1"; }
bad() { echo "FAIL  $1  ($2)"; FAILED=1; }
assert_eq()       { if [ "$2" = "$3" ]; then ok "$1"; else bad "$1" "expected '$2', got '$3'"; fi; }
assert_contains() { case "$3" in *"$2"*) ok "$1";; *) bad "$1" "'$2' not found in '${3:0:160}'";; esac; }
assert_true()     { if [ "$2" = "true" ]; then ok "$1"; else bad "$1" "condition was '$2'"; fi; }
code() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
json_post() { curl -s -X POST -H 'Content-Type: application/json' "$@"; }

echo "== Frontend =="
assert_contains "frontend serves the Angular app" "<app-root" "$(curl -s "$WEB/")"
assert_contains "frontend runtime config points at the API" "\"apiBaseUrl\": \"$API\"" "$(curl -s "$WEB/config.json")"

echo "== PHP API & ML service =="
assert_eq "GET /api/health" "200" "$(code "$API/api/health")"
assert_contains "PHP reaches the ML service over the Docker network" '"status":"ok"' "$(curl -s "$API/api/ml/health")"

echo "== CORS =="
assert_contains "preflight allows the web origin" "access-control-allow-origin: $ORIGIN" \
  "$(curl -si -X OPTIONS "$API/api/login" -H "Origin: $ORIGIN" | tr 'A-Z' 'a-z')"
bad_origin="$(curl -si "$API/api/health" -H 'Origin: http://evil.example' | tr 'A-Z' 'a-z')"
case "$bad_origin" in *access-control-allow-origin*) bad "foreign origin is not allowed" "header present";; *) ok "foreign origin is not allowed";; esac

echo "== User flow =="
EMAIL="e2e-$(date +%s)-$RANDOM@example.com"
assert_eq "register (201)" "201" "$(code -X POST "$API/api/register" -H 'Content-Type: application/json' -d "{\"email\":\"$EMAIL\",\"name\":\"E2E User\",\"password\":\"correct-horse\"}")"
assert_eq "duplicate email (409)" "409" "$(code -X POST "$API/api/register" -H 'Content-Type: application/json' -d "{\"email\":\"$EMAIL\",\"name\":\"Again\",\"password\":\"correct-horse\"}")"
assert_eq "weak password (422)" "422" "$(code -X POST "$API/api/register" -H 'Content-Type: application/json' -d '{"email":"x@example.com","name":"X","password":"short"}')"
assert_eq "wrong password (401)" "401" "$(code -X POST "$API/api/login" -H 'Content-Type: application/json' -d "{\"email\":\"$EMAIL\",\"password\":\"wrong-password\"}")"

TOKEN="$(json_post "$API/api/login" -d "{\"email\":\"$EMAIL\",\"password\":\"correct-horse\"}" | jq -r '.token // empty')"
assert_true "login returns a bearer token" "$([ "${#TOKEN}" -ge 32 ] && echo true || echo false)"
AUTH=(-H "Authorization: Bearer $TOKEN")
assert_eq "records need a token (401)" "401" "$(code "$API/api/records")"

echo "== Catalogue =="
LIST="$(curl -s "${AUTH[@]}" "$API/api/records?per_page=5")"
assert_true "catalogue has records" "$(echo "$LIST" | jq '.total >= 1')"
FIRST_ID="$(echo "$LIST" | jq -r '.items[0].id')"
assert_eq "record detail has all 28 model features" "28" "$(curl -s "${AUTH[@]}" "$API/api/records/$FIRST_ID" | jq '.features | length')"
assert_eq "unknown record (404)" "404" "$(code "${AUTH[@]}" "$API/api/records/99999999")"

echo "== Research model through PHP =="
PRED="$(json_post "${AUTH[@]}" "$API/api/records/$FIRST_ID/predict")"
assert_true "prediction is 0 or 1" "$(echo "$PRED" | jq '.prediction == 0 or .prediction == 1')"
assert_true "probabilities sum to 1" "$(echo "$PRED" | jq '((.probabilities.canceled + .probabilities.not_canceled) - 1) | fabs < 0.001')"
assert_true "result has a label" "$(echo "$PRED" | jq '(.label | length) > 0')"
assert_true "value-aware rule matches the paper formula" "$(echo "$PRED" | jq '.decision as $d | (($d.threshold - ($d.k / ($d.k + $d.r * $d.booking_value))) | fabs < 0.000001) and ($d.act == (.probabilities.canceled > $d.threshold))')"
HIST="$(curl -s "${AUTH[@]}" "$API/api/predictions")"
assert_true "prediction was stored and is listed" "$(echo "$HIST" | jq '(.items | length) >= 1')"
BAD="$(json_post "${AUTH[@]}" "$API/api/predict" -d '{"lead_time":1}')"
assert_eq "incomplete input is rejected (27 missing features)" "27" "$(echo "$BAD" | jq '.missing | length')"

echo "== Logout =="
assert_eq "logout (200)" "200" "$(code -X POST "${AUTH[@]}" "$API/api/logout")"
assert_eq "token is invalid after logout (401)" "401" "$(code "${AUTH[@]}" "$API/api/me")"

echo
if [ "$FAILED" -eq 0 ]; then echo "ALL E2E CHECKS PASSED"; else echo "E2E CHECKS FAILED"; fi
exit "$FAILED"
