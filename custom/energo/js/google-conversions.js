(function () {
  'use strict';

  var stream = 'G-YJ6FP6FJJZ';
  var configured = false;
  if (location.origin !== 'https://nwdelectricity.ru') { return; }

  function record(name) {
    if (navigator.globalPrivacyControl || navigator.doNotTrack === '1' ||
        window['ga-disable-' + stream] || typeof window.gtag !== 'function') { return; }
    try {
      // Reuse the Google tag loaded by the theme, without another page view.
      if (!configured) {
        window.gtag('config', stream, { send_page_view: false });
        configured = true;
      }
      window.gtag('event', name, {
        send_to: stream,
        page_location: location.origin + location.pathname,
        page_referrer: document.referrer.split(/[?#]/)[0]
      });
    } catch (ignored) {
      // Tracking must never interrupt feedback, dialing or navigation.
    }
  }

  document.addEventListener('nwd:feedback-accepted', function (event) {
    if (event.detail === 'lead') { record('generate_lead'); }
    if (event.detail === 'document') { record('document_request'); }
  });

  document.addEventListener('click', function (event) {
    if (!event.isTrusted || !event.target || !event.target.closest) { return; }
    if (event.target.closest('a[href^="tel:" i]')) {
      record('phone_click');
    } else if (event.target.closest('[data-fn-price]')) {
      record('price_click');
    }
  }, true);
}());
