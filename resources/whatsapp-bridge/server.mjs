import http from 'node:http';
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import makeWASocket, {
  Browsers,
  DisconnectReason,
  fetchLatestBaileysVersion,
  useMultiFileAuthState,
} from '@whiskeysockets/baileys';
import QRCode from 'qrcode';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const ROOT_DIR = path.resolve(__dirname, '../..');
const SESSION_DIR = path.join(ROOT_DIR, 'storage', 'app', 'private', 'whatsapp_bridge_session');
const STORE_PATH = path.join(ROOT_DIR, 'storage', 'app', 'private', 'whatsapp_bridge_store.json');

fs.mkdirSync(SESSION_DIR, { recursive: true });

function readDotEnv() {
  const envPath = path.join(ROOT_DIR, '.env');
  const out = {};
  if (!fs.existsSync(envPath)) return out;
  const lines = fs.readFileSync(envPath, 'utf8').split(/\r?\n/);
  for (const line of lines) {
    const trimmed = line.trim();
    if (!trimmed || trimmed.startsWith('#')) continue;
    const eq = trimmed.indexOf('=');
    if (eq === -1) continue;
    const key = trimmed.slice(0, eq).trim();
    let val = trimmed.slice(eq + 1).trim();
    if ((val.startsWith('"') && val.endsWith('"')) || (val.startsWith("'") && val.endsWith("'"))) {
      val = val.slice(1, -1);
    }
    out[key] = val;
  }
  return out;
}

const dotEnv = readDotEnv();
const PORT = Number(process.env.WHATSAPP_BRIDGE_PORT || dotEnv.WHATSAPP_BRIDGE_PORT || 3100);
const APP_KEY = process.env.APP_KEY || dotEnv.APP_KEY || '';
const SECRET =
  process.env.WHATSAPP_BRIDGE_SECRET ||
  dotEnv.WHATSAPP_BRIDGE_SECRET ||
  (APP_KEY ? crypto.createHmac('sha256', APP_KEY).update('guru-wa-bridge').digest('hex') : '');

if (!SECRET) {
  console.error('Missing WHATSAPP_BRIDGE_SECRET or APP_KEY; refusing to start with a predictable secret.');
  process.exit(1);
}

const silentLogger = {
  level: 'silent',
  trace() {},
  debug() {},
  info() {},
  warn() {},
  error() {},
  fatal() {},
  child() {
    return silentLogger;
  },
};

let sock = null;
let status = 'disconnected'; // 'disconnected' | 'connecting' | 'qr' | 'connected' | 'logged_out'
let qrDataUrl = null;
let connectedUser = null;
let lastError = null;
let reconnectTimer = null;
let isShuttingDown = false;
let connectPromise = null;

function purgeLegacyStoreFile() {
  try {
    if (fs.existsSync(STORE_PATH)) {
      fs.unlinkSync(STORE_PATH);
    }
  } catch {}
}

purgeLegacyStoreFile();

function normalizePhone(raw) {
  let digits = String(raw || '').replace(/\D+/g, '');
  if (!digits) return '';
  if (digits.length === 11 && digits.startsWith('0')) digits = digits.slice(1);
  if (digits.length === 10) return `91${digits}`;
  if (digits.length >= 11 && digits.length <= 15) return digits;
  return '';
}

function phoneFromJid(jid) {
  if (!jid) return '';
  return String(jid).split(':')[0].split('@')[0].replace(/\D+/g, '');
}

function clearSessionDir() {
  try {
    if (fs.existsSync(SESSION_DIR)) {
      for (const entry of fs.readdirSync(SESSION_DIR)) {
        fs.rmSync(path.join(SESSION_DIR, entry), { recursive: true, force: true });
      }
    }
  } catch {}
}

async function startSocket() {
  if (connectPromise) return connectPromise;

  connectPromise = (async () => {
    if (reconnectTimer) {
      clearTimeout(reconnectTimer);
      reconnectTimer = null;
    }

    if (sock) {
      try {
        sock.ev.removeAllListeners();
        sock.ws?.close?.();
      } catch {}
      sock = null;
    }

    status = 'connecting';
    lastError = null;
    fs.mkdirSync(SESSION_DIR, { recursive: true });

    const { state, saveCreds } = await useMultiFileAuthState(SESSION_DIR);

    let version;
    try {
      const latest = await fetchLatestBaileysVersion();
      version = latest.version;
    } catch {}

    sock = makeWASocket({
      ...(version ? { version } : {}),
      auth: state,
      printQRInTerminal: false,
      logger: silentLogger,
      browser: Browsers.windows('Desktop'),
      markOnlineOnConnect: false,
      syncFullHistory: false,
      shouldSyncHistoryMessage: () => false,
    });

    sock.ev.on('creds.update', saveCreds);

    sock.ev.on('connection.update', async (update) => {
      const { connection, lastDisconnect, qr } = update;

      if (qr) {
        try {
          qrDataUrl = await QRCode.toDataURL(qr, {
            width: 280,
            margin: 2,
            color: { dark: '#0f172a', light: '#ffffff' },
          });
          status = 'qr';
          lastError = null;
        } catch (err) {
          lastError = String(err?.message || err);
        }
      }

      if (connection === 'open') {
        status = 'connected';
        qrDataUrl = null;
        lastError = null;
        const me = sock?.user;
        connectedUser = me
          ? {
              id: me.id,
              lid: me.lid || null,
              name: me.name || 'Linked WhatsApp',
              phone: phoneFromJid(me.id),
            }
          : null;
      }

      if (connection === 'close') {
        const statusCode = lastDisconnect?.error?.output?.statusCode;
        const isLoggedOut = statusCode === DisconnectReason.loggedOut || statusCode === 401;

        if (isLoggedOut) {
          status = 'logged_out';
          qrDataUrl = null;
          connectedUser = null;
          lastError = 'Device unlinked from WhatsApp. Click Connect QR to link again.';
          clearSessionDir();
          sock = null;
        } else if (!isShuttingDown) {
          status = 'connecting';
          lastError = lastDisconnect?.error?.message || 'Reconnecting to WhatsApp...';
          reconnectTimer = setTimeout(() => {
            connectPromise = null;
            startSocket().catch((e) => {
              lastError = String(e?.message || e);
            });
          }, 2500);
        }
      }
    });
  })().finally(() => {
    connectPromise = null;
  });

  return connectPromise;
}

function getStatusPayload() {
  return {
    ok: true,
    status,
    qr_data_url: status === 'qr' ? qrDataUrl : null,
    connected_user: status === 'connected' ? connectedUser : null,
    last_error: lastError,
    chats_count: 0,
  };
}

function readJsonBody(req) {
  return new Promise((resolve, reject) => {
    const chunks = [];
    let total = 0;
    const maxBytes = 25 * 1024 * 1024;
    req.on('data', (chunk) => {
      total += chunk.length;
      if (total > maxBytes) {
        reject(new Error('Payload too large'));
        req.destroy();
        return;
      }
      chunks.push(chunk);
    });
    req.on('end', () => {
      try {
        const raw = Buffer.concat(chunks).toString('utf8');
        resolve(raw ? JSON.parse(raw) : {});
      } catch (e) {
        reject(e);
      }
    });
    req.on('error', reject);
  });
}

function verifyBearer(req) {
  const header = String(req.headers.authorization || '');
  if (!header.startsWith('Bearer ')) return false;
  const provided = Buffer.from(header.slice(7).trim(), 'utf8');
  const expected = Buffer.from(SECRET, 'utf8');
  if (provided.length !== expected.length || expected.length === 0) return false;
  return crypto.timingSafeEqual(provided, expected);
}

function sendJson(res, statusCode, payload) {
  const body = JSON.stringify(payload);
  res.writeHead(statusCode, {
    'Content-Type': 'application/json',
    'Cache-Control': 'no-store',
  });
  res.end(body);
}

const server = http.createServer(async (req, res) => {
  if (!verifyBearer(req)) {
    sendJson(res, 401, { ok: false, error: 'Unauthorized bridge access' });
    return;
  }

  let reqUrl;
  try {
    reqUrl = new URL(req.url || '/', `http://127.0.0.1:${PORT}`);
  } catch {
    sendJson(res, 400, { ok: false, error: 'Invalid request URL' });
    return;
  }
  const pathname = reqUrl.pathname;

  try {
    if (req.method === 'GET' && pathname === '/status') {
      sendJson(res, 200, getStatusPayload());
      return;
    }

    if (req.method === 'POST' && pathname === '/connect') {
      if (status !== 'connected') {
        await startSocket();
        // Wait briefly (up to 4s) for initial QR or connection open before returning
        const deadline = Date.now() + 4000;
        while (Date.now() < deadline && status === 'connecting') {
          await new Promise((r) => setTimeout(r, 200));
        }
      }
      sendJson(res, 200, getStatusPayload());
      return;
    }

    if (req.method === 'POST' && pathname === '/logout') {
      try {
        if (sock) {
          await sock.logout();
        }
      } catch {}
      clearSessionDir();
      sock = null;
      status = 'logged_out';
      qrDataUrl = null;
      connectedUser = null;
      lastError = null;
      sendJson(res, 200, getStatusPayload());
      return;
    }

    if (req.method === 'GET' && pathname === '/groups') {
      if (status !== 'connected' || !sock) {
        sendJson(res, 409, {
          ok: false,
          error: 'WhatsApp Linked Device is not connected. Scan the QR code first.',
          groups: [],
          status,
        });
        return;
      }

      const rawGroups = (await sock.groupFetchAllParticipating()) || {};
      const myPhone = connectedUser?.phone || '';
      const myLidBase = connectedUser?.lid ? String(connectedUser.lid).split(':')[0].split('@')[0] : '';
      const myIdBase = connectedUser?.id ? String(connectedUser.id).split(':')[0].split('@')[0] : '';

      const resolveLidToPhone = async (lidJid) => {
        if (!lidJid) return '';
        try {
          const fn = sock?.signalRepository?.lidMapping?.getPNForLID;
          if (typeof fn === 'function') {
            const pn = await fn.call(sock.signalRepository.lidMapping, lidJid);
            if (pn) return normalizePhone(pn) || phoneFromJid(pn);
          }
        } catch {}
        return '';
      };

      const groups = [];
      for (const [jid, meta] of Object.entries(rawGroups)) {
        if (!jid || !jid.endsWith('@g.us')) continue;
        const rawParticipants = Array.isArray(meta?.participants) ? meta.participants : [];
        const members = [];
        const seenPhones = new Set();
        let selfExcluded = 0;
        let hiddenCount = 0;
        let duplicatesMerged = 0;
        let adminCount = 0;

        for (const p of rawParticipants) {
          const rawId = String(p?.id || '');
          const rawIdBase = rawId.split(':')[0].split('@')[0];
          const pnCandidate = p?.phoneNumber || p?.jid || (rawId.endsWith('@s.whatsapp.net') ? rawId : '');
          let phone = normalizePhone(pnCandidate);

          if (!phone && rawId.endsWith('@lid')) {
            phone = await resolveLidToPhone(rawId);
          }

          const isSelf =
            (myPhone && phone && phone === myPhone) ||
            (myLidBase && rawIdBase && rawIdBase === myLidBase) ||
            (myIdBase && rawIdBase && rawIdBase === myIdBase);

          if (isSelf) {
            selfExcluded += 1;
            continue;
          }

          const isAdmin = p?.admin === 'admin' || p?.admin === 'superadmin';
          if (isAdmin) adminCount += 1;

          if (!phone) {
            hiddenCount += 1;
            continue;
          }

          if (seenPhones.has(phone)) {
            duplicatesMerged += 1;
            continue;
          }
          seenPhones.add(phone);

          const rawName = String(p?.notify || p?.name || p?.verifiedName || '').trim();
          members.push({
            id: rawId || `${phone}@s.whatsapp.net`,
            phone,
            name: rawName || `Member +${phone}`,
            is_admin: isAdmin,
            role: p?.admin === 'superadmin' ? 'Owner' : isAdmin ? 'Admin' : 'Member',
          });
        }

        members.sort((a, b) => {
          if (a.is_admin !== b.is_admin) return a.is_admin ? -1 : 1;
          return a.name.localeCompare(b.name);
        });

        groups.push({
          id: jid,
          subject: String(meta?.subject || jid),
          size: Number(meta?.size || rawParticipants.length || 0),
          is_community: Boolean(meta?.isCommunity),
          is_announce: Boolean(meta?.announce),
          self_excluded: selfExcluded,
          hidden_count: hiddenCount,
          duplicates_merged: duplicatesMerged,
          admin_count: adminCount,
          resolvable_count: members.length,
          members,
        });
      }

      groups.sort((a, b) => a.subject.localeCompare(b.subject));

      sendJson(res, 200, {
        ok: true,
        groups,
        status,
      });
      return;
    }

    if (req.method === 'GET' && pathname === '/chats') {
      sendJson(res, 200, { ok: true, chats: [], status });
      return;
    }

    if (req.method === 'GET' && pathname === '/messages') {
      const rawPhone = reqUrl.searchParams.get('phone') || reqUrl.searchParams.get('jid') || '';
      const phone = normalizePhone(rawPhone) || phoneFromJid(rawPhone);
      sendJson(res, 200, {
        ok: true,
        phone,
        chat: null,
        messages: [],
      });
      return;
    }

    if (req.method === 'POST' && pathname === '/send') {
      if (status !== 'connected' || !sock) {
        sendJson(res, 409, {
          ok: false,
          error: 'WhatsApp Linked Device is not connected. Scan the QR code first.',
          status,
        });
        return;
      }

      const body = await readJsonBody(req);
      const phone = normalizePhone(body.phone);
      if (!phone) {
        sendJson(res, 422, { ok: false, error: 'Valid phone number is required.' });
        return;
      }

      const text = String(body.text || '').trim();
      const docBase64 = body.document_base64 ? String(body.document_base64) : null;
      const filename = String(body.filename || 'Document.pdf');
      const mimetype = String(body.mimetype || 'application/pdf');
      const displayName = body.patient_name ? String(body.patient_name) : null;

      if (!text && !docBase64) {
        sendJson(res, 422, { ok: false, error: 'Message text or attachment is required.' });
        return;
      }

      let targetJid = `${phone}@s.whatsapp.net`;
      try {
        const [lookup] = await sock.onWhatsApp(phone);
        if (lookup && lookup.exists === false) {
          sendJson(res, 422, {
            ok: false,
            error: `Number +${phone} is not registered on WhatsApp.`,
          });
          return;
        }
        if (lookup?.jid) {
          targetJid = lookup.jid;
        }
      } catch {
        // Fallback to standard s.whatsapp.net JID if WA existence query temporarily stalls
      }

      let sent;
      if (docBase64) {
        const buffer = Buffer.from(docBase64, 'base64');
        const lowerMime = mimetype.toLowerCase();
        const extMatch = filename.toLowerCase().match(/\.(jpe?g|png|webp)$/);
        const isImage =
          ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'].includes(lowerMime) ||
          Boolean(extMatch);

        if (isImage) {
          let imageMime = lowerMime;
          if (imageMime === 'image/jpg' || (!imageMime.startsWith('image/') && extMatch)) {
            const ext = extMatch ? extMatch[1] : 'jpeg';
            imageMime = ext === 'png' ? 'image/png' : ext === 'webp' ? 'image/webp' : 'image/jpeg';
          }
          sent = await sock.sendMessage(targetJid, {
            image: buffer,
            mimetype: imageMime,
            caption: text || undefined,
          });
        } else {
          sent = await sock.sendMessage(targetJid, {
            document: buffer,
            mimetype,
            fileName: filename,
            caption: text || filename,
          });
        }
      } else {
        sent = await sock.sendMessage(targetJid, { text });
      }

      const msgId = String(sent?.key?.id || `local-${Date.now()}`);

      sendJson(res, 200, {
        ok: true,
        message_id: msgId,
        jid: targetJid,
        phone,
        timestamp: new Date().toISOString(),
      });
      return;
    }

    sendJson(res, 404, { ok: false, error: 'Unknown bridge endpoint' });
  } catch (err) {
    sendJson(res, 500, { ok: false, error: String(err?.message || err) });
  }
});

server.listen(PORT, '127.0.0.1', () => {
  if (fs.existsSync(path.join(SESSION_DIR, 'creds.json'))) {
    startSocket().catch((e) => {
      lastError = String(e?.message || e);
    });
  }
});

function shutdown() {
  isShuttingDown = true;
  try {
    sock?.ws?.close?.();
  } catch {}
  server.close(() => process.exit(0));
  setTimeout(() => process.exit(0), 1000);
}

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
