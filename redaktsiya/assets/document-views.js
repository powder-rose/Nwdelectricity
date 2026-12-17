(function () {
  'use strict';
  const selector = '[data-document-view-count]';
  const linkSelector = 'a[data-library-document], a[data-document-view-link]';
  const endpoint = '/redaktsiya/document-views.php';
  const counts = new Map();
  const numberFormat = new Intl.NumberFormat('ru-RU');
  function pair(node) {
    const owner = node.closest('[data-document-view-owner]');
    const article = node.dataset.documentViewArticle || (owner && owner.dataset.documentViewOwner);
    const document = node.dataset.documentViewId;
    if (!/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/.test(article || '') || !/^[a-f0-9]{32}$/.test(document || '')) return null;
    return { article, document };
  }
  function key(item) { return item.article + ':' + item.document; }
  function paint() {
    document.querySelectorAll(selector).forEach(function (node) {
      const item = pair(node);
      if (!item || !counts.has(key(item))) return;
      const number = node.querySelector('[data-document-view-number]');
      if (!number) return;
      const value = numberFormat.format(counts.get(key(item)));
      if (number.textContent !== value) number.textContent = value;
      node.title = 'Просмотры: ' + value;
      node.setAttribute('aria-label', node.title);
      node.hidden = false;
    });
  }
  function remember(id, value) {
    if (Number.isSafeInteger(value) && value >= 0) counts.set(id, Math.max(counts.get(id) || 0, value));
  }
  async function request(body) {
    const response = await fetch(endpoint, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
      headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), keepalive: body.action === 'open' });
    if (response.status === 204) return null;
    if (!response.ok) throw new Error('Document views unavailable');
    return response.json();
  }
  async function refresh() {
    const unique = new Map();
    document.querySelectorAll(selector).forEach(function (node) {
      const item = pair(node);
      if (item) unique.set(key(item), item);
    });
    const items = Array.from(unique.values());
    paint();
    for (let i = 0; i < items.length; i += 50) {
      try {
        const batch = items.slice(i, i + 50);
        const result = await request({ action: 'counts', documents: batch });
        if (result && result.counts) batch.forEach(function (item) { remember(key(item), result.counts[key(item)]); });
        paint();
      } catch (_) { /* Unavailable statistics never affect reading or searching. */ }
    }
  }
  function eventId() {
    if (!window.crypto || !window.crypto.getRandomValues) return null;
    return Array.from(window.crypto.getRandomValues(new Uint8Array(16)), function (byte) {
      return byte.toString(16).padStart(2, '0');
    }).join('');
  }
  // A random same-origin browser identifier survives reloads and other tabs.
  // If durable storage is unavailable, skip counting rather than issuing a new
  // ID on every page load. Counts remain visible and content still opens.
  const viewerStorageKey = 'nwd.document-viewer.v1';
  function validViewer(value) { return /^[a-f0-9]{32}$/.test(value || ''); }
  function storedViewer() {
    try {
      const storage = window.localStorage;
      let id = storage.getItem(viewerStorageKey);
      if (!validViewer(id)) {
        id = eventId();
        if (!id) return null;
        storage.setItem(viewerStorageKey, id);
        id = storage.getItem(viewerStorageKey);
      }
      return validViewer(id) ? id : null;
    } catch (_) { return null; }
  }
  function countingAllowed() {
    const nav = window.navigator;
    return !(nav && (nav.doNotTrack === '1' || nav.globalPrivacyControl === true));
  }
  async function viewerId() {
    const nav = window.navigator;
    if (!countingAllowed()) return null;
    // Serialize first-time token creation across tabs when Web Locks is available.
    if (nav && nav.locks && typeof nav.locks.request === 'function') {
      try { return await nav.locks.request(viewerStorageKey, storedViewer); }
      catch (_) { /* Retry with normal persistent storage. */ }
    }
    return storedViewer();
  }
  async function recordOpen(item, viewer) {
    const id = eventId();
    if (!id || !viewer) return;
    const payload = { action: 'open', article: item.article, document: item.document, event: id, viewer: viewer };
    try {
      const result = await request(payload);
      if (result) { remember(key(item), result.count); paint(); }
    } catch (_) { /* No optimistic or invented increase. */ }
  }
  function recordDocumentLinkOpen(event, link) {
    if (event.defaultPrevented || event.altKey || !countingAllowed()) return;
    // Related links have their own target identity and no visible counter.
    // Never fall back to the source article's owner for a recommendation.
    const related = link.hasAttribute('data-document-view-link');
    const marker = related ? link : link.querySelector(selector);
    if (!marker || (related && !marker.dataset.documentViewArticle)) return;
    const item = pair(marker);
    if (!item) return;
    // A document link navigates immediately. Do not await a Web Lock or a
    // response before sending: start the keepalive fetch during the click.
    // The same persistent viewer is used in the destination article.
    recordOpen(item, storedViewer());
  }
  document.addEventListener('click', function (event) {
    if (!event.isTrusted || event.defaultPrevented || !(event.target instanceof Element)) return;
    const link = event.target.closest(linkSelector);
    if (link) {
      if (event.button === 0) recordDocumentLinkOpen(event, link);
      return;
    }
    const summary = event.target.closest('.nwd-document__details > summary');
    if (!summary || summary.parentElement.open) return;
    const marker = summary.querySelector(selector);
    const item = marker && pair(marker);
    if (!item) return;
    // Wait until native details activation has happened. Script/hash-driven auto-open and closing do not emit this click.
    setTimeout(async function () {
      if (event.defaultPrevented || !summary.parentElement.open) return;
      await recordOpen(item, await viewerId());
    }, 0);
  });
  document.addEventListener('auxclick', function (event) {
    // A middle click opens a document in another tab; right clicks do not.
    if (!event.isTrusted || event.button !== 1 || !(event.target instanceof Element)) return;
    const link = event.target.closest(linkSelector);
    if (link) recordDocumentLinkOpen(event, link);
  });
  const results = document.getElementById('nwd-library-results');
  if (results && typeof MutationObserver !== 'undefined') {
    new MutationObserver(function (mutations) {
      if (mutations.some(function (change) {
        return Array.from(change.addedNodes).some(function (node) {
          return node.nodeType === 1 && (node.matches(selector) || node.querySelector(selector));
        });
      })) refresh();
    }).observe(results, { childList: true, subtree: true });
  }
  window.addEventListener('pageshow', function (event) { if (event.persisted) refresh(); });
  refresh();
})();
