#!/usr/bin/env bash
# Sentinel — Local Development & End-to-End Test Runner
# Copyright (C) 2026 Nexterday (https://github.com/nexterday)
# License: GNU General Public License v3.0 or later (GPL-3.0-or-later)

set -euo pipefail

MODE="${1:-node}"
# A new key for every start, unless you set one.
PROCTOR_KEY="${PROCTOR_KEY:-$(od -An -N12 -tx1 /dev/urandom | tr -d ' \n')}"
STATIC_PORT="${STATIC_PORT:-8000}"
NODE_PORT="${NODE_PORT:-3000}"
PHP_PORT="${PHP_PORT:-8080}"

PIDS=()

cleanup() {
  echo ""
  echo "[Sentinel] Shutting down local servers..."
  for pid in "${PIDS[@]}"; do
    if kill -0 "$pid" 2>/dev/null; then
      kill "$pid" 2>/dev/null || true
    fi
  done
  exit 0
}

trap cleanup INT TERM EXIT

# Serves copies of the four pages to this computer only, never the folder itself.
start_static_server() {
  local pages
  pages="$(mktemp -d)"
  cp exam-client.html proctor.html sentinel-demo.html sentinel.js "$pages/"
  if command -v python3 >/dev/null 2>&1; then
    python3 -m http.server "$STATIC_PORT" --bind 127.0.0.1 --directory "$pages" >/dev/null 2>&1 &
    PIDS+=($!)
  elif command -v npx >/dev/null 2>&1; then
    npx --yes serve "$pages" -l "tcp://127.0.0.1:${STATIC_PORT}" >/dev/null 2>&1 &
    PIDS+=($!)
  elif command -v php >/dev/null 2>&1; then
    php -S "localhost:${STATIC_PORT}" -t "$pages" >/dev/null 2>&1 &
    PIDS+=($!)
  else
    echo "[Sentinel] Error: python3, npx, or php is required to serve static HTML files."
    exit 1
  fi
}

case "$MODE" in
  node)
    if ! command -v node >/dev/null 2>&1; then
      echo "[Sentinel] Error: node is not installed."
      exit 1
    fi
    echo "[Sentinel] Starting Node.js receiver on http://localhost:${NODE_PORT}..."
    PORT="$NODE_PORT" PROCTOR_KEY="$PROCTOR_KEY" node server.js &
    PIDS+=($!)

    echo "[Sentinel] Starting static file server on http://localhost:${STATIC_PORT}..."
    start_static_server

    echo ""
    echo "=========================================================="
    echo " Sentinel (Node.js Mode) Ready"
    echo " Proctor Dashboard : http://localhost:${STATIC_PORT}/proctor.html"
    echo " Student Client    : http://localhost:${STATIC_PORT}/exam-client.html"
    echo " Offline Sandbox   : http://localhost:${STATIC_PORT}/sentinel-demo.html"
    echo " Receiver API URL  : http://localhost:${NODE_PORT}"
    echo " Proctor Key       : ${PROCTOR_KEY}"
    echo "=========================================================="
    echo "Press Ctrl+C to stop all servers."
    wait
    ;;

  php)
    if ! command -v php >/dev/null 2>&1; then
      echo "[Sentinel] Error: php is not installed."
      exit 1
    fi
    echo "[Sentinel] Starting PHP 8+ receiver & static server on http://localhost:${PHP_PORT}..."
    PROCTOR_KEY="$PROCTOR_KEY" php -S "localhost:${PHP_PORT}" receiver.php &
    PIDS+=($!)

    echo ""
    echo "=========================================================="
    echo " Sentinel (PHP 8+ SQLite Mode) Ready"
    echo " Proctor Dashboard : http://localhost:${PHP_PORT}/proctor.html"
    echo " Student Client    : http://localhost:${PHP_PORT}/exam-client.html"
    echo " Offline Sandbox   : http://localhost:${PHP_PORT}/sentinel-demo.html"
    echo " Receiver API URL  : http://localhost:${PHP_PORT}"
    echo " Proctor Key       : ${PROCTOR_KEY}"
    echo "=========================================================="
    echo "Press Ctrl+C to stop the server."
    wait
    ;;

  sandbox)
    echo "[Sentinel] Starting static file server on http://localhost:${STATIC_PORT}..."
    start_static_server
    echo "[Sentinel] Open http://localhost:${STATIC_PORT}/sentinel-demo.html (Demo PIN: 4829)"
    echo "Press Ctrl+C to stop."
    wait
    ;;

  *)
    echo "Usage: ./setup.sh [node|php|sandbox]"
    exit 1
    ;;
esac
