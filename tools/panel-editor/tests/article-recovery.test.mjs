import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  legacyDraftKey, listRecoveries, readRecovery, recoveryHref,
  writeRecovery, removeRecovery, recoveryDecision, sameForm,
} from '../src/features/articles/recovery.ts';
import { emptyArticle } from '../src/features/articles/model.ts';

const id = n => '00000000-0000-4000-8000-' + String(n).padStart(12, '0');
const form = title => ({ ...emptyArticle(), title, content: '<p>Текст инструкции</p>' });
const entry = (title, articleId = null, revision = null, requestId = id(100)) =>
  ({ form: form(title), articleId, revision, requestId, attempted: false });
const tokens = () => { let n = 0; return () => id(++n); };
function storage() {
  const values = new Map();
  return {
    get length() { return values.size; },
    key: index => [...values.keys()][index] ?? null,
    getItem: key => values.get(key) ?? null,
    setItem: (key, value) => values.set(key, value),
    removeItem: key => values.delete(key),
  };
}

test('two new forms and two existing articles have independent recoveries', () => {
  const local = storage(), next = tokens();
  const a = writeRecovery(local, null, entry('А'), next);
  const b = writeRecovery(local, null, entry('Б', null, null, id(101)), next);
  const c = writeRecovery(local, null, entry('В', id(200), 3), next);
  const d = writeRecovery(local, null, entry('Г', id(201), 8), next);
  assert.notEqual(a.key, b.key);
  assert.equal(listRecoveries(local).length, 4);
  assert.equal(readRecovery(local, a.entry.token, null).entry.form.title, 'А');
  assert.equal(readRecovery(local, b.entry.token, null).entry.form.title, 'Б');
  assert.equal(readRecovery(local, c.entry.token, id(200)).entry.revision, 3);
  assert.equal(readRecovery(local, d.entry.token, id(201)).entry.revision, 8);
  assert.equal(readRecovery(local, c.entry.token, id(201)), null);
  assert.equal(readRecovery(local, c.entry.token, null), null);
  assert.match(recoveryHref(c), /edit=.*&recover=/);
  assert.match(recoveryHref(a), /new=1&recover=/);
});

test('same snapshot can be updated, but another tab gets its own copy', () => {
  const local = storage(), next = tokens();
  const a = writeRecovery(local, null, entry('Начало', id(200), 1), next);
  const b = writeRecovery(local, a, entry('Вкладка 1', id(200), 1), next);
  const c = writeRecovery(local, a, entry('Вкладка 2', id(200), 1), next);
  assert.equal(a.key, b.key);
  assert.notEqual(b.key, c.key);
  assert.equal(removeRecovery(local, a), false);
  assert.equal(readRecovery(local, b.entry.token, id(200)).entry.form.title, 'Вкладка 1');
  assert.equal(readRecovery(local, c.entry.token, id(200)).entry.form.title, 'Вкладка 2');
  assert.equal(removeRecovery(local, b), true);
  assert.equal(listRecoveries(local).length, 1);
});

test('legacy new draft is recoverable explicitly and migrated with the original idempotency key', () => {
  const local = storage(), next = tokens();
  local.setItem(legacyDraftKey, JSON.stringify({
    form: form('Старая статья'), requestId: id(99), savedAt: '2026-12-15T12:00:00Z',
  }));
  const old = readRecovery(local, 'legacy', null);
  assert.equal(old.entry.attempted, true);
  const fresh = writeRecovery(local, null, entry('Новая статья'), next);
  assert.equal(local.getItem(legacyDraftKey) !== null, true);
  const migrated = writeRecovery(local, old, old.entry, next);
  assert.equal(migrated.entry.requestId, id(99));
  assert.equal(migrated.entry.form.title, 'Старая статья');
  assert.notEqual(migrated.key, fresh.key);
  assert.equal(local.getItem(legacyDraftKey), null);
});

test('failed migration never removes the original; oversized and incomplete form is preserved verbatim', () => {
  const local = storage(), next = tokens();
  const long = { ...form('   Черновик  '), content: 'я'.repeat(310000) };
  local.setItem(legacyDraftKey, JSON.stringify({
    form: long, requestId: id(99), savedAt: '2026-12-15T12:00:00Z',
  }));
  const old = readRecovery(local, 'legacy', null);
  const original = local.getItem(legacyDraftKey);
  const blocked = { ...local, setItem() { throw new Error('quota'); } };
  assert.throws(() => writeRecovery(blocked, old, old.entry, next), /quota/);
  assert.equal(local.getItem(legacyDraftKey), original);
  assert.deepEqual(writeRecovery(local, old, old.entry, next).entry.form, long);
});

test('corrupt entries and mismatched recovery links are not interpreted as another article', () => {
  const local = storage(), next = tokens();
  const a = writeRecovery(local, null, entry('А'), next);
  local.setItem(a.key, '{broken');
  local.setItem('nwd-editorial-recovery:' + id(33), JSON.stringify(a.entry));
  assert.equal(readRecovery(local, a.entry.token, null), null);
  assert.equal(listRecoveries(local).length, 0);
});

test('stale revision or a found creation is a conflict, not permission to overwrite', () => {
  assert.equal(recoveryDecision(entry('А', id(200), 1), { id: id(200), revision: 1 }), 'ready');
  assert.equal(recoveryDecision(entry('А', id(200), 1), { id: id(200), revision: 2 }), 'conflict');
  assert.equal(recoveryDecision(entry('А', id(200), 1), { id: id(201), revision: 1 }), 'missing');
  assert.equal(recoveryDecision(entry('А', id(200), 1), null), 'missing');
  assert.equal(recoveryDecision(entry('А'), { id: id(200), revision: 1 }), 'conflict');
  assert.equal(recoveryDecision(entry('А'), null), 'ready');
});

test('successful creation can be associated with its server id without losing local edits', () => {
  const local = storage(), next = tokens();
  const first = writeRecovery(local, null, { ...entry('Новая'), attempted: true }, next);
  const associated = writeRecovery(local, first, {
    ...entry('Изменённая', id(200), 2), requestId: first.entry.requestId,
  }, next);
  assert.equal(readRecovery(local, first.entry.token, null), null);
  assert.equal(readRecovery(local, associated.entry.token, id(200)).entry.form.title, 'Изменённая');
  assert.equal(listRecoveries(local).length, 1);
  assert.equal(sameForm(form('Новая'), form('Новая')), true);
  assert.equal(sameForm(form('Новая'), form('Изменённая')), false);
});
