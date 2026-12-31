<?php
/**
 * Sentinel — Zero-Dependency PHP 8+ (SQLite PDO) Telemetry & Proctor Receiver
 * Run with: PROCTOR_KEY="your-own-key" php -S localhost:8080 receiver.php
 * The database is created outside of this folder, see SENTINEL_DB below.
 *
 * Copyright (C) 2026 Nexterday (https://github.com/nexterday)
 * License: GNU General Public License v3.0 or later (GPL-3.0-or-later)
 */
declare(strict_types=1);

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Proctor-Key');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// PHP's built-in server hands out only these pages. Everything else in this folder stays private.
const PUBLIC_FILES = ['/exam-client.html', '/proctor.html', '/sentinel-demo.html', '/sentinel.js'];
if (php_sapi_name() === 'cli-server' && in_array($uriPath, PUBLIC_FILES, true)) {
    return false;
}

// There is no default key. Without a key of your own, the teacher functions are refused.
$proctorKey = (string)getenv('PROCTOR_KEY');
// The database holds names and events of students, so it must not lie in a folder that a web server publishes.
$dbPath = getenv('SENTINEL_DB') ?: sys_get_temp_dir() . '/sentinel_telemetry.sqlite';
umask(0077);

function sendJson(int $status, array $payload): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function getJsonBody(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        sendJson(400, ['error' => 'Invalid JSON payload']);
    }
    return $decoded;
}

function isProctorAuthorized(string $expectedKey): bool {
    $provided = $_SERVER['HTTP_X_PROCTOR_KEY'] ?? '';
    return $expectedKey !== '' && $provided !== '' && hash_equals($expectedKey, $provided);
}

try {
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec("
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
            created_at TEXT NOT NULL
        );
    ");
} catch (Throwable $e) {
    error_log('[Sentinel] ' . $e->getMessage());
    sendJson(500, ['error' => 'Database initialization failed']);
}

$method = $_SERVER['REQUEST_METHOD'];

// 1. Bind single active browser session
if ($method === 'POST' && $uriPath === '/api/sentinel/session/bind') {
    $body = getJsonBody();
    $attemptId = trim((string)($body['attemptId'] ?? ''));
    $studentId = trim((string)($body['studentId'] ?? 'Unknown Student'));
    $sessionToken = (string)($body['sessionToken'] ?? '');

    if ($attemptId === '' || $sessionToken === '') {
        sendJson(400, ['error' => 'attemptId and sessionToken are required']);
    }

    $incomingHash = hash('sha256', $sessionToken);
    $stmt = $pdo->prepare('SELECT * FROM sentinel_sessions WHERE attempt_id = :id');
    $stmt->execute([':id' => $attemptId]);
    $existing = $stmt->fetch();

    if ($existing && !in_array($existing['status'], ['released', 'submitted'], true)) {
        if (!hash_equals((string)$existing['token_hash'], $incomingHash)) {
            $log = $pdo->prepare('INSERT INTO sentinel_events (attempt_id, event_type, payload_json, created_at) VALUES (:id, :t, :p, :c)');
            $log->execute([
                ':id' => $attemptId,
                ':t' => 'CONCURRENT_SESSION_BLOCKED',
                ':p' => '{}',
                ':c' => gmdate('c'),
            ]);
            sendJson(409, ['error' => 'Concurrent session detected. Another browser is already bound to this attempt.']);
        }
    }

    $status = ($existing && $existing['status'] === 'locked') ? 'locked' : 'active';
    $lockReason = $existing['lock_reason'] ?? null;
    $score = isset($existing['integrity_score']) ? (int)$existing['integrity_score'] : 100;
    $vmWaived = isset($existing['vm_waived']) ? (int)$existing['vm_waived'] : 0;
    $nowMs = (int)round(microtime(true) * 1000);

    $upsert = $pdo->prepare("
        INSERT INTO sentinel_sessions (
            attempt_id, student_id, token_hash, status, lock_reason,
            integrity_score, vm_waived, last_event_type, last_heartbeat
        ) VALUES (
            :id, :sid, :th, :st, :lr, :sc, :vw, 'SESSION_BOUND', :hb
        )
        ON CONFLICT(attempt_id) DO UPDATE SET
            student_id = excluded.student_id,
            token_hash = excluded.token_hash,
            status = excluded.status,
            lock_reason = excluded.lock_reason,
            last_event_type = 'SESSION_BOUND',
            last_heartbeat = excluded.last_heartbeat
    ");
    $upsert->execute([
        ':id' => $attemptId,
        ':sid' => $studentId,
        ':th' => $incomingHash,
        ':st' => $status,
        ':lr' => $lockReason,
        ':sc' => $score,
        ':vw' => $vmWaived,
        ':hb' => $nowMs,
    ]);

    sendJson(200, [
        'bound' => true,
        'status' => $status,
        'vmWaived' => (bool)$vmWaived,
    ]);
}

// 2. Receive telemetry events & enforce server-side lock
if ($method === 'POST' && $uriPath === '/api/sentinel/event') {
    $body = getJsonBody();
    $attemptId = trim((string)($body['attemptId'] ?? ''));
    $sessionToken = (string)($body['sessionToken'] ?? '');
    $type = (string)($body['type'] ?? 'EVENT');
    $payload = is_array($body['payload'] ?? null) ? $body['payload'] : [];
    $timestamp = (string)($body['timestamp'] ?? gmdate('c'));

    $stmt = $pdo->prepare('SELECT * FROM sentinel_sessions WHERE attempt_id = :id');
    $stmt->execute([':id' => $attemptId]);
    $record = $stmt->fetch();

    if (!$record) {
        sendJson(404, ['error' => 'Unknown attemptId']);
    }
    if (!hash_equals((string)$record['token_hash'], hash('sha256', $sessionToken))) {
        sendJson(409, ['error' => 'Invalid or superseded sessionToken']);
    }

    $status = $record['status'];
    $lockReason = $record['lock_reason'];
    $score = isset($payload['score']) ? (int)$payload['score'] : (int)$record['integrity_score'];

    if ($type === 'SESSION_LOCKED') {
        $status = 'locked';
        $lockReason = (string)($payload['reason'] ?? 'BOUNDARY_VIOLATION');
    }

    $nowMs = (int)round(microtime(true) * 1000);
    $upd = $pdo->prepare("
        UPDATE sentinel_sessions
        SET status = :st, lock_reason = :lr, integrity_score = :sc,
            last_event_type = :et, last_heartbeat = :hb
        WHERE attempt_id = :id
    ");
    $upd->execute([
        ':st' => $status,
        ':lr' => $lockReason,
        ':sc' => $score,
        ':et' => $type,
        ':hb' => $nowMs,
        ':id' => $attemptId,
    ]);

    $ins = $pdo->prepare('INSERT INTO sentinel_events (attempt_id, event_type, payload_json, created_at) VALUES (:id, :t, :p, :c)');
    $ins->execute([
        ':id' => $attemptId,
        ':t' => $type,
        ':p' => json_encode($payload),
        ':c' => $timestamp,
    ]);

    sendJson(200, ['recorded' => true, 'status' => $status]);
}

// 3. Heartbeat & Remote Proctor Unlock Delivery
if ($method === 'POST' && $uriPath === '/api/sentinel/heartbeat') {
    $body = getJsonBody();
    $attemptId = trim((string)($body['attemptId'] ?? ''));
    $sessionToken = (string)($body['sessionToken'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM sentinel_sessions WHERE attempt_id = :id');
    $stmt->execute([':id' => $attemptId]);
    $record = $stmt->fetch();

    if (!$record) {
        sendJson(404, ['error' => 'Unknown attemptId']);
    }
    if (!hash_equals((string)$record['token_hash'], hash('sha256', $sessionToken))) {
        sendJson(409, ['error' => 'Session superseded or released by proctor']);
    }

    $remoteUnlock = (bool)$record['pending_unlock'];
    $dismissFP = (bool)$record['pending_dismiss_fp'];
    $score = isset($body['integrityScore']) ? (int)$body['integrityScore'] : (int)$record['integrity_score'];
    $nowMs = (int)round(microtime(true) * 1000);

    $upd = $pdo->prepare("
        UPDATE sentinel_sessions
        SET last_heartbeat = :hb, integrity_score = :sc,
            pending_unlock = 0, pending_dismiss_fp = 0
        WHERE attempt_id = :id
    ");
    $upd->execute([
        ':hb' => $nowMs,
        ':sc' => $score,
        ':id' => $attemptId,
    ]);

    sendJson(200, [
        'status' => $record['status'],
        'remoteUnlock' => $remoteUnlock,
        'dismissFalsePositive' => $dismissFP,
    ]);
}

// 4. Submission Gatekeeper (Never blocks final or autosubmit!)
if ($method === 'POST' && $uriPath === '/api/sentinel/submit') {
    $body = getJsonBody();
    $attemptId = trim((string)($body['attemptId'] ?? ''));
    $sessionToken = (string)($body['sessionToken'] ?? '');
    $isFinalSubmit = (bool)($body['isFinalSubmit'] ?? false);

    $stmt = $pdo->prepare('SELECT * FROM sentinel_sessions WHERE attempt_id = :id');
    $stmt->execute([':id' => $attemptId]);
    $record = $stmt->fetch();

    if (!$record) {
        sendJson(404, ['error' => 'Unknown attemptId']);
    }
    if (!hash_equals((string)$record['token_hash'], hash('sha256', $sessionToken))) {
        sendJson(409, ['error' => 'Invalid sessionToken']);
    }

    if ($record['status'] === 'locked' && !$isFinalSubmit) {
        sendJson(423, [
            'accepted' => false,
            'reason' => 'Attempt is currently paused. Unlock or submit final attempt as-is.',
        ]);
    }

    $status = $isFinalSubmit ? 'submitted' : $record['status'];
    $lastEvt = $isFinalSubmit ? 'FINAL_SUBMITTED' : $record['last_event_type'];
    $nowMs = (int)round(microtime(true) * 1000);

    $upd = $pdo->prepare("
        UPDATE sentinel_sessions
        SET status = :st, last_event_type = :et, last_heartbeat = :hb
        WHERE attempt_id = :id
    ");
    $upd->execute([
        ':st' => $status,
        ':et' => $lastEvt,
        ':hb' => $nowMs,
        ':id' => $attemptId,
    ]);

    sendJson(200, ['accepted' => true, 'status' => $status]);
}

// 5. Proctor: List all sessions
if ($method === 'GET' && $uriPath === '/api/sentinel/proctor/sessions') {
    if (!isProctorAuthorized($proctorKey)) {
        sendJson(401, ['error' => 'Unauthorized proctor key']);
    }

    $rows = $pdo->query('SELECT * FROM sentinel_sessions ORDER BY last_heartbeat DESC')->fetchAll();
    $sessions = array_map(static function (array $r): array {
        return [
            'attemptId' => $r['attempt_id'],
            'studentId' => $r['student_id'],
            'status' => $r['status'],
            'lockReason' => $r['lock_reason'],
            'integrityScore' => (int)$r['integrity_score'],
            'vmWaived' => (bool)$r['vm_waived'],
            'lastEventType' => $r['last_event_type'],
            'lastHeartbeat' => (int)$r['last_heartbeat'],
        ];
    }, $rows);

    sendJson(200, ['sessions' => $sessions]);
}

// 6. Proctor: Execute remote override action
if ($method === 'POST' && $uriPath === '/api/sentinel/proctor/action') {
    if (!isProctorAuthorized($proctorKey)) {
        sendJson(401, ['error' => 'Unauthorized proctor key']);
    }

    $body = getJsonBody();
    $attemptId = trim((string)($body['attemptId'] ?? ''));
    $action = (string)($body['action'] ?? '');

    $stmt = $pdo->prepare('SELECT * FROM sentinel_sessions WHERE attempt_id = :id');
    $stmt->execute([':id' => $attemptId]);
    $record = $stmt->fetch();

    if (!$record) {
        sendJson(404, ['error' => 'Unknown attemptId']);
    }

    switch ($action) {
        case 'unlock':
            $pdo->prepare("
                UPDATE sentinel_sessions
                SET status = 'active', lock_reason = NULL,
                    pending_unlock = 1, pending_dismiss_fp = 0,
                    last_event_type = 'PROCTOR_UNLOCKED'
                WHERE attempt_id = :id
            ")->execute([':id' => $attemptId]);
            break;

        case 'dismiss_false_positive':
            $newScore = min(100, ((int)$record['integrity_score']) + 15);
            $pdo->prepare("
                UPDATE sentinel_sessions
                SET status = 'active', lock_reason = NULL,
                    integrity_score = :sc,
                    pending_unlock = 1, pending_dismiss_fp = 1,
                    last_event_type = 'FALSE_POSITIVE_DISMISSED'
                WHERE attempt_id = :id
            ")->execute([':sc' => $newScore, ':id' => $attemptId]);
            break;

        case 'waive_vm':
            $wasLocked = ($record['status'] === 'locked');
            $pdo->prepare("
                UPDATE sentinel_sessions
                SET vm_waived = 1,
                    status = CASE WHEN status = 'locked' THEN 'active' ELSE status END,
                    lock_reason = CASE WHEN status = 'locked' THEN NULL ELSE lock_reason END,
                    pending_unlock = :pu,
                    last_event_type = 'VM_FLAG_WAIVED'
                WHERE attempt_id = :id
            ")->execute([':pu' => $wasLocked ? 1 : 0, ':id' => $attemptId]);
            break;

        case 'release_session':
            $pdo->prepare("
                UPDATE sentinel_sessions
                SET status = 'released', token_hash = '', lock_reason = NULL,
                    last_event_type = 'CRASH_SESSION_RELEASED'
                WHERE attempt_id = :id
            ")->execute([':id' => $attemptId]);
            break;

        default:
            sendJson(400, ['error' => 'Unsupported action: ' . $action]);
    }

    $log = $pdo->prepare('INSERT INTO sentinel_events (attempt_id, event_type, payload_json, created_at) VALUES (:id, :t, :p, :c)');
    $log->execute([
        ':id' => $attemptId,
        ':t' => 'PROCTOR_ACTION_' . strtoupper($action),
        ':p' => '{}',
        ':c' => gmdate('c'),
    ]);

    sendJson(200, ['ok' => true, 'action' => $action]);
}

sendJson(404, ['error' => 'Route not found']);
