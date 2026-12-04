'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { STATUS, isUsable, platformClass, securityGate } = require('../src/main/provider-status');
const { buildProviders, AGY_SECURITY } = require('../src/main/providers');
const { AgentApiClient, newUlid, renderAgentResponse } = require('../src/main/seoops/agent-api-client');
const { SessionService } = require('../src/main/session-service');
const { ConversationStore } = require('../src/main/store/conversation-store');

// ---------------------------------------------------------------------------------------------------------
// Availability model and security gate

test('only available/installed are usable; blocked and missing states are not', () => {
  assert.equal(isUsable(STATUS.AVAILABLE), true);
  assert.equal(isUsable(STATUS.INSTALLED), true);
  for (const s of [STATUS.NOT_INSTALLED, STATUS.AUTH_REQUIRED, STATUS.INCOMPATIBLE, STATUS.SECURITY_BLOCKED, STATUS.POLICY_BLOCKED]) {
    assert.equal(isUsable(s), false, s);
  }
});

test('platform classes: Windows 10 vs 11 builds, other OSes', () => {
  assert.equal(platformClass('win32', '10.0.19045'), 'win32-10');
  assert.equal(platformClass('win32', '10.0.22631'), 'win32-11-pre24h2');
  assert.equal(platformClass('win32', '10.0.26100'), 'win32-11-24h2+');
  assert.equal(platformClass('darwin', '24.0.0'), 'darwin');
});

test('Antigravity is SECURITY_BLOCKED on Windows 10 (B-18) and verified on no platform', () => {
  const win10 = securityGate(AGY_SECURITY, 'win32', '10.0.19045');
  assert.equal(win10.status, STATUS.SECURITY_BLOCKED);
  assert.match(win10.reason, /Windows 10/);
  assert.match(win10.reason, /B-18/);
  for (const [platform, release] of [['win32', '10.0.26100'], ['darwin', '24.0.0'], ['linux', '6.8.0']]) {
    assert.equal(securityGate(AGY_SECURITY, platform, release).status, STATUS.SECURITY_BLOCKED, platform);
  }
  assert.equal(securityGate({ verifiedPlatforms: ['linux'] }, 'linux', '6.8.0'), null);
});

function fakeAgy(dir) {
  const bin = path.join(dir, process.platform === 'win32' ? 'agy.cmd' : 'agy');
  fs.writeFileSync(bin, process.platform === 'win32' ? '@echo 1.5.24\r\n' : '#!/bin/sh\necho 1.5.24\n', { mode: 0o755 });
  return bin;
}

test('registry: SEO-OPS Agent first, Antigravity kept but blocked, Claude/Codex policy-blocked, no OAuth entry', async () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'reg-'));
  const agy = fakeAgy(dir);
  const agentApi = { availability: async () => ({ status: STATUS.AUTH_REQUIRED, reason: 'login' }) };
  const providers = buildProviders({ settings: () => ({ agyPath: agy, sandbox: true }), runtimeDir: dir, agentApi, devMock: false, platform: 'win32', release: '10.0.19045', env: { PATH: '' } });
  assert.deepEqual(providers.map((p) => p.id), ['seo-ops-agent', 'google-antigravity', 'anthropic-claude-code', 'openai-codex']);
  const byId = Object.fromEntries(await Promise.all(providers.map(async (p) => [p.id, await p.availability()])));
  assert.equal(byId['seo-ops-agent'].status, STATUS.AUTH_REQUIRED);
  assert.equal(byId['google-antigravity'].status, STATUS.SECURITY_BLOCKED);
  assert.equal(byId['anthropic-claude-code'].status, STATUS.POLICY_BLOCKED);
  assert.equal(byId['openai-codex'].status, STATUS.POLICY_BLOCKED);
  assert.equal(typeof providers.find((p) => p.id === 'google-antigravity').connect, 'function', 'adapter kept');
  assert.equal(providers.find((p) => p.id === 'openai-codex').connect, undefined, 'planned providers have no adapter');
});

test('Antigravity not installed reports NOT_INSTALLED before the security gate', async () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'reg-'));
  const providers = buildProviders({ settings: () => ({ agyPath: path.join(dir, 'missing-agy.exe') }), runtimeDir: dir, devMock: false, platform: 'win32', release: '10.0.19045', env: { PATH: '' } });
  const agy = providers.find((p) => p.id === 'google-antigravity');
  // resolveAgyBinary may still find a real install via PATH/LOCALAPPDATA on a dev machine; only assert the shape.
  const a = await agy.availability();
  assert.ok([STATUS.NOT_INSTALLED, STATUS.SECURITY_BLOCKED].includes(a.status));
});

// ---------------------------------------------------------------------------------------------------------
// Fake SEO-OPS /agent-runtime web API (same routes as the SEO-OPS chat widget)

function fakeAgentRuntime({ signedIn = true, sites = [5, 7], answer = null, turnDelayMs = 0 } = {}) {
  const calls = [];
  const threads = new Map();
  const json = (status, body) => ({ status, ok: status >= 200 && status < 300, type: 'basic', headers: { get: (h) => (h.toLowerCase() === 'content-type' ? 'application/json' : null) }, json: async () => body });
  const fetchImpl = async (url, init = {}) => {
    const u = new URL(url);
    const body = init.body ? JSON.parse(init.body) : null;
    calls.push({ method: init.method, path: u.pathname, body, headers: init.headers });
    if (!signedIn) return json(401, { message: 'Unauthenticated.' });
    if (u.pathname === '/agent-runtime/projects') {
      return json(200, { data: { projects: [{ type: 'global', key: 'global' }, ...sites.map((id) => ({ type: 'site', siteId: id, label: `s${id}.test`, retrieval: 'supported' }))] } });
    }
    if (u.pathname.endsWith('/status')) return json(200, { data: { run_status: 'processing', tier: 'free', current_attempt: { model: 'free-model' }, attempts: [{}] } });
    if (init.method === 'POST' && (u.pathname === '/agent-runtime/turns' || /\/agent-runtime\/threads\/[^/]+\/turns$/.test(u.pathname))) {
      if (!sites.includes(body.scope.siteId)) return json(403, { message: 'Site is invalid or inaccessible.' });
      if (turnDelayMs) {
        await new Promise((resolve, reject) => {
          const t = setTimeout(resolve, turnDelayMs);
          if (init.signal) init.signal.addEventListener('abort', () => { clearTimeout(t); const e = new Error('aborted'); e.name = 'AbortError'; reject(e); });
        });
      }
      const ulid = u.pathname === '/agent-runtime/turns' ? `TH${threads.size + 1}` : decodeURIComponent(u.pathname.split('/')[3]);
      threads.set(ulid, (threads.get(ulid) || 0) + 1);
      return json(200, { data: answer || {
        message: 'Có 12 bài viết.',
        blocks: [{ type: 'markdown', text: 'Có **12** bài viết đã xuất bản.' }, { type: 'table', title: 'Top', columns: [{ key: 'k', label: 'Keyword' }], rows: [{ k: 'túi vải' }] }],
        sources: [{ name: 'articles' }],
        thread_ulid: ulid,
        run_ulid: body.run_ulid,
        execution: { router: 'structured_rag', tools: ['articles.read'] },
      } });
    }
    return json(404, { message: 'not found' });
  };
  return { fetchImpl, calls, threads };
}

test('API client: free tier only, no paid consent, CSRF header, site scope payload, thread follow-up route', async () => {
  const fake = fakeAgentRuntime();
  const api = new AgentApiClient({ baseUrl: 'https://seo.test/', fetchImpl: fake.fetchImpl, csrfToken: async () => 'csrf-1' });
  const first = await api.turn({ siteId: 5, message: 'Bao nhiêu bài?' });
  const turnCall = fake.calls.find((c) => c.method === 'POST');
  assert.equal(turnCall.path, '/agent-runtime/turns');
  assert.equal(turnCall.body.tier, 'free');
  assert.equal('paid_consent' in turnCall.body, false);
  assert.equal('model' in turnCall.body, false);
  assert.deepEqual(turnCall.body.scope, { type: 'site', siteId: 5, siteRef: 'site:5' });
  assert.equal(turnCall.headers['X-XSRF-TOKEN'], 'csrf-1');
  assert.match(turnCall.body.run_ulid, /^[0-9A-HJKMNP-TV-Z]{26}$/);
  await api.turn({ siteId: 5, message: 'vậy còn từ khóa?', threadUlid: first.thread_ulid });
  assert.equal(fake.calls.filter((c) => c.method === 'POST')[1].path, `/agent-runtime/threads/${first.thread_ulid}/turns`);
});

test('API client: signed-out session → AUTH_REQUIRED; sites list keeps only site projects', async () => {
  const out = new AgentApiClient({ baseUrl: 'https://seo.test', fetchImpl: fakeAgentRuntime({ signedIn: false }).fetchImpl });
  assert.equal((await out.availability()).status, STATUS.AUTH_REQUIRED);
  await assert.rejects(out.turn({ siteId: 5, message: 'x' }), (e) => e.kind === 'auth_required');
  const inn = new AgentApiClient({ baseUrl: 'https://seo.test', fetchImpl: fakeAgentRuntime().fetchImpl });
  assert.deepEqual((await inn.sites()).map((s) => s.siteId), [5, 7]);
  assert.equal((await inn.availability()).status, STATUS.AVAILABLE);
});

test('renderAgentResponse: markdown, warning, table and sources', () => {
  const text = renderAgentResponse({ message: 'm', blocks: [{ type: 'markdown', text: 'A' }, { type: 'warning', text: 'W' }, { type: 'table', columns: [{ key: 'a', label: 'A|B' }], rows: [{ a: 'x' }] }], sources: [{ name: 's1' }, { name: 's1' }] });
  assert.match(text, /^A/);
  assert.match(text, /⚠ W/);
  assert.match(text, /\| A\\\|B \|/);
  assert.match(text, /Nguồn: s1$/);
  assert.equal(renderAgentResponse({ message: 'only message', blocks: [] }), 'only message');
  assert.equal(newUlid(0, Buffer.alloc(10)).length, 26);
});

// ---------------------------------------------------------------------------------------------------------
// SessionService with the SEO-OPS API provider (one chat UI, site scope, session continuity, cancel)

function seoMcpFake() {
  return async (url, init = {}) => {
    if (url.endsWith('/context')) return { ok: true, json: async () => ({ version: 'v', files: [] }) };
    const body = JSON.parse(init.body);
    const result = {
      initialize: { protocolVersion: '2025-03-26', connection: { id: 14, name: 'poc', scopes: ['seo:analysis:read'], read_only: true, site_id: 5 } },
      'tools/list': { tools: [{ name: 'seo.site_list' }] },
      'tools/call': { structuredContent: { sites: [{ site_id: 5, domain: 'a.test', status: 'active' }], connection_site_id: 5 } },
    }[body.method];
    return { status: 200, json: async () => ({ jsonrpc: '2.0', id: body.id, result }) };
  };
}

function apiService(fake, { pollIntervalMs = 5 } = {}) {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'api-svc-'));
  const settingsStore = { get: () => ({ baseUrl: 'https://seo.test', autoAllowSeoTools: true }), getKey: () => 'secret-key' };
  const agentApi = new AgentApiClient({ baseUrl: 'https://seo.test', fetchImpl: fake.fetchImpl, pollIntervalMs });
  const providers = buildProviders({ settings: () => ({ agyPath: path.join(dir, 'none') }), runtimeDir: dir, agentApi, devMock: false, platform: 'win32', release: '10.0.19045', env: { PATH: '' } });
  const events = [];
  const svc = new SessionService({ settingsStore, conversations: new ConversationStore(path.join(dir, 'h')), providers, workspaceRoot: path.join(dir, 'w'), emit: (e) => events.push(e), fetchImpl: seoMcpFake(), agentApi });
  return { svc, events };
}

test('SEO-OPS Agent provider: answer, thread reused for follow-up, execution recorded, no paid tier', async () => {
  const fake = fakeAgentRuntime();
  const { svc, events } = apiService(fake);
  await svc.connectSeoOps();
  const list = await svc.listProviders();
  assert.equal(list.find((p) => p.id === 'seo-ops-agent').usable, true);
  assert.equal(list.find((p) => p.id === 'google-antigravity').usable, false);
  const conv = svc.createConversation(5, 'seo-ops-agent');
  const r1 = await svc.send({ siteId: 5, provider: 'seo-ops-agent', conversationId: conv.id, text: 'Có bao nhiêu bài viết?' });
  assert.equal(r1.outcome, 'completed');
  const r2 = await svc.send({ siteId: 5, provider: 'seo-ops-agent', conversationId: conv.id, text: 'vậy từ khóa nào mạnh nhất?' });
  assert.equal(r2.outcome, 'completed');
  const posts = fake.calls.filter((c) => c.method === 'POST');
  assert.equal(posts[0].path, '/agent-runtime/turns');
  assert.equal(posts[1].path, '/agent-runtime/threads/TH1/turns');
  assert.ok(posts.every((c) => c.body.tier === 'free' && !('paid_consent' in c.body)));
  const saved = svc.getConversation(5, 'seo-ops-agent', conv.id);
  assert.equal(saved.providerSessionId, 'TH1');
  const last = saved.messages[saved.messages.length - 1];
  assert.match(last.text, /12/);
  assert.equal(last.metrics.execution.router, 'structured_rag');
  assert.ok(events.some((e) => e.type === 'message.delta'));
  assert.ok(!JSON.stringify(saved).includes('secret-key'));
});

test('SEO-OPS Agent provider: site outside the signed-in account or the connection scope is refused', async () => {
  const fake = fakeAgentRuntime({ sites: [7] });
  const { svc } = apiService(fake);
  await svc.connectSeoOps();
  const conv = svc.createConversation(5, 'seo-ops-agent');
  const r = await svc.send({ siteId: 5, provider: 'seo-ops-agent', conversationId: conv.id, text: 'x' });
  assert.equal(r.outcome, 'failed');
  assert.equal(r.error.kind, 'permission_denied');
  assert.equal(fake.calls.filter((c) => c.method === 'POST').length, 0, 'no turn sent');
  assert.throws(() => svc.createConversation(7, 'seo-ops-agent'), /phạm vi/);
});

test('SEO-OPS Agent provider: cancel aborts the wait and records cancelled', async () => {
  const fake = fakeAgentRuntime({ turnDelayMs: 2000 });
  const { svc, events } = apiService(fake);
  await svc.connectSeoOps();
  const conv = svc.createConversation(5, 'seo-ops-agent');
  const pending = svc.send({ siteId: 5, provider: 'seo-ops-agent', conversationId: conv.id, text: 'phân tích dài' });
  await new Promise((r) => setTimeout(r, 50));
  assert.equal(svc.cancel(conv.id), true);
  const r = await pending;
  assert.equal(r.outcome, 'cancelled');
  assert.ok(events.some((e) => e.type === 'run.cancelled'));
  assert.ok(events.some((e) => e.type === 'agent.status'), 'progress polled while waiting');
});

test('SEO-OPS Agent provider: signed out → auth_required, nothing sent', async () => {
  const fake = fakeAgentRuntime({ signedIn: false });
  const { svc } = apiService(fake);
  await svc.connectSeoOps();
  const conv = svc.createConversation(5, 'seo-ops-agent');
  const r = await svc.send({ siteId: 5, provider: 'seo-ops-agent', conversationId: conv.id, text: 'x' });
  assert.equal(r.error.kind, 'auth_required');
  assert.equal(fake.calls.filter((c) => c.method === 'POST').length, 0);
});

test('blocked native provider cannot start or send (security gate enforced in the service)', async () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'blk-'));
  const agy = fakeAgy(dir);
  const settingsStore = { get: () => ({ baseUrl: 'https://seo.test', autoAllowSeoTools: true, agyPath: agy, sandbox: true }), getKey: () => 'secret-key' };
  const providers = buildProviders({ settings: settingsStore.get, runtimeDir: dir, devMock: false, platform: 'win32', release: '10.0.19045', env: { PATH: '' } });
  const svc = new SessionService({ settingsStore, conversations: new ConversationStore(path.join(dir, 'h')), providers, workspaceRoot: path.join(dir, 'w'), emit: () => {}, fetchImpl: seoMcpFake() });
  await assert.rejects(svc.runtime('google-antigravity'), (e) => e.kind === STATUS.SECURITY_BLOCKED);
  await assert.rejects(svc.runtime('openai-codex'), (e) => e.kind === 'unsupported');
  await svc.connectSeoOps();
  const conv = svc.createConversation(5, 'google-antigravity');
  const r = await svc.send({ siteId: 5, provider: 'google-antigravity', conversationId: conv.id, text: 'x' });
  assert.equal(r.error.kind, STATUS.SECURITY_BLOCKED);
  assert.equal(svc.runtimes.size, 0, 'agy was never spawned');
});

// ---------------------------------------------------------------------------------------------------------
// Personal-test opt-in for known limitations (owner decision 2026-12-05)

const { applyRiskAcceptance } = require('../src/main/provider-status');
const { SettingsStore } = require('../src/main/store/settings-store');
const { validateSettingsPatch } = require('../src/main/store/settings-validation');

test('opt-in: only an explicit acceptance of the exact finding unblocks Antigravity; a changed finding re-blocks', async () => {
  const gate = securityGate(AGY_SECURITY, 'win32', '10.0.19045');
  assert.equal(gate.optIn, true);
  assert.equal(gate.findingId, 'agy-1.5.24-win32-10-B17-B18');
  assert.equal(applyRiskAcceptance(gate, null).status, STATUS.SECURITY_BLOCKED);
  assert.equal(applyRiskAcceptance(gate, { findingId: 'something-older' }).status, STATUS.SECURITY_BLOCKED);
  const ok = applyRiskAcceptance(gate, { findingId: gate.findingId, at: '2026-12-05T00:00:00Z' });
  assert.equal(ok.status, STATUS.INSTALLED);
  assert.equal(ok.riskAccepted, true);
  assert.match(ok.warning, /ngoài workspace/);
  assert.equal(applyRiskAcceptance(null, { findingId: 'x' }), null, 'verified platform needs no opt-in');

  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'optin-'));
  const agy = fakeAgy(dir);
  let ra = {};
  const providers = buildProviders({ settings: () => ({ agyPath: agy, riskAcceptance: ra }), runtimeDir: dir, devMock: false, platform: 'win32', release: '10.0.19045', env: { PATH: '' } });
  const p = providers.find((x) => x.id === 'google-antigravity');
  assert.equal((await p.availability()).status, STATUS.SECURITY_BLOCKED);
  ra = { 'google-antigravity': { findingId: 'agy-1.5.24-win32-10-B17-B18' } };
  const a = await p.availability();
  assert.equal(a.status, STATUS.INSTALLED);
  assert.equal(isUsable(a.status), true);
  assert.equal(a.riskAccepted, true);
});

test('opt-in cannot be set through settings:save; stored acceptance is sanitised', () => {
  assert.deepEqual(validateSettingsPatch({ riskAcceptance: { 'google-antigravity': { findingId: 'agy-1.5.24-win32-10-B17-B18' } } }), {});
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'ra-'));
  const store = new SettingsStore(dir, { isEncryptionAvailable: () => false });
  assert.deepEqual(store.get().riskAcceptance, {});
  store.update({ riskAcceptance: { 'google-antigravity': { findingId: 'f', at: '2026' }, 'Bad Id!': { findingId: 'x' }, other: 'junk' } });
  assert.deepEqual(store.get().riskAcceptance, { 'google-antigravity': { findingId: 'f', at: '2026' } });
});
