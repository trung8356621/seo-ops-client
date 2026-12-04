'use strict';

const path = require('node:path');
const { app, BrowserWindow, ipcMain, safeStorage, session, shell } = require('electron');
const { SettingsStore } = require('./store/settings-store');
const { validateSettingsPatch } = require('./store/settings-validation');
const { ConversationStore } = require('./store/conversation-store');
const { SessionService } = require('./session-service');
const { buildProviders } = require('./providers');
const { AgentApiClient } = require('./seoops/agent-api-client');
const webSession = require('./seoops/web-session');

const RENDERER_INDEX = path.join(__dirname, '..', '..', 'dist', 'renderer', 'index.html');
let win = null;
let service = null;

// Test/dev only: isolated profile directory (used by the Electron smoke test).
if (process.env.DESKTOP_AGENT_USER_DATA) app.setPath('userData', process.env.DESKTOP_AGENT_USER_DATA);

function createWindow() {
  win = new BrowserWindow({
    width: 1280,
    height: 860,
    title: 'SEO-OPS Desktop Agent',
    webPreferences: {
      preload: path.join(__dirname, 'preload.js'),
      contextIsolation: true,
      sandbox: true,
      nodeIntegration: false,
      webSecurity: true,
      spellcheck: false,
    },
  });
  win.webContents.on('will-navigate', (e) => e.preventDefault());
  win.webContents.setWindowOpenHandler(() => ({ action: 'deny' }));
  win.loadFile(RENDERER_INDEX);
}

function isTrustedSender(event) {
  const url = event.senderFrame && event.senderFrame.url;
  return typeof url === 'string' && url.startsWith('file://') && win && event.sender === win.webContents;
}

/** Allowlisted IPC: each channel validates its arguments; anything else is rejected. */
function handle(channel, fn) {
  ipcMain.handle(channel, async (event, ...args) => {
    if (!isTrustedSender(event)) throw new Error('untrusted sender');
    try {
      return { ok: true, data: await fn(...args) };
    } catch (err) {
      const error = { kind: err.kind || 'provider_error', message: err.message };
      if (err.fields && typeof err.fields === 'object') error.fields = err.fields;
      return { ok: false, error };
    }
  });
}

const int = (v) => { const n = Number(v); if (!Number.isInteger(n) || n <= 0) throw new Error('invalid id'); return n; };
const str = (v, max = 200) => { if (typeof v !== 'string' || v.length > max) throw new Error('invalid string'); return v; };

app.whenReady().then(() => {
  session.defaultSession.setPermissionRequestHandler((_wc, _perm, cb) => cb(false));
  const userData = app.getPath('userData');
  const settingsStore = new SettingsStore(userData, safeStorage);
  const baseUrl = () => settingsStore.get().baseUrl;
  const agentApi = new AgentApiClient({ baseUrl, fetchImpl: webSession.sessionFetch, csrfToken: webSession.csrfTokenFor(baseUrl) });
  service = new SessionService({
    agentApi,
    settingsStore,
    conversations: new ConversationStore(path.join(userData, 'history')),
    providers: buildProviders({ settings: () => settingsStore.get(), runtimeDir: path.join(userData, 'runtime'), agentApi }),
    workspaceRoot: path.join(userData, 'workspaces'),
    emit: (event) => { if (win && !win.isDestroyed()) win.webContents.send('agent:event', event); },
  });

  handle('settings:get', () => settingsStore.publicView());
  handle('settings:save', (patch) => {
    const valid = validateSettingsPatch(patch); // throws per-field errors; never echoes the key
    if (valid.key) settingsStore.setKey(valid.key);
    const { key: _omit, ...rest } = valid;
    settingsStore.update(rest);
    return settingsStore.publicView();
  });
  handle('seoops:connect', () => service.connectSeoOps());
  handle('seoops:state', () => service.seoView());
  handle('providers:list', () => service.listProviders());
  handle('providers:start', (provider) => service.runtime(str(provider, 64)).then((c) => c.info));
  handle('conv:list', (siteId, provider) => service.listConversations(int(siteId), str(provider, 64)));
  handle('conv:create', (siteId, provider) => service.createConversation(int(siteId), str(provider, 64)));
  handle('conv:get', (siteId, provider, id) => service.getConversation(int(siteId), str(provider, 64), str(id, 64)));
  handle('conv:delete', (siteId, provider, id) => service.deleteConversation(int(siteId), str(provider, 64), str(id, 64)));
  handle('chat:send', (req) => service.send({
    siteId: int(req && req.siteId), provider: str(req && req.provider, 64), conversationId: str(req && req.conversationId, 64), text: str(req && req.text, 8000),
  }));
  handle('chat:cancel', (conversationId) => service.cancel(str(conversationId, 64)));
  handle('perm:resolve', (provider, requestKey, allow) => service.resolvePermission(str(provider, 64), str(requestKey, 64), allow === true));
  handle('seoapi:login', async () => {
    const signedIn = await webSession.login({
      baseUrl: baseUrl(),
      parent: win,
      isSignedIn: async () => (await agentApi.availability()).status === 'available',
    });
    return { signedIn };
  });
  handle('seoapi:logout', async () => { await webSession.logout(baseUrl()); return { signedIn: false }; });
  handle('open:seoops', (relPath) => {
    const base = new URL(settingsStore.get().baseUrl);
    const target = new URL(str(relPath, 500), base);
    if (target.origin !== base.origin) throw new Error('only SEO-OPS pages can be opened');
    return shell.openExternal(target.toString());
  });

  createWindow();
});

app.on('window-all-closed', () => {
  if (service) service.shutdown();
  app.quit();
});
