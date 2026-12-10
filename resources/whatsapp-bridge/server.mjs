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
  crypto.createHmac('sha256', APP_KEY).update('guru-wa-bridge').digest('hex');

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

/** @type {{ chats: Record<string, any>, messages: Record<string, any[]> }} */
let store = { chats: {}, messages: {} };

function loadStore() {
  try {
    if (fs.existsSync(STORE_PATH)) {
      const parsed = JSON.parse(fs.readFileSync(STORE_PATH, 'utf8'));
      if (parsed && typeof parsed === 'object') {
        store = {
          chats: parsed.chats && typeof parsed.chats === 'object' ? parsed.chats : {},
          messages: parsed.messages && typeof parsed.messages === 'object' ? parsed.messages : {},
        };
      }
    }
  } catch {
    store = { chats: {}, messages: {} };
  }
}

let saveStoreTimer = null;
function scheduleSaveStore() {
  if (saveStoreTimer) return;
  saveStoreTimer = setTimeout(() => {
    saveStoreTimer = null;
    try {
      fs.mkdirSync(path.dirname(STORE_PATH), { recursive: true });
      fs.writeFileSync(STORE_PATH, JSON.stringify(store));
    } catch {}
  }, 800);
}

loadStore();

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

function unwrapMessageContent(content) {
  if (!content || typeof content !== 'object') return null;
  if (content.ephemeralMessage?.message) return unwrapMessageContent(content.ephemeralMessage.message);
  if (content.viewOnceMessage?.message) return unwrapMessageContent(content.viewOnceMessage.message);
  if (content.viewOnceMessageV2?.message) return unwrapMessageContent(content.viewOnceMessageV2.message);
  if (content.documentWithCaptionMessage?.message) {
    return unwrapMessageContent(content.documentWithCaptionMessage.message);
  }
  return content;
}

function extractMessageSummary(rawMsg) {
  const inner = unwrapMessageContent(rawMsg?.message);
  if (!inner) return null;

  let text = '';
  let attachmentName = null;

  if (typeof inner.conversation === 'string') {
    text = inner.conversation;
  } else if (inner.extendedTextMessage?.text) {
    text = inner.extendedTextMessage.text;
  } else if (inner.imageMessage) {
    text = inner.imageMessage.caption || '[Image]';
    attachmentName = 'Image';
  } else if (inner.documentMessage) {
    attachmentName = inner.documentMessage.fileName || 'Document.pdf';
    text = inner.documentMessage.caption || `[PDF/File: ${attachmentName}]`;
  } else if (inner.videoMessage) {
    text = inner.videoMessage.caption || '[Video]';
  } else if (inner.audioMessage) {
    text = '[Voice / Audio Message]';
  } else {
    return null;
  }

  const tsSec = Number(rawMsg.messageTimestamp?.low ?? rawMsg.messageTimestamp ?? Math.floor(Date.now() / 1000));
  return {
    id: String(rawMsg.key?.id || `${Date.now()}-${Math.random()}`),
    fromMe: Boolean(rawMsg.key?.fromMe),
    text,
    attachmentName,
    timestamp: tsSec > 1e12 ? tsSec : tsSec * 1000,
  };
}

function upsertMessage(jid, msgObj, displayName) {
  if (!jid || (!jid.endsWith('@s.whatsapp.net') && !jid.endsWith('@lid'))) return;
  const canonical = phoneFromJid(jid);
  const key = canonical || jid;

  if (!Array.isArray(store.messages[key])) {
    store.messages[key] = [];
  }
  if (!store.messages[key].some((m) => m.id === msgObj.id)) {
    store.messages[key].push(msgObj);
    store.messages[key].sort((a, b) => a.timestamp - b.timestamp);
    if (store.messages[key].length > 80) {
      store.messages[key] = store.messages[key].slice(-80);
    }
  }

  const prevChat = store.chats[key] || {
    key,
    jid,
    phone: canonical,
    name: displayName || (canonical ? `+${canonical}` : jid),
    unreadCount: 0,
  };

  store.chats[key] = {
    ...prevChat,
    jid: prevChat.jid || jid,
    name: displayName && !/^\+?\d+$/.test(displayName) ? displayName : prevChat.name,
    lastMessage: msgObj.text,
    lastTimestamp: msgObj.timestamp,
    unreadCount: msgObj.fromMe ? 0 : (prevChat.unreadCount || 0),
  };

  scheduleSaveStore();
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

    sock.ev.on('contacts.upsert', (contacts) => {
      for (const c of contacts) {
        const phone = phoneFromJid(c.id);
        if (!phone) continue;
        const displayName = c.notify || c.name || c.verifiedName;
        if (!displayName) continue;
        if (!store.chats[phone]) {
          store.chats[phone] = {
            key: phone,
            jid: c.id,
            phone,
            name: displayName,
            lastMessage: '',
            lastTimestamp: 0,
            unreadCount: 0,
          };
        } else {
          store.chats[phone].name = displayName;
        }
      }
      scheduleSaveStore();
    });

    sock.ev.on('chats.upsert', (chats) => {
      for (const ch of chats) {
        if (!ch.id || (!ch.id.endsWith('@s.whatsapp.net') && !ch.id.endsWith('@lid'))) continue;
        const phone = phoneFromJid(ch.id);
        if (!phone) continue;
        const prev = store.chats[phone] || {};
        store.chats[phone] = {
          ...prev,
          key: phone,
          jid: ch.id,
          phone,
          name: ch.name || prev.name || `+${phone}`,
          unreadCount: ch.unreadCount ?? prev.unreadCount ?? 0,
          lastTimestamp: Number(ch.conversationTimestamp || prev.lastTimestamp || 0) * (Number(ch.conversationTimestamp || 0) < 1e12 ? 1000 : 1),
        };
      }
      scheduleSaveStore();
    });

    sock.ev.on('messaging-history.set', ({ chats, contacts, messages }) => {
      if (Array.isArray(contacts)) {
        for (const c of contacts) {
          const phone = phoneFromJid(c.id);
          if (phone && (c.notify || c.name)) {
            store.chats[phone] = {
              ...(store.chats[phone] || { key: phone, jid: c.id, phone }),
              name: c.notify || c.name,
            };
          }
        }
      }
      if (Array.isArray(chats)) {
        for (const ch of chats) {
          if (!ch.id || (!ch.id.endsWith('@s.whatsapp.net') && !ch.id.endsWith('@lid'))) continue;
          const phone = phoneFromJid(ch.id);
          if (!phone) continue;
          store.chats[phone] = {
            ...(store.chats[phone] || { key: phone, jid: ch.id, phone }),
            name: ch.name || store.chats[phone]?.name || `+${phone}`,
          };
        }
      }
      if (Array.isArray(messages)) {
        for (const m of messages) {
          const jid = m.key?.remoteJidAlt || m.key?.remoteJid;
          const summary = extractMessageSummary(m);
          if (jid && summary) {
            upsertMessage(jid, summary, m.pushName);
          }
        }
      }
    });

    sock.ev.on('messages.upsert', ({ messages }) => {
      for (const m of messages || []) {
        const jid = m.key?.remoteJidAlt || m.key?.remoteJid;
        const summary = extractMessageSummary(m);
        if (jid && summary) {
          upsertMessage(jid, summary, m.pushName);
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
    chats_count: Object.keys(store.chats).length,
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

  const reqUrl = new URL(req.url || '/', `http://127.0.0.1:${PORT}`);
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

    if (req.method === 'GET' && pathname === '/chats') {
      const search = (reqUrl.searchParams.get('search') || '').trim().toLowerCase();
      let list = Object.values(store.chats);
      if (search) {
        list = list.filter(
          (c) =>
            String(c.name || '').toLowerCase().includes(search) ||
            String(c.phone || '').toLowerCase().includes(search) ||
            String(c.lastMessage || '').toLowerCase().includes(search)
        );
      }
      list.sort((a, b) => (b.lastTimestamp || 0) - (a.lastTimestamp || 0));
      sendJson(res, 200, { ok: true, chats: list.slice(0, 100), status });
      return;
    }

    if (req.method === 'GET' && pathname === '/messages') {
      const rawPhone = reqUrl.searchParams.get('phone') || reqUrl.searchParams.get('jid') || '';
      const phone = normalizePhone(rawPhone) || phoneFromJid(rawPhone);
      const msgs = store.messages[phone] || [];
      if (store.chats[phone]) {
        store.chats[phone].unreadCount = 0;
        scheduleSaveStore();
      }
      sendJson(res, 200, {
        ok: true,
        phone,
        chat: store.chats[phone] || null,
        messages: msgs,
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
        if (mimetype.toLowerCase().startsWith('image/')) {
          sent = await sock.sendMessage(targetJid, {
            image: buffer,
            mimetype,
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
      upsertMessage(
        targetJid,
        {
          id: msgId,
          fromMe: true,
          text: docBase64 ? (text ? `${text}\n[Attachment: ${filename}]` : `[Attachment: ${filename}]`) : text,
          attachmentName: docBase64 ? filename : null,
          timestamp: Date.now(),
        },
        displayName
      );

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
