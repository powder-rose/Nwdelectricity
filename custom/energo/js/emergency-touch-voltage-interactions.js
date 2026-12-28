/* Expert page: bounded sticky panels, accessible diagram controls and interest events. */
(() => {
  'use strict';
  const root = document.querySelector('.etv-content');
  if (!root) return;
  // The commerce page already consumes this privacy-aware session attribution.
  // Keep the original tagged landing when the reader follows the untagged form link.
  if (!navigator.globalPrivacyControl && navigator.doNotTrack !== '1') {
    try {
      const keys = ['utm_source','utm_medium','utm_campaign','utm_content','utm_term','yclid','gclid'];
      const query = new URLSearchParams(location.search);
      if (keys.some(key => query.has(key))) {
        const attribution = {};
        keys.forEach(key => {
          const value = query.get(key);
          if (value && value.length <= 256 && !/[\u0000-\u001f\u007f]/.test(value)) attribution[key] = value;
        });
        if (Object.keys(attribution).length) sessionStorage.setItem('nwd_service_attribution', JSON.stringify(attribution));
      }
    } catch (ignored) {}
  }
  const header = document.querySelector('.page-header');
  const controls = [...root.querySelectorAll('[data-stage-select]')];
  const steps = [...root.querySelectorAll('.method-step')];
  const panels = [...root.querySelectorAll('.method-visual, .limits .limit-layout > .notice, .faq-layout > .faq-side')];
  function check() {
    const headerHeight = header ? header.offsetHeight : 0;
    root.style.setProperty('--header', headerHeight + 'px');
    const room = window.innerHeight - headerHeight - 42;
    panels.forEach(panel => {
      panel.style.position = window.innerWidth > 1000 && panel.offsetHeight < room ? 'sticky' : 'static';
      panel.style.top = 'calc(var(--header) + 22px)';
    });
  }
  if ('ResizeObserver' in window) {
    const observer = new ResizeObserver(check);
    panels.forEach(panel => observer.observe(panel));
    if (header) observer.observe(header);
  }
  window.addEventListener('resize', check);
  check();
  const select = stage => {
    controls.forEach(b => b.setAttribute('aria-pressed', String(b.dataset.stageSelect === stage)));
    steps.forEach(s => s.classList.toggle('active', s.dataset.stageStep === stage));
    root.querySelectorAll('.method-svg [data-stage]').forEach(s => s.classList.toggle('selected', s.dataset.stage === stage));
  };
  controls.forEach(b => b.addEventListener('click', () => {
    select(b.dataset.stageSelect);
    const step = steps.find(s => s.dataset.stageStep === b.dataset.stageSelect);
    if (step && window.innerWidth > 1000) {
      step.scrollIntoView({block:'center', behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'});
    }
  }));
  steps.forEach(step => step.addEventListener('pointerenter', () => select(step.dataset.stageStep)));
  select('conditions');

  function interest(name) {
    if (location.origin !== 'https://nwdelectricity.ru' ||
        location.pathname !== '/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah/' ||
        navigator.globalPrivacyControl || navigator.doNotTrack === '1') return;
    try {
      if (typeof window.ym === 'function') window.ym(114341229, 'reachGoal', name);
    } catch (ignored) {}
    document.dispatchEvent(new CustomEvent('nwd:emergency-touch-voltage-interest', {detail:name}));
  }
  const dialog = root.querySelector('.diagram-dialog');
  let opener = null;
  root.querySelectorAll('.zoom-btn').forEach(btn => btn.addEventListener('click', () => {
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const figure = btn.closest('figure');
    const title = figure.querySelector('.diagram-top strong').textContent;
    dialog.querySelector('.dialog-title').textContent = title;
    const image = dialog.querySelector('img');
    image.alt = title;
    image.src = figure.dataset.zoomSrc;
    opener = btn;
    dialog.showModal();
    interest('emergency_voltage_diagram_open');
  }));
  if (dialog) {
    dialog.querySelector('.dialog-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
    dialog.addEventListener('close', () => { if (opener) { opener.focus(); opener = null; } });
  }
  root.querySelector('.hero .actions a').addEventListener('click', () => interest('emergency_voltage_hero_click'));
  root.querySelector('.finalcta a').addEventListener('click', () => interest('emergency_voltage_service_click'));
  root.querySelectorAll('.faq-list details').forEach(d => d.addEventListener('toggle', () => {
    if (d.open) interest('emergency_voltage_faq_open');
  }));
  // First visibility only; defer until the common analytics listener has loaded.
  function observe() {
    if (!('IntersectionObserver' in window)) return;
    const observer = new IntersectionObserver(entries => {
      entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        const name = entry.target.id === 'izmerenie-i-raschet' ? 'emergency_voltage_calculation_view' : 'emergency_voltage_diagram_view';
        interest(name);
        observer.unobserve(entry.target);
      });
    }, {threshold:0.2});
    root.querySelectorAll('.diagram-frame, #izmerenie-i-raschet').forEach(el => observer.observe(el));
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', observe, {once:true});
  else observe();
})();
