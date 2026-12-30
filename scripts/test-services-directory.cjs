/* Exercise the actual directory script in a small deterministic DOM fixture. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { test } = require('node:test');
const source = fs.readFileSync(path.join(__dirname, '../custom/energo/js/services-directory.js'), 'utf8');

class Element {
  constructor(text = '') {
    this.textContent = text;
    this.value = '';
    this.hidden = false;
    this.attributes = {};
    this.handlers = {};
    this.selectors = {};
    this.childrenBySelector = {};
    this.classes = new Set();
    this.classList = { add: name => this.classes.add(name) };
  }
  setAttribute(name, value) { this.attributes[name] = String(value); }
  getAttribute(name) { return this.attributes[name]; }
  querySelector(selector) { return this.selectors[selector] || null; }
  querySelectorAll(selector) { return this.childrenBySelector[selector] || []; }
  addEventListener(event, listener) { this.handlers[event] = listener; }
  fire(event, extra = {}) {
    let prevented = false;
    this.handlers[event]({ preventDefault() { prevented = true; }, ...extra });
    return prevented;
  }
  focus() { this.focused = true; }
}
function fixture({ width = 1440, hash = '', hasDirectory = true } = {}) {
  const directory = new Element();
  const tabs = new Element();
  const tools = new Element();
  const toolbar = new Element();
  const title = new Element();
  const input = new Element();
  input.form = new Element();
  const status = new Element();
  const clear = new Element();
  const empty = new Element();
  const reset = new Element();
  tools.hidden = toolbar.hidden = true;
  const records = [
    ['maintenance', 'Обслуживание', ['Обслуживание ИБП', 'Ответственный за электрохозяйство']],
    ['testing', 'Тестирование', ['Проверка сопротивления заземлителей', 'Проверка контура заземления', 'Тестирование СКС', 'Измерение ёмкости']],
    ['documents', 'Разработка документов', ['Паспорт заземляющего устройства']]
  ];
  const buttons = [];
  const groups = [];
  for (const [id, label, items] of records) {
    const button = new Element(label);
    button.setAttribute('data-service-tab', id);
    buttons.push(button);
    const group = new Element();
    group.setAttribute('data-service-group', id);
    group.selectors['[data-service-group-title]'] = new Element(label);
    group.selectors['[data-service-group-count]'] = new Element();
    group.childrenBySelector['.service-directory-list>li'] = items.map(text => new Element(text));
    groups.push(group);
  }
  directory.selectors = {
    '[data-service-tools]': tools, '[data-service-toolbar]': toolbar,
    '[data-service-active-title]': title, '#service-directory-search': input,
    '[data-service-status]': status, '[data-service-empty]': empty,
    '[data-service-clear]': clear, '[role="tablist"]': tabs, '[data-service-reset]': reset
  };
  directory.childrenBySelector = { '[data-service-tab]': buttons, '[data-service-group]': groups };
  const doc = { readyState: 'complete', querySelector: () => hasDirectory ? directory : null };
  let viewport = width;
  const listeners = {};
  const win = {
    matchMedia: () => ({ matches: viewport >= 581 && viewport <= 900 }),
    addEventListener: (event, fn) => { listeners[event] = fn; }
  };
  vm.runInNewContext(source, { document: doc, window: win, location: { hash } });
  return { directory, tabs, tools, toolbar, title, input, status, clear, empty, reset, buttons, groups,
    visible: i => groups[i].childrenBySelector['.service-directory-list>li'].filter(item => !item.hidden).map(item => item.textContent),
    resize: w => { viewport = w; listeners.resize(); } };
}
test('default section, counts and progressive enhancement', () => {
  const f = fixture();
  assert.equal(f.tools.hidden, false);
  assert.equal(f.toolbar.hidden, false);
  assert.equal(f.title.textContent, 'Обслуживание');
  assert.equal(f.status.textContent, '2 услуги');
  assert.deepEqual(f.groups.map(g => g.hidden), [false, true, true]);
  assert.equal(f.buttons[0].getAttribute('aria-selected'), 'true');
  assert.equal(f.groups[0].getAttribute('aria-labelledby'), 'maintenance-tab');
});
test('switch groups, search active only, Russian inflection and ё', () => {
  const f = fixture();
  f.buttons[1].fire('click');
  assert.equal(f.title.textContent, 'Тестирование');
  assert.equal(f.status.textContent, '4 услуги');
  f.input.value = 'заземление';
  f.input.fire('input');
  assert.deepEqual(f.visible(1), ['Проверка сопротивления заземлителей', 'Проверка контура заземления']);
  assert.deepEqual(f.visible(2), []);
  assert.equal(f.status.textContent, 'Найдено: 2 услуги');
  f.input.value = 'емкости';
  f.input.fire('input');
  assert.deepEqual(f.visible(1), ['Измерение ёмкости']);
  f.buttons[2].fire('click');
  assert.equal(f.input.value, '');
  assert.equal(f.status.textContent, '1 услуга');
});
test('empty result, clear, reset and submit do not navigate', () => {
  const f = fixture();
  f.input.value = 'несуществующая услуга';
  f.input.fire('input');
  assert.equal(f.empty.hidden, false);
  assert.equal(f.clear.hidden, false);
  assert.equal(f.input.form.fire('submit'), true);
  f.clear.fire('click');
  assert.equal(f.input.value, '');
  assert.equal(f.input.focused, true);
  assert.equal(f.empty.hidden, true);
  f.input.value = 'отсутствует';
  f.input.fire('input');
  f.reset.fire('click');
  assert.deepEqual(f.visible(0), ['Обслуживание ИБП', 'Ответственный за электрохозяйство']);
});
test('hash navigation, keyboard direction at each breakpoint and roving tabindex', () => {
  const f = fixture({ hash: '#testing' });
  assert.equal(f.title.textContent, 'Тестирование');
  assert.equal(f.tabs.getAttribute('aria-orientation'), 'vertical');
  assert.equal(f.buttons[1].fire('keydown', { key: 'ArrowDown' }), true);
  assert.equal(f.title.textContent, 'Разработка документов');
  assert.equal(f.buttons[2].getAttribute('tabindex'), '0');
  assert.equal(f.buttons[2].focused, true);
  f.resize(768);
  assert.equal(f.tabs.getAttribute('aria-orientation'), 'horizontal');
  f.buttons[2].fire('keydown', { key: 'ArrowRight' });
  assert.equal(f.title.textContent, 'Обслуживание');
  f.resize(375);
  assert.equal(f.tabs.getAttribute('aria-orientation'), 'vertical');
  f.buttons[0].fire('keydown', { key: 'End' });
  assert.equal(f.title.textContent, 'Разработка документов');
});
test('unrelated pages are ignored', () => { assert.doesNotThrow(() => fixture({ hasDirectory: false })); });
