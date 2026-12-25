/* Progressive enhancement: scope highlighting, native form preselection, bounded sticky panels. */
(function () {
  'use strict';
  var root = document.querySelector('.pru-content');
  if (!root) { return; }
  var buttons = Array.from(root.querySelectorAll('.scope-table button[data-zones]'));
  var zones = Array.from(root.querySelectorAll('#scheme [data-zone]'));
  var name = root.querySelector('#scheme-name');
  var description = root.querySelector('#scheme-description');
  buttons.forEach(function (button) {
    button.addEventListener('click', function () {
      var selected = button.dataset.zones.split(' ');
      buttons.forEach(function (item) {
        item.setAttribute('aria-pressed', String(item === button));
        item.closest('tr').classList.toggle('selected', item === button);
      });
      zones.forEach(function (zone) {
        zone.classList.toggle('active', selected.indexOf(zone.dataset.zone) !== -1);
      });
      if (name) { name.textContent = button.dataset.title; }
      if (description) { description.textContent = button.closest('tr').cells[1].textContent.trim(); }
    });
  });
  var form = root.querySelector('[data-fn-form]');
  var equipment = form && form.elements.namedItem('nwd_ru_equipment');
  root.querySelectorAll('[data-equip]').forEach(function (link) {
    link.addEventListener('click', function () {
      var value = link.dataset.equip;
      if (equipment && Array.prototype.some.call(equipment.options, function (option) { return option.value === value; })) {
        equipment.value = value;
      }
    });
  });
  var header = document.querySelector('.page-header');
  var panels = Array.from(root.querySelectorAll('.sticky'));
  function updateSticky() {
    var height = header ? Math.ceil(header.getBoundingClientRect().height) : 0;
    root.style.setProperty('--header', height + 'px');
    panels.forEach(function (panel) {
      // Do not trap a tall form or diagram in a viewport smaller than the panel.
      panel.classList.toggle('ready', window.innerWidth > 1000 && panel.getBoundingClientRect().height + height + 40 <= window.innerHeight);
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
