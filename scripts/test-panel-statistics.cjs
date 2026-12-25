const fs = require('node:fs'),
  vm = require('node:vm'),
  assert = require('node:assert/strict');
const code = fs.readFileSync('redaktsiya/assets/statistics-report.js', 'utf8');
function run(data, width = 660, script = code) {
  const nodes = new Map();
  function query(s) {
    if (!nodes.has(s))
      nodes.set(s, {
        innerHTML: '',
        value: '',
        dataset: {},
        style: {},
        clientWidth: width,
        offsetWidth: 179,
        getBoundingClientRect: () => ({ left: 0 }),
        addEventListener() {},
        showModal() {
          this.open = true;
        },
        close() {
          this.open = false;
        },
        querySelector: query,
        setAttribute() {},
        removeAttribute() {},
        insertAdjacentHTML(_, html) {
          this.innerHTML += html;
        },
      });
    return nodes.get(s);
  }
  query('#stats-data').textContent = JSON.stringify(data);
  const document = { querySelector: query, querySelectorAll: () => [], addEventListener() {} },
    window = { addEventListener() {}, scrollTo() {} };
  const context = { document, window, URLSearchParams };
  vm.runInNewContext(
    script.replace(/\}\)\(\);\s*$/, 'globalThis.controls={act,days,dates,series,traffic};})();'),
    context,
    { filename: 'statistics-report.js' },
  );
  return { ...context.controls, query };
}
function fixture(n) {
  const rows = Array.from({ length: n }, (_, j) => [
    new Date(Date.UTC(2024, 0, j + 1)).toISOString().slice(0, 10),
    3,
    10,
    5,
    1,
  ]);
  return {
    rows,
    entries: rows.flatMap((_, i) => [
      [i, 'ref:ya.ru', 1],
      [i, 'ref:yandex.ru', 1],
      [i, 'ref:bing.com', 1],
    ]),
    today: rows.at(-1)[0],
    min: rows[0][0],
    metrika: null,
    indexNow: [],
    index: [],
  };
}
for (const n of [1, 7, 30, 90]) {
  const { act, query, series } = run(fixture(n));
  const chart = query('#chart'),
    view = query('#view'),
    dialog = query('#dialog');
  assert.equal(view.innerHTML.match(/data-act="day:/g).length, n);
  assert.equal(series()[0].get(0, n - 1), n * 10);
  for (let i = 0; i < 4; i++) {
    act('metric:' + i);
    assert.equal(series()[0].get(0, n - 1), n * [3, 10, 5, 1][i]);
  }
  act('channel:1');
  assert.equal(series()[0].get(0, n - 1), 2 * n);
  act('channel:2');
  act('merge');
  act('overlay');
  assert.equal(series().length, 2);
  assert.equal(series()[0].get(0, n - 1), 3 * n);
  act('metric:1');
  assert.equal(series()[0].get(0, n - 1), 10 * n);
  act('allsearch');
  act('expand:1');
  assert.match(view.innerHTML, /yandex\.ru/);
  if (n > 1) {
    query('#grain').onchange({ target: { value: '7' } });
    chart.onkeydown({ key: 'ArrowLeft', preventDefault() {} });
    chart.onkeydown({ key: 'Enter' });
    assert(dialog.open);
    act('close');
  }
  for (const item of ['audit', 'dates', 'daily', 'refs', 'reports', 'explain']) {
    act(item);
    assert(dialog.open);
    act('close');
  }
  for (const item of ['tab:1', 'graphengine:1', 'tab:2', 'tab:3', 'home']) {
    act(item);
    assert.doesNotMatch(view.innerHTML + chart.innerHTML, /NaN|undefined|демо/i);
  }
}
const data = fixture(7);
data.metrika = {
  at: 1,
  days: data.rows.map(() => ({
    sources: [
      ['organic', 'Google', 4, 8],
      ['organic', 'Bing', 1, 5],
      ['referral', '<img>', 2, 2],
    ],
    clean: [6, 14],
  })),
};
data.index = [{ name: '<svg>', path: '/one', date: data.today, google: 'В индексе', ya: '', bing: '' }];
data.indexNow = [['2024-01-02T03:04:05Z', 100, 3, 3, 202]];
const { act, query, series } = run(data);
act('metric:1');
act('compare');
assert.equal(series()[1].get(0, 6), 105);
act('channel:2');
assert.equal(series()[0].get(0, 6), 35);
act('expand:6');
assert.match(query('#view').innerHTML, /&lt;img&gt;/);
act('audit');
query('#sort0').value = '2';
query('#sort0').onchange();
assert.match(query('#audit-impact').innerHTML, />42</);
act('tab:2');
assert.match(query('#list').innerHTML, /&lt;svg&gt;/);
act('tab:3');
assert.match(query('#view').innerHTML, /202</);
const empty = fixture(7);
empty.entries = [];
empty.rows.forEach((row) => row.fill(null, 1, 4));
assert.match(run(empty).query('#chart').innerHTML, /Нет данных/);
console.log('STATISTICS_CLIENT_OK');
