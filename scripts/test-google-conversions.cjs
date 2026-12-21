'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = name => fs.readFileSync(path.join(__dirname, '../custom/energo/js', name), 'utf8');
const stream = 'G-YJ6FP6FJJZ';

function page(origin = 'https://nwdelectricity.ru') {
  const calls = [];
  const listeners = new Map();
  const document = {
    referrer: 'https://search.example.invalid/find?q=PRIVATE#PRIVATE',
    addEventListener(type, handler) {
      if (!listeners.has(type)) listeners.set(type, []);
      listeners.get(type).push(handler);
    },
    dispatchEvent(event) {
      for (const handler of listeners.get(event.type) || []) handler(event);
    }
  };
  function jquery() {
    return { on() {}, each() {}, hide() {}, removeAttr() {} };
  }
  jquery.fn = {};
  jquery.parseJSON = JSON.parse;
  const context = vm.createContext({
    document, navigator: {}, jQuery: jquery, $: jquery,
    location: { origin, pathname: '/services/', search: '?phone=PRIVATE', hash: '#PRIVATE' },
    CustomEvent: class { constructor(type, options) { this.type = type; this.detail = options.detail; } },
    gtag(...args) { calls.push(JSON.parse(JSON.stringify(args))); }
  });
  context.window = context;
  for (const script of ['site.js', 'google-conversions.js']) {
    vm.runInContext(source(script), context, { filename: script });
  }

  // The actual DIAFAN parser must deliver the event even when the service
  // callback consumes the response and stops default DOM updates.
  const ajax = context.diafan_ajax;
  const handled = [];
  ajax.tag = 'feedback_add';
  ajax.success.feedback_add = (form, payload) => {
    handled.push(payload.result);
    return false;
  };
  return {
    calls, handled, context,
    respond(payload) {
      return ajax.result({ privateField: 'PRIVATE' }, JSON.stringify(payload));
    },
    click(targets, isTrusted = true) {
      document.dispatchEvent({
        type: 'click', isTrusted,
        target: { closest: selector => targets.includes(selector) ? { textContent: 'PRIVATE' } : null }
      });
    },
    events() { return calls.filter(c => c[0] === 'event').map(c => c[1]); }
  };
}

const lead = {
  result: 'success', nwd_submission: 'lead', data: { form: false },
  errors: ['PRIVATE'], nwd_request_id: 'PRIVATE', contact: 'PRIVATE'
};

test('a confirmed lead survives the early-return callback and contains no form data', () => {
  const app = page();
  assert.equal(app.respond(lead), false);
  assert.deepEqual(app.handled, ['success']);
  assert.deepEqual(app.calls, [
    ['config', stream, { send_page_view: false }],
    ['event', 'generate_lead', {
      send_to: stream, page_location: 'https://nwdelectricity.ru/services/',
      page_referrer: 'https://search.example.invalid/find'
    }]
  ]);
});

test('failure, replay, unrelated success and unknown markers do not count', () => {
  const app = page();
  app.respond({ errors: { p19: 'PRIVATE' } });
  app.respond({ result: 'error', nwd_submission: 'lead' });
  app.respond({ result: 'success', data: { form: false } });
  app.respond({ result: 'success', nwd_submission: 'PRIVATE' });
  assert.equal(app.handled.length, 4);
  assert.deepEqual(app.calls, []);
});

test('separate confirmed submissions count independently and requests stay separate', () => {
  const app = page();
  app.respond(lead);
  app.respond({ result: 'success' });
  app.respond({ result: 'success', nwd_submission: 'document' });
  app.respond(lead);
  assert.deepEqual(app.events(), ['generate_lead', 'document_request', 'generate_lead']);
  assert.equal(app.calls.filter(c => c[0] === 'config').length, 1);
});

test('only trusted price and telephone clicks count, with one event per click', () => {
  const app = page();
  const phone = 'a[href^="tel:" i]';
  const price = '[data-fn-price]';
  app.click([phone], false);
  app.click(['a[download]']);
  app.click(['button[type="submit"]']);
  app.click([phone]);
  app.click([price]);
  app.click([phone, price]);
  assert.deepEqual(app.events(), ['phone_click', 'price_click', 'phone_click']);
  assert.ok(!JSON.stringify(app.calls).includes('PRIVATE'));
});

test('privacy controls and local environments suppress measurement', () => {
  for (const setting of ['globalPrivacyControl', 'doNotTrack', 'disable', 'local']) {
    const app = page(setting === 'local' ? 'http://localhost:8080' : undefined);
    if (setting === 'disable') app.context['ga-disable-' + stream] = true;
    if (setting === 'globalPrivacyControl') app.context.navigator.globalPrivacyControl = true;
    if (setting === 'doNotTrack') app.context.navigator.doNotTrack = '1';
    app.respond(lead);
    app.click(['[data-fn-price]']);
    assert.deepEqual(app.calls, [], setting);
    assert.deepEqual(app.handled, ['success']);
  }
});

test('a missing or blocked tracker cannot break the original form handler', () => {
  const app = page();
  delete app.context.gtag;
  app.respond(lead);
  app.context.gtag = () => { throw new Error('blocked'); };
  app.respond(lead);
  assert.deepEqual(app.handled, ['success', 'success']);
});

test('all service configurations retain their inline success behavior and send one GA4 lead', () => {
  const services = [
    'avr', 'breakers', 'cablefault', 'cables', 'commissioning', 'continuity',
    'grounding', 'insulation', 'laboratory', 'lightning', 'phase-neutral', 'phasing',
    'power-tools', 'rcd', 'relay', 'tehotchet', 'thermal'
  ];
  for (const service of services) {
    const app = page();
    const env = app.context;
    let resets = 0;
    const message = { setAttribute() {} };
    const form = {
      elements: { nwd_request_id: { value: 'PRIVATE' }, nwd_attribution: {} },
      querySelector: selector => selector === '[data-lead-error]' ? message : null,
      querySelectorAll: () => [],
      reset() { resets++; }
    };
    env.document.querySelector = selector => selector === '[data-fn-form]' ? form : null;
    env.document.querySelectorAll = () => [];
    env.URLSearchParams = URLSearchParams;
    env.crypto = globalThis.crypto;
    env.document.currentScript = { getAttribute: name => name === 'data-nwd-service' ? service : null };
    vm.runInContext(source('service-page.js'), env, { filename: 'service-page.js' });
    env.document.currentScript = null;
    const result = env.diafan_ajax.result(form, JSON.stringify(lead));
    assert.equal(result, false, service);
    assert.equal(resets, 1, service);
    assert.equal(message.className, 'nwd-lead-success', service);
    assert.deepEqual(app.events(), ['generate_lead'], service);
  }
});
