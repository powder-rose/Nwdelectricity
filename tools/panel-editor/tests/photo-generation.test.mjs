import assert from 'node:assert/strict';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { runInNewContext } from 'node:vm';
import { build } from 'esbuild';

const src = fileURLToPath(new URL('../src', import.meta.url));
const { outputFiles } = await build({
  entryPoints: [src + '/components/admin/editor/generatePhotos.ts'],
  alias: { '@': src },
  format: 'iife',
  globalName: 'client',
  bundle: true,
  write: false,
});

const ticket = 'a'.repeat(64);
const photo = {
  id: 'b'.repeat(64),
  alt: 'Измерение заземления',
  generated: true,
};
const target = {
  slot: 'body1',
  after: 12,
  heading: 'Заземление',
  excerpt: 'Замер сопротивления',
  documentId: 'private',
};

function clientFor(transport) {
  const calls = [];
  const sandbox = {
    URL,
    Headers,
    AbortController,
    setTimeout,
    clearTimeout,
    document: { querySelector: () => ({ content: 'local' }) },
    location: { origin: 'http://localhost' },
    window: { setTimeout, clearTimeout },
    fetch: async (url, options) => {
      const action = new URL(url, 'http://localhost').searchParams.get('id');
      const body = options.body && JSON.parse(options.body);
      calls.push({ action, body, csrf: options.headers.get('X-NWD-CSRF') });
      return transport(action, body, options.signal);
    },
  };
  runInNewContext(outputFiles[0].text, sandbox);
  const controller = new AbortController();
  const updates = [];
  const run = (targets = [target], options) =>
    sandbox.client.generatePhotos(
      'Техническое обслуживание',
      'c'.repeat(64),
      targets,
      controller.signal,
      (step) => updates.push(step),
      options,
    );
  return { calls, controller, updates, run, client: sandbox.client };
}

test('model choice is explicit, uses the catalog and never submits a fallback', async () => {
  const { calls, run, client } = clientFor((action) => {
    if (action === 'generate') return Response.json({ tickets: [ticket] });
    if (!action) return Response.json({ items: [] });
    return Response.json({ results: [{ state: 'unavailable' }] });
  });
  const { imageModels, supportsModel, defaultImageModel } = client;
  assert.equal(defaultImageModel, 'gpt-image-2');
  const ids = ['gpt-image-2', 'gpt-image-2.5-flare', 'gpt-image-2.5-sunburst',
    'gpt-image-2.6-flare', 'gpt-image-2.6-sunburst'];
  assert.deepEqual(Object.keys(imageModels), ids);
  const modern = { generation: defaultImageModel, imageModels: ids };
  const legacy = { generation: 'gpt-image-2.5-sunburst' };
  assert.equal(supportsModel(legacy, defaultImageModel), false);
  assert.equal(supportsModel(legacy, legacy.generation), true);
  assert.equal(supportsModel({ ...modern, imageModels: [] }, defaultImageModel), false);
  assert.equal(supportsModel(modern, 'constructor'), false);
  for (const model of ids) {
    assert.equal(supportsModel(modern, model), true);
    const result = await run([target], {
      variants: true, avoid: new Set(), excluded: [], imageModel: model,
    });
    assert.match(result.warning, /доступ/);
    assert.equal(result.retry.length, 0);
  }
  await run();
  assert.deepEqual(calls.filter((c) => c.action === 'generate').map((c) => c.body.imageModel),
    [...ids, defaultImageModel]);
});

test('changing model after partial rejection keeps only gaps and restarts their variants', () => {
  const { client } = clientFor(() => assert.fail('unexpected request'));
  const retry = {
    model: 'gpt-image-2.6-flare',
    targets: [{ ...target, variant: 2 }],
    ready: [photo],
  };
  assert.equal(client.retryTargets(retry, retry.model)[0].variant, 2);
  const changed = client.retryTargets(retry, 'gpt-image-2');
  assert.equal(changed.length, 1);
  assert.equal(changed[0].variant, 0);
  assert.equal(changed[0].slot, target.slot);
  assert.equal(retry.targets[0].variant, 2);
  assert.deepEqual(retry.ready, [photo]);
});

test('only the rejected slot gets a new subject on explicit retry, with no free-form exclusions', async () => {
  const { calls, run } = clientFor((action, body) => {
    if (action === 'generate')
      return Response.json({
        tickets: body.slots.map((_, i) => String(i).repeat(64)),
      });
    if (!action) return Response.json({ items: [photo], sceneVariants: true });
    return Response.json({
      results:
        body.tickets.length === 2
          ? [
              { state: 'ready', id: photo.id },
              { state: 'rejected', reason: 'mismatch' },
            ]
          : [{ state: 'rejected', reason: 'duplicate' }],
    });
  });
  const options = {
    variants: true,
    avoid: new Set(),
    excluded: [{ id: 'd'.repeat(64), alt: 'Провода на клеммах. СЕКРЕТ' }],
  };
  const result = await run(
    [target, { ...target, slot: 'body2', after: 24 }],
    options,
  );
  assert.equal(result.created.length, 1);
  assert.match(result.warning, /соответствие/);
  assert.equal(result.retry.length, 1);
  assert.equal(calls.filter((c) => c.action === 'generate').length, 1);
  const again = await run(result.retry, options);
  assert.match(again.warning, /точную копию/);
  const second = calls.filter((c) => c.action === 'generate')[1].body;
  assert.equal(second.slots.length, 1);
  assert.equal(second.slots[0].slot, 'body2');
  assert.equal(second.slots[0].variant, 1);
  assert.deepEqual(second.slots[0].avoid, ['terminals']);
  assert.doesNotMatch(JSON.stringify(calls), /СЕКРЕТ|private/);
});

test('a different ID with the same subject cannot silently replace an existing shot', async () => {
  const { run } = clientFor((action) => {
    if (action === 'generate') return Response.json({ tickets: [ticket] });
    if (!action)
      return Response.json({
        items: [{ ...photo, alt: 'Кабельные наконечники на шинах' }],
        sceneVariants: true,
      });
    return Response.json({ results: [{ state: 'ready', id: photo.id }] });
  });
  const result = await run([target], {
    variants: true,
    avoid: new Set(['terminals']),
    excluded: [],
  });
  assert.equal(result.created.length, 0);
  assert.match(result.warning, /сюжет уже использован/);
  assert.equal(result.retry[0].variant, 1);
});

test('ready notifications carry the last phase, then refresh approved images and ALTs', async () => {
  const { calls, updates, run } = clientFor((action, body) => {
    if (action === 'generate') return Response.json({ tickets: [ticket] });
    if (!action) return Response.json({ items: [photo] });
    const phase = !body.since
      ? 'image'
      : body.since === 'image'
        ? 'alt'
        : 'ready';
    const result =
      phase === 'ready'
        ? { state: 'ready', id: photo.id }
        : { state: 'pending', phase };
    return Response.json({ revision: phase, results: [result] });
  });
  const result = await run();
  assert.equal(result.created[0].photo.alt, photo.alt);
  assert.equal(result.created[0].after, 12);
  assert.deepEqual(
    calls.map((c) => c.action),
    [
      'generate',
      'generation-status',
      'generation-status',
      'generation-status',
      null,
    ],
  );
  assert.deepEqual(
    calls.slice(1, 4).map((c) => c.body.since),
    [undefined, 'image', 'alt'],
  );
  assert.ok(calls.slice(0, 4).every((c) => c.csrf === 'local'));
  assert.ok(!JSON.stringify(calls).includes('private'));
  assert.ok(updates.some((step) => step.label.includes('ALT')));
  assert.equal(updates.at(-1).ready, 1);
});

test('a lost status response can be read again without creating a second paid job', async () => {
  let dropped = false;
  const { run, calls } = clientFor((action) => {
    if (action === 'generate') return Response.json({ tickets: [ticket] });
    if (!action) return Response.json({ items: [] });
    if (!dropped) {
      dropped = true;
      throw Error('disconnected');
    }
    return Response.json({ results: [{ state: 'ready', id: photo.id }] });
  });
  const result = await run();
  assert.equal(result.created.length, 0);
  assert.ok(result.warning);
  assert.deepEqual(
    calls.map((c) => c.action),
    ['generate', 'generation-status', 'generation-status', null],
  );
});

test('no repeat submission on lost generate response or abort while waiting', async () => {
  const lost = clientFor(() => {
    throw Error('offline');
  });
  await assert.rejects(lost.run(), { kind: 'network' });
  assert.equal(lost.calls.length, 1);
  const active = clientFor((action, body, signal) => {
    if (action === 'generate') return Response.json({ tickets: [ticket] });
    return new Promise((_, reject) => {
      signal.addEventListener('abort', () => reject(Error('aborted')), {
        once: true,
      });
      active.controller.abort();
    });
  });
  await assert.rejects(active.run(), { kind: 'aborted' });
  assert.deepEqual(
    active.calls.map((c) => c.action),
    ['generate', 'generation-status'],
  );
});
