import {
  photoScene,
  sameScene,
  type MissingPhoto,
  type Photo,
  type Suggestion,
} from '@/features/articles/photo-selection';
import { AdminRequestError } from '@/lib/admin-request';
import { articleJson, articleRequest } from '../articles/api';

const path = '/api/admin/photo-bank';
export const imageModels = {
  'gpt-image-2': 'GPT Image 2',
  'gpt-image-2.5-flare': 'GPT Image 2.5 Flare',
  'gpt-image-2.5-sunburst': 'GPT Image 2.5 Sunburst',
  'gpt-image-2.6-flare': 'GPT Image 2.6 Flare',
  'gpt-image-2.6-sunburst': 'GPT Image 2.6 Sunburst',
} as const;
export type ImageModel = keyof typeof imageModels;
export const defaultImageModel: ImageModel = 'gpt-image-2';

export type Catalog = {
  items: Photo[];
  vision: boolean;
  generation?: string;
  imageModels?: string[];
  version?: string;
  sceneVariants?: boolean;
};
export type SceneTarget = MissingPhoto & { variant?: number };
export type SceneRetry = {
  model: ImageModel;
  gaps: MissingPhoto[];
  targets: SceneTarget[];
  ready: Suggestion[];
  version: string;
};
export function supportsModel(data: Pick<Catalog, 'generation' | 'imageModels'>, model: ImageModel) {
  if (!data.generation || !Object.hasOwn(imageModels, model)) return false;
  // An older bank has one fixed model and will ignore any new request parameter.
  return data.imageModels === undefined
    ? data.generation === model
    : Array.isArray(data.imageModels) && data.imageModels.includes(model);
}

export function retryTargets(retry: SceneRetry, model: ImageModel): SceneTarget[] {
  // Variants are scoped to one model. Keep the ready shots when changing it.
  if (retry.model === model) return retry.targets;
  return retry.targets.map((target) => ({ ...target, variant: 0 }));
}
export function catalog(signal?: AbortSignal) {
  return articleRequest<Catalog>(path, { signal, cache: 'no-store' });
}

const messages: Record<string, string> = {
  rejected: 'Иллюстрация не прошла проверку. Точная причина не сохранена.',
  duplicate: 'Модель вернула точную копию снимка из фотобанка.',
  mismatch:
    'ИИ не подтвердил соответствие изображения теме или действию раздела.',
  filtered: 'Иллюстрация не прошла проверку содержания.',
  repeated: 'Этот сюжет уже использован или снят с выбора.',
  visual: 'Этот кадр похож на другой снимок из той же серии.',
  limited: 'Достигнут лимит генераций. Повторите позже.',
  full: 'В фотобанке недостаточно места.',
  unavailable: 'Проверьте доступ к выбранной модели на шлюзе фотобанка.',
  revoked: 'Результат больше не одобрен в фотобанке.',
  interrupted: 'Генерация прервалась. Проверьте журнал фотобанка.',
};
type Result = {
  state: string;
  id?: string;
  reason?: string;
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
  targets: SceneTarget[],
  signal: AbortSignal,
  report: (value: PhotoProgress) => void,
  options?: {
    imageModel?: ImageModel;
    avoid: Set<string>;
    excluded: Photo[];
    variants: boolean;
    replaceId?: string;
  },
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
  const avoid = new Set(options?.avoid);
  for (const p of options?.excluded || []) {
    const key = photoScene(p.alt);
    if (key) avoid.add(key);
  }
  const { tickets } = await request<{ tickets: string[] }>('generate', {
    version,
    imageModel: options?.imageModel ?? defaultImageModel,
    confirmGeneration: true,
    ...(options?.variants && {
      sceneVariants: true,
      replaceId: options.replaceId,
    }),
    title: title.trim().slice(0, 160),
    slots: targets.map(({ slot, heading, excerpt, variant }) => ({
      slot,
      heading,
      excerpt,
      ...(options?.variants && { variant: variant ?? 0, avoid: [...avoid] }),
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
  const retry: SceneTarget[] = [];
  const warnings: string[] = [];
  const excluded = (options?.excluded ?? []).map(
    (p) => fresh.items.find((item) => item.id === p.id) ?? p,
  );
  results.forEach(({ state, id, reason }, index) => {
    const target = targets[index];
    function reject(message: string, canChange: boolean) {
      warnings.push(
        (targets.length > 1 ? target.heading + ' — ' : '') + message,
      );
      if (canChange && options?.variants && fresh.sceneVariants)
        retry.push({ ...target, variant: (target.variant ?? 0) + 1 });
    }
    const photo = fresh.items.find((p) => p.id === id);
    if (state !== 'ready' || !photo?.generated || !photo.alt.trim()) {
      const code =
        state === 'rejected' && reason && Object.hasOwn(messages, reason)
          ? reason
          : state;
      reject(
        messages[code] ||
          'Не удалось создать иллюстрацию. Проверьте журнал фотобанка.',
        state === 'rejected',
      );
      return;
    }
    if (photo.visualPending || photo.visualUnavailable) {
      reject('Сравнение снимков не завершено. Проверьте фотобанк.', false);
      return;
    }
    if (
      options &&
      (avoid.has(photoScene(photo.alt)) ||
        excluded.some((p) => sameScene(p, photo)) ||
        created.some((s) => sameScene(s.photo, photo)))
    ) {
      reject(messages.repeated, true);
      return;
    }
    if (photo.series && photo.series !== photo.id) {
      reject(messages.visual, true);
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
  return {
    fresh,
    created,
    warning: warnings.join(' '),
    retry: retry.length === warnings.length ? retry : [],
  };
}
