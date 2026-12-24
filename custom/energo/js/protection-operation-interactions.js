/* Progressive enhancement: conceptual network diagrams, check scope and bounded sticky panels. */
(function () {
  'use strict';
  var root = document.querySelector('.po-content');
  if (!root) { return; }
  var networkInfo = {
    TN: ['TN · Заземлённая нейтраль', 'Параметры цепи замыкания и характеристики защитного аппарата.'],
    TT: ['TT · Заземлённая нейтраль', 'Характеристики заземляющего устройства и применяемой защиты.'],
    IT: ['IT · Изолированная нейтраль', 'Условия первого повреждения, контроль изоляции и действие защиты при последующем повреждении.']
  };
  var networkButtons = Array.from(root.querySelectorAll('[data-network]'));
  var networkCards = Array.from(root.querySelectorAll('[data-network-card]'));
  var visuals = Array.from(root.querySelectorAll('[data-network-visual]'));
  var networkName = root.querySelector('#network-name');
  var networkSummary = root.querySelector('#network-summary');
  networkButtons.forEach(function (button) {
    button.addEventListener('click', function () {
      var system = button.dataset.network;
      if (!Object.prototype.hasOwnProperty.call(networkInfo, system)) { return; }
      networkButtons.forEach(function (item) { item.setAttribute('aria-pressed', String(item.dataset.network === system)); });
      networkCards.forEach(function (card) { card.classList.toggle('po-is-active', card.dataset.networkCard === system); });
      visuals.forEach(function (diagram) {
        if (diagram.dataset.networkVisual === system) { diagram.removeAttribute('hidden'); }
        else { diagram.setAttribute('hidden', ''); }
      });
      if (networkName) { networkName.textContent = networkInfo[system][0]; }
      if (networkSummary) { networkSummary.textContent = networkInfo[system][1]; }
    });
  });
  var checks = Array.from(root.querySelectorAll('[data-check]'));
  var nodes = Array.from(root.querySelectorAll('[data-check-node]'));
  var checkName = root.querySelector('#check-name');
  var checkDescription = root.querySelector('#check-description');
  checks.forEach(function (button) {
    button.addEventListener('click', function () {
      checks.forEach(function (item) { item.setAttribute('aria-pressed', String(item === button)); });
      nodes.forEach(function (node) { node.classList.toggle('po-is-active', node.dataset.checkNode === button.dataset.group); });
      if (checkName) { checkName.textContent = button.querySelector('strong').textContent; }
      if (checkDescription) { checkDescription.textContent = button.querySelector('.po-protect-row-text').textContent; }
    });
  });
  // Only fixed action identifiers and the canonical page URL; never record form values.
  var allowed = ['protection_scope_click', 'protection_certificate_click', 'protection_related_click',
    'protection_email_click', 'protection_form_start'];
  function recordInterest(name) {
    if (!window.location || window.location.origin !== 'https://nwdelectricity.ru' ||
        window.location.pathname !== '/services/proverka-srabatyvaniya-zaschity/' ||
        window.navigator.globalPrivacyControl || window.navigator.doNotTrack === '1' ||
        allowed.indexOf(name) === -1) { return; }
    try {
      if (typeof window.ym === 'function') {
        window.ym(114341229, 'reachGoal', name, {service: 'Проверка срабатывания защиты',
          url: window.location.origin + window.location.pathname});
      }
    } catch (ignored) { /* Analytics must not interrupt interaction. */ }
    if (typeof window.CustomEvent === 'function') {
      document.dispatchEvent(new window.CustomEvent('nwd:protection-interest', {detail: name}));
    }
  }
  root.addEventListener('click', function (event) {
    var link = event.isTrusted && event.target && event.target.closest && event.target.closest('[data-protection-interest]');
    if (link) { recordInterest(link.dataset.protectionInterest); }
  }, true);
  var started = false;
  root.addEventListener('input', function (event) {
    if (!started && event.isTrusted && event.target && event.target.closest &&
        event.target.closest('[data-fn-form] [data-fn-field]')) {
      started = true;
      recordInterest('protection_form_start');
    }
  }, true);
  var header = document.querySelector('.page-header');
  var panels = Array.from(root.querySelectorAll('.po-protect-sticky, .po-form-panel'));
  function updateSticky() {
    var height = header ? header.getBoundingClientRect().height : 0;
    var top = Math.max(20, Math.ceil(height) + 20);
    root.style.setProperty('--protect-sticky-top', top + 'px');
    panels.forEach(function (panel) {
      var fits = panel.getBoundingClientRect().height + top + 20 <= window.innerHeight;
      panel.classList.toggle('po-protect-sticky-ready', window.innerWidth > 1000 && fits);
    });
  }
  window.addEventListener('resize', updateSticky);
  if (typeof window.ResizeObserver === 'function') {
    var observer = new window.ResizeObserver(updateSticky);
    panels.forEach(function (panel) { observer.observe(panel); });
    if (header) { observer.observe(header); }
  }
  if (document.fonts && document.fonts.ready) { document.fonts.ready.then(updateSticky); }
  updateSticky();
}());
