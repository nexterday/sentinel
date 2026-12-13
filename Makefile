# Sentinel — Makefile Task Runner
# Copyright (C) 2026 Nexterday (https://github.com/nexterday)
# License: GNU General Public License v3.0 or later (GPL-3.0-or-later)

PROCTOR_KEY ?= nexterday-proctor-4829
STATIC_PORT ?= 8000
NODE_PORT   ?= 3000
PHP_PORT    ?= 8080

.PHONY: help init node php sandbox clean

help:
	@echo "Sentinel Task Runner (Nexterday)"
	@echo ""
	@echo "  make init     - Create docs/ folder and make setup.sh executable"
	@echo "  make node     - Start Node.js receiver (:$(NODE_PORT)) + static web server (:$(STATIC_PORT))"
	@echo "  make php      - Start PHP 8+ SQLite receiver + static web server (:$(PHP_PORT))"
	@echo "  make sandbox  - Start static web server only for sentinel-demo.html (:$(STATIC_PORT))"
	@echo "  make clean    - Remove local SQLite telemetry database"

init:
	mkdir -p docs
	@if [ -f sentinel-lockout-telemetry.png ]; then mv sentinel-lockout-telemetry.png docs/; fi
	@if [ -f sentinel-preflight-essay.png ]; then mv sentinel-preflight-essay.png docs/; fi
	chmod +x setup.sh
	@echo "[Sentinel] Directory structure initialized."

node:
	PROCTOR_KEY="$(PROCTOR_KEY)" STATIC_PORT="$(STATIC_PORT)" NODE_PORT="$(NODE_PORT)" bash ./setup.sh node

php:
	PROCTOR_KEY="$(PROCTOR_KEY)" PHP_PORT="$(PHP_PORT)" bash ./setup.sh php

sandbox:
	STATIC_PORT="$(STATIC_PORT)" bash ./setup.sh sandbox

clean:
	rm -f sentinel_telemetry.sqlite sentinel_telemetry.sqlite-wal sentinel_telemetry.sqlite-shm
	@echo "[Sentinel] Cleaned local SQLite database."
