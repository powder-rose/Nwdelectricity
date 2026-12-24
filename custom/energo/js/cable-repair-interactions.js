/* Progressive enhancement: cable fault diagram, joint choice and bounded sticky panels. */
(function () {
  'use strict';
  var root = document.querySelector('.cr-content');
  if (!root) { return; }
  var network = root.querySelector('.cr-fault-network');
  var label = root.querySelector('#fault-label');
  var result = root.querySelector('#fault-result');
  var details = Array.from(root.querySelectorAll('.cr-fault-detail'));
  function highlight(detail) {
    if (!detail || !network || !label || !result) { return; }
    network.dataset.active = detail.dataset.location;
    label.textContent = detail.querySelector('summary h3').textContent;
    result.textContent = detail.querySelector('p').textContent;
  }
  var active = details.find(function (detail) { return detail.open; });
  highlight(active);
  details.forEach(function (detail) {
    detail.addEventListener('toggle', function () {
      if (detail.open) { active = detail; highlight(active); }
      else if (active === detail) {
        active = details.find(function (item) { return item.open; });
        if (active) { highlight(active); }
      }
    });
  });
  var picks = Array.from(root.querySelectorAll('.cr-muft-pick'));
  var status = root.querySelector('#muft-status');
  var cta = root.querySelector('.cr-muft-cta');
  var form = root.querySelector('[data-fn-form]');
  var selected = null;
  var names = {joint: 'соединительная муфта', end: 'концевая муфта', transition: 'переходная муфта'};
  picks.forEach(function (button) {
    button.addEventListener('click', function () {
      selected = selected === button ? null : button;
      picks.forEach(function (item) {
        var enabled = selected === item;
        item.setAttribute('aria-pressed', String(enabled));
        item.closest('.cr-muft-card').classList.toggle('cr-is-selected', enabled);
        item.firstChild.textContent = enabled ? 'Выбрано' : 'Выбрать тип муфты';
        item.querySelector('span').textContent = enabled ? '✓' : '+';
      });
      if (status) { status.textContent = selected ? 'Выбрана ' + names[selected.dataset.type] + '.' : ''; }
      // The shared service-page handler performs the actual validated preselection.
      if (cta) {
        if (selected) { cta.setAttribute('data-fn-task', selected.dataset.taskValue); }
        else { cta.removeAttribute('data-fn-task'); }
      }
    });
  });
  if (cta && form) {
    cta.addEventListener('click', function () {
      if (!selected || selected.dataset.type !== 'transition') { return; }
      var message = form.querySelector('[data-fn-field="textarea"]');
      var note = 'Переходная муфта — требуется подбор совместимости.';
      if (message && message.value.indexOf(note) === -1) {
        var next = message.value + (message.value.trim() ? '\n' : '') + note;
        if (next.length <= 4000) { message.value = next; }
      }
    }, true);
  }
  var header = document.querySelector('.page-header');
  var sticky = Array.from(root.querySelectorAll('.cr-fault-figure, .cr-form-panel'));
  function updateSticky() {
    var height = header ? header.getBoundingClientRect().height : 0;
    var top = Math.max(20, Math.ceil(height) + 20);
    root.style.setProperty('--cable-sticky-top', top + 'px');
    sticky.forEach(function (panel) {
      var fits = panel.getBoundingClientRect().height + top + 20 <= window.innerHeight;
      panel.classList.toggle('cr-cable-sticky-ready', window.innerWidth > 1000 && fits);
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
