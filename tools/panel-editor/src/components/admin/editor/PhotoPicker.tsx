import type { Editor } from '@tiptap/react';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import {
  articleCatalog,
  articleScenes,
  selectedIllustration,
  replaceIllustration,
  insertPhotos,
  forArticle,
  semanticInput,
  semanticPlan,
  scorerFor,
  planArticlePhotos,
  missingPhotos,
  completePlan,
  srcFor,
  usedPhotos,
  type Photo,
  type Suggestion,
} from '@/features/articles/photo-selection';

import { photoLayout } from '@/features/articles/photo-layout';
import { AdminRequestError } from '@/lib/admin-request';
import { articleJson, articleRequest } from '../articles/api';
import {
  catalog,
  generatePhotos,
  imageModels,
  retryTargets,
  supportsModel,
  type Catalog,
  type ImageModel,
  type PhotoProgress,
  type SceneRetry,
} from './generatePhotos';

const path = '/api/admin/photo-bank';
const preview = (p: Photo) =>
  '/redaktsiya/api.php?resource=photo-bank&id=' + p.id;

type Choice = Suggestion & { checked: boolean };
const checked = (s: Suggestion): Choice => ({ ...s, checked: true });

function GenerationProgress({
  model,
  value,
  background,
  start,
}: {
  model: ImageModel;
  value: PhotoProgress;
  background: boolean;
  start: number;
}) {
  const [seconds, setSeconds] = useState(() =>
    Math.floor((Date.now() - start) / 1000),
  );
  useEffect(() => {
    const timer = window.setInterval(
      () => setSeconds(Math.floor((Date.now() - start) / 1000)),
      1000,
    );
    return () => window.clearInterval(timer);
  }, [start]);
  return (
    <div className="bank-progress">
      <div>
        <strong>
          {imageModels[model]} · готово {value.ready} из {value.total}
        </strong>
        <span>{seconds} с</span>
      </div>
      <progress
        aria-label="Готовые иллюстрации"
        max={value.total}
        value={value.ready}
      />
      <div role="status">{value.label}</div>
      <div className="bank-hint">
        {background
          ? 'Фото появятся в банке. Текст останется без изменений.'
          : 'Можно продолжать работу. После правок или сворачивания панели фото останутся в банке без автоматической вставки.'}
      </div>
    </div>
  );
}

export default function PhotoPicker({
  imageModel,
  editor,
  title,
  cover,
  setCover,
  open,
  autoStart,
  onConsumed,
  progress,
  setProgress,
  onBackground,
}: {
  imageModel: ImageModel;
  open: boolean;
  autoStart: boolean;
  onConsumed: () => void;
  progress?: PhotoProgress;
  setProgress: (progress?: PhotoProgress) => void;
  onBackground: (message: string) => void;
  editor: Editor;
  title: string;
  cover: string;
  setCover: (src: string, alt: string) => void;
}) {
  const [vision, setVision] = useState(false);
  const [images, setImages] = useState<Photo[]>([]);
  const [generation, setGeneration] = useState<Pick<Catalog, 'generation' | 'imageModels' | 'version'>>({});
  const version = supportsModel(generation, imageModel) ? generation.version || '' : '';
  const [variants, setVariants] = useState(false);
  const [retry, setRetry] = useState<SceneRetry>();
  const started = useRef(0);
  const generating = !!progress;
  const [loaded, setLoaded] = useState(false);
  const [background, setBackground] = useState(false);
  const tracking = useRef(false);
  const detached = useRef(false);
  const start = useRef(
    autoStart ? { doc: editor.state.doc, title, cover, imageModel } : null,
  );
  const stop = () => active.current?.abort();
  useEffect(() => {
    if (autoStart) onConsumed();
  }, [autoStart, onConsumed]);
  function applyCatalog(data: Catalog) {
    setVariants(data.sceneVariants === true);
    setRetry(undefined);
    setVision(data.vision);
    setImages(data.items);
    setGeneration({ generation: data.generation, imageModels: data.imageModels, version: data.version });
  }
  const [status, setStatus] = useState('Загрузка…');
  const [query, setQuery] = useState('');
  const [edited, setEdited] = useState<{ source: Choice[]; items: Choice[] }>();
  const [busy, setBusy] = useState(false);
  const [waiting, setWaiting] = useState<AbortController>();
  const picker = useRef<HTMLElement>(null);
  // The toolbar is sticky. The cursor may be several screens below the
  // picker when it is opened from the middle of a long draft.
  useEffect(() => {
    const frame = requestAnimationFrame(() => {
      const panel = picker.current;
      if (!panel) return;
      const toolbar = panel
        .closest('.article-editor-shell')
        ?.querySelector('.editor-toolbar');
      const top = panel.getBoundingClientRect().top;
      const offset = toolbar?.getBoundingClientRect().height ?? 0;
      if (top < offset || top > window.innerHeight * 0.45)
        window.scrollBy(0, top - offset);
    });
    return () => cancelAnimationFrame(frame);
  }, []);
  const doc = editor.state.doc;
  const [picked, setPicked] = useState(() =>
    autoStart ? undefined : selectedIllustration(editor.state, title),
  );
  const replacement =
    picked?.doc === doc && picked.title === title ? picked : undefined;
  const layout = useMemo(() => photoLayout(doc), [doc]);
  const missing = layout.remaining + Number(!cover);
  const candidates = useMemo(
    () => articleCatalog(doc, images, cover),
    [doc, images, cover],
  );
  const automatic = useMemo(
    () =>
      open && images.length && missing && !replacement
        ? planArticlePhotos(doc, images, { title, cover }).map(checked)
        : [],
    [doc, title, cover, images, missing, open, replacement],
  );
  const plan = edited?.source === automatic ? edited.items : automatic;
  const setPlan = (items: Choice[]) => setEdited({ source: automatic, items });

  // Both the placement and suggested ALT belong to one revision of the draft.
  const active = useRef<AbortController | null>(null);
  const inserted = useRef<typeof doc | null>(null);
  useEffect(
    () => () => {
      active.current?.abort();
      setProgress(undefined);
    },
    [setProgress],
  );
  // Once detached, even undoing a change or re-opening must not cause
  // an insertion at positions belonging to an older revision.
  useLayoutEffect(() => {
    if (tracking.current) {
      detached.current = true;
      setBackground(true);
    } else active.current?.abort();
  }, [doc, title, cover, open]);
  useEffect(() => {
    setEdited(undefined);
    if (inserted.current !== doc)
      setStatus((s) => (s === 'Загрузка…' || !images.length ? s : ''));
    inserted.current = null;
  }, [doc, title, cover]);
  useEffect(() => {
    const controller = new AbortController();
    catalog(controller.signal)
      .then((data) => {
        if (controller.signal.aborted) return;
        applyCatalog(data);
        setLoaded(true);
        setStatus(
          data.items.length ? '' : 'В фотобанке пока нет одобренных снимков.',
        );
      })
      .catch(() => {
        if (!controller.signal.aborted)
          setStatus(
            'Фотобанк недоступен. Проверьте соединение и настройку доступа.',
          );
      });
    return () => controller.abort();
  }, []);
  const pending = images.filter((p) => p.visualPending).length;
  const alternatives = images.filter(
    (p) => p.series && p.series !== p.id,
  ).length;
  // Normally the index is already warm. During the initial archive scan,
  // refresh the automatic plan until it finishes or the user edits a choice.
  useEffect(() => {
    if (!pending || edited || busy) return;
    const controller = new AbortController();
    const timer = window.setTimeout(async () => {
      try {
        const next = await catalog(controller.signal);
        if (!controller.signal.aborted) {
          applyCatalog(next);
        }
      } catch {
        if (!controller.signal.aborted)
          setStatus('Не удалось обновить подборку. Откройте фотобанк ещё раз.');
      }
    }, 2000);
    return () => {
      window.clearTimeout(timer);
      controller.abort();
    };
  }, [pending, images, edited, busy]);
  const selected = useMemo(() => plan.filter((s) => s.checked), [plan]);
  const gaps = useMemo(
    () =>
      open && version && !pending && title.trim()
        ? replacement
          ? [replacement.gap]
          : selected.length < missing
            ? missingPhotos(doc, title, cover, selected)
            : []
        : [],
    [version, pending, missing, doc, title, cover, selected, open, replacement],
  );
  // Only retry while the original article, placements and choices are intact.
  const next = retry?.gaps === gaps ? retry : undefined;
  // Only the explicit toolbar command arms one automatic batch. Never arm
  // on typing, a catalogue refresh, opening the ordinary picker or a retry.
  useEffect(() => {
    const initial = start.current;
    if (!initial) return;
    if (
      !open ||
      initial.doc !== doc ||
      initial.title !== title ||
      initial.cover !== cover ||
      initial.imageModel !== imageModel ||
      edited ||
      active.current
    ) {
      start.current = null;
      return;
    }
    if (!loaded || pending) return;
    start.current = null;
    if (!missing) return;
    if (gaps.length) void run(selected, false, true);
    else if (selected.length === missing) void run(selected);
    else
      setStatus(
        version
          ? 'Не хватает подходящих абзацев для автоматической вставки.'
          : 'Генерация недоступна. Можно вставить готовые фото.',
      );
  }, [
    loaded,
    pending,
    open,
    doc,
    title,
    cover,
    edited,
    gaps,
    selected,
    missing,
    version,
    imageModel,
  ]);
  async function run(choices?: Suggestion[], manual = false, generate = false) {
    if (active.current) return;
    const controller = new AbortController();
    active.current = controller;
    setBusy(true);
    let lookup: AbortController | undefined;
    let fallback = false;
    try {
      // Selection validates the exact approved IDs and ALTs on the server.
      // Refresh the full catalogue only before committing an insertion.
      let data: Catalog =
        choices && !generate
          ? await catalog(controller.signal)
          : { items: images, vision };
      let created: Suggestion[] = [];
      if (generate && choices) {
        if (
          !version ||
          !gaps.length ||
          doc !== editor.state.doc ||
          !editor.isEditable
        )
          return;
        tracking.current = true;
        detached.current = false;
        setBackground(false);
        started.current = Date.now();
        const preserved = next?.ready ?? [];
        const usedIds = usedPhotos(doc, cover);
        const result = await generatePhotos(
          title,
          next?.version ?? version,
          next ? retryTargets(next, imageModel) : gaps,
          controller.signal,
          setProgress,
          {
            imageModel,
            variants,
            replaceId: replacement?.local
              ? images.find((p) => p.id.slice(0, 32) === replacement.local)?.id
              : undefined,
            avoid: articleScenes(doc, images, cover),
            excluded: [
              ...images.filter((p) => usedIds.has(p.id.slice(0, 32))),
              ...plan.map((item) => item.photo),
              ...preserved.map((item) => item.photo),
            ],
          },
        );
        if (
          controller.signal.aborted ||
          editor.isDestroyed ||
          !editor.isEditable
        )
          return;
        if (detached.current || doc !== editor.state.doc) {
          const note = result.warning
            ? result.warning + ' В статье ничего не изменено.'
            : 'Иллюстрации с ALT готовы. Обновили подборку без вставки в статью.';
          applyCatalog(result.fresh);
          setStatus(note);
          onBackground(note);
          return;
        }
        data = result.fresh;
        created = [...preserved, ...result.created];
        if (result.warning) {
          if (result.retry.length && data.version && supportsModel(data, imageModel)) {
            setRetry({
              model: imageModel,
              gaps,
              targets: result.retry,
              ready: created,
              version: data.version,
            });
          } else {
            applyCatalog(data);
          }
          setStatus(
            result.warning +
              ' В статье ничего не изменено.' +
              (created.length ? ' Готовые фото доступны в фотобанке.' : ''),
          );
          return;
        }
        setRetry(undefined);
        choices = [...choices, ...created];
        setProgress({
          total: created.length,
          ready: created.length,
          label: 'Сохраняем фотографии в редакторе',
        });
      }
      const { items: fresh, vision: available } = data;
      if (controller.signal.aborted) return;
      setVision(available);
      if (editor.isDestroyed || !editor.isEditable || doc !== editor.state.doc)
        throw Error('Текст изменился. Запустите подбор ещё раз.');
      if (!choices) {
        if (!available) throw Error('ИИ отключён. Попробуйте обычный подбор.');
        const plannedCover = automatic.find((s) => s.cover);
        const input = semanticInput(doc, candidates, {
          title,
          cover: plannedCover ? srcFor(plannedCover.photo) : cover,
        });
        if (!input.targets.length || !input.photos.length) {
          setStatus('Для свободных разделов нет подходящих снимков.');
          return;
        }
        if (
          !window.confirm(
            'Отправить через ai.d1n0tf.ru модели gpt-6.2-sol заголовки разделов и по одному фрагменту подходящего абзаца (до 220 символов) из ' +
              input.targets.length +
              ' разделов и ALT ' +
              input.photos.length +
              ' фотографий? Изображения и письма не передаются. Не отправляйте конфиденциальный текст.',
          )
        )
          return;
        const local = plan.length ? plan : automatic;
        fallback = local.length > 0;
        if (!plan.length) setPlan(local);
        lookup = controller;
        setWaiting(lookup);
        setStatus(
          fallback
            ? 'Показан предварительный подбор. ИИ проверяет соответствие разделам…'
            : 'Модель подбирает снимки по смыслу…',
        );
        const data = await articleRequest<{
          pairs: Parameters<typeof semanticPlan>[1];
        }>(
          path + '/select',
          {
            ...articleJson('POST', {
              confirmText: true,
              sections: input.targets.map(({ heading, excerpt }) => ({
                heading,
                excerpt,
              })),
              photos: input.photos.map(({ id, alt }) => ({ id, alt })),
            }),
            signal: lookup.signal,
          },
          { timeoutMs: 100000 },
        );
        if (
          editor.isDestroyed ||
          !editor.isEditable ||
          doc !== editor.state.doc
        )
          throw Error('Текст изменился. Запустите подбор ещё раз.');
        if (lookup.signal.aborted) return;
        const offers = semanticPlan(input, data.pairs, title);
        if (!offers.length && fallback) {
          setStatus(
            'ИИ не нашёл совпадений. Проверьте предварительный подбор.',
          );
          return;
        }
        // Preserve the editor's decisions if the AI retained the same pairing.
        setPlan(
          completePlan(layout, automatic, offers).map(
            (s) =>
              plan.find(
                (p) => p.after === s.after && p.photo.id === s.photo.id,
              ) ?? checked(s),
          ),
        );
        setStatus(
          offers.length
            ? 'Проверьте места вставки и при необходимости измените ALT для статьи.'
            : fresh.length
              ? 'Для свободных разделов нет точных совпадений. Можно выбрать фото вручную.'
              : 'Сначала одобрите фотографии в фотобанке.',
        );
      } else {
        // A better shot may have arrived while the editor was open.
        const eligible = manual ? fresh : articleCatalog(doc, fresh, cover);
        if (
          choices.some(
            (s) =>
              !eligible.some(
                (p) =>
                  p.id === s.photo.id &&
                  p.alt ===
                    (created.includes(s)
                      ? s.photo.alt
                      : images.find((old) => old.id === p.id)?.alt),
              ),
          )
        ) {
          applyCatalog(data);
          setEdited(undefined);
          throw Error('Фотобанк изменился. Подбор обновлён.');
        }
        // Store an independent copy in the CMS before creating article references.
        const main = choices.find((item) => item.cover);
        if (main && cover) throw Error('Обложка уже выбрана.');
        const body = choices.filter((item) => !item.cover);
        const transaction = replacement
          ? replaceIllustration(editor.state, replacement, body[0].photo)
          : body.length
            ? insertPhotos(editor.state, body)
            : null;
        for (let at = 0; at < choices.length; at += 3) {
          const saved = await Promise.allSettled(
            choices.slice(at, at + 3).map(async ({ photo }) => {
              const result = await articleRequest<{ url: string }>(
                path + '/' + photo.id,
                { ...articleJson('POST', {}), signal: controller.signal },
              );
              if (result.url !== srcFor(photo))
                throw Error('Не удалось сохранить снимок.');
            }),
          );
          if (controller.signal.aborted) return;
          if (generate && detached.current) {
            applyCatalog(data);
            const note = 'Фото готовы. Автоматическая вставка отменена.';
            setStatus(note);
            onBackground(note);
            return;
          }
          for (const result of saved)
            if (result.status === 'rejected') throw result.reason;
          if (
            editor.isDestroyed ||
            !editor.isEditable ||
            doc !== editor.state.doc
          )
            throw Error('Текст изменился. Повторите вставку.');
        }
        inserted.current = doc;
        if (transaction) {
          if (main)
            transaction.setMeta('nwdPhotoCover', {
              src: srcFor(main.photo),
              alt: main.photo.alt.trim(),
            });
          editor.view.dispatch(transaction);
          inserted.current = editor.state.doc;
        } else if (main) setCover(srcFor(main.photo), main.photo.alt.trim());
        applyCatalog(data);
        setEdited(undefined);
        setPicked(undefined);
        setStatus(
          replacement
            ? 'Фото и ALT заменены. Отменить замену можно через Ctrl+Z.'
            : 'Добавлено фото — ' +
                choices.length +
                (body.length
                  ? '. Отменить вставку можно через Ctrl+Z.'
                  : '. Обложку можно изменить в начале формы.'),
        );
        if (body.length) editor.commands.focus();
      }
    } catch (e) {
      if (generate && detached.current && !controller.signal.aborted)
        onBackground('Не удалось подтвердить результат. Проверьте фотобанк.');
      if (controller.signal.aborted) {
        if (generate) {
          setStatus(
            'Вставка отменена. Уже запущенные задания продолжатся в фотобанке.',
          );
          return;
        }
        if (!lookup) return;
        setStatus(
          doc === editor.state.doc
            ? 'Подбор ИИ остановлен.'
            : 'Текст изменился. Запустите подбор ещё раз.',
        );
        return;
      }
      if (e instanceof AdminRequestError && e.status === 409) {
        setPlan([]);
        const latest = await catalog(controller.signal).catch(() => null);
        if (latest) {
          applyCatalog(latest);
        }
        setStatus('Фотобанк изменился. Повторите подбор.');
        return;
      }
      if (
        fallback &&
        lookup &&
        doc === editor.state.doc &&
        !(
          e instanceof AdminRequestError &&
          (e.status === 401 || e.status === 403)
        )
      ) {
        setStatus('ИИ не ответил. Можно использовать предварительный подбор.');
        return;
      }
      setStatus(
        e instanceof Error ? e.message : 'Не удалось получить фотографии.',
      );
    } finally {
      active.current = null;
      tracking.current = false;
      setProgress(undefined);
      setWaiting(undefined);
      setBusy(false);
    }
  }
  const pos = editor.state.selection.$from;
  const [shown, setShown] = useState(24);
  const [manualCover, setManualCover] = useState(false);
  const chooseCover =
    !replacement && !cover && (manualCover || !layout.remaining);
  const placement = (s: Suggestion) =>
    s.cover
      ? 'Обложка'
      : !layout.documents
        ? s.section
        : (layout.zone(s.after) === 'before'
            ? 'До документов'
            : 'После документов') +
          ' · ' +
          s.section;
  const used = useMemo(() => usedPhotos(doc, cover), [doc, cover]);
  let heading = '';
  doc.forEach((node, at) => {
    if (at <= pos.pos && node.type.name === 'heading')
      heading = node.textContent;
  });
  const context = title + ' ' + heading + ' ' + pos.parent.textContent;
  const paragraph = pos.parent.textContent;
  const ranked = useMemo(() => {
    if (!open) return [];
    const score = query.trim()
      ? scorerFor('', query)
      : scorerFor(heading || title, paragraph);
    return images
      .filter((p) => !used.has(p.id.slice(0, 32)))
      .map((p) => ({
        p,
        score: score(p),
      }))
      .filter(
        (x) =>
          !query.trim() ||
          x.score ||
          x.p.alt.toLowerCase().includes(query.trim().toLowerCase()),
      )
      .sort((a, b) => b.score - a.score);
  }, [images, query, heading, paragraph, used, title, open]);
  const indicator = progress && (
    <GenerationProgress
      model={imageModel}
      value={progress}
      background={background}
      start={started.current}
    />
  );
  if (!open) return <div className="bank-notice">{indicator}</div>;
  return (
    <section
      ref={picker}
      className="bank-picker"
      aria-label="Подбор фотографий"
    >
      <div className="bank-actions">
        <div>
          <strong>Фотобанк · {images.length} одобрено</strong>
          <div className="bank-hint">
            {layout.documents
              ? '3 фото · обложка, до и после документов'
              : '4 фото · обложка и три по тексту'}
          </div>
          <div className="bank-hint">
            {cover ? 'Обложка есть' : 'Обложки пока нет'} · В тексте{' '}
            {layout.images.length} из {layout.limit}
          </div>
        </div>
        <div className="bank-controls">
          {edited?.source === automatic && (
            <button
              type="button"
              className="bank-plain"
              disabled={busy}
              onClick={() => {
                setEdited(undefined);
                setStatus('');
              }}
            >
              Вернуть автоподбор
            </button>
          )}
          {replacement && (
            <button
              type="button"
              className="bank-secondary"
              disabled={busy}
              onClick={() => {
                setPicked(undefined);
                setStatus('');
              }}
            >
              К подборке статьи
            </button>
          )}
          {!replacement && vision && !!layout.remaining && (
            <button
              className="bank-secondary"
              type="button"
              disabled={busy || !candidates.length}
              onClick={() => run()}
            >
              Подобрать с ИИ
            </button>
          )}
          {plan.length > 0 && (
            <button
              type="button"
              className="bank-btn"
              disabled={
                busy ||
                !selected.length ||
                selected.some((s) => !s.photo.alt.trim())
              }
              onClick={() => run(selected)}
            >
              {busy && !waiting && !generating
                ? 'Сохраняем фото…'
                : 'Вставить выбранные · ' + selected.length}
            </button>
          )}
        </div>
      </div>
      {loaded && generation.generation && !version && (
        <p className="bank-hint" role="status">
          Модель {imageModels[imageModel]} недоступна в фотобанке. Выберите другую модель на панели редактора.
        </p>
      )}
      {(generating || gaps.length > 0) && (
        <div className="bank-generation">
          {indicator || (
            <div>
              <strong>
                {replacement
                  ? 'Заменить выбранное фото'
                  : next
                    ? 'Другой сюжет'
                    : 'Дополнить подборку'}{' '}
                · {imageModels[imageModel]}
              </strong>
              <p className="bank-hint">
                {replacement
                  ? 'Сейчас в статье — ' +
                    (replacement.alt || replacement.gap.heading)
                  : next
                    ? 'Новые изображения только для пропущенных мест · ' +
                      next.targets.length +
                      '. Готовые фото сохраним.'
                    : 'Уже выбрано фото — ' +
                      selected.length +
                      '. Создадим ещё до ' +
                      gaps.length +
                      '.'}
              </p>
              <p className="bank-hint">
                {replacement && 'Заменим только это фото и его ALT. '}
                Платная генерация через ai.d1n0tf.ru. Отправим заголовок статьи,
                названия разделов и фрагменты до 220 знаков.{' '}
                {variants && 'Учтём уже использованные сюжеты. '}Текст
                документов не передаётся.
              </p>
            </div>
          )}
          {generating ? (
            <button type="button" className="bank-secondary" onClick={stop}>
              Не ждать и не вставлять
            </button>
          ) : (
            <button
              type="button"
              className="bank-btn"
              disabled={busy || selected.some((s) => !s.photo.alt.trim())}
              onClick={() => run(selected, false, true)}
            >
              {next
                ? 'Создать другой сюжет'
                : replacement
                  ? 'Создать и заменить'
                  : 'Создать и вставить'}
            </button>
          )}
        </div>
      )}
      <div role="status" hidden={generating}>
        {status ||
          (replacement
            ? 'Исходное фото останется на месте до успешной замены.'
            : !missing
              ? 'Все места заняты. Для замены выделите фото в тексте и снова откройте фотобанк.'
              : plan.length
                ? 'Подобрано фото — ' + plan.length + ' из ' + missing + '.'
                : 'Для свободных мест нет подходящих снимков или абзацев.')}
      </div>
      {layout.misplaced && (
        <p className="bank-hint">
          {layout.documents
            ? 'В тексте уже есть фото вне схемы «до и после документов».'
            : 'В тексте уже больше трёх изображений.'}{' '}
          Существующие фото сохранены.
        </p>
      )}
      {images.length > 0 &&
        !generating &&
        !pending &&
        !!plan.length &&
        plan.length < missing && (
          <p className="bank-hint">
            Остальные места оставлены свободными. Для них нет точных совпадений
            или подходящих абзацев.
          </p>
        )}
      {pending > 0 && (
        <p className="bank-hint">Ещё сравниваются снимки · {pending}</p>
      )}
      {alternatives > 0 && (
        <p className="bank-hint">
          Из каждой серии выбран лучший кадр. Похожие снимки доступны вручную ·{' '}
          {alternatives}
        </p>
      )}
      {waiting && (
        <button
          type="button"
          className="bank-plain"
          onClick={() => waiting.abort()}
        >
          {plan.length
            ? 'Оставить предварительный подбор'
            : 'Не ждать ответа ИИ'}
        </button>
      )}
      {plan.length > 0 && (
        <div className="bank-plan">
          {plan.map((s, i) => (
            <div className="bank-pair" key={s.photo.id}>
              <input
                aria-label={'Добавить фото · ' + placement(s)}
                type="checkbox"
                checked={s.checked}
                disabled={busy}
                onChange={() =>
                  setPlan(
                    plan.map((x, j) =>
                      j === i ? { ...x, checked: !x.checked } : x,
                    ),
                  )
                }
              />
              <img src={preview(s.photo)} alt={s.photo.alt} />
              <div>
                <strong>
                  {placement(s)}
                  {s.photo.generated && ' · Создано ИИ'}
                </strong>
                {s.cover ? (
                  <p>Главное изображение статьи</p>
                ) : s.after === layout.last ? (
                  <p>Сразу после последнего документа</p>
                ) : s.after === 0 ? (
                  <p>Перед первым документом</p>
                ) : (
                  <p>После абзаца «{s.excerpt}»</p>
                )}
                <label>
                  ALT для статьи
                  <textarea
                    rows={2}
                    maxLength={300}
                    value={s.photo.alt}
                    disabled={busy || !s.checked}
                    onChange={(e) =>
                      setPlan(
                        plan.map((x, j) =>
                          i === j
                            ? {
                                ...x,
                                photo: { ...x.photo, alt: e.target.value },
                              }
                            : x,
                        ),
                      )
                    }
                  />
                </label>
              </div>
            </div>
          ))}
        </div>
      )}
      {(!!missing || !!replacement) && !generating && (
        <details key={plan.length ? 'plan' : 'manual'} open={!plan.length}>
          <summary>Выбрать вручную</summary>
          {!replacement && !cover && !!layout.remaining && (
            <label>
              <input
                type="checkbox"
                checked={manualCover}
                disabled={busy}
                onChange={(event) => setManualCover(event.target.checked)}
              />{' '}
              Выбрать обложку
            </label>
          )}
          <p>
            {replacement
              ? 'Нажмите на другой снимок, чтобы заменить выбранное фото и ALT без генерации.'
              : chooseCover
                ? 'Нажмите на фото, чтобы установить обложку и её ALT.'
                : 'Выберите абзац в редакторе и нажмите на фото для вставки под ним.'}
          </p>
          <input
            type="search"
            aria-label="Поиск по ALT"
            placeholder="Поиск по описанию"
            value={query}
            onChange={(e) => {
              setQuery(e.target.value);
              setShown(24);
            }}
          />
          {!ranked.length && <p>Других подходящих фотографий нет.</p>}
          <div className="bank-choices">
            {ranked.slice(0, shown).map(({ p: original }) => {
              const p = forArticle(original, context);
              return (
                <button
                  key={p.id}
                  type="button"
                  disabled={busy}
                  onMouseDown={(e) => e.preventDefault()}
                  onClick={() => {
                    if (replacement) {
                      run(
                        [
                          {
                            photo: p,
                            after: replacement.gap.after,
                            score: 0,
                            section: replacement.gap.heading,
                            excerpt: replacement.gap.excerpt,
                          },
                        ],
                        true,
                      );
                      return;
                    }
                    if (chooseCover) {
                      setManualCover(false);
                      run(
                        [
                          {
                            photo: p,
                            cover: true,
                            after: 0,
                            score: 0,
                            section: 'Обложка',
                            excerpt: '',
                          },
                        ],
                        true,
                      );
                      return;
                    }
                    if (pos.depth !== 1 || pos.parent.type.name !== 'paragraph')
                      return setStatus(
                        'Выберите абзац вне таблицы или списка.',
                      );
                    if (!layout.allowed(pos.after(1)))
                      return setStatus(
                        layout.documents
                          ? 'Выберите свободный абзац до первого или после последнего документа.'
                          : 'Место уже занято. Выберите другой абзац.',
                      );
                    run(
                      [
                        {
                          photo: p,
                          after: pos.after(1),
                          score: 0,
                          section: '',
                          excerpt: '',
                        },
                      ],
                      true,
                    );
                  }}
                >
                  <img src={preview(p)} alt={p.alt} loading="lazy" />
                  {p.generated && <strong>Создано ИИ · </strong>}
                  {p.visualUnavailable && <strong>Без сравнения · </strong>}
                  {p.series && (
                    <strong>
                      {p.series === p.id
                        ? 'Лучший из ' + p.seriesSize
                        : 'Похожий кадр'}{' '}
                      ·{' '}
                    </strong>
                  )}
                  {p.alt}
                </button>
              );
            })}
          </div>
          {ranked.length > shown && (
            <button
              className="bank-plain"
              type="button"
              onClick={() => setShown((n) => n + 24)}
            >
              Показать ещё {Math.min(24, ranked.length - shown)} из{' '}
              {ranked.length - shown}
            </button>
          )}
        </details>
      )}
    </section>
  );
}
