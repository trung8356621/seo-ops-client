'use strict';

const crypto = require('node:crypto');
const { STATUS } = require('../provider-status');

/**
 * Client for the SEO-OPS Internal Agent over the EXISTING web API used by the SEO-OPS chat widget
 * (`/agent-runtime/*`, web session + CSRF). No new server API. Electron-free: the caller injects a fetch
 * bound to the user's own SEO-OPS web session and a CSRF provider.
 *
 * Rules kept here:
 * - always `tier: 'free'` (server routing policy FreeOnly) and never `paid_consent`: no automatic paid model;
 * - model choice stays on the server (AI Settings); the client sends no model id;
 * - site scope is a single `site` per turn, checked by the server (403) and by the caller beforehand;
 * - follow-ups go to `/agent-runtime/threads/{ulid}/turns`, where the server rebuilds history from the thread.
 */
class AgentApiClient {
  constructor({ baseUrl, fetchImpl, csrfToken = async () => null, pollIntervalMs = 2000 }) {
    this.baseUrlOf = typeof baseUrl === 'function' ? baseUrl : () => baseUrl; // follows Settings changes
    this.fetch = fetchImpl;
    this.csrfToken = csrfToken;
    this.pollIntervalMs = pollIntervalMs;
  }

  async request(method, path, body, { signal } = {}) {
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    if (method !== 'GET') {
      headers['Content-Type'] = 'application/json';
      const token = await this.csrfToken();
      if (token) headers['X-XSRF-TOKEN'] = token;
    }
    let res;
    try {
      res = await this.fetch(String(this.baseUrlOf()).replace(/\/+$/, '') + path, {
        method,
        headers,
        body: body === undefined ? undefined : JSON.stringify(body),
        redirect: 'manual',
        signal,
      });
    } catch (err) {
      if (err && err.name === 'AbortError') throw tagged('cancelled', 'Đã hủy.');
      throw tagged('offline', `Không kết nối được SEO-OPS: ${err.message}`);
    }
    const type = String(res.headers.get('content-type') || '');
    const payload = type.includes('application/json') ? await res.json().catch(() => null) : null;
    if (res.status === 401 || res.status === 419 || res.status === 0 || res.type === 'opaqueredirect' || (res.status >= 300 && res.status < 400)) {
      throw tagged('auth_required', 'Phiên đăng nhập SEO-OPS đã hết hoặc chưa đăng nhập.');
    }
    if (res.status === 403) throw tagged('permission_denied', (payload && payload.message) || 'Không có quyền với website này.');
    if (res.status === 404) throw tagged('incompatible', (payload && payload.message) || 'SEO-OPS không có endpoint Internal Agent tương ứng.');
    if (res.status === 429) throw tagged('rate_limited', 'SEO-OPS đang giới hạn tần suất. Thử lại sau.');
    if (!res.ok || payload === null) {
      const e = tagged(res.status === 422 ? 'rejected' : 'provider_error', (payload && payload.message) || `SEO-OPS trả về HTTP ${res.status}.`);
      if (payload && payload.error_code) e.code = payload.error_code;
      throw e;
    }
    return payload;
  }

  /** AVAILABLE when the web session is signed in; AUTH_REQUIRED otherwise. */
  async availability() {
    try {
      const sites = await this.sites();
      return { status: STATUS.AVAILABLE, sites };
    } catch (err) {
      if (err.kind === 'auth_required') return { status: STATUS.AUTH_REQUIRED, reason: 'Cần đăng nhập SEO-OPS trong Desktop Agent.' };
      if (err.kind === 'incompatible') return { status: STATUS.INCOMPATIBLE, reason: err.message };
      return { status: STATUS.AUTH_REQUIRED, reason: err.message };
    }
  }

  /** Site ids the signed-in user can use with the Internal Agent (`type: site`, retrieval supported). */
  async sites() {
    const payload = await this.request('GET', '/agent-runtime/projects');
    const projects = (payload && payload.data && Array.isArray(payload.data.projects)) ? payload.data.projects : [];
    return projects
      .filter((p) => p && p.type === 'site' && Number.isInteger(p.siteId) && p.siteId > 0)
      .map((p) => ({ siteId: p.siteId, domain: String(p.label || ''), retrieval: p.retrieval || null }));
  }

  /** One user turn. Blocks until the server finishes; progress is read with runStatus(). */
  async turn({ siteId, message, threadUlid = null, runUlid = newUlid(), signal }) {
    const path = threadUlid ? `/agent-runtime/threads/${encodeURIComponent(threadUlid)}/turns` : '/agent-runtime/turns';
    const body = {
      message,
      scope: { type: 'site', siteId, siteRef: `site:${siteId}` },
      hostContext: { appKey: 'seo-ops' },
      tier: 'free',
      run_ulid: runUlid,
    };
    if (threadUlid) body.thread_ulid = threadUlid;
    const payload = await this.request('POST', path, body, { signal });
    return payload && payload.data ? payload.data : {};
  }

  async runStatus(runUlid, { signal } = {}) {
    const payload = await this.request('GET', `/agent-runtime/runs/${encodeURIComponent(runUlid)}/status`, undefined, { signal });
    return payload && payload.data ? payload.data : null;
  }
}

const CROCKFORD = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

/** ULID (26 chars, Crockford base32): 48-bit time + 80-bit randomness. */
function newUlid(now = Date.now(), random = crypto.randomBytes(10)) {
  let time = '';
  let t = now;
  for (let i = 0; i < 10; i++) { time = CROCKFORD[t % 32] + time; t = Math.floor(t / 32); }
  let bits = '';
  for (const b of random) bits += b.toString(2).padStart(8, '0');
  let rand = '';
  for (let i = 0; i < 16; i++) rand += CROCKFORD[parseInt(bits.slice(i * 5, i * 5 + 5), 2)];
  return time + rand;
}

/** Turns the public AgentResponse (message, blocks, sources) into display text. */
function renderAgentResponse(data) {
  const parts = [];
  const blocks = Array.isArray(data && data.blocks) ? data.blocks : [];
  for (const b of blocks) {
    if (!b || typeof b !== 'object') continue;
    if (b.type === 'markdown' && b.text) parts.push(String(b.text));
    else if (b.type === 'warning' && b.text) parts.push(`⚠ ${b.text}`);
    else if (b.type === 'table') parts.push(renderTable(b));
  }
  if (parts.length === 0 && data && data.message) parts.push(String(data.message));
  const sources = Array.isArray(data && data.sources) ? data.sources : [];
  const names = [...new Set(sources.map((s) => (s && (s.name || s.title)) || null).filter(Boolean))];
  if (names.length) parts.push(`Nguồn: ${names.join(', ')}`);
  return parts.join('\n\n').trim();
}

function renderTable(block) {
  const columns = Array.isArray(block.columns) ? block.columns : [];
  const rows = Array.isArray(block.rows) ? block.rows : [];
  if (!columns.length) return block.title ? String(block.title) : '';
  const cell = (v) => String(v === null || v === undefined ? '' : v).replace(/\|/g, '\\|').replace(/\n/g, ' ');
  const lines = [];
  if (block.title) lines.push(`**${block.title}**`);
  lines.push(`| ${columns.map((c) => cell(c.label || c.key)).join(' | ')} |`);
  lines.push(`| ${columns.map(() => '---').join(' | ')} |`);
  for (const r of rows) lines.push(`| ${columns.map((c) => cell(r && r[c.key])).join(' | ')} |`);
  return lines.join('\n');
}

function tagged(kind, message) {
  const e = new Error(message);
  e.kind = kind;
  return e;
}

module.exports = { AgentApiClient, newUlid, renderAgentResponse };
