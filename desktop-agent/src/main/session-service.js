'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { SeoOpsMcpClient } = require('./seoops/mcp-client');
const { syncSkills } = require('./seoops/skill-sync');
const { profileIdFor } = require('./store/conversation-store');
const { STATUS, isUsable } = require('./provider-status');
const { routingHistory, routingTrace, planRoutedTurn, productDataToolCalls, readModeOfResponse, readModePrefix, typedSummary } = require('./core/routed-turn');
const { SEO_OPS_PRODUCT } = require('./seoops/product');
const { renderAgentResponse, newUlid } = require('./seoops/agent-api-client');

/**
 * Orchestrates Desktop conversations: SEO-OPS connection, site scope, native runtime lifecycle,
 * provider sessions and local history. Electron-free so it can be tested with a mock ACP agent.
 */
class SessionService {
  constructor({ settingsStore, conversations, providers, workspaceRoot, emit, fetchImpl = globalThis.fetch, agentApi = null }) {
    this.settingsStore = settingsStore;
    this.conversations = conversations;
    this.providers = providers;
    this.workspaceRoot = workspaceRoot;
    this.emit = emit;
    this.fetch = fetchImpl;
    this.agentApi = agentApi;     // AgentApiClient for the `seo-ops-api` provider (web session), or null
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
      const a = await this.availabilityOf(p);
      const rt = this.runtimes.get(p.id);
      out.push({
        id: p.id, kind: p.kind, label: p.label, billing: p.billing,
        status: a.status, usable: isUsable(a.status), available: isUsable(a.status),
        reason: a.reason || null, version: a.version || null, installed: a.installed ?? null,
        optIn: !!a.optIn, riskAccepted: !!a.riskAccepted, warning: a.warning || null, findingId: a.findingId || null,
        running: !!(rt && rt.conn.running),
        info: rt && rt.conn.info ? rt.conn.info : null,
      });
    }
    return out;
  }

  async availabilityOf(p) {
    try {
      return await p.availability();
    } catch (err) {
      return { status: STATUS.INCOMPATIBLE, reason: err.message };
    }
  }

  provider(providerId) {
    const p = this.providers.find((x) => x.id === providerId);
    if (!p) throw tagged('unsupported', 'Provider không tồn tại.');
    return p;
  }

  /** Refuses every provider whose availability is not usable (security, policy, sign-in, install). */
  async assertUsable(p) {
    const a = await this.availabilityOf(p);
    if (!isUsable(a.status)) {
      throw tagged(a.status, a.reason || `Provider không khả dụng (${a.status}).`);
    }
    return a;
  }

  async runtime(providerId) {
    const existing = this.runtimes.get(providerId);
    if (existing && existing.conn.running) return existing.conn;
    const p = this.provider(providerId);
    if (p.kind !== 'acp') throw tagged('unsupported', 'Provider này không chạy native runtime.');
    await this.assertUsable(p);
    const detected = await p.detect();
    if (!detected.available) throw tagged('not_installed', 'Native runtime chưa được cài đặt.');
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

    const p = this.provider(provider);
    const turn = { convId: conv.id, siteId, provider, startedAt: Date.now(), firstTokenAt: null, text: '', tools: [], blocked: [], usage: null, sessionId: null };
    this.activeTurns.set(conv.id, turn);
    conv.messages.push({ role: 'user', text: prompt, at: new Date().toISOString() });
    if (conv.messages.filter((m) => m.role === 'user').length === 1) conv.title = prompt.slice(0, 60);
    this.conversations.save(conv);

    let outcome = 'completed';
    let error = null;
    try {
      outcome = p.kind === 'seo-ops-api'
        ? await this.sendViaAgentApi(p, conv, turn, prompt)
        : await this.sendViaAcp(conv, turn, prompt);
    } catch (err) {
      if (err.kind === 'cancelled' || turn.cancelRequested) {
        outcome = 'cancelled';
        this.emit({ type: 'run.cancelled', conversationId: conv.id });
      } else {
        outcome = 'failed';
        error = { kind: err.kind || 'provider_error', message: err.message };
        if (!turn.failedEmitted) this.emit({ type: 'run.failed', conversationId: conv.id, error });
      }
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
        ...(turn.execution ? { execution: turn.execution } : {}),
        ...(turn.routing ? { routing: { ...turn.routing, providerCalled: turn.providerCalled === true, seoDataToolCalls: productDataToolCalls(turn.tools, SEO_OPS_PRODUCT), context: turn.contextFit || null } } : {}),
        ...(turn.typed ? { typed: turn.typed } : {}),
        ...(turn.readMode ? { readMode: turn.readMode } : {}),
      },
    });
    this.conversations.save(fresh);
    return { outcome, error };
  }

  /** Native runtime turn over ACP (provider must be usable: installed and past its security/policy gate). */
  async sendViaAcp(conv, turn, prompt) {
    // R-1: Routing -> Implicit Skill -> Context happen here, in the application, before the provider runs.
    const p = this.provider(turn.provider);
    await this.assertUsable(p);
    const plan = await this.routeTurn(conv, turn, prompt);
    if (turn.cancelRequested) return 'cancelled';
    turn.readMode = plan.readMode || null;
    turn.contextFit = plan.context || null;
    if (plan.mode === 'local') {
      // The router answered (clarify / guidance / out of scope / web confirmation): no provider call, no quota.
      this.emit({ type: 'run.started', conversationId: conv.id });
      turn.firstTokenAt = Date.now();
      turn.text = plan.text;
      turn.providerCalled = false;
      this.emit({ type: 'message.delta', conversationId: conv.id, text: plan.text });
      this.emit({ type: 'run.completed', conversationId: conv.id, stopReason: 'answered_by_router' });
      return 'completed';
    }
    const conn = await this.runtime(turn.provider);
    const cwd = this.workspaceDir(turn.siteId, turn.provider);
    fs.mkdirSync(cwd, { recursive: true });
    await syncSkills({ discoveryUrl: this.seo.client.discoveryUrl, workspaceDir: cwd, fetchImpl: this.fetch })
      .catch((err) => this.emit({ type: 'notice', conversationId: conv.id, level: 'warning', message: `Không đồng bộ được skill package: ${err.message}` }));
    const mcpServers = [this.seo.client.mcpServerEntry(turn.siteId)];
    turn.sessionId = await this.ensureSession(conn, conv, { cwd, mcpServers });
    if (turn.cancelRequested) return 'cancelled';
    turn.providerCalled = true;
    // Read Mode (D-39): the backend's notice is shown by the application before the provider's answer,
    // so it never depends on the model repeating it.
    const prefix = readModePrefix(turn.readMode);
    if (prefix) {
      turn.text = prefix;
      this.emit({ type: 'message.delta', conversationId: conv.id, text: prefix });
    }
    const stop = await conn.prompt(turn.sessionId, plan.text);
    return stop === 'cancelled' || turn.cancelRequested ? 'cancelled' : 'completed';
  }

  /** Calls seo.intent_route once for this turn and records the routing trace. */
  async routeTurn(conv, turn, prompt) {
    const started = Date.now();
    let route = null;
    let error = null;
    try {
      route = await this.seo.client.intentRoute(turn.siteId, prompt, routingHistory(conv.messages, prompt));
    } catch (err) {
      if (err.kind === 'auth_required' || err.kind === 'permission_denied') throw err;
      error = err.kind || 'provider_error';
      this.emit({ type: 'notice', conversationId: conv.id, level: 'warning', message: 'Không định tuyến được qua SEO-OPS; provider tự dùng công cụ MCP cho lượt này.' });
    }
    turn.routing = routingTrace(route, { elapsedMs: Date.now() - started, error });
    this.emit({ type: 'routing', conversationId: conv.id, routing: turn.routing });
    return planRoutedTurn(route, prompt, { product: SEO_OPS_PRODUCT, render: renderAgentResponse });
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

  /**
   * SEO-OPS Internal Agent turn over the existing /agent-runtime web API. The server picks the model (AI Settings),
   * runs Agent Core + Business Capabilities + Structured RAG and implicit skills; this client only sends the
   * prompt for one site and shows progress from the run status endpoint (the server answers in one piece).
   */
  async sendViaAgentApi(p, conv, turn, prompt) {
    await this.assertUsable(p);
    const apiSites = await this.agentApi.sites();
    if (!apiSites.some((x) => x.siteId === turn.siteId)) {
      throw tagged('permission_denied', 'Tài khoản SEO-OPS đang đăng nhập không có quyền dùng Agent với website này.');
    }
    const controller = new AbortController();
    turn.abort = () => controller.abort();
    const runUlid = newUlid();
    turn.sessionId = runUlid;
    this.emit({ type: 'run.started', conversationId: conv.id });
    this.emit({ type: 'thinking', conversationId: conv.id });

    let polling = true;
    const poll = async () => {
      while (polling) {
        await sleep(this.agentApi.pollIntervalMs);
        if (!polling) break;
        try {
          const st = await this.agentApi.runStatus(runUlid, { signal: controller.signal });
          if (st && polling) {
            const attempt = st.current_attempt || null;
            this.emit({
              type: 'agent.status', conversationId: conv.id,
              runStatus: st.run_status || null, tier: st.tier || null,
              model: attempt ? attempt.model || null : null,
              attempts: Array.isArray(st.attempts) ? st.attempts.length : 0,
            });
          }
        } catch { /* progress is best effort */ }
      }
    };
    const poller = poll();
    let data;
    try {
      data = await this.agentApi.turn({ siteId: turn.siteId, message: prompt, threadUlid: conv.providerSessionId || null, runUlid, signal: controller.signal });
    } catch (err) {
      if (err.code === 'thread_scope_mismatch') {
        conv.providerSessionId = null;
        this.conversations.save(conv);
      }
      throw err;
    } finally {
      polling = false;
      await poller.catch(() => {});
    }
    if (turn.cancelRequested) return 'cancelled';

    if (data.thread_ulid) {
      conv.providerSessionId = String(data.thread_ulid);
      this.conversations.save(conv);
    }
    let text = renderAgentResponse(data);
    turn.typed = typedSummary(data && data.data);
    turn.readMode = readModeOfResponse(data);
    if (data.status === 'awaiting_confirmation') {
      text = `${text}\n\nThao tác này cần xác nhận. Desktop Agent không thực hiện thay đổi; hãy xác nhận trên SEO-OPS web nếu muốn.`.trim();
    }
    const execution = data.execution && typeof data.execution === 'object' ? data.execution : null;
    turn.execution = execution ? { router: execution.router || null, tools: execution.tools || null, capabilities: execution.capabilities || null } : null;
    if (execution && Array.isArray(execution.tools)) {
      for (const t of execution.tools) turn.tools.push({ title: typeof t === 'string' ? t : (t && (t.name || t.tool)) || 'tool', kind: 'seo-ops' });
    }
    turn.firstTokenAt = Date.now();
    turn.text = text;
    this.emit({ type: 'message.delta', conversationId: conv.id, text });
    this.emit({ type: 'run.completed', conversationId: conv.id, stopReason: 'end_turn' });
    return 'completed';
  }

  cancel(conversationId) {
    const turn = this.activeTurns.get(conversationId);
    if (!turn) return false;
    turn.cancelRequested = true;
    if (typeof turn.abort === 'function') { turn.abort(); return true; }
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

  /** Stops a native runtime (e.g. after the user withdraws a risk opt-in). */
  async stopRuntime(providerId) {
    const rt = this.runtimes.get(providerId);
    if (!rt) return false;
    rt.conn.stop();
    this.runtimes.delete(providerId);
    this.emit({ type: 'provider.status', provider: providerId, running: false });
    return true;
  }

  shutdown() {
    for (const [, rt] of this.runtimes) rt.conn.stop();
  }
}

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

function tagged(kind, message) {
  const e = new Error(message);
  e.kind = kind;
  return e;
}

module.exports = { SessionService };
