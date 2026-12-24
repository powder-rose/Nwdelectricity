import { test } from 'node:test';
import assert from 'node:assert/strict';
import { DocumentCallout } from '../src/components/admin/editor/DocumentCallout.ts';
import { photoLayout } from '../src/features/articles/photo-layout.ts';
import { getSchema } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import { EditorState, NodeSelection } from '@tiptap/pm/state';
import { history, undo } from '@tiptap/pm/history';
import {
  insertPhotos,
  photoScene,
  sameScene,
  selectedIllustration,
  replaceIllustration,
  missingPhotos,
  planArticlePhotos,
  completePlan,
  propose,
  srcFor,
  usedPhotos,
} from '../src/features/articles/photo-selection.ts';

const schema = getSchema([StarterKit, Image, TableKit, DocumentCallout]);
const make = (name, text, attrs = {}) =>
  schema.node(name, attrs, schema.text(text));
const h = (text) => make('heading', text, { level: 2 });
const p = (text) => make('paragraph', text);
const doc = (...children) => schema.node('doc', null, children);
const catalog = [
  'Обследование электрощита тепловизором',
  'Измерение сопротивления изоляции',
  'Испытания автоматического выключателя',
].map((alt, i) => ({
  alt,
  id: String(i).repeat(64),
  width: 1200,
  height: 800,
}));

test('three sections get different shots under the right paragraphs and undo together', () => {
  const article = doc(
    h('Тепловизионное обследование'),
    p('Вводная часть.'),
    p('Фото с тепловизора.'),
    h('Сопротивление изоляции'),
    p('Описание.'),
    h('Автоматические выключатели'),
    p('Результат.'),
  );
  const offers = propose(article, catalog);
  assert.deepEqual(
    offers.map((x) => x.photo),
    catalog,
  );
  let state = EditorState.create({ doc: article, plugins: [history()] });
  state = state.apply(insertPhotos(state, offers));
  state.doc.check();
  assert.equal(usedPhotos(state.doc).size, 3);
  assert.equal(state.doc.child(3).attrs.src, srcFor(catalog[0]));
  assert.equal(state.doc.child(6).attrs.alt, catalog[1].alt);
  assert.equal(state.doc.child(9).attrs.src, srcFor(catalog[2]));
  assert.equal(propose(state.doc, catalog).length, 0);
  assert.ok(
    undo(state, (tr) => {
      state = state.apply(tr);
    }),
  );
  assert.ok(state.doc.eq(article));
});
test('ignore nested paragraphs, unrelated text, illustrated sections and repeated photos', () => {
  const cell = schema.node('tableCell', null, [p('Тепловизор')]);
  const table = schema.node('table', null, [
    schema.node('tableRow', null, [cell]),
  ]);
  const article = doc(
    h('Обследование объекта'),
    p('Фотография электрощита.'),
    table,
    h('Сопротивление изоляции'),
    p('Измерение'),
    schema.node('image', { src: srcFor(catalog[2]) }),
    h('Проверка автоматов'),
    p('Выключатели'),
  );
  assert.deepEqual(propose(article, catalog), []);
});
test('selection can be reduced, custom ALT does not overwrite the bank', () => {
  const article = doc(
    h('Тепловизор'),
    p('Фото'),
    h('Испытания изоляции'),
    p('Отчёт'),
  );
  const [first] = propose(article, catalog);
  const state = EditorState.create({ doc: article });
  const changed = state.apply(
    insertPhotos(state, [
      { ...first, photo: { ...first.photo, alt: 'Новая подпись' } },
    ]),
  );
  assert.equal(changed.doc.child(2).attrs.alt, 'Новая подпись');
  assert.notEqual(catalog[0].alt, 'Новая подпись');
  assert.equal(usedPhotos(changed.doc).size, 1);
  assert.throws(() => insertPhotos(state, [{ ...first, after: 1 }]));
});

import {
  semanticInput,
  semanticPlan,
} from '../src/features/articles/photo-selection.ts';
test('semantic selection skips occupied sections and bounds the shared excerpts', () => {
  const text = doc(
    h('Оборудование'),
    p('Ввод'),
    schema.node('image', { src: srcFor(catalog[0]) }),
    h('Проверки'),
    p('А'.repeat(240)),
    p('Скрыто'),
  );
  const input = semanticInput(text, catalog);
  assert.equal(input.targets.length, 1);
  assert.equal(input.targets[0].excerpt.length, 220);
  assert.equal(input.photos.length, 2);
  const [choice] = semanticPlan(input, [{ section: 0, photo: 1 }]);
  assert.equal(choice.section, 'Проверки');
  assert.equal(choice.photo.id, catalog[2].id);
  const state = EditorState.create({ doc: text });
  const result = state.apply(insertPhotos(state, [choice]));
  assert.equal(result.doc.child(5).type.name, 'image');
});

import {
  forArticle,
  matchScore,
} from '../src/features/articles/photo-selection.ts';

test('NWD uses technical terms from the section without inventing actions in ALT', () => {
  const subjects = [
    [
      'Измерение сопротивления изоляции',
      'Мегаомметр с двумя измерительными проводами',
    ],
    ['Автоматический ввод резерва', 'Контакторы в шкафу АВР'],
    ['Проверка металлосвязи', 'Защитный проводник на шине PE'],
    ['Защита от импульсных перенапряжений', 'Модули УЗИП на DIN-рейке'],
    ['Проверка термограмм', 'Тепловизор в руках специалиста'],
    [
      'Защита от удара молнии и молниезащита',
      'Молниеприёмник на кровле здания',
    ],
  ];
  for (const [title, alt] of subjects) {
    const photo = { ...catalog[0], alt };
    const [offer] = propose(doc(h(title), p('Порядок работ.')), [photo]);
    assert.equal(offer?.photo.alt, alt, title);
    assert.ok(matchScore(alt, title) >= 2);
  }
  assert.deepEqual(
    propose(doc(h('Сопротивление заземления'), p('Порядок проверки.')), [
      catalog[1],
    ]),
    [],
  );
  assert.deepEqual(
    propose(doc(h('Автоматический ввод резерва'), p('Обследование.')), [
      catalog[2],
    ]),
    [],
  );
});

test('article abbreviation is applied only to an exact object and never saved to the bank', () => {
  const source = {
    ...catalog[0],
    alt: 'Устройство защитного отключения в электрощите',
  };
  const expected = 'Устройство защитного отключения (УЗО) в электрощите';
  const article = doc(h('Проверка УЗО'), p('Испытания.'));
  const [offer] = propose(article, [source]);
  assert.equal(offer.photo.alt, expected);
  assert.equal(forArticle(offer.photo, 'Проверка УЗО').alt, expected);
  assert.equal(forArticle(source, 'Вводное устройство'), source);
  assert.equal(forArticle(catalog[0], 'Проверка УЗО'), catalog[0]);
  assert.equal(
    semanticPlan(semanticInput(article, [source]), [
      { section: 0, photo: 0 },
    ])[0].photo.alt,
    expected,
  );
  assert.ok(!source.alt.includes('УЗО'));
});

test('large catalogs spread three photos across the article, including ties', () => {
  const photos = Array.from({ length: 128 }, (_, i) => ({
    ...catalog[0],
    id: i.toString(16).padStart(64, '0').split('').reverse().join(''),
  }));
  const article = doc(
    ...Array.from({ length: 15 }, () => [
      h('Термограмма'),
      p('Введение'),
      p('Обследование тепловизором'),
    ]).flat(),
  );
  const offers = propose(article, photos);
  assert.deepEqual(
    new Set(offers.map((s) => s.photo)),
    new Set(photos.slice(0, 3)),
  );
  assert.ok(offers.every((s) => s.excerpt === 'Обследование тепловизором'));
  assert.deepEqual(
    offers.map((s) => Math.floor((s.after * 3) / article.content.size)),
    [0, 1, 2],
  );
  photos[0].alt = 'Молниеприёмник на крыше';
  assert.deepEqual(
    new Set(propose(article, photos).map((s) => s.photo)),
    new Set(photos.slice(1, 4)),
  );
});

import { articleCatalog } from '../src/features/articles/photo-selection.ts';

const sample = (alt, i) => ({
  alt,
  id: i.toString(16).padStart(32, '0').padEnd(64, '0'),
  width: 800,
  height: 600,
});

test('different angles of bolted contacts share one place, preserving other procedures and the manual catalogue', () => {
  const shots = [
    'Три провода с жёлтой, зелёной и красной изоляцией закреплены болтами на контактах в распределительном щите',
    'Кабельные наконечники на шинах электрощита с болтовым соединением, вид сбоку',
    'Проверка контактов шин электрощита тепловизором',
    'Измерение тока клещами на проводах в распределительном щите',
    'Измерение сопротивления изоляции кабельной линии мегаомметром',
    'Открытый щит с автоматическими выключателями и контакторами',
    'Ряды автоматов на DIN-рейке в открытом электрощите',
  ].map(sample);
  assert.deepEqual(
    shots.map((p) => photoScene(p.alt)),
    [
      'terminals',
      'terminals',
      'thermal',
      'clamps',
      'insulation',
      'breakers',
      'breakers',
    ],
  );
  const article = doc(
    h('Проверка кабелей'),
    p('Монтаж кабельных наконечников.'),
    h('Контакты'),
    p('Цвет изоляции проводов.'),
  );
  assert.deepEqual(
    articleCatalog(article, shots, srcFor(shots[0])),
    shots.slice(2),
  );
  const external = doc(
    schema.node('image', { src: '/other.webp', alt: shots[1].alt }),
    p('Текст'),
  );
  assert.deepEqual(articleCatalog(external, shots), shots.slice(2));
  assert.equal(sameScene(shots[0], shots[1]), true);
  assert.equal(sameScene(shots[0], shots[2]), false);
  const plan = planArticlePhotos(article, shots, {
    title: 'Цвет изоляции жил',
  });
  assert.equal(
    plan.filter((s) => photoScene(s.photo.alt) === 'terminals').length,
    1,
  );
  assert.equal(shots.length, 7);
  const input = semanticInput(
    doc(
      h('Автоматы'),
      p('Автоматы в щите.'),
      h('Автоматические выключатели'),
      p('Автоматические выключатели.'),
    ),
    shots.slice(5),
  );
  assert.equal(
    semanticPlan(input, [
      { section: 0, photo: 0 },
      { section: 1, photo: 1 },
    ]).length,
    1,
  );
});

test('replacement after documents preserves all other nodes and can be undone', () => {
  const image = (p) => schema.node('image', { src: srcFor(p), alt: p.alt });
  const article = doc(
    h('Подготовка'),
    p('Введение'),
    image(catalog[0]),
    card(),
    h('Контроль'),
    p('Проверка после ремонта'),
    image(catalog[1]),
  );
  const at = article.content.size - article.lastChild.nodeSize;
  const state = EditorState.create({
    doc: article,
    selection: NodeSelection.create(article, at),
    plugins: [history()],
  });
  const picked = selectedIllustration(state, 'Обслуживание');
  assert.equal(picked.gap.slot, 'after');
  assert.equal(picked.gap.heading, 'Контроль');
  assert.equal(picked.gap.excerpt, 'Проверка после ремонта');
  assert.throws(() => replaceIllustration(state, picked, catalog[0]));
  let edited = state.apply(replaceIllustration(state, picked, catalog[2]));
  assert.equal(edited.doc.lastChild.attrs.src, srcFor(catalog[2]));
  assert.equal(edited.doc.lastChild.attrs.alt, catalog[2].alt);
  assert.ok(edited.doc.cut(0, at).eq(article.cut(0, at)));
  assert.throws(() => replaceIllustration(edited, picked, catalog[1]));
  assert.ok(
    undo(edited, (tr) => {
      edited = edited.apply(tr);
    }),
  );
  assert.ok(edited.doc.eq(article));
  const between = doc(card(), image(catalog[0]), card(1));
  const selected = NodeSelection.create(between, between.firstChild.nodeSize);
  assert.equal(
    selectedIllustration(
      EditorState.create({ doc: between, selection: selected }),
      'Тема',
    ),
    undefined,
  );
});
test('a single title-only match is available for the introduction, without filling unrelated sections', () => {
  const text = doc(
    p('Порядок проведения работ.'),
    h('Подготовка'),
    p('Вводная часть.'),
    h('Стоимость проверки УЗО'),
    p('Стоимость зависит от количества УЗО.'),
    h('Проверка изоляции'),
    p('По итогам оформляют технический отчёт.'),
  );
  const photos = [
    'Устройство защитного отключения в электрощите',
    'Проверка УЗО у щита',
    'Мегаомметр в руке',
    'Специалист оформляет технический отчёт',
  ].map(sample);
  const picks = propose(text, photos, { title: 'Испытания УЗО' });
  assert.deepEqual(
    picks.map((x) => x.section),
    ['Вступление', 'Проверка изоляции'],
  );
  assert.match(picks[0].photo.alt, /УЗО/);
  assert.equal(picks[1].photo.id, photos[2].id);
  assert.ok(!photos[0].alt.includes('УЗО'));
  assert.deepEqual(
    propose(doc(h('Контакты'), p('Звоните по вопросам проверки УЗО.')), photos),
    [],
  );
});

test('H3 can inherit H2, but a specific subsection and the next H2 stand on their own', () => {
  const h3 = (text) => make('heading', text, { level: 3 });
  const text = doc(
    h('Проверка релейной защиты'),
    h3('Подготовка'),
    p('Этапы проведения работ.'),
    h3('Испытания автоматов'),
    p('Вводная часть.'),
    h('Другие вопросы'),
    p('Оборудование на объекте.'),
  );
  const photos = [
    'Специалист проверяет релейную аппаратуру',
    'Автоматический выключатель в щите',
    'Панель РЗА',
  ].map(sample);
  const offers = propose(text, photos);
  assert.deepEqual(
    offers.map((x) => x.photo.id),
    [photos[0].id, photos[1].id],
  );
  assert.match(offers[0].section, /релейной защиты.*Подготовка/);
});

test('assignment leaves the only thermal shot for the section that needs it', () => {
  const photos = [
    'Автоматический выключатель в электрощите с тепловизором',
    'Ряд автоматов',
  ].map(sample);
  const text = doc(
    h('Автоматический выключатель в электрощите'),
    p('Распределительный щит с автоматами.'),
    h('Термограмма'),
    p('Измерение.'),
  );
  assert.deepEqual(
    propose(text, photos).map((x) => x.photo.id),
    [photos[1].id, photos[0].id],
  );
});

test('cover, repeated ALT, nested pictures and already used IDs do not get proposed twice', () => {
  const photos = [
    'Тепловизор в руке',
    'ТЕПЛОВИЗОР в руке!',
    'Шина PE',
    'Шина PE.',
    'Мегаомметр',
  ].map(sample);
  const text = doc(
    h('Металлосвязь'),
    p('Описание'),
    schema.node('blockquote', null, [
      schema.node('image', { src: '/other.webp', alt: 'Здесь уже стоит фото' }),
    ]),
    h('Измерение изоляции'),
    p('Измерение.'),
    schema.node('image', { src: srcFor(photos[4]) }),
  );
  const cover = srcFor(photos[0]);
  const candidates = articleCatalog(text, photos, cover);
  assert.deepEqual(candidates, [photos[2]]);
  assert.deepEqual(propose(text, candidates, { cover }), []);
  assert.equal(semanticInput(text, candidates, { cover }).targets.length, 0);
});

test('a report mentioned at the end of a lead is not the subject of a breaker article', () => {
  const text = doc(
    p(
      'Электролаборатория проверяет автоматические выключатели и оформляет технический отчёт.',
    ),
  );
  const photos = [
    'Специалист составляет технический отчёт',
    'Автоматы в щите',
  ].map(sample);
  assert.equal(
    propose(text, photos, { title: 'Проверка автоматических выключателей' })[0]
      ?.photo.id,
    photos[1].id,
  );
  assert.deepEqual(
    propose(
      doc(
        h('Измерение сопротивления изоляции кабеля'),
        p('Силовая кабельная линия.'),
      ),
      ['Кабельная линия на объекте'].map(sample),
    ),
    [],
  );
  assert.deepEqual(
    propose(
      doc(
        h('Проверка УЗО'),
        p('В том же щите есть автоматические выключатели.'),
      ),
      photos,
    ),
    [],
  );
});

test('both modes choose the informative later paragraph, even when the subject occurs past character 220', () => {
  const text = doc(
    h('Порядок проверки'),
    p('Вступительный абзац без конкретики.'),
    p(
      'Общие сведения. '.repeat(22) +
        'Затем специалист осматривает контакты тепловизором.',
    ),
  );
  const [offer] = propose(text, catalog);
  const input = semanticInput(text, catalog);
  const [item] = semanticPlan(input, [{ section: 0, photo: 0 }]);
  assert.match(offer.excerpt, /тепловизор/);
  assert.match(item.excerpt, /тепловизор/);
  assert.ok(item.excerpt.length <= 220);
  assert.equal(item.after, offer.after);
  assert.equal(item.after, text.content.size);
});

test('semantic shortlist gives a rare topic a place and rejects cross-topic and reused suggestions', () => {
  const photos = [
    ...Array.from(
      { length: 80 },
      (_, i) => 'Тепловизионное обследование электрощита с термограммой ' + i,
    ),
    'Открытый щит с УЗО',
  ].map(sample);
  const text = doc(
    h('Тепловизионное обследование электрощита'),
    p('Термограммы'),
    h('Испытания УЗО'),
    p('Проверка.'),
  );
  const input = semanticInput(text, photos);
  assert.equal(input.photos.length, 60);
  const rare = input.photos.findIndex((p) => p.id === photos[80].id);
  assert.ok(rare >= 0);
  const pairs = [
    { section: 0, photo: rare },
    { section: 1, photo: 0 },
    { section: 1, photo: rare },
    { section: 1, photo: rare },
    { section: 99, photo: 0 },
    { section: 0, photo: 0 },
  ];
  const result = semanticPlan(input, pairs);
  assert.deepEqual(
    result.map((s) => s.photo.id),
    [photos[0].id, photos[80].id],
  );
});

test('AI may interpret a descriptive synonym when the local dictionary has no exact match', () => {
  const text = doc(
    h('Тепловизионное обследование'),
    p('Выполняют поиск нагрева контактных соединений.'),
  );
  const photos = [
    'Инфракрасная камера с цветовой шкалой нагрева',
    'Устройство защитного отключения',
  ].map(sample);
  assert.deepEqual(propose(text, photos), []);
  const input = semanticInput(text, photos);
  assert.deepEqual(input.photos, [photos[0]]);
  assert.equal(
    semanticPlan(input, [{ section: 0, photo: 0 }])[0].photo.id,
    photos[0].id,
  );
});

test('a later paragraph that names the subject beats incidental details in an earlier paragraph', () => {
  const photos = [
    'Тепловизор перед открытым распределительным щитом с автоматическими выключателями и контакторами',
  ].map(sample);
  const text = doc(
    h('Тепловизионный контроль'),
    p(
      'Открытый распределительный щит с автоматическими выключателями и контакторами.',
    ),
    p('На термограмме виден нагрев контакта.'),
  );
  assert.equal(propose(text, photos)[0].after, text.content.size);
  assert.equal(semanticInput(text, photos).targets[0].after, text.content.size);
});

test('a visual series has one winner for local and AI selection even when the captions differ', () => {
  const photos = [
    'Автоматический выключатель в щите',
    'УЗО и автоматический выключатель на DIN-рейке',
    'Шина PE в открытом щите',
  ].map(sample);
  const winner = photos[1].id;
  for (const p of photos.slice(0, 2)) {
    p.series = winner;
    p.seriesSize = 2;
  }
  const article = doc(
    h('Испытания УЗО'),
    p('Введение'),
    h('Автоматические выключатели'),
    p('Описание'),
    h('Металлосвязь'),
    p('Проверка.'),
  );
  const eligible = articleCatalog(article, photos);
  assert.deepEqual(eligible, photos.slice(1));
  assert.equal(propose(article, photos).length, 2);
  assert.ok(propose(article, photos).every((x) => x.photo.id !== photos[0].id));
  assert.deepEqual(
    semanticInput(article, photos).photos.map((p) => p.id),
    [winner, photos[2].id],
  );
  assert.equal(photos.length, 3);
  const cover = srcFor(photos[0]);
  assert.deepEqual(articleCatalog(article, photos, cover), [photos[2]]);
  assert.deepEqual(
    propose(article, photos, { cover }).map((x) => x.photo),
    [photos[2]],
  );
  const used = doc(
    schema.node('image', { src: cover, alt: 'Подпись изменена' }),
    h('Проверка УЗО'),
    p('Абзац'),
  );
  assert.deepEqual(propose(used, photos), []);
  assert.deepEqual(articleCatalog(used, photos), [photos[2]]);
});

test('await visual comparison without hiding legacy photos or editing the manual catalogue', () => {
  const photo = { ...catalog[0], visualPending: true };
  const text = doc(h('Тепловизионное обследование'), p('Термограмма'));
  assert.deepEqual(propose(text, [photo]), []);
  assert.deepEqual(articleCatalog(text, [photo]), []);
  assert.deepEqual(semanticInput(text, [photo]).photos, []);
  delete photo.visualPending;
  assert.deepEqual(
    articleCatalog(text, [{ ...photo, visualUnavailable: true }]),
    [],
  );
  assert.equal(propose(text, [photo])[0].photo.id, photo.id);
});

test('cable fault location needs a matching procedure in both local and AI selection', () => {
  const photos = [
    'Специалист определяет место повреждения подземного кабеля',
    'Испытания силовой кабельной линии',
  ].map(sample);
  const article = doc(
    h('Протокол испытания кабельной линии'),
    p('Испытания силового кабеля.'),
    h('Поиск места повреждения кабеля'),
    p('На трассе кабельной линии выполняют поиск повреждения.'),
  );
  assert.deepEqual(
    propose(article, photos).map((x) => x.photo),
    [photos[1], photos[0]],
  );
  assert.deepEqual(
    propose(doc(h('Силовой кабель'), p('Приёмка кабеля.')), photos.slice(0, 1)),
    [],
  );
  const input = semanticInput(article, photos);
  const fault = input.photos.indexOf(photos[0]);
  assert.ok(fault >= 0);
  assert.deepEqual(semanticPlan(input, [{ section: 0, photo: fault }]), []);
  assert.equal(
    semanticPlan(input, [{ section: 1, photo: fault }])[0].photo,
    photos[0],
  );
});

test('damage, protective measures and qualifications do not imply resistance measurements', () => {
  const photos = [
    'Специалист измеряет сопротивление изоляции электропроводки',
    'Измерение сопротивления заземляющего устройства',
  ].map(sample);
  const cases = [
    'Существует риск повреждения изоляции аккумулятора.',
    'Кабели с бумажной, пластмассовой и другой изоляцией.',
    'Уточняют расположение скрытой электропроводки.',
    'Проверили место установки заземлений.',
    'Опасность при повреждении заземляющих соединений.',
    'Запрещено снимать переносные заземления.',
  ];
  for (const text of cases) {
    const article = doc(h('Порядок работ'), p(text));
    assert.deepEqual(propose(article, photos), [], text);
    const input = semanticInput(article, photos);
    for (let i = 0; i < input.photos.length; i++)
      assert.deepEqual(
        semanticPlan(input, [{ section: 0, photo: i }]),
        [],
        text,
      );
  }
  assert.deepEqual(
    propose(
      doc(
        h('2. Квалификационные требования'),
        p('Знание электропроводки и устройств заземления.'),
      ),
      photos,
    ),
    [],
  );
  const relevant = doc(
    h('Сопротивление изоляции'),
    p('После повреждения изоляции проводят измерение мегаомметром.'),
    h('Измерение сопротивления заземления'),
    p('Проверяют заземляющее устройство.'),
  );
  assert.deepEqual(
    propose(relevant, photos).map((x) => x.photo),
    photos,
  );
});

test('colour of insulation is not a resistance test, damage or dielectric material', () => {
  const photos = [
    'Три проводника в цветной изоляции над защитной пластиной',
    'Электромонтёр измеряет сопротивление изоляции мегаомметром',
  ].map(sample);
  for (const text of [
    'Опасность повреждения изоляции батареи.',
    'Кабели с бумажной изоляцией.',
    'Измерение мегаомметром.',
    'Измерение сопротивления изоляции.',
  ]) {
    const article = doc(h('Порядок работ'), p(text));
    assert.deepEqual(propose(article, photos.slice(0, 1)), [], text);
    const input = semanticInput(article, photos);
    assert.deepEqual(
      semanticPlan({ ...input, photos }, [{ section: 0, photo: 0 }]),
      [],
      text,
    );
  }
  const article = doc(
    h('Цвет изоляции жил'),
    p('Цветная изоляция проводников.'),
    h('Измерение сопротивления изоляции'),
    p('Проверка мегаомметром.'),
  );
  assert.deepEqual(
    propose(article, photos).map((o) => o.photo),
    photos,
  );
});

test('one panel overview where it is discussed, with separate shots for connections and switchgear', () => {
  const photos = [
    'Кабельные наконечники закреплены болтами на шинах внутри электрощита',
    'Открытый распределительный щит с автоматическими выключателями',
    'Закрытый настенный электрощит со знаком опасности',
    'Трёхполюсный коммутационный аппарат в электрощите',
  ].map(sample);
  const article = doc(
    h('Подготовка'),
    p('Сообщите количество распределительных щитов.'),
    h('Электрические щиты'),
    p('Проверяют состояние действующих электрических щитов.'),
    h('Кабельные тоннели'),
    p('Работы в кабельных сооружениях.'),
    h('Монтаж кабельных наконечников'),
    p('Болтовые соединения на шинах.'),
    h('Переключения'),
    p('Положения коммутационных аппаратов.'),
  );
  const offers = propose(article, photos);
  assert.deepEqual(
    offers.map((o) => o.section),
    ['Электрические щиты', 'Монтаж кабельных наконечников', 'Переключения'],
  );
  assert.ok([photos[1], photos[2]].includes(offers[0].photo));
  assert.equal(offers[1].photo, photos[0]);
  assert.equal(offers[2].photo, photos[3]);
  const input = { ...semanticInput(article, photos), photos };
  assert.deepEqual(
    semanticPlan(input, [
      { section: 1, photo: 0 },
      { section: 2, photo: 0 },
    ]),
    [],
  );
  const plan = semanticPlan(input, [
    { section: 1, photo: 1 },
    { section: 0, photo: 2 },
    { section: 3, photo: 0 },
  ]);
  assert.deepEqual(
    plan.map((o) => o.photo),
    [photos[1], photos[0]],
  );
  assert.equal(articleCatalog(article, photos).length, 4);
});

test('exit signs illustrate evacuation lighting, not a passing reference to emergency power', () => {
  const photos = [
    'Световой указатель эвакуационного выхода над дверью',
    'Знак направления эвакуации со стрелкой',
  ].map(sample);
  const article = doc(
    h('Аккумуляторные батареи'),
    p('Питание систем аварийного освещения.'),
    h('Эвакуационное освещение'),
    p('Световые указатели эвакуационного выхода.'),
    h('Указатели эвакуационного выхода'),
    p('План размещения.'),
  );
  const offers = propose(article, photos);
  assert.equal(offers.length, 1);
  assert.notEqual(offers[0].section, 'Аккумуляторные батареи');
  const input = { ...semanticInput(article, photos), photos };
  assert.deepEqual(semanticPlan(input, [{ section: 0, photo: 0 }]), []);
  assert.equal(
    semanticPlan(input, [
      { section: 1, photo: 0 },
      { section: 2, photo: 1 },
    ]).length,
    1,
  );
});

const card = (i = 0) =>
  schema.node(
    'documentCallout',
    {
      documentId: i.toString(16).padStart(32, '0'),
      title: 'Образец документа',
    },
    [
      h('Молниезащита'),
      p('Нельзя передавать этот текст для подбора. Молниеотвод.'),
    ],
  );
const earthPhotos = [
  'Измерение сопротивления заземления на территории предприятия',
  'Контур заземления рядом с электроустановкой',
  'Подключение прибора к заземляющему устройству',
  'Зажим на проводнике заземления',
  'Схема заземления на стенде',
].map(sample);
const earth = 'Проверка заземления';
const earthDoc = () =>
  doc(
    ...Array.from({ length: 9 }, (_, i) => [
      h('Заземление, раздел ' + (i + 1)),
      p('Осмотр заземляющего устройства на объекте.'),
    ]).flat(),
  );

test('an ordinary article gets a separate cover and three spaced body images, including when titled instruction', () => {
  const text = earthDoc();
  const options = { title: 'Инструкция по проверке заземления' };
  const full = planArticlePhotos(text, earthPhotos, options);
  assert.equal(full.length, 4);
  const [cover, ...body] = full;
  assert.equal(cover.cover, true);
  assert.equal(new Set(full.map((s) => s.photo.id)).size, 4);
  assert.deepEqual(
    body.map((s) => Math.floor((3 * s.after) / text.content.size)),
    [0, 1, 2],
  );
  const start = EditorState.create({ doc: text });
  const edited = start.apply(insertPhotos(start, body)).doc;
  assert.equal(photoLayout(edited).images.length, 3);
  assert.deepEqual(
    planArticlePhotos(edited, earthPhotos, {
      ...options,
      cover: srcFor(cover.photo),
    }),
    [],
  );
  assert.equal(semanticInput(edited, earthPhotos).targets.length, 0);
  assert.throws(() => insertPhotos(start, full));
  const partial = start.apply(insertPhotos(start, [body[1]])).doc;
  const more = planArticlePhotos(partial, earthPhotos, {
    ...options,
    cover: srcFor(cover.photo),
  });
  assert.equal(more.length, 2);
  assert.ok(
    more.every(
      (s) =>
        !s.cover && ![body[1].photo.id, cover.photo.id].includes(s.photo.id),
    ),
  );
});

test('one or eight document cards keep the exact two outside positions and no document content in AI inputs', () => {
  for (const count of [1, 8]) {
    const cards = Array.from({ length: count }, (_, i) => card(i));
    const text = doc(
      h('Заземление'),
      p('Заземление объекта.'),
      ...cards,
      p('Проверка заземления после работ.'),
    );
    const plan = planArticlePhotos(text, earthPhotos, { title: earth });
    const layout = photoLayout(text);
    assert.deepEqual(
      plan.map((s) => (s.cover ? 'cover' : layout.zone(s.after))),
      ['cover', 'before', 'after'],
    );
    const state = EditorState.create({ doc: text });
    const next = state.apply(insertPhotos(state, plan.slice(1))).doc;
    assert.equal(next.child(2).type.name, 'image');
    assert.equal(next.lastChild.type.name, 'image');
    for (let i = 0; i < count; i++) assert.ok(next.child(i + 3).eq(cards[i]));
    const input = semanticInput(text, earthPhotos);
    assert.equal(input.targets.length, 2);
    assert.doesNotMatch(JSON.stringify(input.targets), /Нельзя передавать/);
    const partial = state.apply(insertPhotos(state, [plan[1]])).doc;
    const rest = planArticlePhotos(partial, earthPhotos, {
      title: earth,
      cover: srcFor(plan[0].photo),
    });
    assert.equal(rest.length, 1);
    assert.equal(photoLayout(partial).zone(rest[0].after), 'after');
  }
});

test('partial illustration of an unheaded article leaves two distinct body places', () => {
  const text = doc(...Array.from({ length: 9 }, () => p(earth)));
  const [main, ...body] = planArticlePhotos(text, earthPhotos, {
    title: earth,
  });
  const state = EditorState.create({ doc: text });
  const partial = state.apply(insertPhotos(state, [body[1]])).doc;
  const more = planArticlePhotos(partial, earthPhotos, {
    title: earth,
    cover: srcFor(main.photo),
  });
  assert.equal(more.length, 2);
  assert.equal(
    new Set([...body.slice(1, 2), ...more].map((s) => s.photo.id)).size,
    3,
  );
  assert.ok(
    more[0].after < photoLayout(partial).images[0] &&
      more[1].after > photoLayout(partial).images[0],
  );
});

test('legacy images inside documents do not consume body slots and two on the same side are preserved', () => {
  const figure = schema.node('image', { src: '/pic.webp' });
  const nested = schema.node('documentCallout', {}, [p(earth), figure]);
  const text = doc(p(earth), nested, p(earth));
  const plan = planArticlePhotos(text, earthPhotos, { title: earth });
  assert.equal(plan.length, 3);
  const old = doc(p(earth), figure, p(earth), figure, nested, p(earth));
  assert.ok(photoLayout(old).misplaced);
  assert.deepEqual(
    planArticlePhotos(old, earthPhotos, { title: earth, cover: '/cover.jpg' }),
    [],
  );
});

test('no two photos on one side, no illustrations between documents, no forcing irrelevant photos', () => {
  const text = doc(
    h(earth),
    p(earth),
    h(earth),
    p(earth),
    card(),
    p('Заземление между образцами'),
    card(1),
    h('Контакты'),
    p('Адрес'),
  );
  const layout = photoLayout(text);
  const plan = planArticlePhotos(text, earthPhotos, { title: earth });
  assert.equal(plan.length, 2);
  assert.equal(layout.zone(plan[1].after), 'before');
  const input = semanticInput(text, earthPhotos);
  assert.doesNotMatch(JSON.stringify(input.targets), /между образцами/);
  const ai = semanticPlan(input, [
    { section: 0, photo: 0 },
    { section: 1, photo: 1 },
  ]);
  assert.equal(ai.length, 1);
  assert.equal(completePlan(layout, plan, ai).length, 2);
  const positions = [];
  text.forEach((node, at) => {
    if (node.type.name === 'paragraph') positions.push(at + node.nodeSize);
  });
  const choice = (i) => ({
    ...plan[1],
    photo: earthPhotos[i],
    after: positions[i],
  });
  const state = EditorState.create({ doc: text });
  assert.throws(() => insertPhotos(state, [choice(0), choice(1)]));
  assert.throws(() => insertPhotos(state, [choice(2)]));
  assert.deepEqual(planArticlePhotos(text, [catalog[0]], { title: earth }), []);
});

test('ordinary articles without headings get one illustration per third, including AI selection', () => {
  const text = doc(
    ...Array.from({ length: 12 }, () => p('Осмотр контура заземления')),
  );
  assert.equal(
    planArticlePhotos(text, earthPhotos, { title: earth }).length,
    4,
  );
  const input = semanticInput(earthDoc(), earthPhotos);
  const suggestions = semanticPlan(
    input,
    Array.from({ length: 5 }, (_, i) => ({ section: 2 * i, photo: i })),
  );
  assert.equal(suggestions.length, 3);
  assert.ok(
    suggestions[0].after < suggestions[1].after &&
      suggestions[1].after < suggestions[2].after,
  );
});

test('generation prefers an uncovered subject over a generic lead', () => {
  const title =
    'Порядок и периодичность технического обслуживания электроустановок';
  const article = doc(
    p(
      'Программу обслуживания составляют с учётом оборудования на площадке. В журнале сохраняют результаты предыдущих осмотров.',
    ),
    h('Тепловизионное обследование'),
    p(
      'Инженер осматривает щит с тепловизором и отмечает участки нагрева на схеме.',
    ),
    h('Проверка заземления'),
    p(
      'У наружного контура заземления возле здания специалист электролаборатории работает с переносным измерителем сопротивления заземления. От прибора к земле идут измерительные провода.',
    ),
    h('Сопротивление изоляции'),
    p(
      'Инженер измеряет сопротивление изоляции и сверяет обозначения линий со схемой объекта.',
    ),
    p('По результатам проверки обновляют график обслуживания.'),
  );
  const originals = [
    ...catalog.slice(0, 2),
    sample('Обслуживание электроустановок', 24),
  ];
  const choices = planArticlePhotos(article, originals, { title });
  const gaps = missingPhotos(article, title, '', choices);
  assert.equal(gaps.length, 1);
  assert.equal(gaps[0].slot, 'body2');
  assert.equal(gaps[0].heading, 'Проверка заземления');
  const alt =
    'Специалист работает с переносным измерителем, соединённым проводами с двумя штырями в грунте и проводником у стены здания';
  const generated = { ...sample(alt, 25), generated: true };
  const reopened = planArticlePhotos(article, [...originals, generated], {
    title,
  });
  assert.equal(reopened.length, 4);
  assert.equal(reopened[2].section, gaps[0].heading);
  assert.equal(reopened[2].photo.alt, alt);
  assert.deepEqual(missingPhotos(article, title, '', reopened), []);
  for (const other of [
    'Провода и два штыря в грунте',
    'Измерительные провода рядом со штырями в грунте',
    'Переносной измеритель с проводами на столе',
    'Измеритель влажности с проводами и электродами в грунте',
  ]) {
    const offers = planArticlePhotos(
      article,
      [...originals, sample(other, 26)],
      { title },
    );
    assert.equal(missingPhotos(article, title, '', offers).length, 1);
  }
});

test('a document that already has exterior photos needs only a cover', () => {
  const text = doc(
    p(earth),
    schema.node('image', { src: '/a.webp' }),
    card(),
    p(earth),
    schema.node('image', { src: '/b.webp' }),
  );
  const plan = planArticlePhotos(text, earthPhotos, { title: earth });
  assert.equal(plan.length, 1);
  assert.ok(plan[0].cover);
  assert.deepEqual(
    planArticlePhotos(text, earthPhotos, {
      title: earth,
      cover: '/existing.webp',
    }),
    [],
  );
});

test('only empty slots are generated and existing placements do not move', () => {
  const article = doc(
    h('Тепловизионное обследование'),
    p('Тепловизор на площадке.'),
    h('Контур заземления'),
    p('Проверяют заземление.'),
    h('Автоматические выключатели'),
    p('Проверяют автоматический выключатель.'),
  );
  const title = 'Проверка электроустановок';
  const cover = '/cover.webp';
  const selected = planArticlePhotos(article, catalog, { title, cover });
  assert.equal(selected.length, 2);
  const gaps = missingPhotos(article, title, cover, selected);
  assert.deepEqual(
    gaps.map((g) => g.slot),
    ['body2'],
  );
  assert.equal(gaps[0].heading, 'Контур заземления');
  assert.deepEqual(
    missingPhotos(article, title, '', []).map((g) => g.slot),
    ['cover', 'body1', 'body2', 'body3'],
  );
  assert.deepEqual(missingPhotos(article, '', '', []), []);
  const full = planArticlePhotos(article, [...catalog, ...earthPhotos], {
    title,
    cover,
  });
  assert.deepEqual(missingPhotos(article, title, cover, full), []);
});

test('document contents and material between cards cannot reach generation', () => {
  const title = 'Инструкция по измерениям';
  const article = doc(
    h('До начала работ'),
    p('Подготовка оборудования.'),
    card(),
    h('СЕКРЕТ'),
    p('Внутренние данные.'),
    card(1),
    h('После проверки'),
    p('Результаты измерений.'),
  );
  const gaps = missingPhotos(article, title, '', []);
  assert.deepEqual(
    gaps.map((g) => g.slot),
    ['cover', 'before', 'after'],
  );
  assert.doesNotMatch(
    JSON.stringify(gaps),
    /Внутренние|СЕКРЕТ|Образец документа/,
  );
  assert.equal(gaps[1].excerpt, 'Подготовка оборудования.');
  assert.equal(gaps[2].excerpt, 'Результаты измерений.');
  assert.deepEqual(
    missingPhotos(doc(card(), card(1)), title, '/a', []).map((g) => g.slot),
    ['before', 'after'],
  );
  const withBefore = doc(
    p('Начало.'),
    schema.node('image', { src: '/a' }),
    card(),
    p('Конец.'),
  );
  assert.deepEqual(
    missingPhotos(withBefore, title, '/b', []).map((g) => g.slot),
    ['after'],
  );
});

test('generated and original photos with the same caption prefer the original', () => {
  const article = doc(h(earth), p(earth));
  const original = earthPhotos[0];
  const other = { ...original, generated: true, id: 'e'.repeat(64) };
  const plan = planArticlePhotos(article, [other, original], { title: earth });
  assert.deepEqual(
    plan.map((s) => s.photo.id),
    [original.id],
  );
});

test('a document at the end or beginning of a draft can be illustrated on its outer edge', () => {
  for (const text of [
    doc(p(earth), card()),
    doc(card(), p(earth)),
    doc(card(), card(1), schema.node('paragraph')),
  ]) {
    const [main, ...body] = planArticlePhotos(text, earthPhotos, {
      title: earth,
    });
    assert.ok(main.cover);
    assert.deepEqual(
      body.map((s) => photoLayout(text).zone(s.after)),
      ['before', 'after'],
    );
    const state = EditorState.create({ doc: text });
    const result = state.apply(insertPhotos(state, body)).doc;
    result.check();
    assert.equal(photoLayout(result).images.length, 2);
  }
});
