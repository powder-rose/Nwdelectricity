(function () {
  'use strict';
  var root = document.querySelector('.mobile-hv-content');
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
  resize();
  window.addEventListener('resize', resize, {passive:true});
  if (typeof ResizeObserver === 'function') {
    var observer = new ResizeObserver(resize);
    [header,card,faq].filter(Boolean).forEach(function (element) { observer.observe(element); });
  }
  function interest(name, yandex) {
    if (navigator.globalPrivacyControl || navigator.doNotTrack === '1') { return; }
    if (yandex && typeof window.ym === 'function') {
      window.ym(114341229, 'reachGoal', name, {service_id:'032',url:location.origin+location.pathname});
    }
    document.dispatchEvent(new CustomEvent('nwd:mobile-hv-lab-interest', {detail:name}));
  }
  document.addEventListener('click', function (event) {
    if (!event.isTrusted || !event.target || !event.target.closest) { return; }
    var target=event.target;
    if (target.closest('.mobile-hv-content [data-fn-price]')) { interest('click_calculate',false); }
    else if (target.closest('.mobile-hv-content a[href="#vozmozhnosti-laboratorii"]')) { interest('click_test_scope',false); }
    else if (target.closest('.mobile-hv-content [data-hv-related]')) { interest('click_related_service',true); }
    else if (target.closest('a[href^="tel:"]')) { interest('click_phone',false); }
    else if (target.closest('a[href^="mailto:"]')) { interest('click_email',true); }
    else {
      var summary=target.closest('.mobile-hv-content .faq-list summary');
      if (summary && !summary.parentElement.open) { interest('faq_open',true); }
    }
  },true);
  var started=false;
  if (form) { form.addEventListener('input',function (event) {
    if (!started && event.isTrusted) { started=true;interest('form_start',true); }
  }); }
}());
