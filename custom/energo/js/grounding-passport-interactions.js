/* Progressive enhancement: passport sections, purpose selection and bounded sticky panels. */
(function () {
  'use strict';
  var root = document.querySelector('.gp-content');
  if (!root) { return; }
  var map = root.querySelector('.gp-ground-map');
  var label = root.querySelector('#ground-label');
  var result = root.querySelector('#ground-result');
  var rows = Array.from(root.querySelectorAll('.gp-passport-row'));
  rows.forEach(function (row) {
    var button = row.querySelector('button');
    if (!button) { return; }
    button.addEventListener('click', function () {
      rows.forEach(function (item) {
        var selected = item === row;
        item.classList.toggle('gp-selected', selected);
        item.querySelector('button').setAttribute('aria-pressed', String(selected));
      });
      if (map && label && result) {
        map.dataset.active = row.dataset.zone;
        label.textContent = button.firstChild.textContent.trim();
        result.textContent = row.querySelector('td').textContent;
      }
    });
  });
  var form = root.querySelector('[data-fn-form]');
  var details = form && form.querySelector('[data-fn-field="textarea"]');
  var autoPurpose = '';
  root.querySelectorAll('[data-purpose]').forEach(function (link) {
    link.addEventListener('click', function () {
      if (!details) { return; }
      // Never replace a visitor's own description when a different task is selected.
      if (!details.value.trim() || details.value === autoPurpose) {
        autoPurpose = 'Задача: ' + link.dataset.purpose + '.';
        details.value = autoPurpose;
      }
    }, true);
  });
  var header = document.querySelector('.page-header');
  var panels = Array.from(root.querySelectorAll('.gp-ground-figure, .gp-form-panel'));
  function updateSticky() {
    var height = header ? header.getBoundingClientRect().height : 0;
    var top = Math.max(20, Math.ceil(height) + 20);
    root.style.setProperty('--ground-sticky-top', top + 'px');
    panels.forEach(function (panel) {
      var fits = panel.getBoundingClientRect().height + top + 20 <= window.innerHeight;
      panel.classList.toggle('gp-ground-sticky-ready', window.innerWidth > 1000 && fits);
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
