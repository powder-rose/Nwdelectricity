import type {
  MissingPhoto,
  Photo,
  Suggestion,
} from '@/features/articles/photo-selection';
import { AdminRequestError } from '@/lib/admin-request';
import { articleJson, articleRequest } from '../articles/api';

const path = '/api/admin/photo-bank';
export type Catalog = {
  items: Photo[];
  vision: boolean;
  generation?: string;
  version?: string;
};
export function catalog(signal?: AbortSignal) {
  return articleRequest<Catalog>(path, { signal, cache: 'no-store' });
}

const messages: Record<string, string> = {
  rejected: 'Иллюстрация не прошла проверку или совпала с имеющимся фото.',
  limited: 'Достигнут лимит генераций. Повторите позже.',
  full: 'В фотобанке недостаточно места.',
  unavailable: 'Проверьте доступ к Sunburst на шлюзе фотобанка.',
  revoked: 'Результат больше не одобрен в фотобанке.',
  interrupted: 'Генерация прервалась. Проверьте журнал фотобанка.',
};
type Result = {
  state: string;
  id?: string;
  phase?: 'queued' | 'image' | 'alt';
};
type Snapshot = { results: Result[]; revision?: string };
export type PhotoProgress = { total: number; ready: number; label: string };

function progress(results: Result[]): PhotoProgress {
  const count = (phase: Result['phase']) =>
    results.filter((r) => r.phase === phase).length;
  const ready = results.filter((r) => r.state === 'ready').length;
  const label = [
    count('queued') && 'В очереди · ' + count('queued'),
    count('image') && 'Создаётся · ' + count('image'),
    count('alt') && 'Проверка сюжета и ALT · ' + count('alt'),
    results.some((r) => !['ready', 'pending'].includes(r.state)) &&
      'Есть ошибки',
  ]
    .filter(Boolean)
    .join('   /   ');
  return {
    total: results.length,
    ready,
    label:
      label ||
      (ready === results.length ? 'Проверяем подборку' : 'Создаём иллюстрации'),
  };
}

function wait(signal: AbortSignal, ms: number) {
  return new Promise<void>((resolve, reject) => {
    signal.throwIfAborted();
    const cancel = () => {
      window.clearTimeout(timer);
      reject(signal.reason);
    };
    const timer = window.setTimeout(() => {
      signal.removeEventListener('abort', cancel);
      resolve();
    }, ms);
    signal.addEventListener('abort', cancel, { once: true });
  });
}

// A single billable submission. Status requests cannot trigger another job.
export async function generatePhotos(
  title: string,
  version: string,
  targets: MissingPhoto[],
  signal: AbortSignal,
  report: (value: PhotoProgress) => void,
) {
  const request = <T>(action: string, data: unknown) =>
    articleRequest<T>(path + '/' + action, {
      ...articleJson('POST', data),
      signal,
    });
  report({
    total: targets.length,
    ready: 0,
    label: 'Передаём задание в фотобанк',
  });
  const { tickets } = await request<{ tickets: string[] }>('generate', {
    version,
    confirmGeneration: true,
    title: title.trim().slice(0, 160),
    slots: targets.map(({ slot, heading, excerpt }) => ({
      slot,
      heading,
      excerpt,
    })),
  });
  if (
    !Array.isArray(tickets) ||
    tickets.length !== targets.length ||
    tickets.some(
      (ticket) => typeof ticket !== 'string' || !/^[a-f0-9]{64}$/.test(ticket),
    ) ||
    new Set(tickets).size !== targets.length
  )
    throw Error('Не удалось получить номера заданий.');
  const until = Date.now() + 10 * 60 * 1000;
  let results: Result[], since: string | undefined;
  let failures = 0;
  for (;;) {
    signal.throwIfAborted();
    if (Date.now() >= until)
      throw Error(
        'Время ожидания истекло. Проверьте готовые изображения в фотобанке.',
      );
    let snapshot: Snapshot;
    try {
      snapshot = await request<Snapshot>('generation-status', {
        tickets,
        since,
      });
      failures = 0;
    } catch (error) {
      // Only a status read is safe to repeat after a lost response.
      if (
        signal.aborted ||
        !(error instanceof AdminRequestError) ||
        !(
          error.kind === 'network' ||
          error.kind === 'timeout' ||
          (error.status ?? 0) >= 500
        ) ||
        ++failures > 2
      )
        throw error;
      since = undefined;
      await wait(signal, 500 * failures);
      continue;
    }
    results = snapshot.results;
    if (!Array.isArray(results) || results.length !== targets.length)
      throw Error('Проверьте журнал фотобанка.');
    report(progress(results));
    if (!results.some((r) => r.state === 'pending')) break;
    since = snapshot.revision;
    // Older versions of the bank/proxy do not advertise change notifications.
    if (!since) await wait(signal, 2000);
  }
  let fresh = await catalog(signal);
  for (
    let n = 0;
    n < 5 &&
    fresh.items.some(
      (p) => p.visualPending && results.some((r) => r.id === p.id),
    );
    n++
  ) {
    await wait(signal, Math.min(150 * 2 ** n, 1200));
    fresh = await catalog(signal);
  }
  const created: Suggestion[] = [];
  let warning = '';
  results.forEach(({ state, id }, index) => {
    const photo = fresh.items.find((p) => p.id === id);
    if (state !== 'ready' || !photo?.generated || !photo.alt.trim()) {
      warning ||=
        messages[state] ||
        'Не удалось создать иллюстрацию. Проверьте журнал фотобанка.';
      return;
    }
    const { after, slot, heading, excerpt } = targets[index];
    created.push({
      photo,
      after,
      section: heading,
      excerpt,
      score: 0,
      ...(slot === 'cover' ? { cover: true as const } : {}),
    });
  });
  return { fresh, created, warning };
}
