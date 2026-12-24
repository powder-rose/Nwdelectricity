/* Progressive enhancement for industrial service: equipment, zoning and bounded sticky panels. */
(function () {
  'use strict';
  var root = document.querySelector('.ind-content');
  if (!root) { return; }
  var controls = root.querySelector('.ind-equipment-controls');
  var status = root.querySelector('.ind-equipment-status');
  if (controls && status) {
    var chips = Array.from(controls.querySelectorAll('[data-filter]'));
    var rows = Array.from(root.querySelectorAll('.ind-equipment-table tbody tr'));
    function showCategory(category) {
      chips.forEach(function (chip) { chip.setAttribute('aria-pressed', String(chip.dataset.filter === category)); });
      var count = 0;
      rows.forEach(function (row) {
        row.hidden = category !== 'all' && row.dataset.category !== category;
        if (!row.hidden) { count += 1; }
      });
      status.textContent = 'Показано ' + count + ' из ' + rows.length + ' групп оборудования';
    }
    chips.forEach(function (chip) {
      chip.addEventListener('click', function () { showCategory(chip.dataset.filter); });
    });
    controls.hidden = false;
    showCategory('all');
  }

  var zones = Array.from(root.querySelectorAll('[data-zone]'));
  var details = Array.from(root.querySelectorAll('[data-zone-detail]'));
  var activeZone = details[0] && details[0].open ? details[0].dataset.zoneDetail : '';
  function highlight(zone) {
    activeZone = zone;
    zones.forEach(function (button) { button.setAttribute('aria-pressed', String(button.dataset.zone === zone)); });
  }
  zones.forEach(function (button) {
    button.addEventListener('click', function () {
      var target = details.find(function (item) { return item.dataset.zoneDetail === button.dataset.zone; });
      if (!target) { return; }
      // Preserve the sections the reader has opened; the schematic stays available as the list grows.
      target.open = true;
      highlight(button.dataset.zone);
      var bounds = target.getBoundingClientRect();
      var header = document.querySelector('.page-header');
      var top = (header ? header.getBoundingClientRect().height : 0) + 20;
      if (bounds.top < top || bounds.top > window.innerHeight - 80) {
        target.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      }
    });
  });
  details.forEach(function (item) {
    item.addEventListener('toggle', function () {
      if (item.open) { highlight(item.dataset.zoneDetail); }
      else if (activeZone === item.dataset.zoneDetail) {
        var opened = details.find(function (detail) { return detail.open; });
        highlight(opened ? opened.dataset.zoneDetail : '');
      }
    });
  });

  var header = document.querySelector('.page-header');
  var sticky = Array.from(root.querySelectorAll('.ind-facility-figure, .ind-form-panel'));
  function updateSticky() {
    var height = header ? header.getBoundingClientRect().height : 0;
    var top = Math.max(20, Math.ceil(height) + 20);
    root.style.setProperty('--ind-scroll-offset', top + 'px');
    sticky.forEach(function (panel) {
      // Fit guard prevents trapping a form or the bottom of the map on short or zoomed screens.
      var fits = panel.getBoundingClientRect().height + top + 20 <= window.innerHeight;
      panel.classList.toggle('ind-sticky-ready', window.innerWidth > 1000 && fits);
    });
  }
  window.addEventListener('resize', updateSticky);
  if (typeof window.ResizeObserver === 'function') {
    var observer = new window.ResizeObserver(updateSticky);
    sticky.forEach(function (panel) { observer.observe(panel); });
    if (header) { observer.observe(header); }
  }
  if (document.fonts && document.fonts.ready) { document.fonts.ready.then(updateSticky); }
  updateSticky();
}());
