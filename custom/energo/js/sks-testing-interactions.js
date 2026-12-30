(function () {
  'use strict';
  const root = document.querySelector('.sks-testing-content');
  if (!root) return;
  const panel = root.querySelector('.port-panel');
  const buttons = Array.from(root.querySelectorAll('[data-port]'));
  const rows = Array.from(root.querySelectorAll('[data-port-row]'));
  function selectPort(button) {
    const row = rows.find(item => item.dataset.portRow === button.dataset.port);
    if (!row || row.cells.length !== 5) return;
    const values = Array.from(row.cells, cell => cell.textContent.trim());
    buttons.forEach(item => item.setAttribute('aria-pressed', String(item === button)));
    rows.forEach(item => item.classList.toggle('selected', item === row));
    panel.querySelector('#port-title').textContent = values[0];
    panel.querySelector('#port-desc').textContent = 'Розетка ' + values[1] + ' · ' + values[2];
    panel.querySelector('#port-note').textContent = values[4];
    const flag = panel.querySelector('#port-flag');
    flag.className = 'flag ' + (values[3] === 'PASS' ? 'pass' : 'fail');
    flag.textContent = values[3];
  }
  if (panel) buttons.forEach(button => button.addEventListener('click', () => selectPort(button)));

  const header = document.querySelector('.page-header');
  const sticky = Array.from(root.querySelectorAll('[data-sks-sticky]'));
  function fitSticky() {
    const fixedHeader = header && ['fixed','sticky'].includes(window.getComputedStyle(header).position);
    const top = (fixedHeader ? header.getBoundingClientRect().height : 0) + 24;
    root.style.setProperty('--sks-sticky-top', top + 'px');
    sticky.forEach(element => {
      const enabled = window.innerWidth > 850 && window.innerHeight >= 480;
      element.classList.toggle('can-stick', enabled);
      // A tall form sticks at its lower edge, keeping all fields reachable.
      const offset = Math.min(top, window.innerHeight - element.offsetHeight - 16);
      element.style.setProperty('--sks-element-top', offset + 'px');
    });
  }
  if (typeof ResizeObserver === 'function') {
    const observer = new ResizeObserver(fitSticky);
    sticky.concat(header ? [header] : []).forEach(element => observer.observe(element));
  }
  window.addEventListener('resize', fitSticky);
  window.addEventListener('load', fitSticky);
  fitSticky();

  const formBlock = root.querySelector('.calc-form');
  const form = root.querySelector('[data-fn-form]');
  const callback = document.querySelector('.page-sks-testing .nwd-service-callback');
  if (callback && formBlock && typeof IntersectionObserver === 'function') {
    new IntersectionObserver(([entry]) => callback.classList.toggle('is-form-visible', entry.isIntersecting), {threshold:0.1}).observe(formBlock);
  }
  function interest(name, yandex) {
    if (location.origin !== 'https://nwdelectricity.ru' || navigator.globalPrivacyControl || navigator.doNotTrack === '1') return;
    if (yandex && typeof window.ym === 'function') {
      window.ym(114341229, 'reachGoal', name, {service_id:'042',service_name:'Тестирование структурированных кабельных систем (СКС)',service_category:'Тестирование СКС',service_type:'sks_testing',url:location.origin+location.pathname});
    }
    document.dispatchEvent(new CustomEvent('nwd:sks-testing-interest',{detail:name}));
  }
  // Shared service-page.js sends Yandex calculation/phone/scope and native success events.
  document.addEventListener('click', event => {
    if (!event.isTrusted || !event.target || !event.target.closest) return;
    const target = event.target;
    if (target.closest('.sks-testing-content [data-fn-price]')) interest('click_calculate',false);
    else if (target.closest('.sks-testing-content a[href="#parametry-testirovaniya"]')) interest('click_test_scope',false);
    else if (target.closest('a[href^="tel:"]')) interest('click_phone',false);
    else if (target.closest('a[href^="mailto:"]')) interest('click_email',true);
    else {
      const summary=target.closest('.sks-testing-content .faq-list summary');
      if (summary && !summary.parentElement.open) interest('faq_open',true);
    }
  },true);
  let started=false;
  if (form) form.addEventListener('input',event => {
    if (!started && event.isTrusted) { started=true;interest('form_start',true); }
  });
}());
