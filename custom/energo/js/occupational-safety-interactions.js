/* Accessible document group navigation and bounded sticky panels. */
(function () {
  'use strict';
  var root = document.querySelector('.os-content');
  if (!root) { return; }
  var buttons = Array.from(root.querySelectorAll('.folder-chip[data-group]'));
  var groups = Array.from(root.querySelectorAll('.doc-group[data-doc-group]'));
  var caption = root.querySelector('#group-caption');
  var description = root.querySelector('#group-desc');
  buttons.forEach(function (button) {
    button.addEventListener('click', function () {
      buttons.forEach(function (item) {
        item.setAttribute('aria-pressed', String(item === button));
        item.classList.toggle('selected', item === button);
      });
      var target = null;
      groups.forEach(function (group) {
        var selected = group.dataset.docGroup === button.dataset.group;
        group.classList.toggle('selected', selected);
        if (selected) { target = group; }
      });
      if (caption) { caption.textContent = button.querySelector('strong').textContent; }
      if (description) { description.textContent = button.querySelector('small').textContent; }
      if (target) {
        var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        target.scrollIntoView({behavior: reduced ? 'auto' : 'smooth', block: 'start'});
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
