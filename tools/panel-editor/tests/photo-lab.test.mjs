import { test } from 'node:test';
import assert from 'node:assert/strict';
import { getSchema } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Image from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import { EditorState } from '@tiptap/pm/state';
import { history, undo } from '@tiptap/pm/history';
import {
  insertPhotos,
  propose,
  srcFor,
  usedPhotos,
} from '../src/features/articles/photo-selection.ts';

const schema = getSchema([StarterKit, Image, TableKit]);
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
