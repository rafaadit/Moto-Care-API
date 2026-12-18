/* Keep visited views in memory; never persist account data across sessions. */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.MotoCareViews = factory();
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
  'use strict';
  function createPageLoader({ render, show, capture = () => {}, loading, busy, error, now = Date.now, ttl = 60000, maxEntries = 24 }) {
    const entries = new Map();
    let active, pending, version = 0;
    function cancel() { version++; pending?.controller.abort(); pending = null; }
    function display(key, entry) {
      if (active?.view !== entry.view) show(entry.view);
      active = { key, view: entry.view };
    }
    function remember(key, entry) {
      entries.delete(key); entries.set(key, entry);
      while (entries.size > maxEntries) entries.delete(entries.keys().next().value);
    }
    function load(key, request, { force = false } = {}) {
      if (pending?.key === key && !force) return pending.promise;
      if (active) capture(active.view);
      cancel();
      const current = version, cached = entries.get(key);
      let retained = Boolean(cached || active?.key === key);
      if (cached) { remember(key, cached); display(key, cached); }
      else if (!retained) { active = undefined; loading(); }
      if (cached && !force && now() - cached.updatedAt < ttl) { busy(false); return Promise.resolve(true); }
      const controller = new AbortController();
      busy(true, retained);
      const promise = (async () => {
        try {
          const data = await Promise.resolve().then(() => request(controller.signal));
          if (current !== version || controller.signal.aborted) return false;
          const signature = JSON.stringify(data);
          // An unchanged response must keep the same table nodes and scroll position.
          const view = cached?.signature === signature ? cached.view : render(data);
          if (active) capture(active.view);
          const entry = { view, signature, updatedAt: now() };
          remember(key, entry); display(key, entry);
          return true;
        } catch (err) {
          if (current !== version || err.name === 'AbortError') return false;
          if (err.status === 403 || err.status === 404) { entries.delete(key); active = undefined; retained = false; }
          error(err, retained);
          return false;
        } finally {
          if (current === version) { pending = null; busy(false); }
        }
      })();
      pending = { key, controller, promise };
      return promise;
    }
    return {
      load,
      invalidate() { cancel(); entries.clear(); busy(false); },
      clear() { cancel(); entries.clear(); active = undefined; busy(false); },
    };
  }
  return { createPageLoader };
});
