/* Progressive enhancement: site-plan points, Wenner spacing and bounded sticky panels. */
(function () {
  'use strict';
  var root = document.querySelector('.sr-content');
  if (!root) { return; }
  var points = {
    '1': ['Т-01 · Площадка будущего здания', 'Измерения в согласованных точках для получения исходных данных по будущему заземляющему устройству.'],
    '2': ['Т-02 · Участок размещения электроустановки', 'Отдельная зона обследования для расчёта заземления будущего электрооборудования.']
  };
  var pointButtons = Array.from(root.querySelectorAll('[data-point]'));
  var pointName = root.querySelector('#soil-point-name');
  var pointDescription = root.querySelector('#soil-point-description');
  pointButtons.forEach(function (button) {
    button.addEventListener('click', function () {
      var point = points[button.dataset.point];
      if (!point || !pointName || !pointDescription) { return; }
      pointButtons.forEach(function (item) { item.setAttribute('aria-pressed', String(item === button)); });
      pointName.textContent = point[0];
      pointDescription.textContent = point[1];
    });
  });
  var spacingButtons = Array.from(root.querySelectorAll('[data-spacing]'));
  var diagrams = Array.from(root.querySelectorAll('[data-method]'));
  var caption = root.querySelector('#soil-method-caption');
  spacingButtons.forEach(function (button) {
    button.addEventListener('click', function () {
      var mode = button.dataset.spacing;
      if (mode !== 'near' && mode !== 'far') { return; }
      spacingButtons.forEach(function (item) { item.setAttribute('aria-pressed', String(item === button)); });
      diagrams.forEach(function (diagram) {
        if (diagram.dataset.method === mode) { diagram.removeAttribute('hidden'); }
        else { diagram.setAttribute('hidden', ''); }
      });
      if (caption) {
        caption.textContent = mode === 'near'
          ? 'При меньшем разносе оценивается влияние более близких к поверхности слоёв грунта.'
          : 'При большем разносе учитывается влияние более глубоких слоёв грунта. Конкретную программу определяет специалист.';
      }
    });
  });
  // Only fixed event identifiers and the canonical page URL are recorded. No form values.
  var allowedInterest = ['soil_protocol_click', 'soil_certificate_click', 'soil_grounding_link_click',
    'soil_passport_link_click', 'soil_email_click', 'soil_form_start'];
  function recordInterest(name) {
    if (!window.location || window.location.origin !== 'https://nwdelectricity.ru' ||
        window.navigator.globalPrivacyControl || window.navigator.doNotTrack === '1' ||
        allowedInterest.indexOf(name) === -1) { return; }
    try {
      if (typeof window.ym === 'function') {
        window.ym(114341229, 'reachGoal', name, {service: 'Измерение удельного сопротивления грунта',
          url: window.location.origin + window.location.pathname});
      }
    } catch (ignored) { /* Analytics must not interrupt interaction. */ }
    if (typeof window.CustomEvent === 'function') {
      document.dispatchEvent(new window.CustomEvent('nwd:soil-interest', {detail: name}));
    }
  }
  root.addEventListener('click', function (event) {
    var link = event.isTrusted && event.target && event.target.closest && event.target.closest('[data-soil-interest]');
    if (link) { recordInterest(link.dataset.soilInterest); }
  }, true);
  var started = false;
  root.addEventListener('input', function (event) {
    if (!started && event.isTrusted && event.target && event.target.closest &&
        event.target.closest('[data-fn-form] [data-fn-field]')) {
      started = true;
      recordInterest('soil_form_start');
    }
  }, true);
  var header = document.querySelector('.page-header');
  var panels = Array.from(root.querySelectorAll('.sr-soil-plan, .sr-form-panel'));
  function updateSticky() {
    var height = header ? header.getBoundingClientRect().height : 0;
    var top = Math.max(20, Math.ceil(height) + 20);
    root.style.setProperty('--soil-sticky-top', top + 'px');
    panels.forEach(function (panel) {
      var fits = panel.getBoundingClientRect().height + top + 20 <= window.innerHeight;
      panel.classList.toggle('sr-soil-sticky-ready', window.innerWidth > 1000 && fits);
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
