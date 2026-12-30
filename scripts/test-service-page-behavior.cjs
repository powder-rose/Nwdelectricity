'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

// Frozen, reviewed 12.1 contract (main 6f7dfd7f). Do not regenerate these
// expectations from refactored JS. Labels are Metрика labels, not lead labels.
// mode, asset, canonical URL, behavior group, label, price, submit, tel, success.
const services = [
  ["phase-neutral", "phase-neutral", "/services/izmerenie-petli-faza-nul/", "A", "Измерение петли фаза-нуль", "faza_nul_price_click", "faza_nul_form_submit", null, "Спасибо! Заявка на измерение петли «фаза-нуль» отправлена. Специалист свяжется с вами по указанному телефону."],
  ["rcd", "rcd-service", "/services/proverka-uzo/", "A", "Проверка УЗО", "proverka_uzo_price_click", "proverka_uzo_form_submit", null, "Спасибо! Заявка на проверку УЗО отправлена. Специалист свяжется с вами по указанному телефону."],
  ["power-tools", "power-tools", "/services/ispytanie-elektroinstrumenta/", "A", "Испытание переносного электроинструмента", "elektroinstrument_price_click", "elektroinstrument_form_submit", null, "Спасибо! Заявка на испытание электроинструмента отправлена. Специалист свяжется с вами по указанному телефону."],
  ["laboratory", "laboratory", "/services/elektroizmeritelnaya-laboratoriya/", "B", "Электроизмерительная лаборатория", "etl_price_click", "etl_form_submit", "etl_phone_click", "Спасибо! Ваша заявка на расчёт стоимости электроизмерений отправлена. Специалист свяжется с вами по указанному телефону."],
  ["insulation", "insulation", "/services/zamer-soprotivleniya-izolyatsii/", "B", "Измерение сопротивления изоляции", "izolyatsiya_price_click", "izolyatsiya_form_submit", "izolyatsiya_phone_click", "Спасибо! Заявка на измерение сопротивления изоляции отправлена. Специалист свяжется с вами по указанному телефону."],
  ["grounding", "grounding", "/services/proverka-soprotivleniya-zazemliteley/", "B", "Измерение сопротивления заземляющих устройств", "zazemlenie_price_click", "zazemlenie_form_submit", "zazemlenie_phone_click", "Спасибо! Заявка на измерение сопротивления заземления отправлена. Специалист свяжется с вами по указанному телефону."],
  ["breakers", "breakers", "/services/proverka-avtomaticheskikh-vyklyuchateley/", "B", "Проверка автоматических выключателей", "avtomaty_price_click", "avtomaty_form_submit", "avtomaty_phone_click", "Спасибо! Заявка на проверку автоматических выключателей отправлена. Специалист свяжется с вами по указанному телефону."],
  ["cables", "cables", "/services/ispytanie-silovykh-kabelnykh-liniy-napryazheniem/", "C", "Испытания силовых кабельных линий", "kabelnye_linii_price_click", "kabelnye_linii_form_submit", null, "Спасибо! Заявка на испытание кабельных линий отправлена. Специалист свяжется с вами по указанному телефону."],
  ["commissioning", "commissioning", "/services/ekspluatatsionnye-i-priemo-sdatochnye-ispytaniya/", "D", "Приёмо-сдаточные и эксплуатационные испытания электроустановок", "ispytaniya_elektroustanovok_price_click", "ispytaniya_elektroustanovok_form_submit", null, "Спасибо! Заявка на испытания электроустановки отправлена. Специалист свяжется с вами по указанному телефону."],
  ["tehotchet", "tehotchet", "/services/tekhnicheskiy-otchet-po-elektroizmereniyam/", "D", "Технический отчёт по электроизмерениям", "tehotchet_calc_click", "tehotchet_form_submit", null, "Спасибо, заявка на испытания с оформлением технического отчёта отправлена. Специалист свяжется с вами по указанному телефону."],
  ["continuity", "continuity", "/services/zamer-metallosvyazi/", "D", "Проверка металлосвязи", "metallosvyaz_price_click", "metallosvyaz_form_submit", null, "Спасибо, заявка на проверку металлосвязи отправлена. Специалист свяжется с вами по указанному телефону."],
  ["lightning", "lightning", "/services/proverka-sistem-molniezaschity/", "D", "Проверка систем молниезащиты", "molniezashchita_price_click", "molniezashchita_form_submit", null, "Спасибо, заявка на проверку молниезащиты отправлена. Специалист свяжется с вами по указанному телефону."],
  ["cablefault", "cablefault", "/services/poisk-mesta-povrezhdeniya-kabelya/", "D", "Поиск места повреждения кабеля", "poisk_kabelya_price_click", "poisk_kabelya_form_submit", null, "Спасибо, заявка на поиск места повреждения кабеля отправлена. Специалист свяжется с вами по указанному телефону."],
  ["avr", "avr", "/services/ispytanie-ustroystv-avr/", "D", "Испытания устройств АВР", "avr_price_click", "avr_form_submit", null, "Спасибо, заявка на проверку АВР отправлена. Специалист свяжется с вами по указанному телефону."],
  ["relay", "relay", "/services/proverka-releynoy-apparatury/", "D", "Проверка релейной аппаратуры", "releynaya_apparatura_price_click", "releynaya_apparatura_form_submit", null, "Спасибо, заявка на проверку релейной аппаратуры отправлена. Специалист свяжется с вами по указанному телефону."],
  ["phasing", "phasing", "/services/proverka-fazirovki/", "D", "Проверка фазировки электрооборудования", "fazirovka_price_click", "fazirovka_form_submit", null, "Спасибо, заявка на проверку фазировки отправлена. Специалист свяжется с вами по указанному телефону."],
  ["protection-operation", "protection-operation", "/services/proverka-srabatyvaniya-zaschity/", "D", "Проверка срабатывания защиты", "protection_operation_calc_click", "protection_operation_form_submit", "protection_operation_phone_click", "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения состава испытаний и расчёта стоимости."],
  ["phasing-ru", "phasing-ru", "/services/proverka-fazirovki-ru-i-ikh-prisoedineniy/", "D", "Проверка фазировки РУ и их присоединений", "phasing_ru_calc_click", "phasing_ru_form_submit", "phasing_ru_phone_click", "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик электроустановки и расчёта стоимости фазировки."],
  ["occupational-safety", "occupational-safety", "/services/razrabotka-dokumentov-po-ohrane-truda/", "D", "Разработка документации по охране труда", "occupational_safety_calc_click", "occupational_safety_form_submit", "occupational_safety_phone_click", "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения состава документации и расчёта стоимости."],
  ["fire-safety", "fire-safety", "/services/komplekt-dokumentov-po-pozharnoy-bezopasnosti/", "D", "Разработка документации по пожарной безопасности", "fire_safety_calc_click", "fire_safety_form_submit", "fire_safety_phone_click", "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения состава документации и расчёта стоимости."],
  ["grounding-loop", "grounding-loop", "/services/kontur-zazemleniya/", "D", "Проверка контура заземления", "grounding_loop_calc_click", "grounding_loop_form_submit", "grounding_loop_phone_click", "Спасибо! Заявка принята. Специалист электролаборатории свяжется с вами для уточнения объёма работ и расчёта стоимости."],
  ["touch-step-voltage", "touch-step-voltage", "/services/izmerenie-napryazheniya-prikosnoveniya-i-shaga/", "D", "Измерение напряжения прикосновения и шага", "touch_step_voltage_calc_click", "touch_step_voltage_form_submit", "touch_step_voltage_phone_click", "Спасибо! Заявка принята. Специалист электролаборатории свяжется с вами для уточнения объёма измерений и расчёта стоимости."],
  ["paper-insulated-cable", "paper-insulated-cable", "/services/ispytaniya-silovykh-kabeley-s-propitannoy-izolyaciei/", "D", "Испытания силовых кабелей с пропитанной бумажной изоляцией", "click_calculate", "generate_lead", "click_phone", "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик кабельной линии и расчёта стоимости испытаний."],
  ["xlpe-cable", "xlpe-cable", "/services/ispytaniya-silovykh-kabeley-s-izolyatsiey-iz-polietilena/", "D", "Испытания силовых кабелей с изоляцией из сшитого полиэтилена (СПЭ)", "click_calculate", "generate_lead", "click_phone", "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик кабельной линии и расчёта стоимости испытаний."],
  ["mobile-hv-lab", "mobile-hv-lab", "/services/vysokovoltnaya-laboratoriya-10-kv/", "D", "Передвижная высоковольтная лаборатория", "click_calculate", "generate_lead", "click_phone", "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик объекта, согласования условий выезда и расчёта стоимости работ."],
  ["hv-testing", "hv-testing", "/services/vysokovoltnye-ispytaniya-6-10-kv/", "D", "Высоковольтные испытания электрооборудования 6–10 кВ", "click_calculate", "generate_lead", "click_phone", "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения состава оборудования и подготовки расчёта стоимости высоковольтных испытаний."],
  ["power-transformer", "power-transformer", "/services/ispytaniya-silovykh-transformatorov/", "D", "Испытания силовых трансформаторов", "click_calculate", "generate_lead", "click_phone", "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик трансформатора и подготовки расчёта стоимости испытаний."],
  ["instrument-transformer", "instrument-transformer", "/services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya/", "D", "Испытания измерительных трансформаторов тока и напряжения", "click_calculate", "generate_lead", "click_phone", "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и подготовки расчёта."],
  ["hv-fuse", "hv-fuse", "/services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv/", "D", "Испытания высоковольтных предохранителей", "click_calculate", "generate_lead", "click_phone", "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и условий проведения испытаний."],
  ["oil-breaker", "oil-breaker", "/services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv/", "D", "Испытания масляных выключателей", "click_calculate", "generate_lead", "click_phone", "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и подготовки расчёта."],
  ["capacitor-testing", "capacitor-testing", "/services/ispytanie-kondensatorov/", "D", "Испытания силовых конденсаторов и конденсаторных установок", "click_calculate", "generate_lead", "click_phone", "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения характеристик оборудования и подготовки расчёта."],
  ["tubular-arrester", "tubular-arrester", "/services/ispytanie-trubchatykh-razryadnikov/", "D", "Проверка трубчатых разрядников", "click_technical_request", "generate_lead", "click_phone", "Спасибо! Заявка принята на рассмотрение. Специалист свяжется с вами для уточнения технических характеристик оборудования и условий проведения проверки."],
  ["power-quality", "power-quality", "/services/izmerenie-pokazateley-kachestva-elektroenergii-pke/", "D", "Измерение показателей качества электроэнергии (ПКЭ)", "click_calculate", "generate_lead", "click_phone", "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения характеристик электрической сети и расчёта стоимости измерений."],
  ["soil-resistivity", "soil-resistivity", "/services/izmerenie-udelnogo-soprotivleniya-grunta/", "D", "Измерение удельного сопротивления грунта", "soil_resistivity_calc_click", "soil_resistivity_form_submit", "soil_resistivity_phone_click", "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения объёма измерений и расчёта стоимости."],
  ["grounding-passport", "grounding-passport", "/services/sostavlenie-pasporta-zazemlyayuschego-ustroystva/", "D", "Составление паспорта заземляющего устройства", "grounding_passport_calc_click", "grounding_passport_form_submit", null, "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения задачи и расчёта стоимости оформления паспорта."],
  ["cable-repair", "cable-repair", "/services/remont-silovogo-kabelya-i-ustanovka-kabelnykh-muft/", "D", "Ремонт силового кабеля и монтаж кабельных муфт", "cable_repair_calc_click", "cable_repair_form_submit", null, "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения обстоятельств повреждения и условий проведения ремонта."],
  ["industrial", "industrial", "/services/ispytaniya-promyshlennykh-obektov/", "D", "Электроизмерения на промышленных предприятиях", "industrial_calc_click", "industrial_form_submit", null, "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения объёма электроизмерений и подготовки коммерческого предложения."],
  ["illumination", "illumination", "/services/izmerenie-urovnya-osveschennosti-i-drugikh-svetotehnicheskih-parametrov/", "D", "Измерение уровня освещённости и других светотехнических параметров", "illumination_calc_click", "illumination_form_submit", null, "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения объёма измерений и расчёта стоимости."],
  ["registration-etl", "registration-etl", "/services/registratsiya-elektrolaboratorii/", "D", "Регистрация электролаборатории в Ростехнадзоре", "registration_etl_calc_click", "registration_etl_form_submit", null, "Спасибо! Заявка принята. Специалист свяжется с вами для уточнения задачи и расчёта стоимости регистрации электролаборатории."],
  ["single-line", "single-line", "/services/razrabotka-odnolineynoy-shemy/", "D", "Разработка однолинейной схемы электроснабжения", "single_line_calc_click", "single_line_form_submit", null, "Спасибо! Заявка принята. Мы свяжемся с вами для уточнения исходных данных и расчёта стоимости."],
  ["thermal", "thermal", "/services/teplovizionnoe-obsledovanie-elektrooborudovaniya/", "D", "Тепловизионное обследование электрооборудования", "thermal_survey_price_click", "thermal_survey_form_submit", null, "Спасибо! Заявка на тепловизионное обследование отправлена. Специалист свяжется с вами по указанному телефону."],
].map(([mode, asset, url, group, label, price, submit, tel, success]) => ({
  mode, asset, url, group, label, price, submit, tel, success
}));

const failure = 'Не удалось отправить заявку. Попробуйте ещё раз или свяжитесь с нами по телефону, указанному на сайте.';
const phoneEmpty = 'Укажите телефон для связи.';
const phoneInvalid = 'Проверьте номер телефона.';
const emailInvalid = 'Проверьте адрес электронной почты.';
const consentInvalid = 'Подтвердите согласие на обработку персональных данных.';
const origin = 'https://nwdelectricity.ru';
const storageKey = 'nwd_service_attribution';
const firstId = 'ab'.repeat(16);
const json = value => JSON.parse(JSON.stringify(value));
const source = name => fs.readFileSync(path.join(__dirname, '../custom/energo/js', name), 'utf8');

// This is intentionally a small deterministic DOM/event double, not a browser.
// It exercises real service code without network, personal data or real trackers.
function page(spec, options = {}) {
  const calls = { ym: [], ga: [], previous: [], foreignSuccess: [], storage: [], observes: [], unobserves: [], scroll: [], focus: [], validity: [], timers: [] };
  const handlers = new Map(), jqHandlers = new Map();
  let stored = options.stored ?? null;
  let distributionHint = options.distributionHint ?? null;
  let resets = 0, random = 0, observer;
  const makeNode = (id, value = '') => {
    const attrs = new Map(), classes = new Set(), listeners = [];
    return {
      id, value, textContent: '', className: '', style: {}, validity: { valid: true },
      classList: { add: c => classes.add(c), contains: c => classes.has(c) },
      setAttribute: (k, v) => attrs.set(k, String(v)),
      getAttribute: k => attrs.get(k) ?? null,
      removeAttribute: k => attrs.delete(k),
      hasAttribute: k => attrs.has(k),
      addEventListener(type, fn, capture = false) { listeners.push({ type, fn, capture: capture === true }); },
      listeners,
      focus() { calls.focus.push(id); }
    };
  };
  const form = makeNode('form');
  form.tagName = 'FORM';
  const errors = {}, inputs = {};
  for (const [key, name] of [['name','p41'],['phone','p42'],['email','p43'],['textarea','p44'],['consent','nwd_consent']]) {
    const input = makeNode(name);
    input.tagName = key === 'textarea' ? 'TEXTAREA' : 'INPUT';
    input.type = key === 'consent' ? 'checkbox' : key === 'phone' ? 'tel' : key === 'email' ? 'email' : 'text';
    input.form = form;
    input.setAttribute('aria-describedby', name + '_error');
    inputs[key] = input;
    errors[name + '_error'] = makeNode(name + '_error');
  }
  inputs.textarea.value = options.comment ?? '';
  inputs.phone.value = '+7 (999) 000-00-00';
  inputs.consent.checked = true;
  const message = makeNode('message');
  const button = makeNode('submit');
  button.type = 'submit'; button.form = form; button.disabled = false;
  const requestId = { value: firstId };
  const attribution = { value: '{}' };
  form.elements = {
    p41: inputs.name, p42: inputs.phone, p43: inputs.email, p44: inputs.textarea,
    nwd_consent: inputs.consent, nwd_request_id: requestId, nwd_attribution: attribution,
    namedItem(name) { return this[name] ?? null; }
  };
  form.querySelector = selector => {
    if (selector === 'textarea') return inputs.textarea;
    if (selector === '[data-lead-error]') return message;
    if (selector === '[data-fn-field="phone"]') return inputs.phone;
    if (selector === '[data-fn-field="email"]') return inputs.email;
    if (selector === '[name="nwd_consent"]') return inputs.consent;
    if (selector === '[name="nwd_request_id"]') return requestId;
    if (selector === 'input[name="module"][value="feedback"]' || selector === 'input[name="action"][value="add"]') return {};
    if (selector === '[aria-invalid="true"]') return Object.values(inputs).find(i => i.getAttribute('aria-invalid') === 'true') ?? null;
    throw new Error('Unmodelled form selector: ' + selector);
  };
  form.querySelectorAll = selector => {
    if (selector === '.errors') return Object.values(errors);
    if (selector === '[aria-invalid]') return Object.values(inputs).filter(i => i.hasAttribute('aria-invalid'));
    if (selector === 'button[type="submit"],input[type="submit"]') return [button];
    if (selector === '[data-lead-disabled]') return button.hasAttribute('data-lead-disabled') ? [button] : [];
    throw new Error('Unmodelled form selector: ' + selector);
  };
  form.reportValidity = () => { calls.validity.push(true); return options.nativeValid !== false; };
  form.reset = () => {
    resets++;
    for (const input of Object.values(inputs)) input.value = '';
    inputs.consent.checked = false;
    requestId.value = firstId; // reset restores initial hidden default value
    attribution.value = '{}';
  };
  if (spec.mode === 'registration-etl') {
    const task = makeNode('nwd_registration_task');
    task.options = [{ value: '' }, { value: 'Первичная регистрация ЭТЛ' }];
    form.elements.nwd_registration_task = task;
  }
  if (spec.mode === 'cable-repair') {
    const task = makeNode('nwd_cable_repair_task');
    task.options = [{ value: '' }, { value: 'Монтаж или замена концевой муфты' }];
    form.elements.nwd_cable_repair_task = task;
  }
  const price = makeNode('price'), tel = [makeNode('tel1'), makeNode('tel2')], emailLink = makeNode('email-link'), scopeLink = makeNode('scope-link'), documentLink = makeNode('document-link'), emergencyLink = makeNode('emergency-link');
  const sections = [makeNode('reveal1'), makeNode('reveal2')];
  const target = makeNode('raschet-stoimosti');
  const stickyPanel = makeNode('sticky-panel'), stickyHeader = makeNode('sticky-header');
  const stickyProps = {}, stickyClasses = new Set(), stickyGeometry = { panel: 620, header: 104 };
  stickyPanel.parentElement = { style: { setProperty(key, value) { stickyProps[key] = value; } } };
  stickyPanel.getBoundingClientRect = () => ({ height: stickyGeometry.panel });
  stickyHeader.getBoundingClientRect = () => ({ height: stickyGeometry.header });
  stickyPanel.classList.toggle = (name, enabled) => enabled ? stickyClasses.add(name) : stickyClasses.delete(name);
  let onStickyResize;
  target.scrollIntoView = params => calls.scroll.push(json(params));
  const document = {
    referrer: options.referrer ?? 'https://search.example.invalid/find?q=PRIVATE#PRIVATE',
    documentElement: makeNode('html'),
    querySelector(selector) {
      if (selector === '[data-fn-form]') return options.noForm ? null : form;
      if (selector === '[data-fn-price]') return options.noPrice ? null : price;
      if (selector === '.ill-form-panel') return options.sticky ? stickyPanel : null;
      if (selector === '.page-header') return stickyHeader;
      throw new Error('Unmodelled document selector: ' + selector);
    },
    querySelectorAll(selector) {
      if (selector === 'a[href^="tel:"]') return tel;
      if (selector === 'a[href^="mailto:"]') return [emailLink];
      if (selector === 'a[href="#sostav-dokumentov"]' && spec.mode === 'fire-safety') return [scopeLink];
      if (selector === 'a[href="#sostav-proverki"]' && spec.mode === 'grounding-loop') return [scopeLink];
      if (selector === '.gl-content [data-document]') return [documentLink];
      if (selector === 'a[href="#chto-izmeryaem"]' && spec.mode === 'touch-step-voltage') return [scopeLink];
      if (selector === '.tsv-content [data-document]') return [documentLink];
      if (selector === '.tsv-content a[href="/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah/"]') return [emergencyLink];
      if (selector === '[data-fn-price]') return options.noPrice ? [] : [price];
      if (selector === 'a[href="#pokazateli-kachestva"]' && spec.mode === 'power-quality') return [scopeLink];
      if (selector === 'a[href="#svidetelstvo-etl"]' || selector === 'a[href="#protokol-osveshchennosti"]' || selector === 'a[href="#sostav-ispytaniy"]' || selector === 'a[href="#metody-ispytaniy"]' || selector === 'a[href="#vozmozhnosti-laboratorii"]' || selector === 'a[href="#sostav-pasporta"]' || selector === 'a[href="#protokol-grunta"]' || selector === 'a[href="#sostav-proverki"]' || selector === 'a[href="#sostav-dokumentov"]') return [];
      if (selector === '[data-fn-reveal]') return sections;
      if (selector === 'form') return options.noForm ? [] : [form];
      throw new Error('Unmodelled document selector: ' + selector);
    },
    getElementById(id) { return id === (spec.mode === 'tubular-arrester' ? 'tehnicheskoe-zadanie' : 'raschet-stoimosti') ? (options.noTarget ? null : target) : errors[id] ?? null; },
    addEventListener(type, fn, capture = false) {
      if (!handlers.has(type)) handlers.set(type, []);
      handlers.get(type).push({ fn, capture: capture === true });
    },
    dispatchEvent(event) { for (const { fn } of handlers.get(event.type) ?? []) fn(event); }
  };
  function jquery(obj) {
    return {
      on(events, selector, fn) {
        if (obj === document && typeof selector === 'function') {
          for (const event of events.split(' ')) {
            if (!jqHandlers.has(event)) jqHandlers.set(event, []);
            jqHandlers.get(event).push(selector);
          }
        }
      },
      each() {}, hide() {}, removeAttr() {}, append() {}, css() {}, width() { return 100; },
      height() { return 100; }, scrollTop() { return 0; }
    };
  }
  jquery.fn = {};
  jquery.parseJSON = JSON.parse;
  const prevBefore = raw => { calls.previous.push(raw); return options.previousResult; };
  const prevSuccess = (raw, response) => { calls.foreignSuccess.push([raw, response]); return 'foreign-result'; };
  const context = vm.createContext({
    document, navigator: { ...options.privacy }, URL, URLSearchParams, jQuery: jquery, $: jquery,
    location: { origin, pathname: spec.url, search: options.search ?? '', hash: options.hash ?? '#PRIVATE' },
    sessionStorage: {
      getItem(key) { if (key === 'nwd_current_distribution') return distributionHint; assert.equal(key, storageKey); if (options.storageReadError) throw Error('denied'); return stored; },
      setItem(key, value) { if (key === 'nwd_current_distribution') { distributionHint = value; return; } assert.equal(key, storageKey); if (options.storageWriteError) throw Error('denied'); stored = value; calls.storage.push(JSON.parse(value)); },
      removeItem(key) { if (key === 'nwd_current_distribution') { distributionHint = null; return; } throw Error('Unexpected storage key'); }
    },
    crypto: { getRandomValues(bytes) { bytes.fill(++random); return bytes; } },
    matchMedia(query) { assert.equal(query, '(prefers-reduced-motion: reduce)'); return { matches: !!options.reduce }; },
    setTimeout(fn) { calls.timers.push(fn); },
    CustomEvent: class { constructor(type, opts) { this.type = type; this.detail = opts.detail; } },
    ym(...args) { calls.ym.push(json(args)); },
    gtag(...args) { calls.ga.push(json(args)); },
    diafan_ajax: { tag: 'feedback_add', before: { feedback_add: options.noPrevious ? undefined : prevBefore }, success: { feedback_add: options.noPrevious ? undefined : prevSuccess } }
  });
  context.window = context;
  if (options.sticky) {
    context.innerWidth = 1440;
    context.innerHeight = 900;
    context.ResizeObserver = class { constructor(fn) { onStickyResize = fn; } observe() {} };
    context.addEventListener = (name, fn) => { if (name === 'resize') onStickyResize = fn; };
  }
  if (!options.noObserver) {
    context.IntersectionObserver = class {
      constructor(fn, opts) { this.fn = fn; this.opts = json(opts); observer = this; }
      observe(el) { calls.observes.push(el.id); }
      unobserve(el) { calls.unobserves.push(el.id); }
    };
  }
  if (options.noYm) delete context.ym;
  const load = name => vm.runInContext(source(name), context, { filename: name });
  if (options.integrated) {
    load('site.js');
    context.diafan_ajax.tag = 'feedback_add';
    context.diafan_ajax.before.feedback_add = prevBefore;
    context.diafan_ajax.success.feedback_add = prevSuccess;
    load('lead-forms.js');
  }
  const oldBefore = context.diafan_ajax.before.feedback_add;
  const oldSuccess = context.diafan_ajax.success.feedback_add;
  if (options.noAjax) delete context.diafan_ajax;
  if (options.noJquery) delete context.jQuery;
  // Load the actual service selected by the real shell. The frozen goals,
  // messages and behavior expectations above are unchanged.
  const shell = fs.readFileSync(path.join(__dirname, '../custom/energo/themes', spec.mode.replace(/-/g, '_') + '.php'), 'utf8');
  const shellCalls = [...shell.matchAll(/nwdRenderServicePageShell\('([a-z-]+)'\);/g)];
  assert.equal(shellCalls.length, 1, spec.mode + ': one shared shell call');
  assert.equal(shellCalls[0][1], spec.mode, spec.mode + ': exact mode');
  assert.ok(shell.includes("require_once ABSOLUTE_PATH.'custom/energo/themes/service-page-shell.php';"), spec.mode + ': shared PHP shell');
  const sharedShell = fs.readFileSync(path.join(__dirname, '../custom/energo/themes/service-page-shell.php'), 'utf8');
  const tags = [...sharedShell.matchAll(/<script src="\/custom\/energo\/js\/service-page\.js\?v=<\?php echo filemtime\(ABSOLUTE_PATH\.'custom\/energo\/js\/service-page\.js'\); \?>" data-nwd-service="<\?= \$mode \?>"><\/script>/g)];
  assert.equal(tags.length, 1, spec.mode + ': one versioned service script');
  assert.ok(sharedShell.indexOf('file="scripts"') >= 0 && sharedShell.indexOf('file="scripts"') < tags[0].index, spec.mode + ': common scripts run first');
  assert.ok(!shell.includes('/js/' + spec.asset + '.js') && !sharedShell.includes('/js/' + spec.asset + '.js'), spec.mode + ': old script removed');
  if (!options.noCurrentScript) {
    document.currentScript = { getAttribute: name => name === 'data-nwd-service' ? (options.serviceMode ?? shellCalls[0][1]) : null };
  }
  load('service-page.js');
  document.currentScript = null;
  if (options.integrated) load('google-conversions.js'); // defer: runs after the inline service script
  const getEvent = (type, node, trusted = true) => ({
    type, target: node, isTrusted: trusted, defaultPrevented: false, stopped: false, immediate: false,
    preventDefault() { this.defaultPrevented = true; },
    stopPropagation() { this.stopped = true; },
    stopImmediatePropagation() { this.immediate = true; this.stopped = true; }
  });
  function click(node, trusted = true) {
    node.closest = selector => {
      if (node === price && selector === '[data-fn-price]') return node;
      if (tel.includes(node) && selector === 'a[href^="tel:" i]') return node;
      if (node === button && selector === 'button, input[type="submit"], input[type="image"]') return node;
      return null;
    };
    const ev = getEvent('click', node, trusted);
    for (const { fn, capture } of handlers.get('click') ?? []) {
      if (capture) fn(ev);
      if (ev.immediate) return ev;
    }
    for (const phase of [true, false]) {
      for (const l of node.listeners) if (l.type === 'click' && l.capture === phase) l.fn(ev);
    }
    if (!ev.stopped) for (const { fn, capture } of handlers.get('click') ?? []) if (!capture) fn(ev);
    return ev;
  }
  return {
    calls, context, form, inputs, errors, message, button, price, tel, emailLink, scopeLink, documentLink, emergencyLink, sections, requestId, attribution, click, oldBefore, oldSuccess,
    stickyProps, stickyClasses, stickyGeometry, stickyResize: () => onStickyResize(),
    stored: () => stored, resets: () => resets, observer: () => observer,
    before: (raw = form) => context.diafan_ajax.before.feedback_add(raw),
    success: (payload, raw = form) => context.diafan_ajax.success.feedback_add(raw, payload),
    respond: (payload, raw = form) => context.diafan_ajax.result(raw, JSON.stringify(payload)),
    rawResult: result => context.diafan_ajax.result(form, result),
    nativeSubmit() { const e = getEvent('submit', form); document.dispatchEvent(e); return e; },
    network(event = 'order_ajax_submit.error', raw = form) {
      const [type, namespace] = event.split('.');
      for (const fn of jqHandlers.get(event) ?? []) fn({ type, namespace }, raw);
    },
    gaEvents: () => calls.ga.filter(c => c[0] === 'event').map(c => c[1]),
    snapshot: () => JSON.parse(attribution.value)
  };
}

function expectGoal(app, spec, goal, position = -1) {
  assert.deepEqual(app.calls.ym.at(position), [114341229, 'reachGoal', goal, { service: spec.label, url: origin + spec.url, ...(spec.mode === "paper-insulated-cable" ? {service_id: "030"} : spec.mode === "xlpe-cable" ? {service_id: "031"} : spec.mode === "mobile-hv-lab" ? {service_id: "032"} : spec.mode === "hv-testing" ? {service_id: "033"} : spec.mode === "power-transformer" ? {service_id: "034"} : spec.mode === "instrument-transformer" ? {service_id: "035", service_name: spec.label, service_category: "Электролаборатория", service_type: "electrical_testing"} : spec.mode === "hv-fuse" ? {service_id: "036", service_name: spec.label, service_category: "Электролаборатория", service_type: "electrical_testing"} : spec.mode === "oil-breaker" ? {service_id: "037", service_name: spec.label, service_category: "Электролаборатория", service_type: "electrical_testing"} : spec.mode === "capacitor-testing" ? {service_id: "038", service_name: spec.label, service_category: "Электролаборатория", service_type: "electrical_testing"} : spec.mode === "tubular-arrester" ? {service_id: "039", service_name: spec.label, service_category: "Электролаборатория", service_type: "technical_assessment"} : spec.mode === "power-quality" ? {service_id: "040", service_name: spec.label, service_category: "Электролаборатория", service_type: "power_quality"} : {}) }]);
}

function expectError(app, field, text) {
  const input = app.inputs[field];
  const box = app.errors[input.getAttribute('aria-describedby')];
  assert.equal(input.getAttribute('aria-invalid'), 'true');
  assert.equal(box.textContent, text);
  assert.equal(box.style.display, 'block');
}
function expectMessage(app, text, ok = false) {
  assert.equal(app.message.textContent, text);
  assert.equal(app.message.className, ok ? 'nwd-lead-success' : 'nwd-lead-error');
  assert.equal(app.message.getAttribute('role'), ok ? 'status' : 'alert');
}

test('frozen catalog contains all 41 distinct modes and scoped goals in the 3/4/1/33 groups', () => {
  assert.equal(services.length, 41);
  for (const key of ['mode','asset','url']) assert.equal(new Set(services.map(s => s[key])).size, 41);
  assert.deepEqual(['A','B','C','D'].map(group => services.filter(s => s.group === group).length), [3,4,1,33]);
  // Services 030/031 intentionally share goal names; the payload checks below
  // distinguish them by service_id. All other goals must remain unique.
  for (const [key, count, sharedGoal] of [
    ['price', 41, 'click_calculate'],
    ['submit', 41, 'generate_lead'],
    ['tel', 22, 'click_phone']
  ]) {
    const goals = services.map(s => s[key]).filter(Boolean);
    assert.equal(goals.length, count, key + ': exact goal inventory');
    assert.equal(new Set(goals).size, count - (key === 'price' ? 9 : 10), key + ': no unexpected duplicates');
    assert.deepEqual(services.filter(s => s[key] === sharedGoal).map(s => s.mode).sort(),
      ['capacitor-testing', 'hv-fuse', 'hv-testing', 'instrument-transformer', 'mobile-hv-lab', 'oil-breaker', 'paper-insulated-cable', 'power-quality', 'power-transformer', ...(key === 'price' ? [] : ['tubular-arrester']), 'xlpe-cable'], key + ': shared goal inventory');
  }
  // Unknown identifiers, prototype names and absence of a selecting script
  // must not attach handlers or modify attribution on unrelated pages.
  for (const opts of [{ noCurrentScript: true }, { serviceMode: 'constructor' }, { serviceMode: '__proto__' }, { serviceMode: 'unlisted' }]) {
    const app = page(services[0], { ...opts, search: '?gclid=example' });
    assert.equal(app.context.diafan_ajax.before.feedback_add, app.oldBefore);
    assert.equal(app.context.diafan_ajax.success.feedback_add, app.oldSuccess);
    assert.equal(app.price.listeners.length, 0);
    assert.deepEqual(app.calls.storage, []);
    assert.deepEqual(app.snapshot(), {});
  }
});

for (const spec of services) {
  const modeFailure = ["single-line","registration-etl","illumination","industrial","cable-repair","grounding-passport","soil-resistivity","protection-operation","phasing-ru","occupational-safety","fire-safety","grounding-loop","touch-step-voltage","paper-insulated-cable","xlpe-cable","mobile-hv-lab","hv-testing","power-transformer","instrument-transformer","hv-fuse","oil-breaker","capacitor-testing","tubular-arrester","power-quality"].includes(spec.mode) ? "Не удалось отправить заявку. Попробуйте ещё раз или позвоните нам по номеру 8 800 201-20-69." : failure;
  const modePhoneEmpty = ["single-line","registration-etl","illumination","industrial","cable-repair","grounding-passport","soil-resistivity","protection-operation","phasing-ru","occupational-safety","fire-safety","grounding-loop","touch-step-voltage","paper-insulated-cable","xlpe-cable","mobile-hv-lab","hv-testing","power-transformer","instrument-transformer","hv-fuse","oil-breaker","capacitor-testing","tubular-arrester","power-quality"].includes(spec.mode) ? "Укажите номер телефона для связи." : phoneEmpty;
  const modePhoneInvalid = ["single-line","registration-etl","illumination","industrial","cable-repair","grounding-passport","soil-resistivity","protection-operation","phasing-ru","occupational-safety","fire-safety","grounding-loop","touch-step-voltage","paper-insulated-cable","xlpe-cable","mobile-hv-lab","hv-testing","power-transformer","instrument-transformer","hv-fuse","oil-breaker","capacitor-testing","tubular-arrester","power-quality"].includes(spec.mode) ? "Проверьте правильность номера телефона." : phoneInvalid;
  test(spec.mode + ': click, capture, missing anchor, reduced motion and Yandex payload', () => {
    for (const opts of [{}, { reduce: true }, { noTarget: true }, { noForm: true }, { noAjax: true }, { noJquery: true }]) {
      const app = page(spec, opts);
      if (opts.noForm || opts.noJquery) {
        assert.equal(app.context.diafan_ajax.before.feedback_add, app.oldBefore);
        assert.equal(app.context.diafan_ajax.success.feedback_add, app.oldSuccess);
      }
      if (opts.noForm || opts.noAjax || opts.noJquery) assert.equal(app.attribution.value, '{}');
      const event = app.click(app.price);
      assert.equal(app.price.listeners[0].capture, spec.group === 'D');
      expectGoal(app, spec, spec.price);
      const scrolls = spec.group === 'D' && !opts.noTarget;
      assert.equal(event.defaultPrevented, scrolls);
      assert.equal(event.stopped, scrolls);
      assert.deepEqual(app.calls.scroll, scrolls ? [{ behavior: opts.reduce ? 'auto' : 'smooth', block: 'start' }] : []);
      app.tel.forEach(node => app.click(node));
      assert.equal(app.calls.ym.length, spec.tel ? 3 : 1);
      if (spec.tel) { expectGoal(app, spec, spec.tel, 1); expectGoal(app, spec, spec.tel, 2); }
    }
    const withoutPrice = page(spec, { noPrice: true });
    assert.equal(withoutPrice.price.listeners.length, 0);
    withoutPrice.click(withoutPrice.price);
    assert.deepEqual(withoutPrice.calls.ym, []);
    const withoutYm = page(spec, { noYm: true });
    withoutYm.click(withoutYm.price);
    withoutYm.success({ result: 'success' });
    expectMessage(withoutYm, spec.success, true);
  });

  test(spec.mode + ': reveal only in group A with IntersectionObserver and no reduced motion', () => {
    for (const opts of [{}, { reduce: true }, { noObserver: true }, { noForm: true }]) {
      const app = page(spec, opts);
      const active = spec.group === 'A' && !opts.reduce && !opts.noObserver;
      assert.equal(Boolean(app.observer()), active);
      assert.equal(app.context.document.documentElement.classList.contains('fn-motion'), active);
      assert.deepEqual(app.calls.observes, active ? ['reveal1','reveal2'] : []);
      if (active) {
        assert.deepEqual(app.observer().opts, { threshold: 0.04 });
        app.observer().fn([{ target: app.sections[0], isIntersecting: false }, { target: app.sections[1], isIntersecting: true }]);
        assert.equal(app.sections[0].classList.contains('fn-visible'), false);
        assert.equal(app.sections[1].classList.contains('fn-visible'), true);
        assert.deepEqual(app.calls.unobserves, ['reveal2']);
      }
    }
  });

  test(spec.mode + ': attribution allowlist, limits, storage, privacy and cross-page retention', () => {
    const previous = JSON.stringify({ utm_source: 'old', gclid: 'old-id', unknown: 'discard' });
    const cases = [
      ['untagged', { stored: previous }, { utm_source: 'old', gclid: 'old-id' }, [{ utm_source: 'old', gclid: 'old-id' }]],
      ['tagged resets old', { stored: previous, search: '?utm_source=new&utm_medium=cpc&utm_campaign=test&utm_content=a&utm_term=b&yclid=y&gclid=g&private=x' }, { utm_source: 'new', utm_medium: 'cpc', utm_campaign: 'test', utm_content: 'a', utm_term: 'b', yclid: 'y', gclid: 'g' }, null],
      ['empty tagged', { stored: previous, search: '?utm_source=' }, {}, []],
      ['query bounds', { search: '?utm_source=' + 'a'.repeat(256) + '&utm_medium=' + 'b'.repeat(257) + '&gclid=%00x&yclid=%7Fx&utm_term=ok' }, { utm_source: 'a'.repeat(256), utm_term: 'ok' }, null],
      ['duplicate parameter first', { search: '?utm_source=first&utm_source=second' }, { utm_source: 'first' }, null],
      ['stored types and bounds', { stored: JSON.stringify({ utm_source: false, utm_medium: 12, utm_content: ['x'], utm_term: '', gclid: 'x'.repeat(257), yclid: 'ok' }) }, { utm_term: '', yclid: 'ok' }, null],
      ['invalid json', { stored: '{bad' }, {}, []],
      ['null storage', { stored: 'null' }, {}, []],
      ['array storage', { stored: '["x"]' }, {}, []],
      ['storage denied read', { stored: previous, storageReadError: true, search: '?gclid=new' }, { gclid: 'new' }, null],
      ['storage denied write', { storageWriteError: true, search: '?gclid=new' }, { gclid: 'new' }, []],
      ['GPC', { stored: previous, search: '?utm_source=new', privacy: { globalPrivacyControl: true } }, {}, []],
      ['DNT', { stored: previous, privacy: { doNotTrack: '1' } }, {}, []]
    ];
    for (const [label, opts, expected, writes] of cases) {
      const app = page(spec, opts);
      assert.deepEqual(app.snapshot(), expected, label);
      assert.deepEqual(app.calls.storage, writes ?? [expected], label);
      // The old key is deliberately not removed when the current clean value is empty.
      if ((label === 'empty tagged' || label === 'GPC' || label === 'DNT')) assert.equal(app.stored(), previous, label);
      app.success({ result: 'success' });
      assert.deepEqual(app.snapshot(), expected, label + ': reset restores attribution');
    }
  });

  test(spec.mode + ': field validation, focus, existing before handler and foreign form', () => {
    const cases = [
      ['', '', true, true, 'phone', modePhoneEmpty],
      ['123456789', '', true, true, 'phone', modePhoneInvalid],
      ['1234567890123456', '', true, true, 'phone', modePhoneInvalid],
      ['+7 999-abc', '', true, true, 'phone', modePhoneInvalid],
      ['1'.repeat(10) + ' '.repeat(31) + '2', '', true, true, 'phone', modePhoneInvalid],
      ['1234567890', '', true, true, null, null],
      ['123456789012345', '', true, true, null, null],
      ['+7 (999) 000-00-00', 'wrong', false, true, 'email', emailInvalid],
      ['+7 (999) 000-00-00', '', false, false, 'consent', consentInvalid],
      ['+7 (999) 000-00-00', 'test@example.invalid', true, true, null, null]
    ];
    for (const [phone, email, emailValid, consent, invalid, error] of cases) {
      const app = page(spec, { previousResult: 'native-result' });
      Object.assign(app.inputs.phone, { value: phone });
      app.inputs.email.value = email; app.inputs.email.validity.valid = emailValid;
      app.inputs.consent.checked = consent;
      const wrapped = { jquery: '2.0.3', 0: app.form };
      if (invalid) {
        assert.equal(app.before(wrapped), false);
        expectError(app, invalid, error);
        assert.deepEqual(app.calls.focus, [app.inputs[invalid].id]);
        assert.deepEqual(app.calls.previous, []);
      } else {
        assert.equal(app.before(wrapped), 'native-result');
        assert.equal(app.calls.previous[0], wrapped);
        assert.deepEqual(app.calls.focus, []);
      }
    }
    const all = page(spec, { previousResult: false });
    all.inputs.phone.value = ''; all.inputs.email.value = 'bad'; all.inputs.email.validity.valid = false; all.inputs.consent.checked = false;
    assert.equal(all.before(), false);
    expectError(all, 'phone', modePhoneEmpty); expectError(all, 'email', emailInvalid); expectError(all, 'consent', consentInvalid);
    assert.deepEqual(all.calls.focus, ['p42']);
    all.inputs.phone.value = '1234567890'; all.inputs.email.value = ''; all.inputs.consent.checked = true;
    assert.equal(all.before(), false); // native handler remains authoritative
    assert.equal(all.calls.previous.length, 1);
    for (const input of Object.values(all.inputs)) assert.equal(input.hasAttribute('aria-invalid'), false);
    for (const box of Object.values(all.errors)) { assert.equal(box.textContent, ''); assert.equal(box.style.display, 'none'); }
    const foreign = { jquery: '2.0.3', 0: {} };
    assert.equal(all.before(foreign), false);
    assert.equal(all.calls.previous.at(-1), foreign);
    const missing = page(spec, { noPrevious: true });
    assert.equal(missing.before(), false);
    assert.equal(missing.before(foreign), false);
    assert.equal(missing.success({ result: 'success' }, foreign), undefined);
  });

  test(spec.mode + ': server field/global errors, network failure, retry and request IDs', () => {
    const app = page(spec, { search: '?utm_source=example' });
    const raw = { jquery: '2.0.3', 0: app.form };
    assert.equal(app.success({ errors: { p42: 'Server phone', p43: 'Server email' } }, raw), false);
    expectError(app, 'phone', 'Server phone'); expectError(app, 'email', 'Server email');
    assert.deepEqual(app.calls.focus, ['p42']);
    assert.equal(app.success({ result: 'error', errors: { 0: '<not-html>' } }), false);
    expectMessage(app, '<not-html>');
    assert.equal(app.success({ errors: { unknown_field: 'Unknown field message' } }), false);
    expectMessage(app, 'Unknown field message');
    for (const response of [null, undefined, {}, { result: 'error', errors: {} }]) {
      assert.equal(app.success(response), false);
      expectMessage(app, modeFailure);
    }
    app.network('order_ajax_submit.error', raw);
    expectMessage(app, modeFailure);
    assert.deepEqual(app.calls.ym, []);
    assert.equal(app.resets(), 0);
    assert.equal(app.requestId.value, firstId);
    // Foreign forms must use the previous acknowledgement, not the service inline UI.
    const foreign = { jquery: '2.0.3', 0: {} };
    const payload = { result: 'success' };
    assert.equal(app.success(payload, foreign), 'foreign-result');
    assert.equal(app.calls.foreignSuccess[0][0], foreign);
    assert.equal(app.calls.foreignSuccess[0][1], payload);
    app.message.textContent = 'preserve foreign state';
    app.network('order_ajax_submit.error', foreign);
    assert.equal(app.message.textContent, 'preserve foreign state');
    assert.equal(app.success({ result: 'success', nwd_submission: 'lead' }, raw), false);
    expectMessage(app, spec.success, true);
    assert.equal(app.resets(), 1);
    assert.equal(app.requestId.value, '01'.repeat(16));
    assert.deepEqual(app.snapshot(), { utm_source: 'example' });
    expectGoal(app, spec, spec.submit);
    app.requestId.value = firstId; // same request id: Set suppresses another YM call
    assert.equal(app.success({ result: 'success' }), false);
    assert.equal(app.calls.ym.length, 1);
    assert.equal(app.requestId.value, '02'.repeat(16));
    // A genuinely different identifier can be counted. This does not claim
    // deduplication of arbitrary repeated callbacks after the ID is rotated.
    app.success({ result: 'success' });
    assert.equal(app.calls.ym.length, 2);
    assert.equal(app.requestId.value, '03'.repeat(16));
    expectGoal(app, spec, spec.submit);
  });

  test(spec.mode + ': real site.js / common lead guard / GA4 acceptance and replay', () => {
    const app = page(spec, { integrated: true, search: '?phone=PRIVATE&utm_source=example' });
    assert.equal(app.before(), false, 'without trusted activation');
    assert.equal(app.nativeSubmit().defaultPrevented, true);
    assert.equal(app.click(app.button, false).defaultPrevented, true);
    assert.equal(app.before(), false, 'synthetic click blocked');
    app.click(app.button);
    assert.equal(app.nativeSubmit().defaultPrevented, false);
    assert.equal(app.before(), undefined, 'real common guard accepts the trusted attempt');
    assert.equal(app.form.getAttribute('aria-busy'), 'true');
    assert.equal(app.button.disabled, true);
    assert.equal(app.click(app.button).defaultPrevented, true, 'concurrent submit blocked');
    assert.equal(app.before(), false);
    app.respond({ result: 'error', errors: { p42: 'Server rejected' } });
    assert.deepEqual(app.gaEvents(), []);
    assert.deepEqual(app.calls.ym, []);
    app.network('order_ajax_submit.error');
    expectMessage(app, modeFailure);
    assert.equal(app.button.disabled, false);
    assert.equal(app.form.hasAttribute('aria-busy'), false);
    app.click(app.button);
    assert.equal(app.before(), undefined);
    const previousId = app.requestId.value;
    assert.equal(app.respond({ result: 'success', nwd_submission: 'lead', privateField: 'PRIVATE' }), false);
    assert.notEqual(app.requestId.value, previousId);
    expectMessage(app, spec.success, true);
    assert.deepEqual(app.gaEvents(), ['generate_lead']);
    expectGoal(app, spec, spec.submit);
    assert.equal(app.resets(), 1);
    app.network('order_ajax_submit.after_last');
    assert.equal(app.button.disabled, false);
    app.respond({ result: 'success' }); // replay response lacks accepted marker
    assert.deepEqual(app.gaEvents(), ['generate_lead']);
    assert.equal(app.rawResult('not JSON'), false);
    assert.deepEqual(app.gaEvents(), ['generate_lead']);
    app.click(app.price);
    app.click(app.tel[0]);
    assert.deepEqual(app.gaEvents(), ['generate_lead', 'price_click', 'phone_click']);
    assert.deepEqual(app.calls.ga.filter(c => c[0] === 'config'), [['config','G-YJ6FP6FJJZ',{ send_page_view: false }]]);
    assert.ok(!JSON.stringify(app.calls.ga).includes('PRIVATE'));
    assert.ok(!JSON.stringify(app.calls.ym).includes('PRIVATE'));
    for (const setting of [{ globalPrivacyControl: true }, { doNotTrack: '1' }]) {
      const privacy = page(spec, { integrated: true, privacy: setting, search: '?utm_source=suppressed' });
      privacy.click(privacy.price);
      privacy.respond({ result: 'success', nwd_submission: 'lead' });
      assert.deepEqual(privacy.gaEvents(), []);
      assert.deepEqual(privacy.snapshot(), {});
      expectMessage(privacy, spec.success, true);
      // YM and GA4 have different existing contracts; do not silently change them.
      if (['xlpe-cable','mobile-hv-lab','hv-testing','power-transformer','instrument-transformer','hv-fuse','oil-breaker','capacitor-testing','tubular-arrester','power-quality'].includes(spec.mode)) { assert.deepEqual(privacy.calls.ym, []); }
      else { expectGoal(privacy, spec, spec.price, 0); expectGoal(privacy, spec, spec.submit, 1); }
    }
    for (const opts of [{ nativeValid: false }, { previousResult: false }]) {
      const blocked = page(spec, { integrated: true, ...opts });
      blocked.click(blocked.button);
      assert.equal(blocked.before(), false);
      assert.equal(blocked.form.hasAttribute('aria-busy'), false);
      assert.equal(blocked.button.disabled, false);
      assert.deepEqual(blocked.gaEvents(), []);
      assert.deepEqual(blocked.calls.ym, []);
    }
  });
}

test('RU equipment link selects the native choice without replacing it with invalid data', () => {
  const app = page(services.find(s => s.mode === 'phasing-ru'));
  app.form.elements.nwd_ru_equipment={value:'',options:[{value:'ГРЩ'},{value:'ВРУ'}]};
  app.price.setAttribute('data-equip','ГРЩ');
  app.click(app.price);
  assert.equal(app.form.elements.nwd_ru_equipment.value,'ГРЩ');
  app.price.setAttribute('data-equip','invalid');
  app.click(app.price);
  assert.equal(app.form.elements.nwd_ru_equipment.value,'ГРЩ');
});

test('registration link selects a permitted native task', () => {
  const app = page(services.find(s => s.mode === 'registration-etl'));
  app.price.setAttribute('data-fn-task', 'Первичная регистрация ЭТЛ');
  app.click(app.price);
  assert.equal(app.form.elements.nwd_registration_task.value, 'Первичная регистрация ЭТЛ');
  app.price.setAttribute('data-fn-task', 'unknown');
  app.click(app.price);
  assert.equal(app.form.elements.nwd_registration_task.value, 'Первичная регистрация ЭТЛ');
});

test('illumination sticky form follows header and disables when it cannot fit', () => {
  const app = page(services.find(s => s.mode === 'illumination'), {sticky: true});
  assert.equal(app.stickyProps['--ill-sticky-top'], '124px');
  assert.ok(app.stickyClasses.has('ill-sticky-ready'));
  app.stickyGeometry.panel = 800;
  app.stickyResize();
  assert.ok(!app.stickyClasses.has('ill-sticky-ready'));
  app.stickyGeometry.panel = 620;
  app.stickyGeometry.header = 150;
  app.stickyResize();
  assert.equal(app.stickyProps['--ill-sticky-top'], '170px');
  assert.ok(app.stickyClasses.has('ill-sticky-ready'));
  app.context.innerWidth = 800;
  app.stickyResize();
  assert.ok(!app.stickyClasses.has('ill-sticky-ready'));
  app.context.innerWidth = 1440;
  app.context.innerHeight = 690;
  app.stickyResize();
  assert.ok(!app.stickyClasses.has('ill-sticky-ready'));
});

test('industrial filters, seven independently openable zones and two bounded sticky panels', () => {
  function node(dataset = {}, height = 100) {
    const attrs = {}, events = {}, classes = new Set();
    return {dataset, height, attrs, classes, open: false, hidden: false,
      classList: {toggle(name, on) { if (on) classes.add(name); else classes.delete(name); }},
      setAttribute(k,v) {attrs[k]=v;}, addEventListener(k,f) {events[k]=f;},
      fire(k) {events[k]();}, getBoundingClientRect() {return {height: this.height, top: 200};},
      scrollIntoView() {this.scrolled=true;}};
  }
  const filters=['all','distribution','lines','equipment','protection'].map(filter=>node({filter}));
  const rows=['distribution','distribution','lines','protection','protection','lines','equipment','equipment','protection','protection','distribution','equipment'].map(category=>node({category}));
  const zones=Array.from({length:7},(_,i)=>node({zone:String(i+1)}));
  const details=zones.map(z=>node({zoneDetail:z.dataset.zone}));
  details[0].open=true;
  const controls=node(), status=node(), map=node({},530), form=node({},620), header=node({},104), props={};
  controls.hidden=true;controls.querySelectorAll=()=>filters;
  const root={style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'.ind-equipment-controls':controls,'.ind-equipment-status':status})[s],
    querySelectorAll:s=>({'.ind-equipment-table tbody tr':rows,'[data-zone]':zones,'[data-zone-detail]':details,'.ind-facility-figure, .ind-form-panel':[map,form]})[s]};
  let resize;
  const window={innerWidth:1440,innerHeight:900,addEventListener:(name,cb)=>{assert.equal(name,'resize');resize=cb;},
    matchMedia:()=>({matches:false}),ResizeObserver:class{observe(){}}};
  const document={querySelector:s=>({'.ind-content':root,'.page-header':header})[s]};
  vm.runInNewContext(source('industrial-interactions.js'),{window,document});
  assert(!controls.hidden);assert.equal(rows.filter(row=>!row.hidden).length,12);
  filters[1].fire('click');assert.equal(rows.filter(row=>!row.hidden).length,3);assert.equal(filters[1].attrs['aria-pressed'],'true');
  filters[4].fire('click');assert.equal(rows.filter(row=>!row.hidden).length,4);
  filters[0].fire('click');assert.equal(rows.filter(row=>!row.hidden).length,12);
  zones[6].fire('click');assert(details[6].open && details[0].open);assert.equal(zones[6].attrs['aria-pressed'],'true');
  details[2].open=true;details[2].fire('toggle');assert.equal(zones[2].attrs['aria-pressed'],'true');
  details[2].open=false;details[2].fire('toggle');assert.equal(zones[0].attrs['aria-pressed'],'true');
  const ready='ind-sticky-ready';
  assert(map.classes.has(ready)&&form.classes.has(ready));assert.equal(props['--ind-scroll-offset'],'124px');
  window.innerHeight=730;resize();assert(map.classes.has(ready)&&!form.classes.has(ready));
  window.innerHeight=620;resize();assert(!map.classes.has(ready)&&!form.classes.has(ready));
  window.innerHeight=900;window.innerWidth=768;resize();assert(!map.classes.has(ready)&&!form.classes.has(ready));
  window.innerWidth=1440;header.height=150;resize();assert.equal(props['--ind-scroll-offset'],'170px');assert(map.classes.has(ready)&&form.classes.has(ready));
});

test('cable repair CTA selects permitted work type and preserves user choice on generic CTA', () => {
  const app = page(services.find(s => s.mode === 'cable-repair'));
  const field = app.form.elements.nwd_cable_repair_task;
  app.price.setAttribute('data-fn-task', 'Монтаж или замена концевой муфты');
  app.click(app.price);
  assert.equal(field.value, 'Монтаж или замена концевой муфты');
  app.price.setAttribute('data-fn-task', 'unknown');
  app.click(app.price);
  assert.equal(field.value, 'Монтаж или замена концевой муфты');
  app.price.removeAttribute('data-fn-task');
  app.click(app.price);
  assert.equal(field.value, 'Монтаж или замена концевой муфты');
});

test('cable repair diagram, joint selection, transition note and viewport-bound sticky panels', () => {
  function node(dataset = {}, height = 100) {
    const attrs = {}, events = {}, classes = new Set();
    return {dataset, height, attrs, classes, open: false, value: '', textContent: '',
      classList: {toggle(name,on) { if (on) classes.add(name); else classes.delete(name); }},
      setAttribute(k,v) {attrs[k]=v;}, removeAttribute(k) {delete attrs[k];},
      addEventListener(k,f) {events[k]=f;}, fire(k) {events[k]();},
      getBoundingClientRect() {return {height: this.height};}};
  }
  const network=node(), label=node(), result=node(), status=node(), cta=node(), message=node();
  const map=node({},480), formPanel=node({},640), header=node({},104), props={};
  const faults=['span','core','sheath','joint','end'].map((location,i)=>{
    const detail=node({location});const heading=node(), text=node();
    heading.textContent='fault '+i;text.textContent='repair '+i;
    detail.querySelector=s=>s==='summary h3'?heading:text;
    return detail;
  });
  faults[0].open=true;
  const choices=[['joint','Монтаж или замена соединительной муфты'],['end','Монтаж или замена концевой муфты'],['transition','Монтаж или замена соединительной муфты']].map(([type,taskValue])=>{
    const button=node({type,taskValue}),card=node(),span=node();
    button.firstChild=node();button.closest=()=>card;button.querySelector=()=>span;
    return button;
  });
  const form={querySelector:s=>s==='[data-fn-field="textarea"]'?message:null};
  const root={style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'.cr-fault-network':network,'#fault-label':label,'#fault-result':result,'#muft-status':status,'.cr-muft-cta':cta,'[data-fn-form]':form})[s],
    querySelectorAll:s=>({'.cr-fault-detail':faults,'.cr-muft-pick':choices,'.cr-fault-figure, .cr-form-panel':[map,formPanel]})[s]};
  let resize;
  const window={innerWidth:1440,innerHeight:900,addEventListener:(name,cb)=>{assert.equal(name,'resize');resize=cb;},
    ResizeObserver:class{observe(){}}};
  const document={querySelector:s=>({'.cr-content':root,'.page-header':header})[s]};
  vm.runInNewContext(source('cable-repair-interactions.js'),{window,document});
  assert.equal(network.dataset.active,'span');
  faults[3].open=true;faults[3].fire('toggle');assert.equal(network.dataset.active,'joint');assert.equal(label.textContent,'fault 3');
  faults[3].open=false;faults[3].fire('toggle');assert.equal(network.dataset.active,'span');
  choices[1].fire('click');assert.equal(cta.attrs['data-fn-task'],'Монтаж или замена концевой муфты');
  choices[2].fire('click');assert.equal(choices[1].attrs['aria-pressed'],'false');assert.equal(cta.attrs['data-fn-task'],'Монтаж или замена соединительной муфты');
  message.value='Сведения заказчика';cta.fire('click');cta.fire('click');
  assert.equal(message.value,'Сведения заказчика\nПереходная муфта — требуется подбор совместимости.');
  choices[2].fire('click');assert.equal(cta.attrs['data-fn-task'],undefined);
  assert.equal(props['--cable-sticky-top'],'124px');
  assert(map.classes.has('cr-cable-sticky-ready') && formPanel.classes.has('cr-cable-sticky-ready'));
  window.innerHeight=730;resize();assert(map.classes.has('cr-cable-sticky-ready') && !formPanel.classes.has('cr-cable-sticky-ready'));
  window.innerWidth=390;resize();assert(!map.classes.has('cr-cable-sticky-ready') && !formPanel.classes.has('cr-cable-sticky-ready'));
});

test('grounding passport table selection, non-destructive task prefill and sticky viewport eligibility', () => {
  function node(dataset = {}, height = 100) {
    const attrs = {}, events = {}, classes = new Set();
    return {dataset, height, attrs, classes, value: '', textContent: '',
      classList: {toggle(name,on) { if (on) classes.add(name); else classes.delete(name); }},
      setAttribute(k,v) {attrs[k]=v;}, addEventListener(k,f) {events[k]=f;}, fire(k) {events[k]();},
      getBoundingClientRect() {return {height: this.height};}};
  }
  const map=node(), label=node(), result=node(), description=node();
  const figure=node({},510), panel=node({},630), header=node({},104), props={};
  const rows=['building','rods','document'].map((zone,i)=>{
    const row=node({zone}), button=node(), cell=node();
    button.firstChild={textContent:'Section '+i};
    cell.textContent='Description '+i;
    row.querySelector=s=>s==='button'?button:cell;
    return row;
  });
  const links=['С нуля','Восстановление','Актуализация'].map(purpose=>node({purpose}));
  const form={querySelector:s=>s==='[data-fn-field="textarea"]'?description:null};
  const root={style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'.gp-ground-map':map,'#ground-label':label,'#ground-result':result,'[data-fn-form]':form})[s],
    querySelectorAll:s=>({'.gp-passport-row':rows,'[data-purpose]':links,'.gp-ground-figure, .gp-form-panel':[figure,panel]})[s]};
  let resize;
  const window={innerWidth:1440,innerHeight:900,addEventListener:(name,cb)=>{assert.equal(name,'resize');resize=cb;},
    ResizeObserver:class{observe(){}}};
  const document={querySelector:s=>({'.gp-content':root,'.page-header':header})[s]};
  vm.runInNewContext(source('grounding-passport-interactions.js'),{window,document});
  rows[1].querySelector('button').fire('click');
  assert.equal(map.dataset.active,'rods');assert.equal(label.textContent,'Section 1');assert.equal(result.textContent,'Description 1');
  assert(rows[1].classes.has('gp-selected'));assert.equal(rows[0].querySelector('button').attrs['aria-pressed'],'false');
  rows[2].querySelector('button').fire('click');assert.equal(map.dataset.active,'document');assert(!rows[1].classes.has('gp-selected'));
  links[0].fire('click');assert.equal(description.value,'Задача: С нуля.');
  links[1].fire('click');assert.equal(description.value,'Задача: Восстановление.');
  description.value='Описание заказчика';links[2].fire('click');assert.equal(description.value,'Описание заказчика');
  assert.equal(props['--ground-sticky-top'],'124px');
  assert(figure.classes.has('gp-ground-sticky-ready') && panel.classes.has('gp-ground-sticky-ready'));
  window.innerHeight=730;resize();assert(figure.classes.has('gp-ground-sticky-ready') && !panel.classes.has('gp-ground-sticky-ready'));
  window.innerWidth=390;resize();assert(!figure.classes.has('gp-ground-sticky-ready') && !panel.classes.has('gp-ground-sticky-ready'));
});

test('soil resistivity plan, Wenner diagram spacing, and viewport-bounded sticky panels', () => {
  function node(dataset = {}, height = 100) {
    const attrs = {}, events = {}, classes = new Set();
    return {dataset, height, attrs, classes, textContent: '',
      classList: {toggle(name,on) { if (on) classes.add(name); else classes.delete(name); }},
      setAttribute(k,v) {attrs[k]=v;}, removeAttribute(k) {delete attrs[k];},
      addEventListener(k,f) {events[k]=f;}, fire(k) {events[k]();},
      getBoundingClientRect() {return {height: this.height};}};
  }
  const points=['1','2'].map(point=>node({point}));
  const spacing=['near','far'].map(spacing=>node({spacing}));
  const diagrams=['near','far'].map(method=>node({method}));
  diagrams[1].setAttribute('hidden','');
  const label=node(), description=node(), caption=node(), figure=node({},510), panel=node({},630), header=node({},104), props={};
  const interestHandlers={}, interestEvents=[], interestGoals=[];
  const root={addEventListener:(type, cb)=>{interestHandlers[type]=cb;},style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'#soil-point-name':label,'#soil-point-description':description,'#soil-method-caption':caption})[s],
    querySelectorAll:s=>({'[data-point]':points,'[data-spacing]':spacing,'[data-method]':diagrams,'.sr-soil-plan, .sr-form-panel':[figure,panel]})[s]};
  let resize;
  const window={location:{origin:'https://nwdelectricity.ru',pathname:'/services/izmerenie-udelnogo-soprotivleniya-grunta/'},navigator:{},CustomEvent:class{constructor(type,options){this.type=type;this.detail=options.detail;}},ym:(...args)=>interestGoals.push(args),innerWidth:1440,innerHeight:900,addEventListener:(name,cb)=>{assert.equal(name,'resize');resize=cb;},
    ResizeObserver:class{observe(){}}};
  const document={dispatchEvent:e=>interestEvents.push(e.detail),querySelector:s=>({'.sr-content':root,'.page-header':header})[s]};
  vm.runInNewContext(source('soil-resistivity-interactions.js'),{window,document});
  const target={closest:()=>({dataset:{soilInterest:'soil_protocol_click'}})};
  interestHandlers.click({isTrusted:true,target});
  interestHandlers.click({isTrusted:false,target});
  interestHandlers.input({isTrusted:true,target});
  interestHandlers.input({isTrusted:true,target});
  assert.deepEqual(interestEvents,['soil_protocol_click','soil_form_start']);
  assert.deepEqual(interestGoals.map(args=>args[2]),interestEvents);
  window.navigator.globalPrivacyControl=true;interestHandlers.click({isTrusted:true,target});
  assert.equal(interestEvents.length,2);
  points[1].fire('click');
  assert.match(label.textContent,/Т-02/);
  assert.match(description.textContent,/электрооборудования/);
  assert.equal(points[0].attrs['aria-pressed'],'false');
  assert.equal(points[1].attrs['aria-pressed'],'true');
  points[0].fire('click');assert.match(label.textContent,/Т-01/);
  spacing[1].fire('click');
  assert.equal(spacing[1].attrs['aria-pressed'],'true');
  assert.equal(diagrams[0].attrs.hidden,'');
  assert.equal(diagrams[1].attrs.hidden,undefined);
  assert.match(caption.textContent,/более глубоких/);
  spacing[0].fire('click');assert.equal(diagrams[0].attrs.hidden,undefined);
  assert.equal(props['--soil-sticky-top'],'124px');
  assert(figure.classes.has('sr-soil-sticky-ready') && panel.classes.has('sr-soil-sticky-ready'));
  window.innerHeight=730;resize();assert(figure.classes.has('sr-soil-sticky-ready') && !panel.classes.has('sr-soil-sticky-ready'));
  window.innerWidth=390;resize();assert(!figure.classes.has('sr-soil-sticky-ready') && !panel.classes.has('sr-soil-sticky-ready'));
});

test('soil interest extends the existing GA4 tracker with fixed event names and no extra page view', () => {
  const calls=[],handlers={};
  const document={referrer:'https://example.invalid/?name=PRIVATE',addEventListener:(name,cb)=>{handlers[name]=cb;}};
  const location={origin:'https://nwdelectricity.ru',pathname:'/services/izmerenie-udelnogo-soprotivleniya-grunta/'};
  const navigator={};
  const window={gtag:(...args)=>{calls.push(json(args));}};
  vm.runInNewContext(source('google-conversions.js'),{window,document,location,navigator});
  handlers['nwd:soil-interest']({detail:'soil_certificate_click'});
  handlers['nwd:soil-interest']({detail:'PRIVATE'});
  handlers['nwd:soil-interest']({detail:'soil_form_start'});
  assert.deepEqual(calls.map(x=>[x[0],x[1]]),[['config','G-YJ6FP6FJJZ'],['event','soil_certificate_click'],['event','soil_form_start']]);
  assert.ok(!JSON.stringify(calls).includes('PRIVATE'));
  navigator.doNotTrack='1';handlers['nwd:soil-interest']({detail:'soil_email_click'});
  navigator.doNotTrack='0';location.pathname='/services/';handlers['nwd:soil-interest']({detail:'soil_protocol_click'});
  assert.equal(calls.length,3);
});

test('protection diagrams, scope selections and bounded sticky panels', () => {
  function node(dataset = {}, height = 0) {
    const listeners = {}, attrs = {}, classes = new Set();
    return {dataset, attrs, classes, textContent: '', addEventListener:(type, cb)=>{listeners[type]=cb;},
      fire:type=>listeners[type](), setAttribute:(name,value)=>{attrs[name]=value;}, removeAttribute:name=>{delete attrs[name];},
      classList:{toggle:(name,on)=>on?classes.add(name):classes.delete(name)},
      getBoundingClientRect:()=>({height}), querySelector:sel=>({textContent:sel==='strong'?'Время отключения':'Учитываем параметры защиты'})};
  }
  const buttons=['TN','TT','IT','TN','TT','IT'].map(network=>node({network}));
  const cards=['TN','TT','IT'].map(networkCard=>node({networkCard}));
  const diagrams=['TN','TT','IT'].map(networkVisual=>node({networkVisual}));
  const checks=[node({group:'system'}),node({group:'parameters'})];
  const checkNodes=[node({checkNode:'system'}),node({checkNode:'parameters'})];
  const name=node(),summary=node(),checkName=node(),checkDescription=node();
  const figure=node({},510),scope=node({},450),panel=node({},630),header=node({},104),props={};
  const handlers={},events=[],goals=[];
  const root={addEventListener:(type,cb)=>{handlers[type]=cb;},style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'#network-name':name,'#network-summary':summary,'#check-name':checkName,'#check-description':checkDescription})[s],
    querySelectorAll:s=>({'[data-network]':buttons,'[data-network-card]':cards,'[data-network-visual]':diagrams,
      '[data-check]':checks,'[data-check-node]':checkNodes,'.po-protect-sticky, .po-form-panel':[figure,scope,panel]})[s]};
  let resize;
  const window={location:{origin:'https://nwdelectricity.ru',pathname:'/services/proverka-srabatyvaniya-zaschity/'},navigator:{},
    CustomEvent:class{constructor(type,options){this.type=type;this.detail=options.detail;}},ym:(...args)=>goals.push(args),
    innerWidth:1440,innerHeight:900,addEventListener:(type,cb)=>{assert.equal(type,'resize');resize=cb;},
    ResizeObserver:class{observe(){}}};
  const document={dispatchEvent:e=>events.push(e.detail),querySelector:s=>({'.po-content':root,'.page-header':header})[s]};
  vm.runInNewContext(source('protection-operation-interactions.js'),{window,document});
  buttons[5].fire('click');
  assert.match(name.textContent,/^IT/);assert.match(summary.textContent,/контроль изоляции/);
  assert.equal(buttons[2].attrs['aria-pressed'],'true');assert.equal(buttons[0].attrs['aria-pressed'],'false');
  assert(cards[2].classes.has('po-is-active'));assert.equal(diagrams[0].attrs.hidden,'');assert.equal(diagrams[2].attrs.hidden,undefined);
  buttons[1].fire('click');assert.match(name.textContent,/^TT/);assert.equal(diagrams[2].attrs.hidden,'');
  checks[1].fire('click');assert.equal(checkName.textContent,'Время отключения');
  assert.equal(checkDescription.textContent,'Учитываем параметры защиты');assert(checkNodes[1].classes.has('po-is-active'));
  assert.equal(checks[0].attrs['aria-pressed'],'false');
  const target={closest:()=>({dataset:{protectionInterest:'protection_scope_click'}})};
  handlers.click({isTrusted:true,target});handlers.click({isTrusted:false,target});
  handlers.input({isTrusted:true,target});handlers.input({isTrusted:true,target});
  assert.deepEqual(events,['protection_scope_click','protection_form_start']);assert.deepEqual(goals.map(args=>args[2]),events);
  window.navigator.globalPrivacyControl=true;handlers.click({isTrusted:true,target});assert.equal(events.length,2);
  assert.equal(props['--protect-sticky-top'],'124px');
  assert([figure,scope,panel].every(n=>n.classes.has('po-protect-sticky-ready')));
  window.innerHeight=730;resize();assert(figure.classes.has('po-protect-sticky-ready') && !panel.classes.has('po-protect-sticky-ready'));
  window.innerWidth=390;resize();assert([figure,scope,panel].every(n=>!n.classes.has('po-protect-sticky-ready')));
});

test('protection interest events share the GA4 privacy guard and never send form data', () => {
  const calls=[],handlers={};
  const document={referrer:'https://example.invalid/?name=PRIVATE',addEventListener:(name,cb)=>{handlers[name]=cb;}};
  const location={origin:'https://nwdelectricity.ru',pathname:'/services/proverka-srabatyvaniya-zaschity/'};
  const navigator={};
  const window={gtag:(...args)=>{calls.push(json(args));}};
  vm.runInNewContext(source('google-conversions.js'),{window,document,location,navigator});
  handlers['nwd:protection-interest']({detail:'protection_certificate_click'});
  handlers['nwd:protection-interest']({detail:'PRIVATE'});
  handlers['nwd:protection-interest']({detail:'protection_form_start'});
  assert.deepEqual(calls.map(x=>[x[0],x[1]]),[['config','G-YJ6FP6FJJZ'],['event','protection_certificate_click'],['event','protection_form_start']]);
  assert.ok(!JSON.stringify(calls).includes('PRIVATE'));
  navigator.doNotTrack='1';handlers['nwd:protection-interest']({detail:'protection_email_click'});
  navigator.doNotTrack='0';location.pathname='/services/';handlers['nwd:protection-interest']({detail:'protection_scope_click'});
  assert.equal(calls.length,3);
});

test('RU scope selection, equipment preselection and bounded sticky panels', () => {
  function node(dataset = {}, height = 0) {
    const listeners = {}, attrs = {}, classes = new Set();
    return {dataset, attrs, classes, textContent: '', addEventListener:(type, cb)=>{listeners[type]=cb;},
      fire:type=>listeners[type](), setAttribute:(name,value)=>{attrs[name]=value;},
      classList:{toggle:(name,on)=>on?classes.add(name):classes.delete(name)},
      getBoundingClientRect:()=>({height})};
  }
  const buttons=[node({zones:'inlets',title:'Вводы'}),node({zones:'sections match',title:'Секции'})];
  buttons.forEach(button=>{const row=node();row.cells=[{}, {textContent:'Соответствие фаз'}];button.closest=()=>row;});
  const zones=['inlets','sections','match'].map(zone=>node({zone}));
  const name=node(),description=node(),scheme=node({},510),panel=node({},630),header=node({},104),props={};
  const link=node({equip:'ГРЩ'}),select={value:'',options:[{value:'ГРЩ'}]};
  const form={elements:{namedItem:()=>select}};
  const root={style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'#scheme-name':name,'#scheme-description':description,'[data-fn-form]':form})[s],
    querySelectorAll:s=>({'.scope-table button[data-zones]':buttons,'#scheme [data-zone]':zones,'[data-equip]':[link],'.sticky':[scheme,panel]})[s]};
  let resize;
  const window={innerWidth:1440,innerHeight:900,addEventListener:(type,cb)=>{resize=cb;},ResizeObserver:class{observe(){}}};
  const document={querySelector:s=>({'.pru-content':root,'.page-header':header})[s]};
  vm.runInNewContext(source('phasing-ru-interactions.js'),{window,document});
  buttons[1].fire('click');
  assert.equal(name.textContent,'Секции');assert.equal(description.textContent,'Соответствие фаз');
  assert.equal(buttons[0].attrs['aria-pressed'],'false');assert(zones[1].classes.has('active') && zones[2].classes.has('active'));
  link.fire('click');assert.equal(select.value,'ГРЩ');
  assert.equal(props['--header'],'104px');assert(scheme.classes.has('ready') && panel.classes.has('ready'));
  window.innerHeight=730;resize();assert(scheme.classes.has('ready') && !panel.classes.has('ready'));
  window.innerWidth=390;resize();assert(!scheme.classes.has('ready') && !panel.classes.has('ready'));
});

test('occupational safety CTA selects only a valid native task', () => {
  const app = page(services.find(s => s.mode === 'occupational-safety'));
  const task='Документы для допуска подрядчика на объект';
  app.form.elements.nwd_os_task={value:'',options:[{value:''},{value:task}]};
  app.price.setAttribute('data-fn-task',task);
  app.click(app.price);
  assert.equal(app.form.elements.nwd_os_task.value,task);
  app.price.setAttribute('data-fn-task','unknown');
  app.click(app.price);
  assert.equal(app.form.elements.nwd_os_task.value,task);
});

test('occupational safety group selection, scroll and bounded sticky panels', () => {
  function node(dataset = {}, height = 0) {
    const listeners = {}, attrs = {}, classes = new Set();
    return {dataset, attrs, classes, textContent:'', addEventListener:(type, cb)=>{listeners[type]=cb;},
      fire:type=>listeners[type](), setAttribute:(name,value)=>{attrs[name]=value;},
      classList:{toggle:(name,on)=>on?classes.add(name):classes.delete(name)},
      getBoundingClientRect:()=>({height})};
  }
  const buttons=['management','people'].map(group=>node({group}));
  buttons.forEach(button=>{button.querySelector=s=>({textContent:s==='strong'?'Группа '+button.dataset.group:'Описание'});});
  const groups=['management','people'].map(docGroup=>node({docGroup}));
  let scrolled;
  groups.forEach(group=>{group.scrollIntoView=options=>{scrolled={group,options};};});
  const caption=node(),description=node(),scheme=node({},510),panel=node({},630),header=node({},104),props={};
  const root={style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'#group-caption':caption,'#group-desc':description})[s],
    querySelectorAll:s=>({'.folder-chip[data-group]':buttons,'.doc-group[data-doc-group]':groups,'.sticky':[scheme,panel]})[s]};
  let resize;
  const window={innerWidth:1440,innerHeight:900,addEventListener:(type,cb)=>{resize=cb;},matchMedia:()=>({matches:false}),ResizeObserver:class{observe(){}}};
  const document={querySelector:s=>({'.os-content':root,'.page-header':header})[s]};
  vm.runInNewContext(source('occupational-safety-interactions.js'),{window,document});
  buttons[1].fire('click');
  assert.equal(caption.textContent,'Группа people');assert.equal(description.textContent,'Описание');
  assert.equal(buttons[0].attrs['aria-pressed'],'false');assert.equal(buttons[1].attrs['aria-pressed'],'true');
  assert(groups[1].classes.has('selected') && !groups[0].classes.has('selected'));
  assert.equal(scrolled.group,groups[1]);assert.equal(scrolled.options.behavior,'smooth');
  assert.equal(props['--header'],'104px');assert(scheme.classes.has('ready') && panel.classes.has('ready'));
  window.innerHeight=730;resize();assert(scheme.classes.has('ready') && !panel.classes.has('ready'));
  window.innerWidth=390;resize();assert(!scheme.classes.has('ready') && !panel.classes.has('ready'));
});

test('fire safety group selection, scroll and bounded sticky panels', () => {
  function node(dataset = {}, height = 0) {
    const listeners = {}, attrs = {}, classes = new Set();
    return {dataset, attrs, classes, textContent:'', addEventListener:(type, cb)=>{listeners[type]=cb;},
      fire:type=>listeners[type](), setAttribute:(name,value)=>{attrs[name]=value;},
      classList:{toggle:(name,on)=>on?classes.add(name):classes.delete(name)},
      getBoundingClientRect:()=>({height})};
  }
  const buttons=['management','people'].map(group=>node({group}));
  buttons.forEach(button=>{button.querySelector=s=>({textContent:s==='strong'?'Группа '+button.dataset.group:'Описание'});});
  const groups=['management','people'].map(docGroup=>node({docGroup}));
  let scrolled;
  groups.forEach(group=>{group.scrollIntoView=options=>{scrolled={group,options};};});
  const caption=node(),description=node(),scheme=node({},510),panel=node({},630),header=node({},104),props={};
  const root={style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'#group-caption':caption,'#group-desc':description})[s],
    querySelectorAll:s=>({'.folder-chip[data-group]':buttons,'.doc-group[data-doc-group]':groups,'.sticky':[scheme,panel]})[s]};
  let resize;
  const window={innerWidth:1440,innerHeight:900,addEventListener:(type,cb)=>{resize=cb;},matchMedia:()=>({matches:false}),ResizeObserver:class{observe(){}}};
  const document={querySelector:s=>({'.fs-content':root,'.page-header':header})[s]};
  vm.runInNewContext(source('fire-safety-interactions.js'),{window,document});
  buttons[1].fire('click');
  assert.equal(caption.textContent,'Группа people');assert.equal(description.textContent,'Описание');
  assert.equal(buttons[0].attrs['aria-pressed'],'false');assert.equal(buttons[1].attrs['aria-pressed'],'true');
  assert(groups[1].classes.has('selected') && !groups[0].classes.has('selected'));
  assert.equal(scrolled.group,groups[1]);assert.equal(scrolled.options.behavior,'smooth');
  assert.equal(props['--header'],'104px');assert(scheme.classes.has('ready') && panel.classes.has('ready'));
  window.innerHeight=730;resize();assert(scheme.classes.has('ready') && !panel.classes.has('ready'));
  window.innerWidth=390;resize();assert(!scheme.classes.has('ready') && !panel.classes.has('ready'));
});

test('fire safety interest events use the same privacy-controlled GA4 pipeline', () => {
  const spec = services.find(s => s.mode === 'fire-safety');
  const app = page(spec, { integrated: true });
  app.click(app.scopeLink);
  app.click(app.emailLink, false);
  app.click(app.emailLink);
  const listener=app.form.listeners.find(l=>l.type==='input');
  listener.fn({isTrusted:false});listener.fn({isTrusted:true});listener.fn({isTrusted:true});
  assert.deepEqual(app.calls.ym.map(x=>x[2]),['fire_safety_scope_click','fire_safety_email_click','fire_safety_form_start']);
  assert.deepEqual(app.gaEvents(),['fire_safety_scope_click','fire_safety_email_click','fire_safety_form_start']);
  app.context.navigator.globalPrivacyControl=true;
  app.click(app.emailLink);assert.equal(app.gaEvents().length,3);assert.equal(app.calls.ym.length,3);
  assert.ok(!JSON.stringify(app.calls.ga).includes('PRIVATE'));
});

test('grounding loop interest events use the same privacy-controlled GA4 pipeline', () => {
  const spec = services.find(s => s.mode === 'grounding-loop');
  const app = page(spec, { integrated: true });
  app.click(app.scopeLink);
  app.click(app.documentLink);
  app.click(app.emailLink, false);
  app.click(app.emailLink);
  const listener=app.form.listeners.find(l=>l.type==='input');
  listener.fn({isTrusted:false});listener.fn({isTrusted:true});listener.fn({isTrusted:true});
  assert.deepEqual(app.calls.ym.map(x=>x[2]),['grounding_loop_scope_click','grounding_loop_document_preview','grounding_loop_email_click','grounding_loop_form_start']);
  assert.deepEqual(app.gaEvents(),['grounding_loop_scope_click','grounding_loop_document_preview','grounding_loop_email_click','grounding_loop_form_start']);
  app.context.navigator.globalPrivacyControl=true;
  app.click(app.emailLink);assert.equal(app.gaEvents().length,4);assert.equal(app.calls.ym.length,4);
  assert.ok(!JSON.stringify(app.calls.ga).includes('PRIVATE'));
});

test('grounding loop interactive inspection, document preview and bounded sticky panels', () => {
  function node(dataset = {}, height = 0) {
    const listeners = {}, attrs = {}, classes = new Set();
    return {dataset, attrs, classes, textContent:'', addEventListener:(type, cb)=>{listeners[type]=cb;},
      fire:(type,event)=>listeners[type](event), setAttribute:(name,value)=>{attrs[name]=value;},
      classList:{toggle:(name,on)=>on?classes.add(name):classes.delete(name)},
      getBoundingClientRect:()=>({height,left:10,right:100,top:10,bottom:100})};
  }
  const keys=['overview','equipment','conductors','joint','measurement','docs','assessment','report'];
  const buttons=keys.map(stage=>node({stage}));
  const rows=keys.map(stageRow=>node({stageRow}));
  const zones=keys.map(zone=>node({zone}));
  buttons.forEach(button=>{
    button.querySelector=()=>({textContent:button.dataset.stage});
    button.closest=()=>({querySelector:()=>({textContent:'Описание '+button.dataset.stage})});
  });
  const caption=node(), description=node(), scheme=node({},510), panel=node({},630), header=node({},104), props={};
  const triggers=['protocol','report'].map(document=>node({document}));
  let focused,cloned;
  triggers.forEach(button=>{
    button.focus=()=>{focused=button.dataset.document;};
    button.querySelector=()=>({cloneNode:()=>button.dataset.document});
  });
  const dialog=node(), title=node(), large=node(), close=node();
  large.appendChild=value=>{cloned=value;};
  dialog.querySelector=s=>({'#document-title':title,'#document-large':large,'[data-close]':close})[s];
  dialog.showModal=()=>{dialog.open=true;};
  dialog.close=()=>{dialog.open=false;dialog.fire('close');};
  const root={style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'#stage-caption':caption,'#stage-desc':description,'#document-dialog':dialog})[s],
    querySelectorAll:s=>({'.stage-button[data-stage]':buttons,'.stage-row[data-stage-row]':rows,'.ground-scheme .zone[data-zone]':zones,'[data-document]':triggers,'.sticky':[scheme,panel]})[s]};
  let resize;
  const window={innerWidth:1440,innerHeight:900,addEventListener:(type,cb)=>{resize=cb;},ResizeObserver:class{observe(){}}};
  const document={querySelector:s=>({'.gl-content':root,'.page-header':header})[s]};
  vm.runInNewContext(source('grounding-loop-interactions.js'),{window,document});
  keys.forEach((key,i)=>{
    buttons[i].fire('click');
    assert.equal(caption.textContent,key);assert.equal(description.textContent,'Описание '+key);
    buttons.forEach((button,j)=>assert.equal(button.attrs['aria-pressed'],String(i===j)));
    rows.forEach((row,j)=>assert.equal(row.classes.has('selected'),i===j));
    zones.forEach((zone,j)=>assert.equal(zone.classes.has('active'),i===j));
  });
  triggers[0].fire('click');assert(dialog.open);assert.equal(cloned,'protocol');assert.equal(title.textContent,'Протокол измерений');
  close.fire('click');assert(!dialog.open);assert.equal(focused,'protocol');
  triggers[1].fire('click');assert(dialog.open);assert.equal(cloned,'report');assert.equal(title.textContent,'Технический отчёт');
  dialog.fire('click',{target:dialog,clientX:0,clientY:0});assert(!dialog.open);assert.equal(focused,'report');
  assert.equal(props['--header'],'104px');assert(scheme.classes.has('ready') && panel.classes.has('ready'));
  window.innerHeight=730;resize();assert(scheme.classes.has('ready') && !panel.classes.has('ready'));
  window.innerWidth=390;resize();assert(!scheme.classes.has('ready') && !panel.classes.has('ready'));
});

test('voltage interest events use the same privacy-controlled GA4 pipeline', () => {
  const spec = services.find(s => s.mode === 'touch-step-voltage');
  const app = page(spec, { integrated: true });
  app.click(app.scopeLink);
  app.click(app.documentLink);
  app.click(app.emergencyLink);
  app.click(app.emailLink, false);
  app.click(app.emailLink);
  const listener=app.form.listeners.find(l=>l.type==='input');
  listener.fn({isTrusted:false});listener.fn({isTrusted:true});listener.fn({isTrusted:true});
  assert.deepEqual(app.calls.ym.map(x=>x[2]),['touch_step_voltage_scope_click','touch_step_voltage_document_preview','touch_step_voltage_emergency_click','touch_step_voltage_email_click','touch_step_voltage_form_start']);
  assert.deepEqual(app.gaEvents(),['touch_step_voltage_scope_click','touch_step_voltage_document_preview','touch_step_voltage_emergency_click','touch_step_voltage_email_click','touch_step_voltage_form_start']);
  app.context.navigator.globalPrivacyControl=true;
  app.click(app.emailLink);assert.equal(app.gaEvents().length,5);assert.equal(app.calls.ym.length,5);
  assert.ok(!JSON.stringify(app.calls.ga).includes('PRIVATE'));
});


test('voltage interactive inspection, document preview and bounded sticky panels', () => {
  function node(dataset = {}, height = 0) {
    const listeners = {}, attrs = {}, classes = new Set();
    return {dataset, attrs, classes, textContent:'', addEventListener:(type, cb)=>{listeners[type]=cb;},
      fire:(type,event)=>listeners[type](event), setAttribute:(name,value)=>{attrs[name]=value;},
      classList:{toggle:(name,on)=>on?classes.add(name):classes.delete(name)},
      getBoundingClientRect:()=>({height,left:10,right:100,top:10,bottom:100})};
  }
  const keys=['equipment','boards','workplaces','metal','earth','walkways','outdoor'];
  const buttons=keys.map(stage=>node({stage}));
  const rows=keys.map(stageRow=>node({stageRow}));
  const zones=keys.map(zone=>node({zone}));
  buttons.forEach(button=>{
    button.querySelector=()=>({textContent:button.dataset.stage});
    button.closest=()=>({querySelector:()=>({textContent:'Описание '+button.dataset.stage})});
  });
  const caption=node(), description=node(), scheme=node({},510), panel=node({},630), header=node({},104), props={};
  const triggers=['protocol','report'].map(document=>node({document,title:document==='protocol'?'Протокол измерения напряжения прикосновения':'Протокол измерения шагового напряжения'}));
  let focused,cloned;
  triggers.forEach(button=>{
    button.focus=()=>{focused=button.dataset.document;};
    button.querySelector=()=>({cloneNode:()=>button.dataset.document});
  });
  const dialog=node(), title=node(), large=node(), close=node();
  large.appendChild=value=>{cloned=value;};
  dialog.querySelector=s=>({'#document-title':title,'#document-large':large,'[data-close]':close})[s];
  dialog.showModal=()=>{dialog.open=true;};
  dialog.close=()=>{dialog.open=false;dialog.fire('close');};
  const root={style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'#stage-caption':caption,'#stage-desc':description,'#document-dialog':dialog})[s],
    querySelectorAll:s=>({'.stage-button[data-stage]':buttons,'.stage-row[data-stage-row]':rows,'.ground-scheme .zone[data-zone]':zones,'[data-document]':triggers,'.sticky':[scheme,panel]})[s]};
  let resize;
  const window={innerWidth:1440,innerHeight:900,addEventListener:(type,cb)=>{resize=cb;},ResizeObserver:class{observe(){}}};
  const document={querySelector:s=>({'.tsv-content':root,'.page-header':header})[s]};
  vm.runInNewContext(source('touch-step-voltage-interactions.js'),{window,document});
  keys.forEach((key,i)=>{
    buttons[i].fire('click');
    assert.equal(caption.textContent,key);assert.equal(description.textContent,'Описание '+key);
    buttons.forEach((button,j)=>assert.equal(button.attrs['aria-pressed'],String(i===j)));
    rows.forEach((row,j)=>assert.equal(row.classes.has('selected'),i===j));
    zones.forEach((zone,j)=>assert.equal(zone.classes.has('active'),i===j));
  });
  triggers[0].fire('click');assert(dialog.open);assert.equal(cloned,'protocol');assert.equal(title.textContent,'Протокол измерения напряжения прикосновения');
  close.fire('click');assert(!dialog.open);assert.equal(focused,'protocol');
  triggers[1].fire('click');assert(dialog.open);assert.equal(cloned,'report');assert.equal(title.textContent,'Протокол измерения шагового напряжения');
  dialog.fire('click',{target:dialog,clientX:0,clientY:0});assert(!dialog.open);assert.equal(focused,'report');
  assert.equal(props['--header'],'104px');assert(scheme.classes.has('ready') && panel.classes.has('ready'));
  window.innerHeight=730;resize();assert(scheme.classes.has('ready') && !panel.classes.has('ready'));
  window.innerWidth=390;resize();assert(!scheme.classes.has('ready') && !panel.classes.has('ready'));
});

test('voltage emergency referral is recognized once by delayed GA4 without UTM or private query data', () => {
  const spec = services.find(s => s.mode === 'touch-step-voltage');
  const referral = origin + '/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah/?q=PRIVATE';
  const app = page(spec, { integrated: true, referrer: referral, hash: '#raschet-stoimosti' });
  assert.deepEqual(app.calls.ym.map(x=>x[2]),['touch_step_voltage_from_emergency']);
  assert.deepEqual(app.gaEvents(),['touch_step_voltage_from_emergency']);
  assert.ok(!JSON.stringify(app.calls.ga).includes('PRIVATE'));
  assert.equal(page(spec, { integrated: true, referrer: referral, hash: '#raschet-stoimosti', privacy:{globalPrivacyControl:true} }).gaEvents().length,0);
  assert.equal(page(spec, { integrated: true, referrer: referral, hash: '#other' }).gaEvents().length,0);
});

test('emergency voltage expert panels, diagram zoom and main-service interest', () => {
  function node(dataset={},height=100) {
    const listeners={}, attrs={}, classes=new Set();
    return {dataset,offsetHeight:height,style:{},attrs,classes,open:false,textContent:'',
      addEventListener:(type,cb)=>{listeners[type]=cb;},
      fire:(type,event={})=>listeners[type](event),setAttribute:(name,value)=>{attrs[name]=value;},
      classList:{toggle:(name,on)=>on?classes.add(name):classes.delete(name)},
      scrollIntoView:()=>{},focus:()=>{}};
  }
  const keys=['conditions','points','measure','calculate'];
  const controls=keys.map(stageSelect=>node({stageSelect}));
  const steps=keys.map(stageStep=>node({stageStep}));
  const stages=keys.map(stage=>node({stage}));
  const panels=[node({},480),node({},290),node({},260)];
  const hero=node(), cta=node(), faq=node(), zoom=node(), dialog=node(), close=node(), image=node(), title=node();
  zoom.closest=()=>({dataset:{zoomSrc:'/diagram.svg'},querySelector:()=>({textContent:'Схема'})});
  dialog.querySelector=selector=>({'.dialog-close':close,'.dialog-title':title,img:image})[selector];
  dialog.showModal=()=>{dialog.open=true;};
  dialog.close=()=>{dialog.open=false;dialog.fire('close');};
  const props={};
  const root={style:{setProperty:(name,value)=>{props[name]=value;}},
    querySelector:s=>({'.diagram-dialog':dialog,'.hero .actions a':hero,'.finalcta a':cta})[s],
    querySelectorAll:s=>({'[data-stage-select]':controls,'.method-step':steps,'.method-svg [data-stage]':stages,
      '.method-visual, .limits .limit-layout > .notice, .faq-layout > .faq-side':panels,'.zoom-btn':[zoom],
      '.faq-list details':[faq],'.diagram-frame, #izmerenie-i-raschet':[]})[s]};
  const header=node({},80), goals=[], custom=[], stored={};
  let resize;
  const window={innerWidth:1440,innerHeight:900,ym:(id,method,name)=>goals.push(name),
    matchMedia:()=>({matches:false}),addEventListener:(type,cb)=>{resize=cb;}};
  const document={readyState:'complete',querySelector:s=>({'.etv-content':root,'.page-header':header})[s],dispatchEvent:e=>custom.push(e.detail)};
  const location={origin:'https://nwdelectricity.ru',pathname:'/services/izmerenie-napryazheniya-prikosnoveniya-v-avariynyh-rezhimah/',search:'?utm_source=example'};
  const navigator={};
  vm.runInNewContext(source('emergency-touch-voltage-interactions.js'),{window,document,location,navigator,URLSearchParams,
    sessionStorage:{setItem:(key,val)=>{stored[key]=val;}},CustomEvent:class{constructor(type,opts){this.detail=opts.detail;}}});
  assert.equal(props['--header'],'80px');
  assert.equal(stored.nwd_service_attribution,'{"utm_source":"example"}');
  panels.forEach(panel=>assert.equal(panel.style.position,'sticky'));
  controls[1].fire('click');
  assert.equal(controls[1].attrs['aria-pressed'],'true');
  assert.equal(stages[1].classes.has('selected'),true);
  assert.equal(steps[1].classes.has('active'),true);
  zoom.fire('click');assert.equal(dialog.open,true);assert.equal(image.src,'/diagram.svg');
  close.fire('click');assert.equal(dialog.open,false);
  hero.fire('click');cta.fire('click');faq.open=true;faq.fire('toggle');
  assert.deepEqual(goals,['emergency_voltage_diagram_open','emergency_voltage_hero_click','emergency_voltage_service_click','emergency_voltage_faq_open']);
  assert.deepEqual(custom,goals);
  navigator.globalPrivacyControl=true;cta.fire('click');assert.equal(goals.length,4);
  window.innerWidth=390;resize();panels.forEach(panel=>assert.equal(panel.style.position,'static'));
  window.innerWidth=1440;window.innerHeight=400;resize();assert.equal(panels[0].style.position,'static');
});

test('paper-insulated-cable: drawing and native form stay bounded on short desktop; headings fall back', () => {
  const panel = (kind,height) => {
    const classes = new Set([kind]);
    return { classes, getBoundingClientRect: () => ({height}), classList: {
      contains: key => classes.has(key), toggle: (key,on) => on ? classes.add(key) : classes.delete(key)
    }};
  };
  const drawing = panel('diagram-sticky', 660), form = panel('form-sticky', 740), heading = panel('faq-heading', 550);
  const props = {};
  const root = {
    querySelector: () => null, querySelectorAll: selector => selector === '.stick' ? [drawing,form,heading] : [],
    style: {setProperty: (name,value) => { props[name]=value; }},
    addEventListener() {}
  };
  const handlers = {};
  const window = {innerHeight:900,addEventListener: (event,fn) => { handlers[event]=fn; }};
  const document = {querySelector: selector => selector === '.bpi-content' ? root : selector === '.page-header' ? {getBoundingClientRect:()=>({height:84})} : null,addEventListener() {}};
  vm.runInNewContext(source('paper-insulated-cable-interactions.js'),{window,document});
  assert.equal(props['--bpi-sticky-top'],'104px');
  assert.equal(props['--bpi-available'],'780px');
  assert.ok(!heading.classes.has('too-tall'));
  window.innerHeight=640;handlers.resize();
  assert.equal(props['--bpi-available'],'520px');
  assert.ok(heading.classes.has('too-tall'));
  assert.ok(!drawing.classes.has('too-tall') && !form.classes.has('too-tall'));
  const css = fs.readFileSync(path.join(__dirname,'../custom/energo/css/paper-insulated-cable.css'),'utf8');
  assert.match(css,/\.diagram-sticky \.figure-panel\{max-height:var\(--bpi-available\);overflow:auto/);
  assert.match(css,/\.form-sticky \.form-card\{max-height:var\(--bpi-available\);overflow:auto/);
  assert.match(css,/@media\(max-width:900px\)\{\s*\.page-paper-insulated-cable \.bpi-content \.stick\{position:static\}/);
});

test('xlpe-cable: full-height sticky drawing and form without nested scroll', () => {
  const panel = (kind,height) => {
    const classes = new Set([kind]);
    return { classes, getBoundingClientRect: () => ({height}), classList: {
      contains: key => classes.has(key), toggle: (key,on) => on ? classes.add(key) : classes.delete(key)
    }};
  };
  const drawing = panel('diagram-sticky',660), form = panel('form-sticky',740), heading = panel('faq-heading',550);
  const props = {};
  const root = {
    querySelector: selector => selector === '.form-sticky' ? form : selector === '.diagram-sticky' ? drawing : null,
    querySelectorAll: selector => selector === '.stick' ? [drawing,form,heading] : [],
    style: {setProperty: (name,value) => { props[name]=value; }},
    addEventListener() {}
  };
  const handlers = {};
  const window = {innerHeight:900,addEventListener: (event,fn) => { handlers[event]=fn; }};
  const document = {querySelector: selector => selector === '.xlpe-content' ? root : selector === '.page-header' ? {getBoundingClientRect:()=>({height:84})} : null,addEventListener() {}};
  vm.runInNewContext(source('xlpe-cable-interactions.js'),{window,document});
  assert.equal(props['--xlpe-sticky-top'],'104px');
  assert.equal(props['--sticky-available'],'780px');
  assert.equal(props['--xlpe-form-top'],'104px');
  assert.equal(props['--xlpe-diagram-top'],'104px');
  assert.equal(props['--header'],undefined);
  window.innerHeight=640;handlers.resize();
  assert.equal(props['--sticky-available'],'520px');
  assert.equal(props['--xlpe-form-top'],'-116px');
  assert.equal(props['--xlpe-diagram-top'],'-36px');
  assert.ok(heading.classes.has('too-tall'));
  assert.ok(!drawing.classes.has('too-tall') && !form.classes.has('too-tall'));
  const css = fs.readFileSync(path.join(__dirname,'../custom/energo/css/xlpe-cable.css'),'utf8');
  const diagramRules = [...css.matchAll(/\.stick\.diagram-sticky\{([^}]+)\}/g)].map(match=>match[1]);
  assert.ok(diagramRules.length >= 2);
  assert.ok(diagramRules.every(rule=>!/(?:overflow(?:-y)?:auto|max-height:var)/.test(rule)));
  assert.match(css,/\.stick\.diagram-sticky\{top:var\(--xlpe-diagram-top,var\(--xlpe-sticky-top\)\);max-height:none;overflow:visible/);
  assert.match(css,/#cable-panel \.cable-svg\{width:100%;height:auto;max-width:none;max-height:clamp\(230px,calc\(var\(--sticky-available\) - 355px\),352px\);margin-inline:0\}/);
  assert.match(css,/#cable-panel \.cable-svg\{max-height:none\}/);
  assert.match(css,/\.form-sticky \.form-card\{max-height:none;overflow:visible/);
  assert.match(css,/\.jump\{position:static;top:auto/);
});

test('hv-testing: accessible scope selection and contained sticky form', () => {
  const elements = [];
  function element() {
    const listeners = {};
    return { listeners, attrs:{}, classList:{ values:new Set(), toggle(n,on){if(on)this.values.add(n);else this.values.delete(n);}, add(n){this.values.add(n);} },
      addEventListener(n,fn){listeners[n]=fn;}, setAttribute(n,v){this.attrs[n]=v;}, getBoundingClientRect(){return {height: this.height || 100};},
      focus(){this.focused=true;} };
  }
  const tabs=Array.from({length:11},element), panels=Array.from({length:11},element);
  const choose=element(), card=element(), picker=element(), header=element(), root=element();
  picker.querySelectorAll=s=>s==='.scope-tab'?tabs:panels;
  picker.querySelector=()=>choose;
  root.querySelector=s=>s==='.scope-picker'?picker:s==='.form-sticky'?card:null;
  root.style={values:{},setProperty(n,v){this.values[n]=v;}};
  const document={querySelector:s=>s==='.hv-testing-content'?root:header,addEventListener(){}};
  const window={innerWidth:1280,innerHeight:850,addEventListener(){}};
  vm.runInNewContext(source('hv-testing-interactions.js'),{window,document});
  assert.equal(picker.classList.values.has('is-enhanced'),true);
  assert.equal(panels[0].hidden,false);assert.equal(panels[1].hidden,true);
  tabs[0].listeners.keydown({key:'End',preventDefault(){}});
  assert.equal(tabs[10].focused,true);assert.equal(tabs[10].attrs['aria-selected'],'true');
  assert.equal(panels[10].hidden,false);assert.equal(panels[0].hidden,true);
  choose.value='3';choose.listeners.change();assert.equal(tabs[3].attrs['aria-selected'],'true');
  assert.equal(card.classList.values.has('can-stick'),true);
  const css=fs.readFileSync(path.join(__dirname,'../custom/energo/css/hv-testing.css'),'utf8');
  assert.match(css,/\.form-sticky\.can-stick\{top:var\(--hv-form-top,var\(--sticky-top\)\);max-height:none;overflow:visible\}/);
});

test('power-transformer: accessible scope selection and contained sticky form', () => {
  const elements = [];
  function element() {
    const listeners = {};
    return { listeners, attrs:{}, classList:{ values:new Set(), toggle(n,on){if(on)this.values.add(n);else this.values.delete(n);}, add(n){this.values.add(n);} },
      addEventListener(n,fn){listeners[n]=fn;}, setAttribute(n,v){this.attrs[n]=v;}, getBoundingClientRect(){return {height: this.height || 100};},
      focus(){this.focused=true;} };
  }
  const tabs=Array.from({length:12},element), panels=Array.from({length:12},element);
  const choose=element(), card=element(), picker=element(), header=element(), root=element();
  picker.querySelectorAll=s=>s==='.scope-tab'?tabs:panels;
  picker.querySelector=()=>choose;
  root.querySelector=s=>s==='.scope-picker'?picker:s==='.form-sticky'?card:null;
  root.style={values:{},setProperty(n,v){this.values[n]=v;}};
  const document={querySelector:s=>s==='.power-transformer-content'?root:header,addEventListener(){}};
  const window={innerWidth:1280,innerHeight:850,addEventListener(){}};
  vm.runInNewContext(source('power-transformer-interactions.js'),{window,document});
  assert.equal(picker.classList.values.has('is-enhanced'),true);
  assert.equal(panels[0].hidden,false);assert.equal(panels[1].hidden,true);
  tabs[0].listeners.keydown({key:'End',preventDefault(){}});
  assert.equal(tabs[11].focused,true);assert.equal(tabs[11].attrs['aria-selected'],'true');
  assert.equal(panels[11].hidden,false);assert.equal(panels[0].hidden,true);
  choose.value='3';choose.listeners.change();assert.equal(tabs[3].attrs['aria-selected'],'true');
  assert.equal(card.classList.values.has('can-stick'),true);
  const css=fs.readFileSync(path.join(__dirname,'../custom/energo/css/power-transformer.css'),'utf8');
  assert.match(css,/\.form-sticky\.can-stick\{top:var\(--ptr-form-top,var\(--sticky-top\)\);max-height:none;overflow:visible\}/);
});

test('power-transformer: five synchronized diagram layers, zoom IDs and no nested scrolling', () => {
  function element(height=100) {
    const classes=new Set(),handlers={},attrs={};
    return {classes,handlers,attrs,dataset:{},attributes:[],classList:{
      add(n){classes.add(n);},remove(n){classes.delete(n);},toggle(n,on){if(on)classes.add(n);else classes.delete(n);}
    },addEventListener(n,f){handlers[n]=f;},setAttribute(n,v){attrs[n]=v;},focus(){this.focused=true;},
    getBoundingClientRect(){return {height};},querySelectorAll(){return [];},querySelector(){return null;}};
  }
  function diagramContext() {
    const root=element(720),buttons=Array.from({length:5},(_,i)=>Object.assign(element(),{dataset:{layerSelect:String(i)}}));
    const layers=Array.from({length:5},(_,i)=>Object.assign(element(),{dataset:{layer:String(i)}}));
    const markers=Array.from({length:5},(_,i)=>Object.assign(element(),{dataset:{marker:String(i)}}));
    const named=Object.assign(element(),{id:'sample-gradient'});
    const ref=element();ref.attributes=[{name:'fill',value:'url(#sample-gradient)'}];
    const zoom=element();
    root.querySelectorAll=s=>s==='[data-layer-select]'?buttons:s==='[data-layer]'?layers:s==='[data-marker]'?markers:s==='[id]'?[named]:s==='*'?[ref]:[];
    root.querySelector=s=>s==='.diagram-zoom'?zoom:null;
    return {root,buttons,layers,markers,named,ref,zoom};
  }
  const main=diagramContext(), clone=diagramContext(), dlg=element(), host=element(), close=element(), card=element(810), header=element(68), root=element();
  main.root.cloneNode=()=>clone.root;
  host.replaceChildren=x=>{host.child=x;};
  host.querySelectorAll=s=>host.child?host.child.querySelectorAll(s):[];
  dlg.open=false;
  dlg.querySelector=s=>s==='.dialog-diagram'?host:s==='.dialog-close'?close:null;
  dlg.showModal=()=>{dlg.open=true;};
  dlg.close=()=>{dlg.open=false;dlg.handlers.close();};
  root.querySelector=s=>s==='.windings-layout .technical-diagram'?main.root:s==='.diagram-dialog'?dlg:s==='.form-sticky'?card:null;
  root.style={values:{},setProperty(n,v){this.values[n]=v;}};
  const document={querySelector:s=>s==='.power-transformer-content'?root:header,addEventListener(){}};
  const window={innerWidth:1280,innerHeight:650,handlers:{},addEventListener(n,f){this.handlers[n]=f;}};
  vm.runInNewContext(source('power-transformer-interactions.js'),{window,document});
  function assertLayer(ctx,i) {
    for(let j=0;j<5;j++){
      assert.equal(ctx.buttons[j].attrs['aria-pressed'],String(i===j));
      assert.equal(ctx.layers[j].classes.has('active'),i===j);
      assert.equal(ctx.markers[j].classes.has('active'),i===j);
    }
  }
  assertLayer(main,2);
  for(let i=0;i<5;i++){main.buttons[i].handlers.click();assertLayer(main,i);}
  main.zoom.handlers.click();
  assert.equal(dlg.open,true);assert.equal(clone.named.id,'sample-gradient-zoom');
  assert.equal(clone.ref.attrs.fill,'url(#sample-gradient-zoom)');assertLayer(clone,4);
  clone.buttons[1].handlers.click();assertLayer(clone,1);assertLayer(main,1);
  close.handlers.click();assert.equal(dlg.open,false);assert.equal(main.zoom.focused,true);
  assert.equal(root.style.values['--ptr-diagram-top'],'-86px');
  assert.equal(root.style.values['--ptr-form-top'],'-176px');
  assert.equal(main.root.classes.has('can-stick'),true);
  window.innerWidth=390;window.handlers.resize();assert.equal(main.root.classes.has('can-stick'),false);assert.equal(card.classes.has('can-stick'),false);
  const css=fs.readFileSync(path.join(__dirname,'../custom/energo/css/power-transformer.css'),'utf8');
  assert.match(css,/\.technical-diagram\.can-stick\{position:sticky;top:var\(--ptr-diagram-top,var\(--sticky-top\)\);max-height:none;overflow:visible\}/);
});

test('instrument-transformer: synchronized tabs, keyboard layers, bounded sticky panels and privacy', () => {
  function node(dataset={},height=0) {
    const attrs={},handlers={},classes=new Set(),props={};
    return {dataset,attrs,handlers,classes,props,offsetHeight:height,
      hidden:false,tabIndex:0,
      classList:{toggle:(k,on)=>on?classes.add(k):classes.delete(k)},
      style:{setProperty:(k,v)=>props[k]=v},
      setAttribute:(k,v)=>attrs[k]=String(v),
      getAttribute:k=>attrs[k],
      addEventListener:(k,fn)=>handlers[k]=fn,
      focus(){this.focused=true;},
      getBoundingClientRect:()=>({height})};
  }
  const tabs=[node({tab:'ct'}),node({tab:'vt'})];
  const pages=['ct','vt'].map(kind=>{
    const p=node();p.id='drawing-'+kind;
    const buttons=Array.from({length:5},(_,i)=>node({part:String(i+1)}));
    const layers=Array.from({length:5},(_,i)=>node({schemPart:String(i+1)}));
    const markers=Array.from({length:5},(_,i)=>node({marker:String(i+1)}));
    p.querySelectorAll=s=>({'[data-part]':buttons,'[data-marker]':markers,'[data-schem-part]':layers})[s];
    return {p,buttons,layers,markers};
  });
  const diagram=node({},720),formBlock=node({},860),form=node(),header=node({},100),zoom=node(),root=node();
  diagram.querySelectorAll=s=>s==='.diagram-page'?pages.map(v=>v.p):tabs;
  diagram.querySelector=s=>s==='.zoom'?zoom:null;
  root.querySelector=s=>({'.diagram-card':diagram,'.diagram-modal':null,'.form-block':formBlock,'[data-fn-form]':form})[s];
  const handlers={},events=[],goals=[];
  const document={querySelector:s=>s==='.instrument-transformer-content'?root:header,
    addEventListener:(k,v)=>handlers[k]=v,dispatchEvent:event=>events.push(event.detail)};
  const window={innerWidth:1280,innerHeight:650,handlers:{},addEventListener(k,v){this.handlers[k]=v;},ym:(...args)=>goals.push(args)};
  const navigator={};
  vm.runInNewContext(source('instrument-transformer-interactions.js'),{window,document,navigator,location:{origin,url:origin,path:'/',pathname:'/services/ispytanie-izmeritelnykh-transformatorov-toka-i-napryazheniya/'},CustomEvent:function(n,p){this.detail=p.detail;}});
  assert.equal(tabs[0].attrs['aria-selected'],'true');
  assert.equal(pages[1].p.hidden,true);
  tabs[0].handlers.keydown({key:'ArrowRight',preventDefault(){}});
  assert.equal(tabs[1].attrs['aria-selected'],'true');
  assert.equal(tabs[1].focused,true);
  assert.equal(pages[0].p.hidden,true);
  pages[1].markers[3].handlers.keydown({key:'Enter',preventDefault(){}});
  assert.equal(pages[1].buttons[3].attrs['aria-pressed'],'true');
  assert.equal(pages[1].layers[3].classes.has('is-active'),true);
  assert.equal(pages[1].markers[3].classes.has('is-active'),true);
  assert.equal(pages[1].buttons[0].attrs['aria-pressed'],'false');
  assert(diagram.classes.has('can-stick')&&formBlock.classes.has('can-stick'));
  assert.equal(diagram.props['--it-diagram-top'],'-86px');
  assert.equal(formBlock.props['--it-form-top'],'-226px');
  window.innerWidth=390;window.handlers.resize();
  assert(!diagram.classes.has('can-stick')&&!formBlock.classes.has('can-stick'));
  form.handlers.input({isTrusted:true});form.handlers.input({isTrusted:true});
  assert.deepEqual(events,['form_start']);assert.equal(goals.length,1);assert.equal(goals[0][3].service_id,'035');
  navigator.doNotTrack='1';
  handlers.click({isTrusted:true,target:{closest:s=>s==='a[href^="mailto:"]'?{}:null}});
  assert.equal(goals.length,1);
  assert.equal(zoom.hidden,true,'No broken zoom button without native dialog support');
  const css=fs.readFileSync(path.join(__dirname,'../custom/energo/css/instrument-transformer.css'),'utf8');
  assert.match(css,/\.diagram-card,.*\.form-block\{position:static;max-height:none;overflow:visible\}/);
  assert.match(css,/\.diagram-card\.can-stick\{position:sticky;top:var\(--it-diagram-top/);
  assert.match(css,/\.form-block\.can-stick\{position:sticky;top:var\(--it-form-top/);
});

test('hv-fuse: synchronized tabs, keyboard layers, bounded sticky panels and privacy', () => {
  function node(dataset={},height=0) {
    const attrs={},handlers={},classes=new Set(),props={};
    return {dataset,attrs,handlers,classes,props,offsetHeight:height,
      hidden:false,tabIndex:0,
      classList:{toggle:(k,on)=>on?classes.add(k):classes.delete(k)},
      style:{setProperty:(k,v)=>props[k]=v},
      setAttribute:(k,v)=>attrs[k]=String(v),
      getAttribute:k=>attrs[k],
      addEventListener:(k,fn)=>handlers[k]=fn,
      focus(){this.focused=true;},
      getBoundingClientRect:()=>({height})};
  }
  const tabs=[node({tab:'fuse'}),node({tab:'mounted'})];
  const pages=['fuse','mounted'].map(kind=>{
    const p=node();p.id='drawing-'+kind;
    const buttons=Array.from({length:kind==='fuse'?4:5},(_,i)=>node({part:String(i+1)}));
    const layers=Array.from({length:kind==='fuse'?4:5},(_,i)=>node({schemPart:String(i+1)}));
    const markers=Array.from({length:kind==='fuse'?4:5},(_,i)=>node({marker:String(i+1)}));
    p.querySelectorAll=s=>({'[data-part]':buttons,'[data-marker]':markers,'[data-schem-part]':layers})[s];
    return {p,buttons,layers,markers};
  });
  const diagram=node({},720),formBlock=node({},860),form=node(),header=node({},100),zoom=node(),root=node();
  diagram.querySelectorAll=s=>s==='.diagram-page'?pages.map(v=>v.p):tabs;
  diagram.querySelector=s=>s==='.zoom'?zoom:null;
  root.querySelector=s=>({'.diagram-card':diagram,'.diagram-modal':null,'.form-block':formBlock,'[data-fn-form]':form})[s];
  const handlers={},events=[],goals=[];
  const document={querySelector:s=>s==='.hv-fuse-content'?root:header,
    addEventListener:(k,v)=>handlers[k]=v,dispatchEvent:event=>events.push(event.detail)};
  const window={innerWidth:1280,innerHeight:650,handlers:{},addEventListener(k,v){this.handlers[k]=v;},ym:(...args)=>goals.push(args)};
  const navigator={};
  vm.runInNewContext(source('hv-fuse-interactions.js'),{window,document,navigator,location:{origin,url:origin,path:'/',pathname:'/services/ispytanie-predokhraniteley-napryazheniem-vyshe-1-kv/'},CustomEvent:function(n,p){this.detail=p.detail;}});
  assert.equal(tabs[0].attrs['aria-selected'],'true');
  assert.equal(pages[1].p.hidden,true);
  tabs[0].handlers.keydown({key:'ArrowRight',preventDefault(){}});
  assert.equal(tabs[1].attrs['aria-selected'],'true');
  assert.equal(tabs[1].focused,true);
  assert.equal(pages[0].p.hidden,true);
  pages[1].markers[3].handlers.keydown({key:'Enter',preventDefault(){}});
  assert.equal(pages[1].buttons[3].attrs['aria-pressed'],'true');
  assert.equal(pages[1].layers[3].classes.has('is-active'),true);
  assert.equal(pages[1].markers[3].classes.has('is-active'),true);
  assert.equal(pages[1].buttons[0].attrs['aria-pressed'],'false');
  assert(diagram.classes.has('can-stick')&&formBlock.classes.has('can-stick'));
  assert.equal(diagram.props['--hvf-diagram-top'],'-86px');
  assert.equal(formBlock.props['--hvf-form-top'],'-226px');
  window.innerWidth=390;window.handlers.resize();
  assert(!diagram.classes.has('can-stick')&&!formBlock.classes.has('can-stick'));
  form.handlers.input({isTrusted:true});form.handlers.input({isTrusted:true});
  assert.deepEqual(events,['form_start']);assert.equal(goals.length,1);assert.equal(goals[0][3].service_id,'036');
  navigator.doNotTrack='1';
  handlers.click({isTrusted:true,target:{closest:s=>s==='a[href^="mailto:"]'?{}:null}});
  assert.equal(goals.length,1);
  assert.equal(zoom.hidden,true,'No broken zoom button without native dialog support');
  const css=fs.readFileSync(path.join(__dirname,'../custom/energo/css/hv-fuse.css'),'utf8');
  assert.match(css,/\.diagram-card,.*\.form-block\{position:static;max-height:none;overflow:visible\}/);
  assert.match(css,/\.diagram-card\.can-stick\{position:sticky;top:var\(--hvf-diagram-top/);
  assert.match(css,/\.form-block\.can-stick\{position:sticky;top:var\(--hvf-form-top/);
});

test('oil-breaker: synchronized tabs, keyboard layers, bounded sticky panels and privacy', () => {
  function node(dataset={},height=0) {
    const attrs={},handlers={},classes=new Set(),props={};
    return {dataset,attrs,handlers,classes,props,offsetHeight:height,
      hidden:false,tabIndex:0,
      classList:{toggle:(k,on)=>on?classes.add(k):classes.delete(k)},
      style:{setProperty:(k,v)=>props[k]=v},
      setAttribute:(k,v)=>attrs[k]=String(v),
      getAttribute:k=>attrs[k],
      addEventListener:(k,fn)=>handlers[k]=fn,
      focus(){this.focused=true;},
      getBoundingClientRect:()=>({height})};
  }
  const tabs=[node({tab:'low'}),node({tab:'tank'})];
  const pages=['low','tank'].map(kind=>{
    const p=node();p.id='drawing-'+kind;
    const buttons=Array.from({length:5},(_,i)=>node({part:String(i+1)}));
    const layers=Array.from({length:5},(_,i)=>node({schemPart:String(i+1)}));
    const markers=Array.from({length:5},(_,i)=>node({marker:String(i+1)}));
    p.querySelectorAll=s=>({'[data-part]':buttons,'[data-marker]':markers,'[data-schem-part]':layers})[s];
    return {p,buttons,layers,markers};
  });
  const diagram=node({},720),formBlock=node({},860),form=node(),header=node({},100),zoom=node(),root=node();
  diagram.querySelectorAll=s=>s==='.diagram-page'?pages.map(v=>v.p):tabs;
  diagram.querySelector=s=>s==='.zoom'?zoom:null;
  root.querySelector=s=>({'.diagram-card':diagram,'.diagram-modal':null,'.form-block':formBlock,'[data-fn-form]':form})[s];
  const handlers={},events=[],goals=[];
  const document={querySelector:s=>s==='.oil-breaker-content'?root:header,
    addEventListener:(k,v)=>handlers[k]=v,dispatchEvent:event=>events.push(event.detail)};
  const window={innerWidth:1280,innerHeight:650,handlers:{},addEventListener(k,v){this.handlers[k]=v;},ym:(...args)=>goals.push(args)};
  const navigator={};
  vm.runInNewContext(source('oil-breaker-interactions.js'),{window,document,navigator,location:{origin,url:origin,path:'/',pathname:'/services/ispytanie-maslyanykh-vyklyuchateley-v-eu-napryazheniem-do-35kv/'},CustomEvent:function(n,p){this.detail=p.detail;}});
  assert.equal(tabs[0].attrs['aria-selected'],'true');
  assert.equal(pages[1].p.hidden,true);
  tabs[0].handlers.keydown({key:'ArrowRight',preventDefault(){}});
  assert.equal(tabs[1].attrs['aria-selected'],'true');
  assert.equal(tabs[1].focused,true);
  assert.equal(pages[0].p.hidden,true);
  pages[1].markers[3].handlers.keydown({key:'Enter',preventDefault(){}});
  assert.equal(pages[1].buttons[3].attrs['aria-pressed'],'true');
  assert.equal(pages[1].layers[3].classes.has('is-active'),true);
  assert.equal(pages[1].markers[3].classes.has('is-active'),true);
  assert.equal(pages[1].buttons[0].attrs['aria-pressed'],'false');
  assert(diagram.classes.has('can-stick')&&formBlock.classes.has('can-stick'));
  assert.equal(diagram.props['--ocb-diagram-top'],'-86px');
  assert.equal(formBlock.props['--ocb-form-top'],'-226px');
  window.innerWidth=390;window.handlers.resize();
  assert(!diagram.classes.has('can-stick')&&!formBlock.classes.has('can-stick'));
  form.handlers.input({isTrusted:true});form.handlers.input({isTrusted:true});
  assert.deepEqual(events,['form_start']);assert.equal(goals.length,1);assert.equal(goals[0][3].service_id,'037');
  navigator.doNotTrack='1';
  handlers.click({isTrusted:true,target:{closest:s=>s==='a[href^="mailto:"]'?{}:null}});
  assert.equal(goals.length,1);
  assert.equal(zoom.hidden,true,'No broken zoom button without native dialog support');
  const css=fs.readFileSync(path.join(__dirname,'../custom/energo/css/oil-breaker.css'),'utf8');
  assert.match(css,/\.diagram-card,.*\.form-block\{position:static;max-height:none;overflow:visible\}/);
  assert.match(css,/\.diagram-card\.can-stick\{position:sticky;top:var\(--ocb-diagram-top/);
  assert.match(css,/\.form-block\.can-stick\{position:sticky;top:var\(--ocb-form-top/);
});

test('capacitor-testing: synchronized tabs, keyboard layers, bounded sticky panels and privacy', () => {
  function node(dataset={},height=0) {
    const attrs={},handlers={},classes=new Set(),props={};
    return {dataset,attrs,handlers,classes,props,offsetHeight:height,
      hidden:false,tabIndex:0,
      classList:{toggle:(k,on)=>on?classes.add(k):classes.delete(k)},
      style:{setProperty:(k,v)=>props[k]=v},
      setAttribute:(k,v)=>attrs[k]=String(v),
      getAttribute:k=>attrs[k],
      addEventListener:(k,fn)=>handlers[k]=fn,
      focus(){this.focused=true;},
      getBoundingClientRect:()=>({height})};
  }
  const tabs=[node({tab:'cabinet'}),node({tab:'capacitor'})];
  const pages=['cabinet','capacitor'].map(kind=>{
    const p=node();p.id='drawing-'+kind;
    const buttons=Array.from({length:kind==='cabinet'?6:5},(_,i)=>node({part:String(i+1)}));
    const layers=Array.from({length:kind==='cabinet'?6:5},(_,i)=>node({schemPart:String(i+1)}));
    const markers=Array.from({length:kind==='cabinet'?6:5},(_,i)=>node({marker:String(i+1)}));
    p.querySelectorAll=s=>({'[data-part]':buttons,'[data-marker]':markers,'[data-schem-part]':layers})[s];
    return {p,buttons,layers,markers};
  });
  const diagram=node({},720),formBlock=node({},860),form=node(),header=node({},100),zoom=node(),root=node();
  diagram.querySelectorAll=s=>s==='.diagram-page'?pages.map(v=>v.p):tabs;
  diagram.querySelector=s=>s==='.zoom'?zoom:null;
  root.querySelector=s=>({'.diagram-card':diagram,'.diagram-modal':null,'.form-block':formBlock,'[data-fn-form]':form})[s];
  const handlers={},events=[],goals=[];
  const document={querySelector:s=>s==='.capacitor-testing-content'?root:header,
    addEventListener:(k,v)=>handlers[k]=v,dispatchEvent:event=>events.push(event.detail)};
  const window={innerWidth:1280,innerHeight:650,handlers:{},addEventListener(k,v){this.handlers[k]=v;},ym:(...args)=>goals.push(args)};
  const navigator={};
  vm.runInNewContext(source('capacitor-testing-interactions.js'),{window,document,navigator,location:{origin,url:origin,path:'/',pathname:'/services/ispytanie-kondensatorov/'},CustomEvent:function(n,p){this.detail=p.detail;}});
  assert.equal(tabs[0].attrs['aria-selected'],'true');
  assert.equal(pages[1].p.hidden,true);
  tabs[0].handlers.keydown({key:'ArrowRight',preventDefault(){}});
  assert.equal(tabs[1].attrs['aria-selected'],'true');
  assert.equal(tabs[1].focused,true);
  assert.equal(pages[0].p.hidden,true);
  pages[1].markers[3].handlers.keydown({key:'Enter',preventDefault(){}});
  assert.equal(pages[1].buttons[3].attrs['aria-pressed'],'true');
  assert.equal(pages[1].layers[3].classes.has('is-active'),true);
  assert.equal(pages[1].markers[3].classes.has('is-active'),true);
  assert.equal(pages[1].buttons[0].attrs['aria-pressed'],'false');
  assert(diagram.classes.has('can-stick')&&formBlock.classes.has('can-stick'));
  assert.equal(diagram.props['--cap-diagram-top'],'-86px');
  assert.equal(formBlock.props['--cap-form-top'],'-226px');
  window.innerWidth=390;window.handlers.resize();
  assert(!diagram.classes.has('can-stick')&&!formBlock.classes.has('can-stick'));
  form.handlers.input({isTrusted:true});form.handlers.input({isTrusted:true});
  assert.deepEqual(events,['form_start']);assert.equal(goals.length,1);assert.equal(goals[0][3].service_id,'038');
  navigator.doNotTrack='1';
  handlers.click({isTrusted:true,target:{closest:s=>s==='a[href^="mailto:"]'?{}:null}});
  assert.equal(goals.length,1);
  assert.equal(zoom.hidden,true,'No broken zoom button without native dialog support');
  const css=fs.readFileSync(path.join(__dirname,'../custom/energo/css/capacitor-testing.css'),'utf8');
  assert.match(css,/\.diagram-card,.*\.form-block\{position:static;max-height:none;overflow:visible\}/);
  assert.match(css,/\.diagram-card\.can-stick\{position:sticky;top:var\(--cap-diagram-top/);
  assert.match(css,/\.form-block\.can-stick\{position:sticky;top:var\(--cap-form-top/);
});

test('tubular-arrester: synchronized tabs, keyboard layers, bounded sticky panels and privacy', () => {
  function node(dataset={},height=0) {
    const attrs={},handlers={},classes=new Set(),props={};
    return {dataset,attrs,handlers,classes,props,offsetHeight:height,
      hidden:false,tabIndex:0,
      classList:{toggle:(k,on)=>on?classes.add(k):classes.delete(k)},
      style:{setProperty:(k,v)=>props[k]=v},
      setAttribute:(k,v)=>attrs[k]=String(v),
      getAttribute:k=>attrs[k],
      addEventListener:(k,fn)=>handlers[k]=fn,
      focus(){this.focused=true;},
      getBoundingClientRect:()=>({height})};
  }
  const tabs=[node({tab:'cut'}),node({tab:'pole'})];
  const pages=['cut','pole'].map(kind=>{
    const p=node();p.id='drawing-'+kind;
    const buttons=Array.from({length:5},(_,i)=>node({part:String(i+1)}));
    const layers=Array.from({length:5},(_,i)=>node({schemPart:String(i+1)}));
    const markers=Array.from({length:5},(_,i)=>node({marker:String(i+1)}));
    p.querySelectorAll=s=>({'[data-part]':buttons,'[data-marker]':markers,'[data-schem-part]':layers})[s];
    return {p,buttons,layers,markers};
  });
  const diagram=node({},720),formBlock=node({},860),form=node(),header=node({},100),zoom=node(),root=node();
  diagram.querySelectorAll=s=>s==='.diagram-page'?pages.map(v=>v.p):tabs;
  diagram.querySelector=s=>s==='.zoom'?zoom:null;
  root.querySelector=s=>({'.diagram-card':diagram,'.diagram-modal':null,'.form-block':formBlock,'[data-fn-form]':form})[s];
  const handlers={},events=[],goals=[];
  const document={querySelector:s=>s==='.tubular-arrester-content'?root:header,
    addEventListener:(k,v)=>handlers[k]=v,dispatchEvent:event=>events.push(event.detail)};
  const window={innerWidth:1280,innerHeight:650,handlers:{},addEventListener(k,v){this.handlers[k]=v;},ym:(...args)=>goals.push(args)};
  const navigator={};
  vm.runInNewContext(source('tubular-arrester-interactions.js'),{window,document,navigator,location:{origin,url:origin,path:'/',pathname:'/services/ispytanie-trubchatykh-razryadnikov/'},CustomEvent:function(n,p){this.detail=p.detail;}});
  assert.equal(tabs[0].attrs['aria-selected'],'true');
  assert.equal(pages[1].p.hidden,true);
  tabs[0].handlers.keydown({key:'ArrowRight',preventDefault(){}});
  assert.equal(tabs[1].attrs['aria-selected'],'true');
  assert.equal(tabs[1].focused,true);
  assert.equal(pages[0].p.hidden,true);
  pages[1].markers[3].handlers.keydown({key:'Enter',preventDefault(){}});
  assert.equal(pages[1].buttons[3].attrs['aria-pressed'],'true');
  assert.equal(pages[1].layers[3].classes.has('is-active'),true);
  assert.equal(pages[1].markers[3].classes.has('is-active'),true);
  assert.equal(pages[1].buttons[0].attrs['aria-pressed'],'false');
  assert(diagram.classes.has('can-stick')&&formBlock.classes.has('can-stick'));
  assert.equal(diagram.props['--ta-diagram-top'],'-86px');
  assert.equal(formBlock.props['--ta-form-top'],'-226px');
  window.innerWidth=390;window.handlers.resize();
  assert(!diagram.classes.has('can-stick')&&!formBlock.classes.has('can-stick'));
  form.handlers.input({isTrusted:true});form.handlers.input({isTrusted:true});
  assert.deepEqual(events,['form_start']);assert.equal(goals.length,1);assert.equal(goals[0][3].service_id,'039');
  navigator.doNotTrack='1';
  handlers.click({isTrusted:true,target:{closest:s=>s==='a[href^="mailto:"]'?{}:null}});
  assert.equal(goals.length,1);
  assert.equal(zoom.hidden,true,'No broken zoom button without native dialog support');
  const css=fs.readFileSync(path.join(__dirname,'../custom/energo/css/tubular-arrester.css'),'utf8');
  assert.match(css,/\.diagram-card,.*\.form-block\{position:static;max-height:none;overflow:visible\}/);
  assert.match(css,/\.diagram-card\.can-stick\{position:sticky;top:var\(--ta-diagram-top/);
  assert.match(css,/\.form-block\.can-stick\{position:sticky;top:var\(--ta-form-top/);
});

test('power-quality: three-phase controls, event selection, bounded sticky panels, zoom and privacy', () => {
  function node(dataset={},height=0) {
    const attrs={},handlers={},classes=new Set(),props={};
    return {dataset,attrs,handlers,classes,props,offsetHeight:height,hidden:false,
      classList:{toggle:(k,on)=>on?classes.add(k):classes.delete(k)},
      style:{setProperty:(k,v)=>props[k]=v},setAttribute:(k,v)=>attrs[k]=String(v),getAttribute:k=>attrs[k],
      addEventListener:(k,fn)=>handlers[k]=fn,focus(){this.focused=true;},getBoundingClientRect:()=>({height})};
  }
  const phases=['1','2','3'].map(phase=>node({phase})),lines=['1','2','3'].map(phaseLine=>node({phaseLine}));
  phases.forEach(b=>b.setAttribute('aria-pressed','true'));
  const ev=['dip','rise','imbalance'].map(event=>node({event})),zones=['dip','rise','imbalance'].map(chartEvent=>node({chartEvent})),descs=['dip','rise','imbalance'].map(eventDescription=>node({eventDescription}));
  const chart=node({},720),report=node({},600),formBlock=node({},860),form=node(),header=node({},100),zoom=node(),root=node(),dialog=node(),close=node(),modalGraph=node(),svg=node();
  chart.querySelectorAll=s=>({'[data-phase]':phases,'[data-event]':ev,'[data-chart-event]':zones,'[data-event-description]':descs})[s]||[];
  chart.querySelector=s=>s==='.zoom'?zoom:s==='svg.monitor-chart'?svg:lines.find(l=>s.includes('"'+l.dataset.phaseLine+'"'));
  svg.cloneNode=()=>({cloned:true});modalGraph.replaceChildren=e=>modalGraph.cloned=e;
  dialog.querySelector=s=>s==='.modal-close'?close:modalGraph;
  dialog.showModal=()=>dialog.open=true;dialog.close=()=>dialog.open=false;
  root.querySelector=s=>({'.chart-panel':chart,'.chart-modal':dialog,'.form-block':formBlock,'.report-visual':report,'[data-fn-form]':form})[s];
  const handlers={},events=[],goals=[];
  const document={querySelector:s=>s==='.power-quality-content'?root:header,addEventListener:(k,v)=>handlers[k]=v,dispatchEvent:event=>events.push(event.detail)};
  const window={innerWidth:1280,innerHeight:650,handlers:{},addEventListener(k,v){this.handlers[k]=v;},ym:(...args)=>goals.push(args)};
  const navigator={};
  vm.runInNewContext(source('power-quality-interactions.js'),{window,document,navigator,location:{origin,pathname:'/services/izmerenie-pokazateley-kachestva-elektroenergii-pke/'},CustomEvent:function(n,p){this.detail=p.detail;}});
  assert.equal(ev[0].attrs['aria-pressed'],'true');assert(zones[0].classes.has('active'));assert(descs[1].hidden);
  ev[1].handlers.click();assert.equal(ev[1].attrs['aria-pressed'],'true');assert(!descs[1].hidden);assert(descs[0].hidden);
  phases[1].handlers.click();assert.equal(lines[1].style.display,'none');phases[1].handlers.click();assert.equal(lines[1].style.display,'');
  phases[0].handlers.click();phases[1].handlers.click();phases[2].handlers.click();assert.equal(phases[2].attrs['aria-pressed'],'true');
  zoom.handlers.click();assert(dialog.open&&modalGraph.cloned.cloned);close.handlers.click();assert(!dialog.open);
  assert(chart.classes.has('can-stick')&&report.classes.has('can-stick')&&formBlock.classes.has('can-stick'));
  assert.equal(chart.props['--pq-chart-top'],'-86px');assert.equal(report.props['--pq-report-top'],'34px');assert.equal(formBlock.props['--pq-form-top'],'-226px');
  window.innerWidth=390;window.handlers.resize();assert(!chart.classes.has('can-stick')&&!report.classes.has('can-stick')&&!formBlock.classes.has('can-stick'));
  form.handlers.input({isTrusted:true});form.handlers.input({isTrusted:true});assert.deepEqual(events,['form_start']);assert.equal(goals[0][3].service_id,'040');
  navigator.doNotTrack='1';handlers.click({isTrusted:true,target:{closest:s=>s==='a[href^="mailto:"]'?{}:null}});assert.equal(goals.length,1);
  const css=fs.readFileSync(path.join(__dirname,'../custom/energo/css/power-quality.css'),'utf8');
  assert.match(css,/\.chart-panel\.can-stick\{position:sticky;top:var\(--pq-chart-top/);
  assert.match(css,/\.form-block\.can-stick\{position:sticky;top:var\(--pq-form-top/);
});

test('power-quality: standard telephone callback uses only the free side gutter', () => {
  const css = fs.readFileSync(path.join(__dirname,'../custom/energo/css/power-quality.css'),'utf8');
  const home = '.page-editorial.page-power-quality .nwd-service-callback';
  assert(css.includes(home+'{display:none;box-sizing:border-box;right:12px;bottom:16px}'));
  assert.match(css,/\.power-quality-content\{--ink:[^}]*--max:1240px\}/);
  assert(css.includes('@media(min-width:1420px){\n'+home+'{display:inline-flex;width:52px;height:52px;'));
  assert(css.includes(home+' .home-callback__label{display:none}'));
  assert(css.includes('@media(min-width:1740px){\n'+home+'{width:208px;height:auto;min-height:52px;right:16px;'));
  assert(css.includes(home+' .home-callback__label{display:flex;'));
  for(const [width,button,right] of [[1420,52,12],[1740,208,16]]) {
    assert((width-24-1240)/2-button-right>=12);
  }
  assert.match(css,/\.nwd-service-callback\.is-form-visible\{visibility:hidden;opacity:0;pointer-events:none\}/);
  const callback=fs.readFileSync(path.join(__dirname,'../custom/energo/themes/blocks/callback.php'),'utf8');
  assert.match(callback,/nwd-service-callback" href="#modal" data-fancybox data-src="#modal" aria-label="Заказать звонок"/);
  assert(!callback.includes('nwd-power-quality-request'));
  assert(!callback.includes("==='power-quality'"));
  assert(source('power-quality-interactions.js').includes("document.querySelector('.page-power-quality .nwd-service-callback')"));
});

test('041 to 007 retains referral, preserves manual comment and sends conversion only after server acceptance', () => {
  const spec = services.find(s => s.mode === 'cables');
  const referral = origin + '/services/izmerenie-raspredeleniya-toka-po-odnozhilnym-kabelyam/';
  const hint = JSON.stringify({topic:'current_distribution',position:'hero',time:Date.now()});
  const app = page(spec,{integrated:true,referrer:referral,hash:'#raschet-stoimosti',distributionHint:hint,stored:'{"utm_source":"fixture"}'});
  assert.equal(app.inputs.textarea.value,'Необходимо измерить распределение тока между параллельно подключёнными одножильными кабелями');
  assert.deepEqual(app.snapshot(),{utm_source:'fixture',nwd_related_service:'041',nwd_cta_position:'hero'});
  assert(!app.gaEvents().includes('generate_lead'));
  for (const listener of app.form.listeners.filter(l => l.type === 'input')) listener.fn({isTrusted:true});
  assert.equal(app.gaEvents().filter(e => e === 'form_start').length,1);
  app.respond({result:'error',errors:{0:'fixture'}});
  assert(!app.gaEvents().includes('generate_lead'));
  app.respond({result:'success',nwd_submission:'lead'});
  assert.equal(app.gaEvents().filter(e => e === 'generate_lead').length,1);
  const event = app.calls.ga.find(e=>e[0] === 'event' && e[1] === 'generate_lead');
  assert.equal(event[2].source_service_id,'041');
  assert.equal(event[2].target_service_id,'007');
  assert.equal(event[2].cta_position,'hero');
  assert.equal(app.snapshot().nwd_related_service,undefined);
  const edited = page(spec,{referrer:referral,hash:'#raschet-stoimosti',distributionHint:hint,comment:'Свой комментарий'});
  assert.equal(edited.inputs.textarea.value,'Свой комментарий');
  const direct = page(spec,{hash:'#raschet-stoimosti',distributionHint:hint});
  assert.equal(direct.inputs.textarea.value,'');
  assert.equal(direct.snapshot().nwd_related_service,undefined);
});

test('041 chart switches phases and is pinned only when the panel fits', () => {
  const buttons = ['all','L1','L2','L3'].map(phase=>({dataset:{phase},listeners:{},setAttribute(k,v){this[k]=v;},addEventListener(k,v){this.listeners[k]=v;}}));
  const groups = ['L1','L2','L3'].map(chartPhase=>({dataset:{chartPhase},classList:{toggle(k,v){this[k]=v;}}}));
  const status = {};
  const panel = {offsetHeight:400,classList:{toggle(k,v){this[k]=v;}},querySelectorAll:s=>s.includes('button')?buttons:groups,querySelector:()=>status};
  const link = {getAttribute:()=> 'hero',addEventListener(k,v){this[k]=v;}};
  const root = {style:{setProperty(){}},querySelector:()=>panel,querySelectorAll:s=>s==='[data-cd-cta]'?[link]:[]};
  const stored = {}, events = []; let resize;
  const context = vm.createContext({document:{querySelector:s=>s==='.current-distribution-content'?root:null,dispatchEvent:e=>events.push(e)},navigator:{},location:{search:'?utm_source=fixture'},URLSearchParams,sessionStorage:{setItem:(k,v)=>stored[k]=v},innerWidth:1280,innerHeight:900,addEventListener:(k,fn)=>{if(k==='resize')resize=fn;},CustomEvent:class{constructor(type,opts){this.type=type;this.detail=opts.detail;}}});
  context.window=context;
  vm.runInContext(source('current-distribution-interactions.js'),context);
  assert(panel.classList['can-stick']);
  buttons[3].listeners.click();
  assert.equal(buttons[3]['aria-pressed'],'true');
  assert.equal(groups[0].classList['is-muted'],true);
  assert.match(status.textContent,/125 А, 95 А, 80 А/);
  buttons[0].listeners.click();assert.equal(groups[0].classList['is-muted'],false);
  context.innerHeight=350;resize();assert.equal(panel.classList['can-stick'],false);
  context.innerHeight=900;context.innerWidth=600;resize();assert.equal(panel.classList['can-stick'],false);
  link.click();
  assert.equal(JSON.parse(stored.nwd_current_distribution).position,'hero');
  assert.equal(JSON.parse(stored.nwd_service_attribution).utm_source,'fixture');
  assert.equal(events[0].detail.name,'click_related_service');
});
