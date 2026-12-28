/* Approved cable cross-section, bounded sticky panels, and privacy-aware interest events. */
(function () {
  'use strict';
  var root = document.querySelector('.bpi-content');
  if (!root) { return; }
  var header = document.querySelector('.page-header');
  var jump = root.querySelector('.jump');
  var panels = Array.from(root.querySelectorAll('.stick'));
  function updateSticky() {
    var headerHeight = header ? Math.ceil(header.getBoundingClientRect().height) : 0;
    
    var top = headerHeight + 20;
    var available = Math.max(220, window.innerHeight - top - 16);
    root.style.setProperty('--header', headerHeight + 'px');
    root.style.setProperty('--bpi-sticky-top', top + 'px');
    root.style.setProperty('--bpi-available', available + 'px');
    panels.forEach(function (panel) {
      // The form and drawing keep all controls accessible in their bounded, scrollable panels
      // on short desktops. Other headings/callouts fall back to natural document flow.
      var bounded = panel.classList.contains('form-sticky') || panel.classList.contains('diagram-sticky');
      panel.classList.toggle('too-tall', !bounded && panel.getBoundingClientRect().height > available);
    });
  }
  window.addEventListener('resize', updateSticky);
  if (typeof window.ResizeObserver === 'function') {
    var observer = new window.ResizeObserver(updateSticky);
    if (header) { observer.observe(header); }
    
  }
  if (document.fonts && document.fonts.ready) { document.fonts.ready.then(updateSticky); }
  updateSticky();

  function selectLayer(panel, key) {
    var buttons = Array.from(panel.querySelectorAll('.legend-btn[data-layer]'));
    var button = buttons.find(function (item) { return item.dataset.layer === key; });
    if (!button) { return; }
    panel.querySelectorAll('[data-layer]').forEach(function (item) {
      var selected = item.dataset.layer === key;
      item.classList.toggle('active', selected);
      if (item.tagName.toLowerCase() === 'button') { item.setAttribute('aria-pressed', String(selected)); }
    });
    panel.querySelector('.layer-description strong').textContent = button.dataset.title;
    panel.querySelector('.layer-description span').textContent = button.dataset.desc;
    updateSticky();
  }

  var dialog = root.querySelector('#diagram-dialog');
  var original = root.querySelector('#cable-panel');
  var zoomTrigger = null;
  root.addEventListener('click', function (event) {
    if (!event.target || !event.target.closest) { return; }
    var layer = event.target.closest('[data-layer]');
    if (layer) {
      var panel = layer.closest('.cable-panel');
      if (panel) { selectLayer(panel, layer.dataset.layer); }
    }
    var opener = event.target.closest('[data-open="diagram-dialog"]');
    if (opener && dialog && original && typeof dialog.showModal === 'function') {
      var clone = original.cloneNode(true);
      clone.removeAttribute('id');
      // SVG pattern/gradient definitions must not collide with the original panel.
      Array.from(clone.querySelectorAll('[id]')).forEach(function (el) {
        var old = el.id;
        el.id = 'bpi-zoom-' + old;
        clone.querySelectorAll('*').forEach(function (node) {
          Array.from(node.attributes).forEach(function (attr) {
            var reference = 'url(#' + old + ')';
            if (attr.value.indexOf(reference) !== -1) {
              node.setAttribute(attr.name, attr.value.split(reference).join('url(#' + el.id + ')'));
            }
          });
        });
      });
      var large = dialog.querySelector('#diagram-body');
      large.textContent = '';
      large.appendChild(clone);
      zoomTrigger = opener;
      if (!dialog.open) { dialog.showModal(); }
      dialog.querySelector('.close').focus();
    }
    if (event.target.closest('.close') && dialog && dialog.open) { dialog.close(); }
    if (event.target === dialog) {
      var rect = dialog.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) { dialog.close(); }
    }
  });
  if (dialog) {
    dialog.addEventListener('close', function () { if (zoomTrigger) { zoomTrigger.focus(); } });
  }
  if (jump) {
    var anchors = Array.from(jump.querySelectorAll('a[href^="#"]'));
    anchors.forEach(function (link) {
      // The shared service handler already manages the scope link.
      if (link.getAttribute('href') === '#sostav-ispytaniy') { return; }
      link.addEventListener('click', function (event) {
        var target = document.getElementById(link.getAttribute('href').slice(1));
        if (!target) { return; }
        event.preventDefault();
        event.stopPropagation();
        target.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
      }, true);
    });
    var pending = false;
    window.addEventListener('scroll', function () {
      if (pending) { return; }
      pending = true;
      window.requestAnimationFrame(function () {
        var current = -1;
        var top = (header ? header.getBoundingClientRect().height : 0) + 40;
        anchors.forEach(function (link, index) {
          var section = document.getElementById(link.getAttribute('href').slice(1));
          if (section && section.getBoundingClientRect().top <= top) { current = index; }
        });
        anchors.forEach(function (link, index) { link.classList.toggle('active', index === current); });
        pending = false;
      });
    }, { passive: true });
  }
  function interest(name, yandex) {
    if (navigator.globalPrivacyControl || navigator.doNotTrack === '1') { return; }
    if (yandex && typeof window.ym === 'function') {
      window.ym(114341229, 'reachGoal', name, { service_id: '030', url: location.origin + location.pathname });
    }
    document.dispatchEvent(new CustomEvent('nwd:paper-insulated-cable-interest', { detail: name }));
  }
  // Capture before the common anchor handler stops propagation. Shared service-page.js sends
  // Yandex calculate/scope/phone goals and accepted leads; GA4 accepted lead is the shared event.
  document.addEventListener('click', function (event) {
    if (!event.isTrusted || !event.target || !event.target.closest) { return; }
    var target = event.target;
    if (target.closest('.bpi-content [data-fn-price]')) { interest('click_calculate', false); }
    else if (target.closest('.bpi-content a[href="#sostav-ispytaniy"]')) { interest('click_test_scope', false); }
    else if (target.closest('.bpi-content [data-bpi-certificate]')) { interest('click_certificate', true); }
    else if (target.closest('a[href^="tel:"]')) { interest('click_phone', false); }
    else if (target.closest('a[href^="mailto:"]')) { interest('click_email', true); }
    else {
      var summary = target.closest('.bpi-content .faq-list summary');
      if (summary && !summary.parentElement.open) { interest('faq_open', true); }
    }
  }, true);
  var started = false;
  var form = root.querySelector('[data-fn-form]');
  if (form) {
    form.addEventListener('input', function (event) {
      if (!started && event.isTrusted) { started = true; interest('form_start', true); }
    });
  }
}());
