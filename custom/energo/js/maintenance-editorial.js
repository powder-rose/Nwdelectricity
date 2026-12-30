(function () {
  'use strict';
  function init() {
    var page = document.querySelector('.page-maintenance');
    if (!page || !('IntersectionObserver' in window)) { return; }
    var callback = page.querySelector('.home-callback');
    var form = page.querySelector('#maintenance-cost .find-cost__form');
    if (!callback || !form) { return; }
    var observer = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        callback.classList.toggle('home-callback--paused', entry.isIntersecting);
      });
    }, { threshold: 0 });
    observer.observe(form);
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
}());
