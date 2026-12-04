'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { SeoOpsMcpClient } = require('./seoops/mcp-client');
const { syncSkills } = require('./seoops/skill-sync');
const { profileIdFor } = require('./store/conversation-store');

/**
 * Orchestrates Desktop conversations: SEO-OPS connection, site scope, native runtime lifecycle,
 * provider sessions and local history. Electron-free so it can be tested with a mock ACP agent.
 */
class SessionService {
  constructor({ settingsStore, conversations, providers, workspaceRoot, emit, fetchImpl = globalThis.fetch }) {
    this.settingsStore = settingsStore;
    this.conversations = conversations;
    this.providers = providers;
    this.workspaceRoot = workspaceRoot;
    this.emit = emit;
    this.fetch = fetchImpl;
    this.seo = null;              // { client, profileId, connection, sites }
    this.runtimes = new Map();    // providerId -> { conn, detected }
    this.sessionToConv = new Map();
    this.activeTurns = new Map(); // conversationId -> turn state
  }

  // --- SEO-OPS ---------------------------------------------------------------------------------------

  async connectSeoOps() {
    const s = this.settingsStore.get();
    const key = this.settingsStore.getKey();
    if (!key) throw tagged('auth_required', 'Chưa cấu hình connection key SEO-OPS.');
    const client = new SeoOpsMcpClient({ baseUrl: s.baseUrl, apiKey: key, fetchImpl: this.fetch });
    const { connection, protocolVersion } = await client.connect();
    if (connection.read_only === false) {
      throw tagged('permission_denied', 'Connection key có quyền ghi. Desktop Agent POC chỉ nhận key read-only (seo:analysis:read).');
    }
    const tools = await client.listTools();
    if (!tools.includes('seo.site_list')) throw tagged('permission_denied', 'Connection key thiếu scope seo:analysis:read.');
    const { sites, connectionSiteId } = await client.listSites();
    const profileId = profileIdFor(client.baseUrl, connection);
    this.seo = { client, profileId, connection, sites, tools, protocolVersion };
    return this.seoView();
  }

  seoView() {
    if (!this.seo) return { connected: false };
    const c = this.seo.connection;
    return {
      connected: true,
      profileId: this.seo.profileId,
      connection: { id: c.id, name: c.name, scopes: c.scopes, readOnly: c.read_only, siteId: c.site_id },
      tools: this.seo.tools,
      sites: this.seo.sites.map((x) => ({ siteId: x.site_id, domain: x.domain, status: x.status })),
      protocolVersion: this.seo.protocolVersion,
    };
  }

  assertSite(siteId) {
    if (!this.seo) throw tagged('offline', 'Chưa kết nối SEO-OPS.');
    if (!this.seo.sites.some((x) => x.site_id === siteId)) throw tagged('permission_denied', 'Website không thuộc phạm vi connection key.');
  }

  // --- Providers -------------------------------------------------------------------------------------

  async listProviders() {
    const out = [];
    for (const p of this.providers) {
      const d = await p.detect();
      const rt = this.runtimes.get(p.id);
      out.push({
        id: p.id, label: p.label, billing: p.billing,
        available: d.available, reason: d.reason || null, version: d.version || null,
        running: !!(rt && rt.conn.running),
        info: rt && rt.conn.info ? rt.conn.info : null,
      });
    }
    return out;
  }

  async runtime(providerId) {
    const existing = this.runtimes.get(providerId);
    if (existing && existing.conn.running) return existing.conn;
    const p = this.providers.find((x) => x.id === providerId);
    if (!p) throw tagged('unsupported', 'Provider không tồn tại.');
    const detected = await p.detect();
    if (!detected.available) throw tagged('unavailable', 'Native runtime chưa được cài đặt.');
    const conn = p.connect(detected, () => ({ autoAllowSeoTools: this.settingsStore.get().autoAllowSeoTools }));
    conn.on('session-event', (sessionId, event) => this.onSessionEvent(sessionId, event));
    conn.on('exit', () => {
      for (const [sid, convId] of this.sessionToConv) if (convId.provider === providerId) this.sessionToConv.delete(sid);
      this.emit({ type: 'provider.status', provider: providerId, running: false });
    });
    this.runtimes.set(providerId, { conn, detected });
    const info = await conn.start();
    this.emit({ type: 'provider.status', provider: providerId, running: true, info });
    return conn;
  }

  // --- Conversations ---------------------------------------------------------------------------------

  listConversations(siteId, provider) {
    this.assertSite(siteId);
    return this.conversations.list(this.seo.profileId, siteId, provider);
  }

  createConversation(siteId, provider) {
    this.assertSite(siteId);
    return this.conversations.create(this.seo.profileId, siteId, provider);
  }

  getConversation(siteId, provider, id) {
    this.assertSite(siteId);
    return this.conversations.get(this.seo.profileId, siteId, provider, id);
  }

  deleteConversation(siteId, provider, id) {
    this.assertSite(siteId);
    this.conversations.remove(this.seo.profileId, siteId, provider, id);
  }

  workspaceDir(siteId, provider) {
    return path.join(this.workspaceRoot, this.seo.profileId, `site-${siteId}`, provider);
  }

  /** Sends one user-typed prompt. Each turn starts here; nothing runs in the background. */
  async send({ siteId, provider, conversationId, text }) {
    this.assertSite(siteId);
    const prompt = String(text || '').trim();
    if (prompt === '' || prompt.length > 8000) throw tagged('unsupported', 'Prompt rỗng hoặc quá dài (tối đa 8000 ký tự).');
    const conv = this.conversations.get(this.seo.profileId, siteId, provider, conversationId);
    if (!conv) throw tagged('unsupported', 'Hội thoại không tồn tại trong phạm vi này.');
    if (this.activeTurns.has(conv.id)) throw tagged('busy', 'Hội thoại đang chạy.');

    const turn = { convId: conv.id, siteId, provider, startedAt: Date.now(), firstTokenAt: null, text: '', tools: [], blocked: [], usage: null, sessionId: null };
    this.activeTurns.set(conv.id, turn);
    conv.messages.push({ role: 'user', text: prompt, at: new Date().toISOString() });
    if (conv.messages.filter((m) => m.role === 'user').length === 1) conv.title = prompt.slice(0, 60);
    this.conversations.save(conv);

    let outcome = 'completed';
    let error = null;
    try {
      const conn = await this.runtime(provider);
      const cwd = this.workspaceDir(siteId, provider);
      fs.mkdirSync(cwd, { recursive: true });
      await syncSkills({ discoveryUrl: this.seo.client.discoveryUrl, workspaceDir: cwd, fetchImpl: this.fetch })
        .catch((err) => this.emit({ type: 'notice', conversationId: conv.id, level: 'warning', message: `Không đồng bộ được skill package: ${err.message}` }));
      const mcpServers = [this.seo.client.mcpServerEntry(siteId)];
      turn.sessionId = await this.ensureSession(conn, conv, { cwd, mcpServers });
      if (turn.cancelRequested) {
        outcome = 'cancelled';
      } else {
        const stop = await conn.prompt(turn.sessionId, prompt);
        outcome = stop === 'cancelled' || turn.cancelRequested ? 'cancelled' : 'completed';
      }
    } catch (err) {
      outcome = 'failed';
      error = { kind: err.kind || 'provider_error', message: err.message };
      if (!turn.failedEmitted) this.emit({ type: 'run.failed', conversationId: conv.id, error });
    } finally {
      this.activeTurns.delete(conv.id);
    }

    const endedAt = Date.now();
    const fresh = this.conversations.get(this.seo.profileId, siteId, provider, conv.id) || conv;
    fresh.providerSessionId = conv.providerSessionId;
    fresh.messages.push({
      role: 'assistant',
      text: turn.text,
      outcome,
      error,
      at: new Date(endedAt).toISOString(),
      metrics: {
        ttftMs: turn.firstTokenAt ? turn.firstTokenAt - turn.startedAt : null,
        totalMs: endedAt - turn.startedAt,
        toolCalls: turn.tools.length,
        tools: turn.tools,
        blocked: turn.blocked,
        usage: turn.usage,
      },
    });
    this.conversations.save(fresh);
    return { outcome, error };
  }

  async ensureSession(conn, conv, { cwd, mcpServers }) {
    if (conv.providerSessionId) {
      try {
        await conn.openSession({ sessionId: conv.providerSessionId, cwd, mcpServers });
        this.sessionToConv.set(conv.providerSessionId, { convId: conv.id, provider: conv.provider });
        return conv.providerSessionId;
      } catch (err) {
        if (err.kind === 'auth_required' || err.kind === 'offline') throw err;
        this.emit({ type: 'notice', conversationId: conv.id, level: 'warning', message: 'Không mở lại được phiên cũ của runtime; bắt đầu phiên mới (lịch sử local vẫn giữ).' });
      }
    }
    const sessionId = await conn.newSession({ cwd, mcpServers });
    conv.providerSessionId = sessionId;
    this.conversations.save(conv);
    this.sessionToConv.set(sessionId, { convId: conv.id, provider: conv.provider });
    return sessionId;
  }

  cancel(conversationId) {
    const turn = this.activeTurns.get(conversationId);
    if (!turn) return false;
    turn.cancelRequested = true;
    const rt = this.runtimes.get(turn.provider);
    if (rt && turn.sessionId) rt.conn.cancel(turn.sessionId);
    return true;
  }

  resolvePermission(provider, requestKey, allow) {
    const rt = this.runtimes.get(provider);
    return rt ? rt.conn.resolvePermission(requestKey, allow === true) : false;
  }

  onSessionEvent(sessionId, event) {
    const ref = this.sessionToConv.get(sessionId);
    if (!ref) return;
    const turn = this.activeTurns.get(ref.convId);
    if (turn) {
      if (event.type === 'message.delta') {
        if (turn.firstTokenAt === null) turn.firstTokenAt = Date.now();
        turn.text += event.text;
      } else if (event.type === 'tool.started') {
        turn.tools.push({ title: event.title, kind: event.kind });
      } else if (event.type === 'tool.blocked') {
        turn.blocked.push({ title: event.title, by: event.by });
      } else if (event.type === 'usage.updated') {
        turn.usage = { used: event.used, size: event.size, cost: event.cost };
      } else if (event.type === 'run.failed') {
        turn.failedEmitted = true;
      }
    }
    this.emit({ ...event, conversationId: ref.convId });
  }

  shutdown() {
    for (const [, rt] of this.runtimes) rt.conn.stop();
  }
}

function tagged(kind, message) {
  const e = new Error(message);
  e.kind = kind;
  return e;
}

module.exports = { SessionService };
