/* Interactive inspection scheme, document preview and bounded sticky panels. */
(function () {
  'use strict';
  var root = document.querySelector('.gl-content');
  if (!root) { return; }
  var buttons = Array.from(root.querySelectorAll('.stage-button[data-stage]'));
  var rows = Array.from(root.querySelectorAll('.stage-row[data-stage-row]'));
  var zones = Array.from(root.querySelectorAll('.ground-scheme .zone[data-zone]'));
  var caption = root.querySelector('#stage-caption');
  var description = root.querySelector('#stage-desc');
  buttons.forEach(function (button) {
    button.addEventListener('click', function () {
      var key = button.dataset.stage;
      buttons.forEach(function (item) { item.setAttribute('aria-pressed', String(item === button)); });
      rows.forEach(function (row) { row.classList.toggle('selected', row.dataset.stageRow === key); });
      zones.forEach(function (zone) { zone.classList.toggle('active', zone.dataset.zone === key); });
      if (caption) { caption.textContent = button.querySelector('span').textContent; }
      if (description) { description.textContent = button.closest('tr').querySelector('td').textContent; }
      updateSticky();
    });
  });
  var dialog = root.querySelector('#document-dialog');
  if (dialog && typeof dialog.showModal === 'function') {
    var lastTrigger = null;
    Array.from(root.querySelectorAll('[data-document]')).forEach(function (button) {
      button.addEventListener('click', function () {
        var title = button.dataset.document === 'protocol' ? 'Протокол измерений' : 'Технический отчёт';
        dialog.querySelector('#document-title').textContent = title;
        var large = dialog.querySelector('#document-large');
        large.textContent = '';
        large.appendChild(button.querySelector('.paper-sheet').cloneNode(true));
        lastTrigger = button;
        if (!dialog.open) { dialog.showModal(); }
      });
    });
    dialog.querySelector('[data-close]').addEventListener('click', function () { dialog.close(); });
    dialog.addEventListener('click', function (event) {
      if (event.target !== dialog) { return; }
      var rect = dialog.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) { dialog.close(); }
    });
    dialog.addEventListener('close', function () { if (lastTrigger) { lastTrigger.focus(); } });
  }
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
