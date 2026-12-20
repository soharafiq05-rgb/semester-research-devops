#!/bin/sh
# Runs automatically by the nginx image entrypoint before nginx starts.
set -e
printf '{ "apiBaseUrl": "%s" }\n' "${API_BASE_URL:-http://localhost:8080}" > /usr/share/nginx/html/config.json
echo "Runtime config: API_BASE_URL=${API_BASE_URL:-http://localhost:8080}"
