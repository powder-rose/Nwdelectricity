import { useEffect, useState } from 'react';
import { useArticleForm } from './useArticleForm';
import { articleRequest } from './api';
import { storeArticlePreview } from './preview-storage';
import ArticleFields from './ArticleFields';
import PublicationControls from './PublicationControls';

export default function ArticleEdit({ id }: { id?: string }) {
  const editor = useArticleForm(id);
  const [categories, setCategories] = useState<string[]>([]);
  const [previewError, setPreviewError] = useState('');
  useEffect(() => {
    const controller = new AbortController();
    articleRequest<{ categories: string[] }>('/api/admin/articles', {
      signal: controller.signal,
    })
      .then((result) => setCategories(result.categories))
      .catch(() => {});
    return () => controller.abort();
  }, []);
  function preview() {
    setPreviewError('');
    try {
      const token = storeArticlePreview(editor.form);
      const popup = window.open(
        '/redaktsiya/index.php?preview=1#' + token,
        '_blank',
        'noopener',
      );
      if (popup) popup.opener = null;
    } catch {
      setPreviewError(
        'Не удалось подготовить предпросмотр. Проверьте доступность хранилища браузера.',
      );
    }
  }
  if (editor.loading) return <p role="status">Загрузка статьи…</p>;
  if (editor.invalidRecovery || !editor.hasForm)
    return (
      <div>
        <a className="text-link" href="/redaktsiya/index.php">
          ← Назад к статьям
        </a>
        <p className="form-error" role="alert">
          {editor.error || 'Статья не найдена.'}
        </p>
        {!editor.invalidRecovery && <button className="article-retry" type="button" disabled={editor.pending} onClick={() => editor.check()}>Повторить загрузку</button>}
      </div>
    );
  return (
    <div className="article-admin-editor">
      <a className="article-admin-back" href="/redaktsiya/index.php">
        ← Назад к статьям
      </a>
      <div className="article-admin-heading">
        <div>
          <h1>{editor.articleId ? 'Редактирование статьи' : 'Новая статья'}</h1>
        </div>
        {editor.draftStatus && <p className={editor.storageFailed ? 'form-error' : ''} role="status">{editor.draftStatus}</p>}
      </div>
      {editor.record?.status === 'published' && editor.articleId === editor.record.id && (
        <aside className="article-published-notice">
          <div>
            <strong>Статья опубликована на сайте</strong>
            <p>
              Изменения после сохранения автоматически появятся в публичной
              версии.
            </p>
          </div>
          <a
            href={'/articles/' + editor.record.slug + '/'}
            target="_blank"
            rel="noopener noreferrer"
          >
            Открыть статью ↗
          </a>
        </aside>
      )}
      {editor.state !== 'ready' && (
        <section className="article-recovery" aria-label="Восстановление сохранения">
          <h2>{editor.state === 'conflict' ? 'Найдена другая версия на сервере' : 'Нужно проверить сохранение'}</h2>
          <p>{editor.state === 'conflict'
            ? 'Ваш текст сохранён отдельно от серверной версии. Сравните их перед следующим сохранением. Автоматической перезаписи не будет.'
            : 'Локальные изменения остаются в редакторе. Проверьте состояние на сервере, чтобы избежать повторной публикации или перезаписи чужих правок.'}</p>
          <div className="article-recovery-links">
            {editor.state === 'conflict' && editor.record && <>
              <a href={'/redaktsiya/index.php?edit=' + editor.record.id} target="_blank" rel="noopener noreferrer">Открыть серверную версию ↗</a>
              <button type="button" disabled={editor.pending} onClick={editor.acceptServerBase}>Использовать мои правки после сверки</button>
            </>}
            <button type="button" disabled={editor.pending} onClick={() => editor.check()}>{editor.pending ? 'Проверяем…' : 'Проверить состояние'}</button>
          </div>
        </section>
      )}
      <div className="article-admin-workspace">
        <div>
          <ArticleFields
            form={editor.form}
            onChange={editor.change}
            categories={categories}
            editing={!!editor.articleId}
            disabled={editor.pending}
          />
        </div>
        <aside
          className="article-admin-actions"
          aria-label="Действия со статьёй"
        >
          <PublicationControls form={editor.form} record={editor.record} disabled={editor.pending} onChange={editor.change} />
          <h2 className="nwd-visually-hidden">Действия</h2>
          <button type="button" disabled={editor.pending} onClick={preview}>
            Предпросмотр статьи
          </button>
          <button type="button" disabled={editor.pending || editor.state !== 'ready'} onClick={editor.save}>
            {editor.pending ? 'Сохранение…' : editor.form.status === 'scheduled' ? editor.record?.status === 'scheduled' ? 'Сохранить расписание' : 'Запланировать' : editor.form.status === 'published' ? editor.record?.status === 'published' ? 'Сохранить изменения' : 'Опубликовать сейчас' : 'Сохранить черновик'}
          </button>
          {editor.record?.status === 'published' && (
            <a
              href={'/articles/' + editor.record.slug + '/'}
              target="_blank"
              rel="noopener noreferrer"
            >
              Открыть на сайте ↗
            </a>
          )}
          <button type="button" onClick={editor.download}>Скачать резервную копию</button>
          {(editor.error || previewError) && (
            <p className="form-error" role="alert">
              {editor.error || previewError}
            </p>
          )}
        </aside>
      </div>
    </div>
  );
}
