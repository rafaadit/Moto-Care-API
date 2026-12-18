/* Shared transport for the dashboard. Canceled navigation never reports a connection failure. */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) module.exports = factory();
  else root.MotoCareHttp = factory();
})(typeof globalThis !== 'undefined' ? globalThis : this, function () {
  'use strict';
  function createClient({ baseUrl = '/api/v1', getToken = () => null, onUnauthorized = () => {}, timeoutMs = 20000, fetchImpl = (...args) => fetch(...args) } = {}) {
    return async function api(path, { method = 'GET', body, query, auth = true, signal } = {}) {
      const qs = new URLSearchParams();
      Object.entries(query ?? {}).forEach(([key, value]) => { if (value !== undefined && value !== '') qs.set(key, String(value)); });
      const controller = new AbortController();
      const cancel = () => controller.abort(signal.reason);
      if (signal?.aborted) { const error = new Error('Request canceled'); error.name = 'AbortError'; throw error; }
      signal?.addEventListener('abort', cancel, { once: true });
      let timedOut = false;
      const timer = setTimeout(() => { timedOut = true; controller.abort(); }, timeoutMs);
      const token = getToken();
      try {
        const res = await fetchImpl(baseUrl + path + (qs.size ? '?' + qs : ''), {
          method,
          headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(auth && token ? { Authorization: 'Bearer ' + token } : {}) },
          body: body === undefined ? undefined : JSON.stringify(body),
          signal: controller.signal,
        });
        const result = await res.json();
        if (res.status === 401 && auth) {
          if (token === getToken()) onUnauthorized();
          throw Error('Sesi berakhir. Silakan masuk kembali.');
        }
        if (!res.ok || !result?.success) {
          const error = Error(Object.values(result?.errors ?? {}).flat().join('\n') || result?.message || `Permintaan gagal (${res.status}).`);
          error.status = res.status;
          throw error;
        }
        return result.data;
      } catch (error) {
        if (signal?.aborted) { const canceled = new Error('Request canceled'); canceled.name = 'AbortError'; throw canceled; }
        if (timedOut) throw Error('Server belum merespons dalam 20 detik. Coba lagi setelah permintaan sebelumnya selesai.');
        if (error instanceof TypeError) throw Error('Tidak dapat menghubungi backend. Pastikan server berjalan.');
        if (error instanceof SyntaxError) throw Error('Respons backend tidak valid. Coba muat ulang halaman.');
        throw error;
      } finally {
        clearTimeout(timer);
        signal?.removeEventListener('abort', cancel);
      }
    };
  }
  return { createClient };
});
