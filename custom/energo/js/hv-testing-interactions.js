(function () {
  'use strict';
  var root = document.querySelector('.hv-testing-content');
  if (!root) { return; }
  var header = document.querySelector('.page-header');
  var card = root.querySelector('.form-sticky');
  var faq = root.querySelector('.faq-title');
  var form = root.querySelector('[data-fn-form]');
  function resize() {
    var top = (header ? header.getBoundingClientRect().height : 0) + 20;
    var desktop = window.innerWidth > 900;
    root.style.setProperty('--sticky-top', top + 'px');
    if (card) {
      // A tall form scrolls with the page; its bottom may stick, never its overflow.
      root.style.setProperty('--hv-form-top', Math.min(top, window.innerHeight - card.getBoundingClientRect().height - 16) + 'px');
      card.classList.toggle('can-stick', desktop);
    }
    if (faq) { faq.classList.toggle('can-stick', desktop && faq.getBoundingClientRect().height <= window.innerHeight - top - 16); }
  }
  var picker = root.querySelector('.scope-picker');
  if (picker) {
    var tabs = Array.from(picker.querySelectorAll('.scope-tab'));
    var panels = Array.from(picker.querySelectorAll('.scope-detail'));
    var choose = picker.querySelector('#scope-select');
    if (choose && tabs.length && tabs.length === panels.length) {
      function activate(i, focus) {
        if (!Number.isInteger(i) || i < 0 || i >= tabs.length) { return; }
        tabs.forEach(function (t, j) {
          t.setAttribute('aria-selected', String(j === i));
          t.tabIndex = j === i ? 0 : -1;
          panels[j].hidden = j !== i;
        });
        choose.value = String(i);
        if (focus) { tabs[i].focus(); }
      }
      tabs.forEach(function (t,i) {
        t.addEventListener('click',function () { activate(i,false); });
        t.addEventListener('keydown',function (e) {
          var j=i;
          if (e.key==='ArrowDown' || e.key==='ArrowRight') { j=(i+1)%tabs.length; }
          else if (e.key==='ArrowUp' || e.key==='ArrowLeft') { j=(i+tabs.length-1)%tabs.length; }
          else if (e.key==='Home') { j=0; }
          else if (e.key==='End') { j=tabs.length-1; }
          else { return; }
          e.preventDefault();activate(j,true);
        });
      });
      choose.addEventListener('change',function () { activate(Number(choose.value),false); });
      activate(0,false);picker.classList.add('is-enhanced');
    }
  }
  resize();
  window.addEventListener('resize', resize, {passive:true});
  if (typeof ResizeObserver === 'function') {
    var observer = new ResizeObserver(resize);
    [header,card,faq].filter(Boolean).forEach(function (element) { observer.observe(element); });
  }
  function interest(name, yandex, relatedId) {
    if (navigator.globalPrivacyControl || navigator.doNotTrack === '1') { return; }
    if (yandex && typeof window.ym === 'function') {
      var params = {service_id:'033',url:location.origin+location.pathname};
      if (relatedId) { params.source_service_id='033';params.target_service_id=relatedId; }
      window.ym(114341229, 'reachGoal', name, params);
    }
    document.dispatchEvent(new CustomEvent('nwd:hv-testing-interest', {detail:relatedId ? {name:name,target_service_id:relatedId} : name}));
  }
  document.addEventListener('click', function (event) {
    if (!event.isTrusted || !event.target || !event.target.closest) { return; }
    var target=event.target;
    if (target.closest('.hv-testing-content [data-fn-price]')) { interest('click_calculate',false); }
    else if (target.closest('.hv-testing-content a[href="#sostav-ispytaniy"]')) { interest('click_test_scope',false); }
    else if (target.closest('.hv-testing-content [data-hvtest-related]')) { interest('click_related_service',true,target.closest('.hv-testing-content [data-hvtest-related]').getAttribute('data-hvtest-related')); }
    else if (target.closest('a[href^="tel:"]')) { interest('click_phone',false); }
    else if (target.closest('a[href^="mailto:"]')) { interest('click_email',true); }
    else {
      var summary=target.closest('.hv-testing-content .faq-list summary');
      if (summary && !summary.parentElement.open) { interest('faq_open',true); }
    }
  },true);
  var started=false;
  if (form) { form.addEventListener('input',function (event) {
    if (!started && event.isTrusted) { started=true;interest('form_start',true); }
  }); }
}());
