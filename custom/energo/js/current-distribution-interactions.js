(function () {
  'use strict';
  var root = document.querySelector('.current-distribution-content');
  if (!root) return;
  var panel = root.querySelector('.chart-panel');
  var header = document.querySelector('.page-header');
  var labels = {
    all: 'L1 и L2: близкие значения. L3: 125 А, 95 А, 80 А.',
    L1: 'L1: 101 А, 99 А, 100 А. Среднее значение — 100 А.',
    L2: 'L2: 98 А, 100 А, 102 А. Среднее значение — 100 А.',
    L3: 'L3: 125 А, 95 А, 80 А. Нагрузка распределена неравномерно.'
  };
  if (panel) {
    var controls = panel.querySelectorAll('button[data-phase]');
    var groups = panel.querySelectorAll('[data-chart-phase]');
    var status = panel.querySelector('[data-chart-status]');
    function select(phase) {
      if (!Object.prototype.hasOwnProperty.call(labels, phase)) return;
      controls.forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.phase === phase)); });
      groups.forEach(function (g) { g.classList.toggle('is-muted', phase !== 'all' && g.dataset.chartPhase !== phase); });
      if (status) status.textContent = labels[phase];
    }
    controls.forEach(function (b) { b.addEventListener('click', function () { select(b.dataset.phase); }); });
    function fitSticky() {
      var headerPosition = header ? window.getComputedStyle(header).position : '';
      var top = (header && (headerPosition === 'sticky' || headerPosition === 'fixed') ? header.getBoundingClientRect().height : 0) + 24;
      root.style.setProperty('--cd-sticky-top', top + 'px');
      // When the whole panel cannot fit, keep natural scrolling rather than
      // pinning a clipped chart. Its containing grid is the results section.
      panel.classList.toggle('can-stick', window.innerWidth > 850 && panel.offsetHeight + top + 16 <= window.innerHeight);
    }
    if (typeof ResizeObserver === 'function') {
      var observer = new ResizeObserver(fitSticky);
      [panel, header].filter(Boolean).forEach(function (el) { observer.observe(el); });
    }
    window.addEventListener('resize', fitSticky);
    window.addEventListener('load', fitSticky);
    fitSticky();
  }

  var allowed = ['utm_source','utm_medium','utm_campaign','utm_content','utm_term','yclid','gclid'];
  function privacy() { return navigator.globalPrivacyControl || navigator.doNotTrack === '1'; }
  function interest(event, position) {
    if (privacy()) return;
    var params = {source_service_id:'041',target_service_id:'007',request_topic:'current_distribution'};
    if (position) params.cta_position = position;
    try { if (typeof window.ym === 'function') window.ym(114341229, 'reachGoal', event, params); } catch (ignored) {}
    document.dispatchEvent(new CustomEvent('nwd:current-distribution-interest', {detail:{name:event,cta_position:position || ''}}));
  }
  // Reuse the native service attribution key. Never add internal UTM tags.
  if (!privacy()) {
    try {
      var query = new URLSearchParams(location.search);
      if (allowed.some(function (key) { return query.has(key); })) {
        var clean = {};
        allowed.forEach(function (key) {
          var value = query.get(key);
          if (value && value.length <= 256 && !/[\x00-\x1f\x7f]/.test(value)) clean[key] = value;
        });
        sessionStorage.setItem('nwd_service_attribution', JSON.stringify(clean));
      }
    } catch (ignored) {}
  }
  root.querySelectorAll('[data-cd-cta]').forEach(function (a) {
    a.addEventListener('click', function () {
      // Only a short-lived, tab-scoped routing hint; no personal information.
      try {
        sessionStorage.setItem('nwd_current_distribution', JSON.stringify({
          topic:'current_distribution', position:a.getAttribute('data-cd-cta'), time:Date.now()
        }));
      } catch (ignored) {}
      interest('click_related_service', a.getAttribute('data-cd-cta'));
    });
  });
  root.querySelectorAll('[data-cd-standards]').forEach(function (a) {
    a.addEventListener('click', function () { interest('click_current_standards'); });
  });
  root.querySelectorAll('details').forEach(function (d) {
    d.addEventListener('toggle', function () { if (d.open) interest('faq_open'); });
  });
}());
