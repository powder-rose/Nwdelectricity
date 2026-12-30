(function () {
  'use strict';

  var stream = 'G-YJ6FP6FJJZ';
  var configured = false;
  if (location.origin !== 'https://nwdelectricity.ru') { return; }

  function record(name, relatedId, distributionPosition) {
    if (navigator.globalPrivacyControl || navigator.doNotTrack === '1' ||
        window['ga-disable-' + stream] || typeof window.gtag !== 'function') { return; }
    try {
      // Reuse the Google tag loaded by the theme, without another page view.
      if (!configured) {
        window.gtag('config', stream, { send_page_view: false });
        configured = true;
      }
      var params = {
        send_to: stream,
        page_location: location.origin + location.pathname,
        page_referrer: document.referrer.split(/[?#]/)[0]
      };
      if (location.pathname === '/services/ispytaniya-silovykh-kabeley-s-propitannoy-izolyaciei/') { params.service_id = '030'; }
      if (location.pathname === '/services/ispytaniya-silovykh-kabeley-s-izolyatsiey-iz-polietilena/') { params.service_id = '031'; }
      if (location.pathname === '/services/vysokovoltnaya-laboratoriya-10-kv/') { params.service_id = '032'; }
      if (location.pathname === '/services/vysokovoltnye-ispytaniya-6-10-kv/') { params.service_id = '033'; }
      if (location.pathname === '/services/ispytaniya-silovykh-transformatorov/') { params.service_id = '034'; }
      if (location.pathname === '/services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya/') { params.service_id = '035'; params.service_name = 'Испытания измерительных трансформаторов тока и напряжения'; params.service_category = 'Электролаборатория'; params.service_type = 'electrical_testing'; }
      if (location.pathname === '/services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv/') { params.service_id = '036'; params.service_name = 'Испытания высоковольтных предохранителей'; params.service_category = 'Электролаборатория'; params.service_type = 'electrical_testing'; }
      if (location.pathname === '/services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv/') { params.service_id = '037'; params.service_name = 'Испытания масляных выключателей'; params.service_category = 'Электролаборатория'; params.service_type = 'electrical_testing'; }
      if (location.pathname === '/services/ispytanie-kondensatorov/') { params.service_id = '038'; params.service_name = 'Испытания силовых конденсаторов и конденсаторных установок'; params.service_category = 'Электролаборатория'; params.service_type = 'electrical_testing'; }
      if (location.pathname === '/services/izmerenie-pokazateley-kachestva-elektroenergii-pke/') { params.service_id = '040'; params.service_name = 'Измерение показателей качества электроэнергии (ПКЭ)'; params.service_category = 'Электролаборатория'; params.service_type = 'power_quality'; }
      if (location.pathname === '/services/testirovanie-sks/') { params.service_id = '042'; params.service_name = 'Тестирование структурированных кабельных систем (СКС)'; params.service_category = 'Тестирование СКС'; params.service_type = 'sks_testing'; }
      if (location.pathname === '/services/ispytanie-trubchatykh-razryadnikov/') { params.service_id = '039'; params.service_name = 'Проверка трубчатых разрядников'; params.service_category = 'Электролаборатория'; params.service_type = 'technical_assessment'; }
      if (relatedId && (params.service_id === '033' || params.service_id === '034' || params.service_id === '035' || params.service_id === '036' || params.service_id === '037' || params.service_id === '038' || params.service_id === '039' || params.service_id === '040')) { params.source_service_id = params.service_id; params.target_service_id = relatedId; }
      if (distributionPosition !== undefined) {
        params.source_service_id = '041'; params.target_service_id = '007'; params.request_topic = 'current_distribution';
        if (['hero','content','faq','unknown'].indexOf(distributionPosition) !== -1) params.cta_position = distributionPosition;
      }
      window.gtag('event', name, params);
    } catch (ignored) {
      // Tracking must never interrupt feedback, dialing or navigation.
    }
  }

  document.addEventListener('nwd:feedback-accepted', function (event) {
    if (event.detail === 'lead') { record('generate_lead',null,event.nwdCurrentDistribution); }
    if (event.detail === 'document') { record('document_request'); }
  });

  document.addEventListener('nwd:current-distribution-interest', function (event) {
    var detail = event.detail || {};
    if (location.pathname === '/services/izmerenie-raspredeleniya-toka-po-odnozhilnym-kabelyam/' &&
        ['click_current_standards','click_related_service','faq_open'].indexOf(detail.name) !== -1) {
      record(detail.name,null,detail.cta_position || '');
    } else if (location.pathname === '/services/ispytanie-silovykh-kabelnykh-liniy-napryazheniem/' && detail.name === 'form_start') {
      record('form_start',null,detail.cta_position || 'unknown');
    }
  });

  document.addEventListener('nwd:paper-insulated-cable-interest', function (event) {
    if (location.pathname !== '/services/ispytaniya-silovykh-kabeley-s-propitannoy-izolyaciei/') { return; }
    if (['click_calculate','click_test_scope','click_certificate','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:xlpe-cable-interest', function (event) {
    if (location.pathname !== '/services/ispytaniya-silovykh-kabeley-s-izolyatsiey-iz-polietilena/') { return; }
    if (['click_calculate','click_test_scope','click_certificate','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:mobile-hv-lab-interest', function (event) {
    if (location.pathname !== '/services/vysokovoltnaya-laboratoriya-10-kv/') { return; }
    if (['click_calculate','click_test_scope','click_related_service','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:hv-testing-interest', function (event) {
    if (location.pathname !== '/services/vysokovoltnye-ispytaniya-6-10-kv/') { return; }
    if (event.detail && event.detail.name === 'click_related_service' && /^(007|024|030|031|032|034|035|036|037|038|039)$/.test(event.detail.target_service_id)) {
      record('click_related_service',event.detail.target_service_id);return;
    }
    if (['click_calculate','click_test_scope','click_related_service','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:power-transformer-interest', function (event) {
    if (location.pathname !== '/services/ispytaniya-silovykh-transformatorov/') { return; }
    if (event.detail && event.detail.name === 'click_related_service' && /^(033|035)$/.test(event.detail.target_service_id)) {
      record('click_related_service',event.detail.target_service_id);return;
    }
    if (['click_calculate','click_test_scope','click_related_service','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:instrument-transformer-interest', function (event) {
    if (location.pathname !== '/services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya/') { return; }
    if (event.detail && event.detail.name === 'click_related_service' && /^(033|034)$/.test(event.detail.target_service_id)) {
      record('click_related_service',event.detail.target_service_id);return;
    }
    if (['click_calculate','click_service_details','click_related_service','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:hv-fuse-interest', function (event) {
    if (location.pathname !== '/services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv/') { return; }
    if (event.detail && event.detail.name === 'click_related_service' && /^(033)$/.test(event.detail.target_service_id)) {
      record('click_related_service',event.detail.target_service_id);return;
    }
    if (['click_calculate','click_service_details','click_related_service','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:oil-breaker-interest', function (event) {
    if (location.pathname !== '/services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv/') { return; }
    if (event.detail && event.detail.name === 'click_related_service' && /^(033)$/.test(event.detail.target_service_id)) {
      record('click_related_service',event.detail.target_service_id);return;
    }
    if (['click_calculate','click_service_details','click_related_service','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:capacitor-testing-interest', function (event) {
    if (location.pathname !== '/services/ispytanie-kondensatorov/') { return; }
    if (event.detail && event.detail.name === 'click_related_service' && /^(033|040)$/.test(event.detail.target_service_id)) {
      record('click_related_service',event.detail.target_service_id);return;
    }
    if (['click_calculate','click_service_details','click_related_service','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:sks-testing-interest', function (event) {
    if (location.pathname !== '/services/testirovanie-sks/') { return; }
    if (['click_calculate','click_test_scope','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:power-quality-interest', function (event) {
    if (location.pathname !== '/services/izmerenie-pokazateley-kachestva-elektroenergii-pke/') { return; }
    if (event.detail && event.detail.name === 'click_related_service' && /^(019|041)$/.test(event.detail.target_service_id)) {
      record('click_related_service',event.detail.target_service_id);return;
    }
    if (['click_calculate','click_test_scope','click_related_service','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  document.addEventListener('nwd:tubular-arrester-interest', function (event) {
    if (location.pathname !== '/services/ispytanie-trubchatykh-razryadnikov/') { return; }
    if (event.detail && event.detail.name === 'click_related_service' && /^(033)$/.test(event.detail.target_service_id)) {
      record('click_related_service',event.detail.target_service_id);return;
    }
    if (['click_technical_request','click_service_details','click_related_service','form_start','click_phone','click_email','faq_open'].indexOf(event.detail) !== -1) { record(event.detail); }
  });

  // Service 022 interest events share the same GA4 configuration and privacy guard.
  document.addEventListener('nwd:soil-interest', function (event) {
    if (location.pathname !== '/services/izmerenie-udelnogo-soprotivleniya-grunta/') { return; }
    if (['soil_protocol_click', 'soil_certificate_click', 'soil_grounding_link_click',
         'soil_passport_link_click', 'soil_email_click', 'soil_form_start'].indexOf(event.detail) !== -1) {
      record(event.detail);
    }
  });

  // Service 023 shares the existing GA4 configuration and privacy guard.
  document.addEventListener('nwd:protection-interest', function (event) {
    if (location.pathname !== '/services/proverka-srabatyvaniya-zaschity/') { return; }
    if (['protection_scope_click', 'protection_certificate_click', 'protection_related_click',
         'protection_email_click', 'protection_form_start'].indexOf(event.detail) !== -1) {
      record(event.detail);
    }
  });

  // Fire safety interest events use the existing configuration and privacy guard.
  document.addEventListener('nwd:fire-safety-interest', function (event) {
    if (location.pathname !== '/services/komplekt-dokumentov-po-pozharnoy-bezopasnosti/') { return; }
    if (['fire_safety_scope_click', 'fire_safety_email_click', 'fire_safety_form_start'].indexOf(event.detail) !== -1) {
      record(event.detail);
    }
  });

  // Grounding inspection interest events use the existing configuration and privacy guard.
  document.addEventListener('nwd:grounding-loop-interest', function (event) {
    if (location.pathname !== '/services/kontur-zazemleniya/') { return; }
    if (['grounding_loop_scope_click', 'grounding_loop_email_click', 'grounding_loop_form_start',
         'grounding_loop_document_preview'].indexOf(event.detail) !== -1) {
      record(event.detail);
    }
  });

  // Voltage measurement interest events use existing privacy-aware tracking.
  document.addEventListener('nwd:touch-step-voltage-interest', function (event) {
    if (location.pathname !== '/services/izmerenie-napryazheniya-prikosnoveniya-i-shaga/') { return; }
    if (['touch_step_voltage_scope_click', 'touch_step_voltage_email_click', 'touch_step_voltage_form_start',
         'touch_step_voltage_document_preview', 'touch_step_voltage_emergency_click'].indexOf(event.detail) !== -1) { record(event.detail); }
  });
  // Expert reading and transition are interest events, not conversions.
  document.addEventListener('nwd:emergency-touch-voltage-interest', function (event) {
    if (location.pathname !== '/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah/') { return; }
    if (['emergency_voltage_hero_click', 'emergency_voltage_diagram_view',
         'emergency_voltage_diagram_open', 'emergency_voltage_calculation_view',
         'emergency_voltage_faq_open', 'emergency_voltage_service_click'].indexOf(event.detail) !== -1) {
      record(event.detail);
    }
  });

  // The GA script is deferred; evaluate the landing independently rather than
  // depending on a custom event dispatched before the listener is registered.
  if (location.pathname === '/services/izmerenie-napryazheniya-prikosnoveniya-i-shaga/' && location.hash === '#raschet-stoimosti') {
    try {
      var referrer = new URL(document.referrer);
      if (referrer.origin === location.origin &&
          referrer.pathname === '/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah/') {
        record('touch_step_voltage_from_emergency');
      }
    } catch (ignored) {}
  }

  document.addEventListener('click', function (event) {
    if (!event.isTrusted || !event.target || !event.target.closest) { return; }
    if (event.target.closest('a[href^="tel:" i]')) {
      record('phone_click');
    } else if (event.target.closest('[data-fn-price]')) {
      record('price_click');
    }
  }, true);
}());
