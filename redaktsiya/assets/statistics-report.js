(() => {
  'use strict';
  const $ = (s) => document.querySelector(s),
    fmt = (n) =>
      n == null
        ? '—'
        : Number(n)
            .toLocaleString('ru-RU')
            .replace(/^(\d)(\d{3})$/, '$1 $2'),
    pct = (n, d) => (d ? ((n * 100) / d).toFixed(1).replace('.', ',') + '%' : '—'),
    sum = (a, i) => a.reduce((s, r) => s + (r[i] || 0), 0),
    esc = (s) =>
      String(s).replace(
        /[&<>"']/g,
        (x) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[x],
      );
  const paths = {
    info: 'M12 8h.01M12 12v5 M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0',
    dashboard: 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
    search: 'M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0 M16 16l6 6',
    pages: 'M5 3h10l4 4v14H5z M14 3v5h5 M9 12h6 M9 16h6',
    send: 'M21 3L3 10l8 3 3 8z M11 13L21 3',
    cal: 'M3 5h18v16H3z M7 3v4 M17 3v4 M3 10h18 M7 14h2 M12 14h2 M7 17h2',
    next: 'M4 12h16 M14 6l6 6-6 6',
    down: 'M6 9l6 6 6-6',
    close: 'M5 5l14 14 M19 5L5 19',
    download: 'M12 3v12 M6 9l6 6 6-6 M4 15v6h16v-6',
    table: 'M3 4h18v16H3z M3 9h18 M3 14h18 M10 9v11',
    direct: 'M6 18L18 6 M6 6h12v12',
    inner: 'M3 12l9-8 9 8 M6 10v10h12V10',
    other: 'M4 12h.2M12 12h.2M20 12h.2',
    chart: 'M3 3v18h18M6 15l5-6 4 3 6-8',
  };
  const ico = (k, n = 17) =>
    `<svg width="${n}" height="${n}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="${k === 'other' ? 3 : 1.75}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${paths[k]}"/></svg>`;
  const packet = JSON.parse($('#stats-data').textContent);
  const dates = packet.rows.map((row) => row[0]);
  const date = (i, year = false) =>
    dates[i]
      .slice(year ? 0 : 5)
      .split('-')
      .reverse()
      .join('.');
  const from = 0,
    to = dates.length - 1,
    period = () => (dates[to] === packet.today ? dates.length : 0);
  const names = ['Визиты', 'Просмотры страниц', 'Просмотры статей', 'Заявки с сайта'];
  const nav = ['Статистика', 'Поисковики', 'Индексация страниц', 'IndexNow'];
  const days = packet.rows.map((row) => row.slice(1));
  const range = () => days;
  const view = $('#view'),
    dialog = $('#dialog'),
    menu = $('.panel-nav');
  let metric = 0,
    grain = 1,
    selectedDay = 0,
    trim = false,
    tab = 0;
  const metrika = packet.metrika;
  const counter = metrika ? 'Метрика' : 'Сайт';
  const missing = days.findIndex((row) => row[0] != null);
  const firstView = missing < 0 ? days.length : missing;
  const start = [firstView, firstView, firstView, 0];
  const sourceLabels = [
    'Google',
    'Яндекс',
    'Bing',
    'DuckDuckGo',
    'Rambler',
    'Прямые заходы',
    'Ссылки с сайтов',
    'Рассылки',
    'Внутри сайта',
    'Рекомендации',
    'Соцсети',
    'Без разбивки',
    'Другие поисковики',
    'UTM-метки',
    'Реклама',
    'Мессенджеры',
  ];
  const allEngines = [0, 1, 2, 3, 4, 12];
  const channels = sourceLabels;
  const allKeys = channels.map((_, k) => k);
  const colors = [
    '#316ed0',
    '#d64532',
    '#00837c',
    '#c06918',
    '#7152bd',
    '#5b812c',
    '#933f76',
    '#785234',
    '#335165',
    '#b08409',
    '#8c4532',
    '#575b56',
    '#424b91',
    '#546531',
    '#8f421f',
    '#74545d',
  ];
  const traffic = channels.map(() => dates.map(() => [0, 0]));
  const breakdown = channels.map(() => new Map()),
    domains = new Map();
  const add = (map, key, n) => map.set(key, (map.get(key) || 0) + n);
  function engine(value, other) {
    const name = value.toLowerCase().replace(/^www\./, '');
    if (/^(?:google|гугл)(?:\.[a-z]{2,3}(?:\.[a-z]{2})?)?$/.test(name)) return 0;
    if (/^(?:яндекс|yandex(?:\.(?:ru|com|by|kz|uz|com\.tr))?|ya\.ru)$/.test(name)) return 1;
    if (/^(?:www\.)?bing(?:\.com)?$/.test(name)) return 2;
    if (/^duckduckgo(?:\.com)?$/.test(name)) return 3;
    if (/^(?:rambler|рамблер)(?:\.ru)?$/.test(name)) return 4;
    return other;
  }
  function recordSource(i, k, label, visits, views) {
    traffic[k][i][0] += visits;
    traffic[k][i][1] += views;
    if (!label || label === channels[k]) return;
    const map = breakdown[k],
      row = map.get(label) || [0, 0];
    row[0] += visits;
    row[1] += views;
    map.set(label, row);
  }
  for (const [i, raw, count] of packet.entries) {
    let k = 11,
      label = 'Источник не определён';
    if (raw.startsWith('ref:')) {
      label = raw.slice(4);
      k = engine(label, 6);
    } else if (raw.startsWith('utm:')) {
      k = 13;
      label = 'UTM · ' + raw.slice(4);
    } else if (raw === 'internal') {
      k = 8;
      label = channels[k];
    } else if (raw === 'direct') {
      k = 5;
      label = channels[k];
    }
    add(domains, label, count);
    if (!metrika) recordSource(i, k, label, count, 0);
  }
  if (metrika) {
    const kinds = new Map([
      ['direct', 5],
      ['referral', 6],
      ['email', 7],
      ['internal', 8],
      ['recommend', 9],
      ['recommendation', 9],
      ['social', 10],
      ['ad', 14],
      ['messenger', 15],
    ]);
    metrika.days.forEach(({ sources, clean }, i) => {
      for (const [kind, label, v, p] of sources) {
        const k = kind === 'organic' ? engine(label, 12) : (kinds.get(kind) ?? 11);
        recordSource(i, k, label, v, p);
      }
      days[i].push(sum(sources, 2), sum(sources, 3), ...(clean || [null, null]));
    });
  }
  const firstExternal = metrika ? metrika.days.findIndex((day) => day.sources.length) : 0;
  const startSource = metrika ? Math.max(0, firstExternal) : firstView;
  if (metrika) for (let i = 0; i < startSource; i++) days[i].fill(null, 4);
  const channelSum = (k, m, a = from, b = to) =>
    b < startSource || (!metrika && m === 1) ? null : sum(traffic[k].slice(a, b + 1), m);
  const totalSeries = (list, m, a = from, b = to) =>
    b < startSource || (!metrika && m === 1) ? null : list.reduce((n, k) => n + channelSum(k, m, a, b), 0);
  const channelMetric = () => (metrika && metric === 1 ? 1 : 0);
  let showTotal = false,
    picked = [],
    merged = false,
    more = false,
    compareCounts = false;
  const button = (act, txt, icon = '', cls = 'textbtn') =>
    `<button class="${cls}" data-act="${act}">${txt}${icon ? ico(icon, 16) : ''}</button>`;
  const head = (title, r = '') => `<div class="row split cardhead"><h2>${title}</h2>${r}</div>`;
  function modal(title, content) {
    dialog.innerHTML = `<div class="row split cardhead"><h2 id="modalName">${title}</h2><button class="close" aria-label="Закрыть" data-act="close">${ico('close', 22)}</button></div>${content}`;
    if (!dialog.open) dialog.showModal();
    dialog.scrollTop = 0;
  }
  function stat(data) {
    return `<div class="minis">${data.map(([k, v]) => `<div><small>${k}</small><b>${v}</b></div>`).join('')}</div>`;
  }
  let dual = true;
  const byChannel = () => metric < 2 && picked.length > 0;
  const channelLines = () =>
    merged && picked.length > 1
      ? [{ name: 'Сумма выбранных', color: '#48791d', get: (a, b) => totalSeries(picked, metric, a, b) }]
      : picked.map((k) => ({
          name: channels[k],
          color: colors[k],
          get: (a, b) => channelSum(k, metric, a, b),
        }));
  function series() {
    if (dual)
      return [1, 0].map((k) => ({
        name: k ? 'Просмотры' : 'Визиты',
        color: k ? '#181a17' : '#376714',
        get: (a, b) => (b < start[k] ? null : sum(days.slice(a, b + 1), k)),
      }));
    if (byChannel()) {
      const lines = channelLines();
      if (showTotal)
        lines.push({
          name: 'Все источники',
          color: '#373d34',
          total: true,
          get: (a, b) => totalSeries(allKeys, metric, a, b),
        });
      return lines;
    }
    const lines = [
      {
        name: metric === 3 ? 'Отправленные формы' : 'Счётчик сайта',
        color: '#376714',
        get: (a, b) => (b < start[metric] ? null : sum(days.slice(a, b + 1), metric)),
      },
    ];
    if (metric < 2 && compareCounts)
      lines.push({
        name: 'Яндекс Метрика',
        color: '#333831',
        get: (a, b) => (b < startSource ? null : sum(days.slice(a, b + 1), metric + 4)),
      });
    return lines;
  }
  function reports() {
    const rows = nav.map((name, i) => [i ? 'tab:' + i : 'home', name]);
    modal(
      'Отчёты',
      `<nav class="report-list">${rows.map(([act, name], i) => `<button data-act="${act}"${tab === i ? ' aria-current="page"' : ''}>${name}${ico('next')}</button>`).join('')}</nav>`,
    );
  }
  let openSource = -1,
    searchGroup = false;
  const activeKeys = (m = channelMetric()) => allKeys.filter((k) => channelSum(k, m) > 0);
  function refreshSelection() {
    const active = activeKeys();
    if (metric > 1 || (!metrika && metric === 1)) {
      searchGroup = false;
      picked = [];
    } else if (searchGroup) picked = allEngines.filter((k) => active.includes(k));
    else picked = picked.filter((k) => active.includes(k));
    if (!active.includes(openSource)) openSource = -1;
    if (!picked.length) showTotal = false;
    if (picked.length < 2) merged = false;
  }
  function channelDays(k) {
    const list = [];
    for (let d = to; d >= startSource; d--) {
      const [visits, views] = traffic[k][d];
      if (visits || views) list.push([d, visits, metrika ? views : null]);
    }
    return list;
  }
  function sourceBreakdown(k) {
    const m = channelMetric(),
      v = channelSum(k, 0),
      p = channelSum(k, 1),
      list = channelDays(k);
    const part = pct(m ? p : v, totalSeries(allKeys, m));
    const detail = Array.from(breakdown[k]).sort((a, b) => b[1][m] - a[1][m]);
    return `<div class="source-detail" id="source-detail-${k}">
 <div class="src-meta"><span>${part} ${m ? 'просмотров' : 'визитов'}</span><span>${metrika && v ? (p / v).toFixed(2).replace('.', ',') + ' стр./визит' : ''}</span></div>
 ${detail.length ? `<div class="src-days"><table><tbody>${detail.map(([key, pair]) => `<tr><th scope="row">${esc(key)}</th><td>${fmt(pair[m])}</td></tr>`).join('')}</tbody></table></div>` : ''}
 <div class="src-days" tabindex="0" role="region" aria-label="${channels[k]} по дням"><table><thead><tr><th>Дата</th><th>Визиты</th>${metrika ? '<th>Просмотры</th>' : ''}</tr></thead><tbody>${list.map(([d, a, b]) => `<tr><th scope="row">${date(d)}</th><td>${fmt(a)}</td>${metrika ? `<td>${fmt(b)}</td>` : ''}</tr>`).join('')}</tbody>${list.length > 1 ? `<tfoot><tr><th>Итого</th><td>${fmt(v)}</td>${metrika ? `<td>${fmt(p)}</td>` : ''}</tr></tfoot>` : ''}</table></div>
 <div class="src-actions">${button('sourceCsv:' + k, 'CSV', 'download')}</div></div>`;
  }
  function sourcesPanel() {
    const m = channelMetric(),
      n = totalSeries(allKeys, m),
      enabled = metric < 2;
    const selected = enabled ? picked : [],
      sorted = activeKeys(m).sort((a, b) => channelSum(b, m) - channelSum(a, m) || a - b);
    const search = sorted.filter((k) => allEngines.includes(k)),
      searchOnly = searchGroup && search.length > 0;
    const visible = searchOnly
      ? search
      : [...new Set([...search.filter((k) => k < 3), ...sorted])].slice(0, 5);
    const compact = sorted.filter((k) => visible.includes(k) || selected.includes(k));
    const keys = more ? sorted : compact;
    if (!keys.includes(openSource)) openSource = -1;
    const src = (k) => {
      const on = selected.includes(k),
        v = channelSum(k, m),
        open = openSource === k;
      return `<li><div class="source-line"><button class="pick-source" data-act="channel:${k}" aria-pressed="${on}" title="${channels[k]} · ${pct(v, n)}">${on ? '<span aria-hidden="true">✓ </span>' : ''}${channels[k]}</button><button class="unfold" data-act="expand:${k}" aria-expanded="${open}" ${open ? `aria-controls="source-detail-${k}"` : ''} aria-label="${channels[k]} · ${fmt(v)} · ${open ? 'Свернуть' : 'Подробнее'}"><strong>${fmt(v)}</strong>${ico('down', 16)}</button></div><div class="stats-meter" aria-hidden="true"><i style="width:${(100 * v) / n}%;${on ? 'background:' + colors[k] : ''}"></i></div>${open ? sourceBreakdown(k) : ''}</li>`;
    };
    const mode = (act, label, on) => `<button data-act="${act}" aria-pressed="${on}">${label}</button>`;
    const toggle =
      sorted.length > compact.length
        ? button(
            'more',
            more ? 'Свернуть' : 'Ещё ' + (sorted.length - compact.length),
            'down',
            more ? 'textbtn up' : 'textbtn',
          )
        : '';
    const domainLink = domains.size ? button('refs', 'По доменам') : '';
    return `<section class="stats-card channel-card"><h2>Источники ${m ? 'просмотров' : 'визитов'}</h2>
 ${
   to < startSource
     ? '<p class="stats-empty">Нет данных за период</p>'
     : !sorted.length
       ? '<p class="stats-empty">За этот период нет переходов.</p>'
       : `<div class="channel-mode">${mode('overall', 'Общий', enabled && !selected.length)}${search.length ? mode('allsearch', 'Весь поиск', searchOnly) : ''}<button class="counter-note" data-act="what" aria-label="${counter}, всего ${fmt(n)}">${counter} · ${fmt(n)} ${ico('info', 14)}</button></div>
 <ul class="stats-sources">${keys.map(src).join('')}</ul>
 ${toggle || domainLink ? `<div class="row split sourcefoot">${toggle}${domainLink}</div>` : ''}`
 }</section>`;
  }
  function controlsChart() {
    const filtered = byChannel(),
      items = series(),
      amount = filtered ? totalSeries(picked, metric) : null;
    const groupBy =
      from === to
        ? ''
        : `<select aria-label="Группировка" id="grain"><option value="1">По дням</option><option value="7" ${grain === 7 ? 'selected' : ''}>По неделям</option></select>`;
    const legend = dual
      ? `<div class="stats-legend"><span>${button('metric:1', 'Просмотры', '', '')}</span><span>${button('metric:0', 'Визиты', '', '')}</span></div>`
      : `<div class="detail-legend">${items.map((it, k) => `<span><i class="key ${it.total || (!filtered && k) ? 'second' : ''}" style="border-color:${it.color}"></i>${it.name} <strong>${fmt(it.get(from, to))}</strong></span>`).join('')}</div>`;
    const options = filtered
      ? (picked.length > 1 ? button(merged ? 'lines' : 'merge', merged ? 'Разделить' : 'Сумма') : '') +
        button('overlay', showTotal ? 'Скрыть итог' : '+ Все источники')
      : metrika && metric < 2
        ? button('compare', compareCounts ? 'Скрыть Метрику' : 'Сравнить с Метрикой')
        : '';
    return `<h2>${dual ? (from === to ? 'Трафик за день' : 'Динамика трафика') : names[metric]}</h2>${from === to ? '' : `<div class="row split wrapline">${legend}${groupBy}</div>`}
 ${dual ? '' : `<div class="shortcuts graph-options">${filtered ? '' : button('both', 'Общий график')}${options}${filtered && amount != null ? `<span class="fraction">${fmt(amount)} из ${fmt(totalSeries(allKeys, metric))} · ${pct(amount, totalSeries(allKeys, metric))}</span>` : ''}</div>`}`;
  }
  function filteredDay(a, z, download = false) {
    const result = days
      .slice(a, z + 1)
      .map((_, j) => [
        date(a + j, true),
        ...picked.map((k) => channelSum(k, metric, a + j, a + j)),
        totalSeries(picked, metric, a + j, a + j),
        ...(showTotal ? [totalSeries(allKeys, metric, a + j, a + j)] : []),
      ]);
    const th = ['Дата', ...picked.map((k) => channels[k]), 'Сумма', ...(showTotal ? ['Все источники'] : [])];
    if (download)
      return csv('sources-' + (metric ? 'views' : 'visits') + '-' + dates[a] + '-' + dates[z], [
        th,
        ...result,
      ]);
    modal(
      names[metric] + ' по источникам',
      `<p class="muted">${counter} · ${date(a, true)}${a !== z ? ' — ' + date(z, true) : ''}</p><div class="scroll"><table><thead><tr>${th.map((k) => `<th>${k}</th>`).join('')}</tr></thead><tbody>${result
        .reverse()
        .map(
          (r) =>
            `<tr><td>${r[0]}</td>${r
              .slice(1)
              .map((n) => `<td>${fmt(n)}</td>`)
              .join('')}</tr>`,
        )
        .join(
          '',
        )}</tbody></table></div><div class="row actions">${button('csv', 'CSV за период', 'download', 'btn outline')}</div>`,
    );
  }

  function overview() {
    refreshSelection();
    updatePeriods();
    const rows = range(),
      tot = names.map((n, k) => sum(rows, k));
    const cards = names
      .map(
        (label, k) =>
          `<div><dt><button data-act="metric:${k}" aria-pressed="${!dual && k === metric}" aria-label="${label}">${label}</button></dt><dd>${to >= start[k] ? fmt(tot[k]) : '—'}</dd></div>`,
      )
      .join('');
    const minDay = byChannel() ? startSource : compareCounts ? 0 : start[metric],
      missing = from < minDay && to >= minDay;
    const cols = byChannel()
      ? series()
      : names.map((name, k) => ({
          name: ['Визиты', 'Просмотры', 'Просмотры статей', 'Заявки'][k],
          get: (i) => days[i][k],
        }));
    const details = `<details class="stats-details"><summary>Данные по дням</summary>
 <div class="stats-scroll" tabindex="0"><table><thead><tr><th>Дата</th>${cols.map((o) => `<th>${o.name}</th>`).join('')}</tr></thead><tbody>${rows
   .map(
     (d, j) =>
       `<tr><th scope="row">${button('day:' + (from + j), date(from + j, true), '', '')}</th>${cols.map((o) => `<td>${fmt(o.get(from + j, from + j))}</td>`).join('')}</tr>`,
   )
   .reverse()
   .join('')}</tbody></table></div>
 <div class="shortcuts">${button('daily', 'Вся таблица')}${button('csv', 'CSV')}</div></details>`;
    view.innerHTML = `<dl class="stats-metrics">${cards}</dl><div class="stats-pair stats-traffic"><section class="stats-card chart-card">
 ${controlsChart()}
 ${missing ? `<div class="hint padded">Данные с ${date(minDay)}. ${button('trim', trim ? 'Весь период' : 'Только с данными')}</div>` : ''}
 <div id="chart" tabindex="0" role="group" aria-label="График. Стрелки вправо и влево выбирают дату. Enter открывает детали."></div>
 <div class="audit-links">${details}${button('audit', 'Визиты и роботы')}</div></section>${sourcesPanel()}</div>`;
    if (from !== to)
      $('#grain').onchange = (e) => {
        grain = +e.target.value;
        updatePeriods();
        plot();
      };
    plot();
  }
  function plot() {
    const box = $('#chart');
    if (!box) return;
    box.onpointermove = box.onpointerleave = box.onblur = box.onclick = box.onkeydown = null;
    const W = Math.max(120, box.clientWidth - 37),
      l = 0.004 * W,
      r = 0.996 * W,
      t = 4,
      b = 152;
    const items = series(),
      firstDay = byChannel() ? startSource : compareCounts ? 0 : start[metric],
      s = trim ? Math.max(from, firstDay) : from;
    if (to < firstDay && !compareCounts) {
      box.innerHTML = `<div class="empty">Нет данных за период</div>`;
      return;
    }
    if (from === to) {
      const values = items.map((it) => it.get(from, to)),
        max = Math.max(1, ...values);
      box.innerHTML = `<div class="day-bars">${items
        .map((it, k) => {
          const v = values[k];
          return `<button class="day-row" data-act="${dual ? 'metric:' + (1 - k) : 'day:' + from}"><span>${it.name}</span><strong>${fmt(v)}</strong><span class="stats-meter"><i style="background:${it.color};width:${(100 * v) / max}%;min-width:${v ? '2px' : '0'}"></i></span></button>`;
        })
        .join('')}</div>`;
      box.removeAttribute?.('tabindex');
      box.setAttribute?.('aria-label', 'Показатели за ' + date(from, true));
      return;
    }
    let rows = [];
    for (let i = s; i <= to; ) {
      let end = grain === 1 ? i : Math.min(to, i + ((7 - new Date(dates[i]).getUTCDay()) % 7));
      let vals = items.map((it) => it.get(i, end));
      rows.push({ i, end, vals, label: date(i) + (end !== i ? ' – ' + date(end) : '') });
      i = end + 1;
    }
    let show = items.map(() => true),
      max = Math.max(1, ...rows.flatMap((d) => d.vals.map((v, k) => (show[k] ? v || 0 : 0))));
    const step = Math.pow(10, Math.floor(Math.log10(max))),
      ceil = Math.ceil(max / step) * step;
    const x = (i) => l + (r - l) * (rows.length === 1 ? 0.5 : i / (rows.length - 1)),
      y = (v) => b - ((b - t) * v) / ceil;
    let svg = `<div class="stats-plot"><div class="stats-axis"><span>${fmt(ceil)}</span><span>0</span></div><svg viewBox="0 0 ${W} 156" preserveAspectRatio="none" focusable="false"><defs><pattern id="gap" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="1" height="7" fill="#dfe4d9"/></pattern></defs><path class="stats-gridline" d="M0 4H${W} M0 78H${W} M0 152H${W}"/>`;
    const count = Math.min(
      rows.length,
      Math.max(2, Math.floor(W / 64)),
      period() === 7 ? 3 : period() === 90 ? 9 : 6,
    );
    const labels = Array.from({ length: count }, (_, i) => {
      const index = count === 1 ? 0 : Math.round(((rows.length - 1) * i) / (count - 1));
      return `<span style="left:${(index / Math.max(1, rows.length - 1)) * 100}%">${date(i === count - 1 ? rows[index].end : rows[index].i)}</span>`;
    }).join('');
    const first = rows.findIndex((d) => d.vals.some((v) => v !== null));
    if (first < 0) {
      box.innerHTML = '<div class="empty">У выбранного счётчика пока нет данных за эти даты.</div>';
      return;
    }
    if (first > 0) {
      let width = x(first) - l;
      svg += `<rect x="${l}" y="${t}" width="${width}" height="${b - t}" fill="url(#gap)"/>${width > 90 ? `<rect x="${l + width / 2 - 43}" y="${b / 2 - 5}" width="86" height="24" fill="#fffefa"/><text x="${l + width / 2}" text-anchor="middle" y="${b / 2 + 11}">Нет данных</text>` : ''}`;
    }
    items.forEach((it, k) => {
      const points = rows.map((d, i) => (d.vals[k] == null ? null : [x(i), y(d.vals[k])])).filter(Boolean);
      if (!points.length) return;
      const p = points.map((a) => a.join(',')).join(' ');
      if (!k && !byChannel() && points.length > 1)
        svg += `<polygon class="stats-area" points="${points[0][0]},${b} ${p} ${r},${b}"/>`;
      const style = dual
        ? `class="${k ? 'stats-line-visits' : 'stats-line-views'}"`
        : `fill="none" stroke="${it.color}" stroke-width="2.4" ${it.total || (k && !byChannel()) ? 'stroke-dasharray="5 5"' : ''}`;
      svg += `<polyline ${style} points="${p}"/>`;
      if (points.length === 1)
        svg += `<circle cx="${points[0][0]}" cy="${points[0][1]}" r="3" fill="${it.color}"/>`;
    });
    box.innerHTML =
      svg +
      `<g id="focus"></g></svg><div class="tip" hidden aria-live="polite"></div></div><div class="stats-dates">${labels}</div>`;
    const tip = box.querySelector('.tip'),
      cursor = $('#focus');
    selectedDay = rows.length - 1;
    const hover = (i) => {
      selectedDay = i;
      const d = rows[i];
      cursor.innerHTML =
        `<line x1="${x(i)}" x2="${x(i)}" y1="${t}" y2="${b}" stroke="#858c7e" stroke-dasharray="3 4"/>` +
        d.vals
          .map((v, k) =>
            show[k] && v != null
              ? `<circle cx="${x(i)}" cy="${y(v)}" r="4.5" stroke="white" stroke-width="2" fill="${items[k].color}"/>`
              : '',
          )
          .join('');
      tip.style.maxHeight = items.length > 8 ? 'none' : '';
      tip.innerHTML =
        `<strong>${d.label}${dates[d.end] === packet.today ? ' · неполный день' : ''}</strong>` +
        d.vals.map((v, k) => (show[k] ? `<div>${items[k].name} <b>${fmt(v)}</b></div>` : '')).join('');
      tip.hidden = false;
      tip.style.left =
        Math.max(
          0,
          Math.min(W + 37 - tip.offsetWidth, 37 + x(i) + (x(i) > W * 0.55 ? -tip.offsetWidth - 12 : 12)),
        ) + 'px';
    };
    const pos = (e) =>
      Math.min(
        rows.length - 1,
        Math.max(
          0,
          Math.round(((e.clientX - box.getBoundingClientRect().left - 37 - l) / (r - l)) * (rows.length - 1)),
        ),
      );
    const reset = () => {
      cursor.innerHTML = '';
      tip.hidden = true;
    };
    box.onpointermove = (e) => hover(pos(e));
    box.onpointerleave = reset;
    box.onblur = reset;
    box.onclick = (e) => dailyTable(rows[pos(e)].i, rows[pos(e)].end);
    box.onkeydown = (e) => {
      if (e.key === 'Enter') return dailyTable(rows[selectedDay].i, rows[selectedDay].end);
      if (e.key === 'Escape') reset();
      if (['ArrowLeft', 'ArrowRight'].includes(e.key)) {
        e.preventDefault();
        hover(Math.max(0, Math.min(rows.length - 1, selectedDay + (e.key === 'ArrowRight' ? 1 : -1))));
      }
    };
  }
  const csv = (name, rows) => {
    const out = rows
      .map((r) =>
        r
          .map(
            (v) =>
              '"' +
              String(v ?? '')
                .replace(/^[\s]*[=+@-]/, (m) => "'" + m)
                .replace(/"/g, '""') +
              '"',
          )
          .join(';'),
      )
      .join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['\ufeff', out], { type: 'text/csv;charset=utf-8' }));
    a.download = 'NWD-' + name + '.csv';
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 2500);
  };
  const asDate = (iso) => iso.split('-').reverse().join('.');
  const stamp = (iso) =>
    new Date(iso).toLocaleString('ru-RU', {
      timeZone: 'Europe/Moscow',
      dateStyle: 'short',
      timeStyle: 'short',
    });
  const table = (headers, rows) =>
    `<div class="scroll"><table><thead><tr>${headers.map((h) => `<th scope="col">${h}</th>`).join('')}</tr></thead><tbody>${rows.map(([k, ...values]) => `<tr><th scope="row">${k}</th>${values.map((v) => `<td>${v}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;
  const cleanAvailable = metrika && days.slice(startSource).every((r) => r[6] != null);
  const dayColumns = [
    'Дата',
    ...names,
    ...(metrika ? ['Визиты Метрики', 'Просмотры Метрики'] : []),
    ...(cleanAvailable ? ['Визиты без роботов', 'Просмотры без роботов'] : []),
  ];
  const dayRows = days.map((r, j) => [date(j, true), ...r.slice(0, dayColumns.length - 1)]);
  function dailyTable(a = from, z = to) {
    if (byChannel()) return filteredDay(a, z);
    const data = dayRows
      .slice(a, z + 1)
      .reverse()
      .map(([d, ...values]) => [d, ...values.map(fmt)]);
    modal(
      a === z ? date(a, true) : 'Данные по дням',
      table(dayColumns, data) + button('csv', 'CSV за период', 'download', 'btn outline'),
    );
  }
  function summaryRefs() {
    const rows = Array.from(domains).sort((a, b) => b[1] - a[1]);
    modal(
      'Счётчик сайта',
      table(
        ['Источник', 'Визиты'],
        rows.map(([name, n]) => [esc(name), fmt(n)]),
      ),
    );
  }
  function auditDialog() {
    const orders = ['Сначала новые', 'Больше визитов', 'Больше просмотров', 'Больше страниц за визит'];
    const scopes = [
      'Сайт',
      ...(metrika ? ['Яндекс Метрика'] : []),
      ...(cleanAvailable ? ['Метрика без роботов'] : []),
    ];
    modal(
      'Визиты и роботы',
      `<div class="toolrow">${[scopes, orders].map((options, i) => `<select id="sort${i}" aria-label="${i ? 'Сортировка' : 'Счётчик'}">${options.map((name, n) => `<option value="${n}">${name}</option>`).join('')}</select>`).join('')}</div><div id="audit-impact"></div><div id="audit-result"></div><p class="hint">${cleanAvailable ? 'Фильтр роботов действует только на данные Яндекс Метрики.' : 'Нет отдельной разбивки по роботам.'} Большое число просмотров само по себе не подтверждает визит робота.</p>`,
    );
    const refresh = () => {
      const col = [0, 4, 6][+$('#sort0').value || 0],
        order = +$('#sort1').value || 0;
      const rows = days
        .map((r, i) => [i, r[col], r[col + 1], r[col] ? r[col + 1] / r[col] : null])
        .filter((r) => r[1] != null);
      rows.sort((a, b) => b[order] - a[order] || b[0] - a[0]);
      $('#audit-impact').innerHTML = stat([
        ['Визиты', rows.length ? fmt(sum(rows, 1)) : '—'],
        ['Просмотры', rows.length ? fmt(sum(rows, 2)) : '—'],
      ]);
      $('#audit-result').innerHTML = table(
        ['Дата', 'Визиты', 'Просмотры', 'Стр./визит'],
        rows.map(([i, v, p, r]) => [
          button('auditDay:' + i, date(i)),
          fmt(v),
          fmt(p),
          r == null ? '—' : r.toFixed(2).replace('.', ','),
        ]),
      );
    };
    $('#sort0').onchange = $('#sort1').onchange = refresh;
    refresh();
  }
  const engines = allEngines
    .filter((k) => channelSum(k, 0) > 0)
    .sort((a, b) => channelSum(b, 0) - channelSum(a, 0));
  const organic = totalSeries(engines, 0);
  const engineHeads = ['Система', 'Визиты', 'Доля', ...(metrika ? ['Просмотры', 'Глубина'] : [])];
  const engineRows = engines.map((k) => {
    const v = channelSum(k, 0),
      p = channelSum(k, 1);
    return [channels[k], v, pct(v, organic), ...(metrika ? [p, (p / v).toFixed(2).replace('.', ',')] : [])];
  });
  function search() {
    let off = 0;
    const arcs = engines
      .map((i) => {
        const share = (channelSum(i, 0) / organic) * 100,
          pos = off;
        off += share;
        return `<circle cx="60" cy="60" r="51" fill="none" stroke="${colors[i]}" stroke-width="12" pathLength="100" stroke-dasharray="${share} ${100 - share}" stroke-dashoffset="${-pos}"/>`;
      })
      .join('');
    const rows = engineRows.map(([name, n, ...rest], j) => [
      `<i style="background:${colors[engines[j]]}"></i>${button('graphengine:' + engines[j], name)}`,
      fmt(n),
      ...rest,
    ]);
    view.innerHTML = `<section class="stats-card space">${head('Переходы из поиска', organic ? button('ecsv', 'CSV', 'download') : '')}${organic ? `<div class="engine-grid"><div class="ring"><svg viewBox="0 0 120 120" aria-hidden="true">${arcs}</svg><div class="center"><b>${fmt(organic)}</b><small>Визиты</small></div></div>${table(engineHeads, rows)}</div>` : '<p class="stats-empty">Нет данных за период</p>'}<p class="hint">${metrika ? 'Яндекс Метрика' : 'Сайт · по доменам переходов'}</p></section>`;
  }
  const indexHeads = ['Страница', 'Проверка', 'Google', 'Яндекс', 'Bing'];
  const pageRows = () =>
    packet.index.filter(
      (p) =>
        [p.path, p.name].join(' ').toLowerCase().includes($('#find-page').value.trim().toLowerCase()) &&
        (!$('#index-status').value || p[$('#index-status').value] === 'В индексе'),
    );
  function pageList() {
    view.innerHTML = `<section class="stats-card space">${head('Проверка URL', packet.index.length ? button('pcsv', 'CSV', 'download') : '')}${packet.index.length ? '<div class="toolrow"><input type="search" id="find-page" aria-label="Поиск страниц" placeholder="Название или адрес"><select id="index-status" aria-label="Есть в индексе"><option value="">Все страницы</option><option value="google">В Google</option><option value="ya">В Яндексе</option><option value="bing">В Bing</option></select><span id="icount"></span></div><div id="list"></div>' : '<p class="stats-empty">Нет выгрузки из поисковых систем.</p>'}</section>`;
    if (!packet.index.length) return;
    const render = () => {
      const pages = pageRows();
      $('#icount').textContent = fmt(pages.length);
      $('#list').innerHTML = table(
        indexHeads,
        pages.map((p) => [
          `<a href="${esc(p.path)}">${esc(p.name || p.path)}</a>`,
          asDate(p.date),
          ...[p.google, p.ya, p.bing].map((v) => esc(v || '—')),
        ]),
      );
    };
    $('#find-page').oninput = $('#index-status').onchange = render;
    render();
  }
  const logHeads = ['Дата и время', 'Страницы', 'Изменения', 'Отправлено', 'HTTP'];
  const logRows = packet.indexNow.map(([utc, pages, changes, submitted, http]) => [
    stamp(utc),
    pages,
    changes,
    submitted,
    http || '—',
  ]);
  function indexNow() {
    view.innerHTML = `<section class="stats-card space">${head('Журнал отправок', logRows.length ? button('icsv', 'CSV', 'download') : '')}${logRows.length ? table(logHeads, logRows) + '<p class="hint">Приём ссылки не гарантирует её попадания в поиск.</p>' : '<p class="stats-empty">Нет данных об отправках.</p>'}</section>`;
  }
  function datesModal() {
    modal(
      'Период',
      `<p>${asDate(packet.min)} — ${asDate(packet.today)}</p><form id="calendar" method="get"><input type="hidden" name="tab" value="visits">${Array.from(filterParams(), ([name, value]) => `<input type="hidden" name="${name}" value="${value}">`).join('')}<div class="row fields">${[from, to].map((v, i) => `<label class="field">${i ? 'По' : 'С'}<input type="date" name="${i ? 'to' : 'from'}" required min="${packet.min}" max="${packet.today}" id="date${i}" value="${dates[v]}"></label>`).join('')}</div><p id="err" role="alert"></p><div class="row actions"><button type="button" class="btn outline" data-act="close">Отмена</button><button type="submit" class="btn solid">Применить</button></div></form>`,
    );
    $('#calendar').onsubmit = (e) => {
      if ($('#date0').value > $('#date1').value) {
        e.preventDefault();
        $('#err').textContent = 'Проверьте даты начала и окончания.';
      }
    };
  }
  function restoreFilters() {
    const params = new URLSearchParams(window.location?.search || '');
    const n = Number(params.get('metric'));
    if (!params.has('metric') || !Number.isInteger(n) || !names[n]) return;
    metric = n;
    dual = false;
    grain = params.get('grain') === '7' ? 7 : 1;
    const sources = params.get('sources') || '';
    searchGroup = sources === 'search';
    picked = allKeys.filter((k) => sources.split(',').includes(String(k)));
    merged = params.has('merge');
    showTotal = params.has('total');
    compareCounts = !!metrika && params.has('compare') && metric < 2 && !picked.length && !searchGroup;
  }
  function filterParams() {
    const params = new URLSearchParams();
    if (dual) return params;
    params.set('metric', String(metric));
    if (grain === 7) params.set('grain', '7');
    if (picked.length) params.set('sources', searchGroup ? 'search' : picked.join(','));
    if (showTotal) params.set('total', '1');
    if (merged) params.set('merge', '1');
    if (compareCounts) params.set('compare', '1');
    return params;
  }
  function updatePeriods() {
    for (const link of document.querySelectorAll('#controls .stats-period a')) {
      const days = new URL(link.href).searchParams.get('days');
      const params = filterParams();
      params.set('tab', 'visits');
      params.set('days', days);
      link.href = '?' + params;
    }
  }
  restoreFilters();
  const originalControls = $('#controls').innerHTML;
  menu.id = 'nav';
  const home = menu.querySelector('[aria-current="page"]');
  menu.insertAdjacentHTML(
    'beforeend',
    `<a href="#reports" data-act="reports">Отчёты ${ico('dashboard', 15)}</a>`,
  );
  const reportLink = menu.querySelector('[data-act="reports"]');
  function go(t) {
    if (dialog.open) dialog.close();
    tab = t;
    $('#stats-rankings').hidden = $('.stats-foot').hidden = !!t;
    if (t) {
      home.removeAttribute('aria-current');
      home.dataset.act = 'home';
      reportLink.setAttribute('aria-current', 'page');
    } else {
      delete home.dataset.act;
      home.setAttribute('aria-current', 'page');
      reportLink.removeAttribute('aria-current');
    }
    const periodLabel = date(from, true) + (to === from ? '' : ' — ' + date(to, true));
    $('#controls').innerHTML = t
      ? `<div><h1>${nav[t]}</h1><p>${[null, periodLabel + ' · Москва', 'Последняя проверка', 'Последние запуски · Москва'][t]}</p></div>${button('home', '← Статистика')}`
      : originalControls;
    [overview, search, pageList, indexNow][t]();
    window.scrollTo(0, 0);
  }
  function act(action) {
    const [a, v] = action.split(':'),
      i = +v;
    if (['metric', 'channel', 'compare', 'allsearch', 'graphengine'].includes(a)) dual = false;
    if (['home', 'both', 'channel', 'overall', 'graphengine', 'leads'].includes(a)) searchGroup = false;
    if (['home', 'both', 'overall', 'graphengine', 'allsearch'].includes(a)) openSource = -1;
    switch (a) {
      case 'close':
        dialog.close();
        break;
      case 'reports':
        reports();
        break;
      case 'tab':
        go(i);
        break;
      case 'home':
      case 'both':
        dual = true;
        metric = 0;
        picked = [];
        showTotal = merged = compareCounts = false;
        if (a === 'home') go(0);
        else overview();
        break;

      case 'dates':
        datesModal();
        break;
      case 'metric':
        metric = i;
        if (i > 1) {
          picked = [];
          compareCounts = false;
          showTotal = false;
        }
        overview();
        break;
      case 'trim':
        trim = !trim;
        overview();
        break;
      case 'channel':
        if (metric > 1 || (!metrika && metric === 1)) metric = 0;
        compareCounts = false;
        picked = picked.includes(i) ? picked.filter((k) => k !== i) : [...picked, i];
        if (!picked.length) showTotal = false;
        merged = false;
        overview();
        break;
      case 'overlay':
        showTotal = !showTotal;
        overview();
        break;
      case 'overall':
        if (dual) break;
        showTotal = false;
        if (metric > 1 || (!metrika && metric === 1)) metric = 0;
        picked = [];
        merged = compareCounts = false;
        overview();
        break;
      case 'compare':
        compareCounts = !compareCounts;
        overview();
        break;
      case 'expand': {
        if (!activeKeys().includes(i)) break;
        openSource = openSource === i ? -1 : i;
        const card = $('.channel-card');
        if (card?.replaceWith) {
          const host = document.createElement('div');
          host.innerHTML = sourcesPanel();
          card.replaceWith(host.firstElementChild);
        } else overview();
        const trigger = document.querySelector('[data-act="expand:' + i + '"]');
        trigger?.focus?.({ preventScroll: true });
        if (openSource === i)
          document
            .querySelector('#source-detail-' + i)
            ?.closest?.('li')
            ?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' });
        break;
      }
      case 'sourceCsv':
        if (activeKeys().includes(i))
          csv(channels[i].replaceAll(' ', '-') + '-' + dates[from] + '-' + dates[to], [
            ['Источник', 'Дата', 'Визиты', ...(metrika ? ['Просмотры'] : [])],
            ...channelDays(i)
              .reverse()
              .map(([d, v, p]) => [channels[i], date(d, true), v, ...(metrika ? [p] : [])]),
          ]);
        break;
      case 'more':
        more = !more;
        overview();
        break;
      case 'allsearch':
        searchGroup = true;
        if (metric > 1 || (!metrika && metric === 1)) metric = 0;
        picked = allEngines.slice();
        merged = compareCounts = false;
        overview();
        break;
      case 'merge':
        merged = true;
        overview();
        break;
      case 'lines':
        merged = false;
        overview();
        break;
      case 'audit':
        auditDialog();
        break;
      case 'auditDay':
      case 'day':
        dailyTable(i, i);
        break;
      case 'daily':
        dailyTable();
        break;
      case 'refs':
        summaryRefs();
        break;
      case 'graphengine':
        metric = 0;
        picked = [i];
        merged = compareCounts = showTotal = false;
        trim = false;
        go(0);
        break;
      case 'csv':
        if (byChannel()) return filteredDay(from, to, true);
        csv('traffic-' + dates[from] + '-' + dates[to], [dayColumns, ...dayRows]);
        break;
      case 'ecsv':
        csv('engines-' + dates[from] + '-' + dates[to], [engineHeads, ...engineRows]);
        break;
      case 'pcsv':
        csv('pages', [
          ['Страница', 'Путь', ...indexHeads.slice(1)],
          ...pageRows().map((p) => [p.name, p.path, p.date, p.google, p.ya, p.bing]),
        ]);
        break;
      case 'icsv':
        csv('IndexNow', [logHeads, ...logRows]);
        break;
      case 'explain':
      case 'what':
        modal(
          'Счётчики',
          '<p>Верхние показатели считает сайт. Источник визита определяется при входе.</p>' +
            (metrika
              ? '<p>Источники на графике и в списке взяты из Яндекс Метрики. Она отдельно считает визиты и просмотры. Обновлено ' +
                stamp(metrika.at * 1000) +
                ' по Москве.</p>'
              : '<p>Разбивка по источникам доступна для визитов. Данных Яндекс Метрики за весь период нет.</p>'),
        );
        break;
    }
  }
  document.addEventListener('click', (e) => {
    let b = e.target.closest('[data-act]');
    if (b) {
      e.preventDefault();
      act(b.dataset.act);
    }
  });
  dialog.addEventListener('click', (e) => {
    if (e.target === dialog) {
      let r = dialog.getBoundingClientRect();
      if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom)
        dialog.close();
    }
  });
  window.addEventListener('resize', () => {
    if (tab === 0) plot();
  });
  overview();
})();
