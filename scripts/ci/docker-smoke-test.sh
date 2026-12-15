#!/usr/bin/env bash
# Smoke test of the containerised service, as `docker compose up` starts it:
# waits for /health/ready, signs in as the demo official (users:seed-demo), draws a
# start list with POST /draws, reads it back with GET /draws/{id} and checks the start
# order. The draw uses the real drand beacon, so the runner needs internet access.
# Usage: scripts/ci/docker-smoke-test.sh [base URL, default http://localhost:8080]
set -euo pipefail

BASE_URL="${1:-http://localhost:8080}"
READY_TIMEOUT_SECONDS=180

echo "Waiting for $BASE_URL/health/ready ..."
deadline=$((SECONDS + READY_TIMEOUT_SECONDS))
until curl -fsS "$BASE_URL/health/ready" > /dev/null 2>&1; do
  if (( SECONDS > deadline )); then
    echo "Not ready after ${READY_TIMEOUT_SECONDS}s" >&2
    curl -sS "$BASE_URL/health/ready" >&2 || true
    exit 1
  fi
  sleep 3
done

token=$(curl -fsS -X POST "$BASE_URL/auth/token" \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d '{"email": "official@fis-draw.local", "password": "password123!#"}' | jq -r '.token')
[[ -n "$token" && "$token" != null ]] || { echo "No token for the demo official" >&2; exit 1; }

athletes=$(jq -n '[range(1; 21) | {fis_code: (6540000 + . | tostring), name: "SMOKE \(.)", birth_year: 2000, nation: "SUI", fis_points: (. * 2.5)}]')
created=$(curl -fsS -X POST "$BASE_URL/draws" \
  -H "Authorization: Bearer $token" -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -d "$(jq -n --argjson athletes "$athletes" '{mode: "test", athletes: $athletes}')")
id=$(jq -r '.id' <<< "$created")
echo "Created draw $id"

fetched=$(curl -fsS "$BASE_URL/draws/$id" -H "Authorization: Bearer $token" -H 'Accept: application/json')

[[ "$(jq -c '[.athletes[].start_order]' <<< "$fetched")" == "$(jq -nc '[range(1; 21)]')" ]] \
  || { echo "Start orders are not 1..20: $fetched" >&2; exit 1; }
[[ "$(jq -S . <<< "$created")" == "$(jq -S . <<< "$fetched")" ]] \
  || { echo "GET /draws/$id differs from what POST /draws returned" >&2; exit 1; }
[[ "$(curl -fsS "$BASE_URL/draws/$id/verify" -H "Authorization: Bearer $token" | jq -r '.verified')" == true ]] \
  || { echo "The draw does not verify" >&2; exit 1; }

echo "Smoke test passed: draw $id, 20 athletes, start orders 1..20, read back and verified."
