/**
 * Sentinel — Zero-Dependency Node.js Telemetry & Proctor Receiver
 * Run with: PROCTOR_KEY="your-own-key" node server.js
 *
 * Copyright (C) 2026 Nexterday (https://github.com/nexterday)
 * License: GNU General Public License v3.0 or later (GPL-3.0-or-later)
 */
'use strict';

const http = require('http');
const crypto = require('crypto');

const PORT = parseInt(process.env.PORT || '3000', 10);
// Only this computer can reach the server, unless HOST is set.
const HOST = process.env.HOST || '127.0.0.1';
const PROCTOR_KEY = process.env.PROCTOR_KEY || '';

if (!PROCTOR_KEY) {
  console.error('[Sentinel] Set PROCTOR_KEY to a key of your own. There is no default key.');
  process.exit(1);
}

const sessions = new Map();
const auditEvents = [];

function hashToken(raw) {
  return crypto.createHash('sha256').update(String(raw || '')).digest('hex');
}

function sendJson(res, statusCode, payload) {
  const body = JSON.stringify(payload);
  res.writeHead(statusCode, {
    'Content-Type': 'application/json; charset=utf-8',
    'Access-Control-Allow-Origin': '*',
    'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
    'Access-Control-Allow-Headers': 'Content-Type, X-Proctor-Key'
  });
  res.end(body);
}

function parseBody(req) {
  return new Promise((resolve, reject) => {
    let raw = '';
    req.on('data', chunk => {
      raw += chunk;
      if (raw.length > 1e6) {
        req.destroy();
        reject(new Error('Payload too large'));
      }
    });
    req.on('end', () => {
      if (!raw) return resolve({});
      try {
        resolve(JSON.parse(raw));
      } catch (err) {
        reject(new Error('Invalid JSON'));
      }
    });
    req.on('error', reject);
  });
}

function isProctorAuthorized(req) {
  const provided = req.headers['x-proctor-key'] || '';
  return crypto.timingSafeEqual(Buffer.from(hashToken(provided)), Buffer.from(hashToken(PROCTOR_KEY)));
}

const server = http.createServer(async (req, res) => {
  if (req.method === 'OPTIONS') {
    res.writeHead(204, {
      'Access-Control-Allow-Origin': '*',
      'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
      'Access-Control-Allow-Headers': 'Content-Type, X-Proctor-Key'
    });
    return res.end();
  }

  const url = new URL(req.url, `http://${req.headers.host || 'localhost'}`);
  const pathname = url.pathname;

  try {
    if (req.method === 'POST' && pathname === '/api/sentinel/session/bind') {
      const { attemptId, studentId, sessionToken } = await parseBody(req);
      if (!attemptId || !sessionToken) {
        return sendJson(res, 400, { error: 'attemptId and sessionToken are required' });
      }

      const incomingHash = hashToken(sessionToken);
      const existing = sessions.get(attemptId);

      if (existing && existing.status !== 'released' && existing.status !== 'submitted') {
        if (existing.tokenHash !== incomingHash) {
          auditEvents.push({
            attemptId,
            type: 'CONCURRENT_SESSION_BLOCKED',
            timestamp: new Date().toISOString()
          });
          return sendJson(res, 409, {
            error: 'Concurrent session detected. Another browser is already bound to this attempt.'
          });
        }
      }

      const record = {
        attemptId,
        studentId: studentId || existing?.studentId || 'Unknown Student',
        tokenHash: incomingHash,
        status: existing?.status === 'locked' ? 'locked' : 'active',
        lockReason: existing?.lockReason || null,
        integrityScore: existing?.integrityScore ?? 100,
        vmWaived: Boolean(existing?.vmWaived),
        pendingUnlock: Boolean(existing?.pendingUnlock),
        pendingDismissFP: Boolean(existing?.pendingDismissFP),
        lastEventType: 'SESSION_BOUND',
        lastHeartbeat: Date.now()
      };
      sessions.set(attemptId, record);

      return sendJson(res, 200, {
        bound: true,
        status: record.status,
        vmWaived: record.vmWaived
      });
    }

    if (req.method === 'POST' && pathname === '/api/sentinel/event') {
      const { attemptId, sessionToken, type, payload, timestamp } = await parseBody(req);
      const record = sessions.get(attemptId);
      if (!record) {
        return sendJson(res, 404, { error: 'Unknown attemptId' });
      }
      if (record.tokenHash !== hashToken(sessionToken)) {
        return sendJson(res, 409, { error: 'Invalid or superseded sessionToken' });
      }

      record.lastHeartbeat = Date.now();
      record.lastEventType = type || 'EVENT';
      if (payload && typeof payload.score === 'number') {
        record.integrityScore = payload.score;
      }

      if (type === 'SESSION_LOCKED') {
        record.status = 'locked';
        record.lockReason = (payload && payload.reason) || 'BOUNDARY_VIOLATION';
      }

      auditEvents.push({
        attemptId,
        type,
        payload: payload || {},
        timestamp: timestamp || new Date().toISOString()
      });

      return sendJson(res, 200, { recorded: true, status: record.status });
    }

    if (req.method === 'POST' && pathname === '/api/sentinel/heartbeat') {
      const { attemptId, sessionToken, integrityScore } = await parseBody(req);
      const record = sessions.get(attemptId);
      if (!record) {
        return sendJson(res, 404, { error: 'Unknown attemptId' });
      }
      if (record.tokenHash !== hashToken(sessionToken)) {
        return sendJson(res, 409, { error: 'Session superseded or released by proctor' });
      }

      record.lastHeartbeat = Date.now();
      if (typeof integrityScore === 'number') {
        record.integrityScore = integrityScore;
      }

      const remoteUnlock = Boolean(record.pendingUnlock);
      const dismissFalsePositive = Boolean(record.pendingDismissFP);
      if (remoteUnlock) {
        record.pendingUnlock = false;
        record.pendingDismissFP = false;
      }

      return sendJson(res, 200, {
        status: record.status,
        remoteUnlock,
        dismissFalsePositive
      });
    }

    if (req.method === 'POST' && pathname === '/api/sentinel/submit') {
      const { attemptId, sessionToken, isFinalSubmit } = await parseBody(req);
      const record = sessions.get(attemptId);
      if (!record) {
        return sendJson(res, 404, { error: 'Unknown attemptId' });
      }
      if (record.tokenHash !== hashToken(sessionToken)) {
        return sendJson(res, 409, { error: 'Invalid sessionToken' });
      }

      if (record.status === 'locked' && !isFinalSubmit) {
        return sendJson(res, 423, {
          accepted: false,
          reason: 'Attempt is currently paused. Unlock or submit final attempt as-is.'
        });
      }

      if (isFinalSubmit) {
        record.status = 'submitted';
        record.lastEventType = 'FINAL_SUBMITTED';
      }
      record.lastHeartbeat = Date.now();

      return sendJson(res, 200, {
        accepted: true,
        status: record.status
      });
    }

    if (req.method === 'GET' && pathname === '/api/sentinel/proctor/sessions') {
      if (!isProctorAuthorized(req)) {
        return sendJson(res, 401, { error: 'Unauthorized proctor key' });
      }
      const list = Array.from(sessions.values()).map(({ tokenHash, ...safe }) => safe);
      return sendJson(res, 200, { sessions: list });
    }

    if (req.method === 'POST' && pathname === '/api/sentinel/proctor/action') {
      if (!isProctorAuthorized(req)) {
        return sendJson(res, 401, { error: 'Unauthorized proctor key' });
      }
      const { attemptId, action } = await parseBody(req);
      const record = sessions.get(attemptId);
      if (!record) {
        return sendJson(res, 404, { error: 'Unknown attemptId' });
      }

      switch (action) {
        case 'unlock':
          record.status = 'active';
          record.lockReason = null;
          record.pendingUnlock = true;
          record.pendingDismissFP = false;
          record.lastEventType = 'PROCTOR_UNLOCKED';
          break;

        case 'dismiss_false_positive':
          record.status = 'active';
          record.lockReason = null;
          record.integrityScore = Math.min(100, (record.integrityScore || 0) + 15);
          record.pendingUnlock = true;
          record.pendingDismissFP = true;
          record.lastEventType = 'FALSE_POSITIVE_DISMISSED';
          break;

        case 'waive_vm':
          record.vmWaived = true;
          if (record.status === 'locked') {
            record.status = 'active';
            record.lockReason = null;
            record.pendingUnlock = true;
          }
          record.lastEventType = 'VM_FLAG_WAIVED';
          break;

        case 'release_session':
          record.status = 'released';
          record.tokenHash = '';
          record.lockReason = null;
          record.lastEventType = 'CRASH_SESSION_RELEASED';
          break;

        default:
          return sendJson(res, 400, { error: 'Unsupported action: ' + action });
      }

      auditEvents.push({
        attemptId,
        type: 'PROCTOR_ACTION_' + action.toUpperCase(),
        timestamp: new Date().toISOString()
      });

      return sendJson(res, 200, { ok: true, action, status: record.status });
    }

    sendJson(res, 404, { error: 'Route not found' });
  } catch (err) {
    sendJson(res, 500, { error: err.message });
  }
});

server.listen(PORT, HOST, () => {
  console.log(`[Sentinel] Node.js receiver listening on http://${HOST}:${PORT}`);
});
