-- Sentinel — SQLite Database Schema
-- Auto-created by receiver.php, or initialize manually via:
--   sqlite3 sentinel_telemetry.sqlite < schema.sql
--
-- Copyright (C) 2026 Nexterday
-- License: GNU General Public License v3.0 or later (GPL-3.0-or-later)

PRAGMA journal_mode = WAL;
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS sentinel_sessions (
    attempt_id TEXT PRIMARY KEY,
    student_id TEXT NOT NULL,
    token_hash TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'active',
    lock_reason TEXT,
    integrity_score INTEGER NOT NULL DEFAULT 100,
    vm_waived INTEGER NOT NULL DEFAULT 0,
    pending_unlock INTEGER NOT NULL DEFAULT 0,
    pending_dismiss_fp INTEGER NOT NULL DEFAULT 0,
    last_event_type TEXT,
    last_heartbeat INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS sentinel_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    attempt_id TEXT NOT NULL,
    event_type TEXT NOT NULL,
    payload_json TEXT,
    created_at TEXT NOT NULL,
    FOREIGN KEY (attempt_id) REFERENCES sentinel_sessions(attempt_id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_sentinel_events_attempt ON sentinel_events(attempt_id);
CREATE INDEX IF NOT EXISTS idx_sentinel_sessions_status ON sentinel_sessions(status);
