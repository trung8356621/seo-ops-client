'use strict';

const fs = require('node:fs');
const path = require('node:path');
const { spawn } = require('node:child_process');
const { AcpConnection } = require('./acp/acp-client');
const { resolveAgyBinary, readVersion, agyAcpArgs, spawnRuntime } = require('./runtime/process-manager');
const { prepareAgyEnvironment } = require('./runtime/agy-environment');
const { filteredEnv } = require('./runtime/env');

const CLIENT_INFO = { name: 'seo-ops-desktop-agent', title: 'SEO-OPS Desktop Agent', version: '0.1.0' };

/**
 * Provider registry. Only providers that are installed (or the dev mock, behind an env flag) are offered.
 * Every provider here runs a native runtime over ACP; the billing source is the user's own runtime sign-in.
 */
/** Local diagnostics: capabilities, tool-call titles and permission decisions. Never prompts, answers or keys. */
function traceTo(runtimeDir) {
  return (entry) => {
    try {
      fs.mkdirSync(runtimeDir, { recursive: true });
      fs.appendFileSync(path.join(runtimeDir, 'acp-trace.jsonl'), JSON.stringify({ at: new Date().toISOString(), ...entry }) + '\n');
    } catch { /* diagnostics only */ }
  };
}

function buildProviders({ settings, runtimeDir, devMock = process.env.DESKTOP_AGENT_DEV_MOCK === '1' }) {
  const providers = [];
  providers.push({
    id: 'google-antigravity',
    label: 'Google Antigravity (agy acp)',
    billing: 'Tài khoản Google của bạn, đăng nhập trong agy (Free/Pro/Ultra). Không dùng API trả phí.',
    async detect() {
      const binary = resolveAgyBinary(settings().agyPath);
      if (!binary) return { available: false, reason: 'agy_not_installed' };
      return { available: true, binary, version: await readVersion(binary) };
    },
    connect(detected, policy) {
      const s = settings();
      return new AcpConnection({
        clientInfo: CLIENT_INFO,
        policy,
        trace: traceTo(runtimeDir),
        spawn: () => spawnRuntime(detected.binary, agyAcpArgs({ sandbox: s.sandbox, logFile: path.join(runtimeDir, 'agy-acp.log'), environment: prepareAgyEnvironment(runtimeDir) }), { cwd: path.join(runtimeDir, 'agy-home') }),
      });
    },
  });
  if (devMock) {
    providers.push({
      id: 'mock-acp',
      label: 'Mock ACP (dev — không phải AI thật)',
      billing: 'Không có (giả lập).',
      async detect() { return { available: true, binary: process.execPath, version: 'mock' }; },
      connect(_detected, policy) {
        return new AcpConnection({
          clientInfo: CLIENT_INFO,
          policy,
          spawn: () => spawn(process.execPath, [path.join(__dirname, '..', '..', 'test', 'mock-acp-agent.js')], {
            env: { ...filteredEnv(), ELECTRON_RUN_AS_NODE: '1' },
            shell: false,
            windowsHide: true,
            stdio: ['pipe', 'pipe', 'pipe'],
          }),
        });
      },
    });
  }
  return providers;
}

module.exports = { buildProviders, CLIENT_INFO };
