'use strict';

const crypto = require('node:crypto');
const fs = require('node:fs');
const path = require('node:path');

/**
 * Local conversation history, isolated per SEO-OPS profile (server + connection), website and provider:
 *   <root>/<profileId>/site-<siteId>/<provider>/<conversationId>.json
 * A conversation is bound to one site and one provider; its provider session id is never reused elsewhere.
 */
class ConversationStore {
  constructor(root) { this.root = root; }

  dir(profileId, siteId, provider) {
    assertSlug(profileId); assertSlug(provider);
    if (!Number.isInteger(siteId) || siteId <= 0) throw new Error('invalid site id');
    return path.join(this.root, profileId, `site-${siteId}`, provider);
  }

  list(profileId, siteId, provider) {
    const dir = this.dir(profileId, siteId, provider);
    if (!fs.existsSync(dir)) return [];
    return fs.readdirSync(dir).filter((f) => f.endsWith('.json'))
      .map((f) => this.readFile(path.join(dir, f)))
      .filter(Boolean)
      .map(({ id, title, updatedAt, messages }) => ({ id, title, updatedAt, messageCount: messages.length }))
      .sort((a, b) => String(b.updatedAt).localeCompare(String(a.updatedAt)));
  }

  create(profileId, siteId, provider) {
    const conv = {
      id: crypto.randomUUID(),
      profileId, siteId, provider,
      providerSessionId: null,
      title: 'Hội thoại mới',
      createdAt: new Date().toISOString(),
      updatedAt: new Date().toISOString(),
      messages: [],
    };
    this.save(conv);
    return conv;
  }

  get(profileId, siteId, provider, id) {
    assertSlug(id);
    const conv = this.readFile(path.join(this.dir(profileId, siteId, provider), `${id}.json`));
    if (!conv || conv.profileId !== profileId || conv.siteId !== siteId || conv.provider !== provider) return null;
    return conv;
  }

  save(conv) {
    const dir = this.dir(conv.profileId, conv.siteId, conv.provider);
    fs.mkdirSync(dir, { recursive: true });
    conv.updatedAt = new Date().toISOString();
    const file = path.join(dir, `${conv.id}.json`);
    fs.writeFileSync(file + '.tmp', JSON.stringify(conv, null, 2));
    fs.renameSync(file + '.tmp', file);
  }

  remove(profileId, siteId, provider, id) {
    assertSlug(id);
    const file = path.join(this.dir(profileId, siteId, provider), `${id}.json`);
    if (fs.existsSync(file)) fs.unlinkSync(file);
  }

  readFile(file) {
    try { return JSON.parse(fs.readFileSync(file, 'utf8')); } catch { return null; }
  }
}

function assertSlug(value) {
  if (typeof value !== 'string' || !/^[A-Za-z0-9_-]{1,64}$/.test(value)) throw new Error('invalid identifier');
}

/** Profile id: hash of server origin + connection id + account owner (no key material). */
function profileIdFor(baseUrl, connection) {
  const basis = `${baseUrl}|${connection && connection.id}|${connection && connection.account_owner_id}`;
  return crypto.createHash('sha256').update(basis).digest('hex').slice(0, 16);
}

module.exports = { ConversationStore, profileIdFor };
