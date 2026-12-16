import type { Editor } from '@tiptap/react';
import { useEffect, useState } from 'react';
import {
  insertPhotos,
  semanticInput,
  semanticPlan,
  matchScore,
  propose,
  srcFor,
  usedPhotos,
  type Photo,
  type Suggestion,
} from '@/features/articles/photo-selection';

import { articleJson, articleRequest } from '../articles/api';

const path = '/api/admin/photo-bank';
const preview = (p: Photo) => '/redaktsiya/api.php?resource=photo-bank&id=' + p.id;

function catalog(signal?: AbortSignal) {
  return articleRequest<{ items: Photo[]; vision: boolean }>(path, { signal, cache: 'no-store' });
}

export default function PhotoPicker({ editor }: { editor: Editor }) {
  const [vision, setVision] = useState(false);
  const [images, setImages] = useState<Photo[]>([]);
  const [status, setStatus] = useState('Загрузка…');
  const [query, setQuery] = useState('');
  const [plan, setPlan] = useState<(Suggestion & { checked: boolean })[]>([]);
  const [busy, setBusy] = useState(false);
  const doc = editor.state.doc;
  useEffect(() => {
    setPlan([]);
  }, [doc]);
  useEffect(() => {
    const controller = new AbortController();
    catalog(controller.signal)
      .then(({ items: result, vision }) => {
        setVision(vision);
        setImages(result);
        setStatus(
          result.length ? '' : 'Сначала одобрите фотографии в фотобанке.',
        );
      })
      .catch(() => {
        if (!controller.signal.aborted)
          setStatus('Фотобанк недоступен. Проверьте соединение и настройку доступа.');
      });
    return () => controller.abort();
  }, []);
  const selected = plan.filter((s) => s.checked);
  async function run(choices?: Suggestion[], ai = false) {
    setBusy(true);
    try {
      const { items: fresh, vision: available } = await catalog();
      setVision(available);
      setImages(fresh);
      if (editor.isDestroyed || !editor.isEditable || doc !== editor.state.doc)
        throw Error('Текст изменился. Запустите подбор ещё раз.');
      if (!choices) {
        let offers: Suggestion[];
        if (ai) {
          if (!available)
            throw Error('ИИ отключён. Попробуйте обычный подбор.');
          const input = semanticInput(doc, fresh);
          if (!input.targets.length || !input.photos.length) {
            setPlan([]);
            setStatus(
              'Нужны свободные разделы и неиспользованные одобренные фото.',
            );
            return;
          }
          if (
            !window.confirm(
              'Отправить через ai.d1n0tf.ru модели gpt-6.2-sol заголовки и начало первого абзаца (до 220 символов) из ' +
                input.targets.length +
                ' разделов и ALT ' +
                input.photos.length +
                ' фотографий? Изображения и письма не передаются. Не отправляйте конфиденциальный текст.',
            )
          )
            return;
          setStatus('Модель подбирает снимки по смыслу…');
          const data = await articleRequest<{pairs: Parameters<typeof semanticPlan>[1]}>(
            path + '/select', articleJson('POST', {
              confirmText: true,
              sections: input.targets.map(({ heading, excerpt }) => ({heading, excerpt})),
              photos: input.photos.map(({ id, alt }) => ({ id, alt })),
            }), { timeoutMs: 100000 },
          );
          if (
            editor.isDestroyed ||
            !editor.isEditable ||
            doc !== editor.state.doc
          )
            throw Error('Текст изменился. Запустите подбор ещё раз.');
          offers = semanticPlan(input, data.pairs);
        } else offers = propose(doc, fresh);
        setPlan(offers.map((s) => ({ ...s, checked: true })));
        setStatus(
          offers.length
            ? 'Проверьте места вставки и при необходимости измените ALT для статьи.'
            : fresh.length
              ? 'Для свободных разделов нет точных совпадений. Можно выбрать фото вручную.'
              : 'Сначала одобрите фотографии в фотобанке.',
        );
      } else {
        if (
          choices.some(
            (s) =>
              !fresh.some(
                (p) =>
                  p.id === s.photo.id &&
                  p.alt === images.find((old) => old.id === p.id)?.alt,
              ),
          )
        ) {
          setPlan([]);
          throw Error('Фотобанк изменился. Выберите фотографии заново.');
        }
        // Store an independent copy in the CMS before creating article references.
        const transaction = insertPhotos(editor.state, choices);
        for (const {photo} of choices) {
          const saved = await articleRequest<{url: string}>(
            path + '/' + photo.id, articleJson('POST', {}),
          );
          if (saved.url !== srcFor(photo)) throw Error('Не удалось сохранить снимок.');
          if (editor.isDestroyed || !editor.isEditable || doc !== editor.state.doc)
            throw Error('Текст изменился. Повторите вставку.');
        }
        editor.view.dispatch(transaction);
        setPlan([]);
        setStatus(
          'Добавлено фото: ' +
            choices.length +
            '. Отменить вставку можно через Ctrl+Z.',
        );
        editor.commands.focus();
      }
    } catch (e) {
      setStatus(
        e instanceof Error ? e.message : 'Не удалось получить фотографии.',
      );
    } finally {
      setBusy(false);
    }
  }
  const pos = editor.state.selection.$from;
  const used = usedPhotos(doc);
  const ranked = images
    .filter((p) => !used.has(p.id.slice(0, 32)))
    .map((p) => ({
      p,
      score: matchScore(p.alt, query || pos.parent.textContent),
    }))
    .filter(
      (x) =>
        !query.trim() ||
        x.score ||
        x.p.alt.toLowerCase().includes(query.trim().toLowerCase()),
    )
    .sort((a, b) => b.score - a.score);
  return (
    <section className="bank-picker" aria-label="Подбор фотографий">
      <div className="bank-actions">
        <strong>Фотобанк · {images.length} одобрено</strong>
        <button
          type="button"
          className="bank-btn"
          disabled={busy}
          onClick={() => run()}
        >
          Подобрать по разделам
        </button>
        {vision && (
          <button
            className="bank-btn"
            type="button"
            disabled={busy}
            onClick={() => run(undefined, true)}
          >
            Подобрать с ИИ
          </button>
        )}
      </div>
      <p>
        Локальный подбор сравнивает слова в тексте и ALT. До одного снимка на
        раздел.
        {vision &&
          ' ИИ сопоставляет по смыслу до 24 разделов и 60 описаний. Перед отправкой потребуется подтверждение.'}
      </p>
      <div role="status">{status}</div>
      {plan.length > 0 && (
        <div>
          {plan.map((s, i) => (
            <div className="bank-pair" key={s.photo.id}>
              <input
                aria-label={'Добавить в раздел «' + s.section + '»'}
                type="checkbox"
                checked={s.checked}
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
                <strong>{s.section}</strong>
                <p>После абзаца «{s.excerpt}»</p>
                <label>
                  ALT для статьи
                  <input
                    type="text"
                    maxLength={300}
                    value={s.photo.alt}
                    disabled={!s.checked}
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
          <div className="bank-actions">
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
              Вставить выбранные · {selected.length}
            </button>
            <button
              type="button"
              className="bank-plain"
              disabled={busy}
              onClick={() => {
                setPlan([]);
                setStatus('');
              }}
            >
              Отмена
            </button>
          </div>
        </div>
      )}
      <details open>
        <summary>Выбрать вручную</summary>
        <p>
          Поставьте курсор в обычный абзац и нажмите на снимок. Он появится
          сразу под текстом.
        </p>
        <input
          type="search"
          aria-label="Поиск по ALT"
          placeholder="Поиск по описанию"
          value={query}
          onChange={(e) => setQuery(e.target.value)}
        />
        {!ranked.length && <p>Других подходящих фотографий нет.</p>}
        <div className="bank-choices">
          {ranked.map(({ p }) => (
            <button
              key={p.id}
              type="button"
              disabled={busy}
              onMouseDown={(e) => e.preventDefault()}
              onClick={() => {
                if (pos.depth !== 1 || pos.parent.type.name !== 'paragraph')
                  return setStatus('Выберите абзац вне таблицы или списка.');
                run([
                  {
                    photo: p,
                    after: pos.after(1),
                    score: 0,
                    section: '',
                    excerpt: '',
                  },
                ]);
              }}
            >
              <img src={preview(p)} alt={p.alt} loading="lazy" />
              {p.alt}
            </button>
          ))}
        </div>
      </details>
    </section>
  );
}
