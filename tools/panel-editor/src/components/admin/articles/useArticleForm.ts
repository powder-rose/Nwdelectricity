import { useEffect, useRef, useState } from 'react';
import { articleFormSchema, emptyArticle, type ArticleRecord, type ArticleForm } from '@/features/articles/model';
import {
  readRecovery, writeRecovery, removeRecovery, recoveryHref, recoveryDecision,
  sameForm, uuid, type RecoveryData, type RecoveryHandle,
} from '@/features/articles/recovery';
import { createRequestId } from '@/lib/request-id';
import { AdminRequestError } from '@/lib/admin-request';
import { articleRequest, saveArticle } from './api';

type SaveState = 'ready' | 'check' | 'conflict' | 'missing';
const storageError = 'Не удалось сохранить копию в браузере. Скачайте резервную копию или сохраните статью на сервере.';
const errorMessage = (cause: unknown, fallback: string) => cause instanceof Error ? cause.message : fallback;

function initialRecovery(id?: string) {
  const token = new URLSearchParams(location.search).get('recover');
  if (!token) return { handle: null, error: '' };
  try {
    const handle = readRecovery(localStorage, token, id || null);
    return { handle, error: handle ? '' : 'Локальная копия не найдена или относится к другой статье.' };
  } catch {
    return { handle: null, error: storageError };
  }
}

function validatedArticle(article: ArticleRecord, expectedId?: string) {
  if (!article || !uuid.test(article.id) || (expectedId && article.id !== expectedId) ||
      !Number.isInteger(article.revision) || article.revision < 1)
    throw new Error('Сервер не подтвердил версию статьи.');
  return { ...article, ...articleFormSchema.parse(article) };
}

export function useArticleForm(id?: string) {
  const [initial] = useState(() => initialRecovery(id));
  const recovered = initial.handle?.entry;
  const [form, setForm] = useState<ArticleForm>(recovered?.form || emptyArticle());
  const data = useRef<RecoveryData>({
    articleId: id || null,
    revision: recovered?.revision ?? null,
    requestId: recovered?.requestId || createRequestId(),
    attempted: recovered?.attempted ?? false,
    form,
  });
  const handle = useRef<RecoveryHandle | null>(initial.handle);
  const dirty = useRef(!!recovered);
  const locked = useRef(false);
  const timer = useRef<number | undefined>(undefined);
  const [record, setRecord] = useState<ArticleRecord>();
  const [hasForm, setHasForm] = useState(!id || !!recovered);
  const [loading, setLoading] = useState(!!id && !recovered);
  const [pending, setPending] = useState(false);
  const [state, setState] = useState<SaveState>(id || recovered?.attempted ? 'check' : 'ready');
  const [error, setError] = useState(initial.error);
  const [draftStatus, setDraftStatus] = useState(recovered ? 'Локальная копия восстановлена.' : '');
  const [storageFailed, setStorageFailed] = useState(false);

  function flush() {
    window.clearTimeout(timer.current);
    if (!dirty.current) return true;
    try {
      const current = data.current;
      if (current.articleId && current.revision === null) throw new Error('Missing base revision.');
      const next = writeRecovery(localStorage, handle.current, current, createRequestId);
      handle.current = next;
      // The URL contains only a random local recovery ID, never article text.
      try { history.replaceState(null, '', recoveryHref(next)); } catch { /* list remains a recovery route */ }
      setDraftStatus('Копия сохранена в браузере.');
      setStorageFailed(false);
      return true;
    } catch {
      setDraftStatus(storageError);
      setStorageFailed(true);
      return false;
    }
  }

  useEffect(() => {
    const finish = (event: BeforeUnloadEvent) => {
      if (!dirty.current) return;
      if (!flush() || locked.current) {
        event.preventDefault();
        event.returnValue = '';
      }
    };
    const hide = () => { flush(); };
    const visible = () => { if (document.visibilityState === 'hidden') flush(); };
    window.addEventListener('beforeunload', finish);
    window.addEventListener('pagehide', hide);
    document.addEventListener('visibilitychange', visible);
    return () => {
      window.clearTimeout(timer.current);
      window.removeEventListener('beforeunload', finish);
      window.removeEventListener('pagehide', hide);
      document.removeEventListener('visibilitychange', visible);
    };
  }, []);

  async function check(signal?: AbortSignal) {
    if (locked.current || initial.error) return;
    locked.current = true;
    setPending(true);
    setError('');
    try {
      const current = data.current;
      const path = current.articleId
        ? '/api/admin/articles/' + current.articleId
        : '/api/admin/article-save-status/' + current.requestId;
      const result = await articleRequest<{ article: ArticleRecord | null }>(path, { signal });
      if (signal?.aborted) return;
      const article = result.article === null ? null : validatedArticle(result.article, current.articleId || undefined);
      if (current.articleId && current.revision === null && article) {
        // First load, not a local recovery.
        const loaded = articleFormSchema.parse(article);
        data.current = { ...current, revision: article.revision, form: loaded };
        setForm(loaded);
        setHasForm(true);
        setRecord(article);
        setState('ready');
        return;
      }
      const decision = recoveryDecision(data.current, article);
      setRecord(article || undefined);
      setState(decision);
      if (decision === 'missing') setError('Статья недоступна на сервере. Локальная копия не удалена.');
    } catch (cause) {
      if (signal?.aborted) return;
      setState(cause instanceof AdminRequestError && cause.status === 404 && data.current.articleId ? 'missing' : 'check');
      setError(errorMessage(cause, 'Не удалось проверить сохранённую версию.'));
    } finally {
      locked.current = false;
      if (!signal?.aborted) {
        setLoading(false);
        setPending(false);
      }
    }
  }

  useEffect(() => {
    if (initial.error) { setLoading(false); return; }
    const controller = new AbortController();
    if (id || recovered?.attempted) void check(controller.signal);
    return () => controller.abort();
  }, []);

  function change<K extends keyof ArticleForm>(field: K, value: ArticleForm[K]) {
    const current = data.current;
    if (current.form[field] === value) return;
    const updated = { ...current.form, [field]: value };
    data.current = { ...current, form: updated };
    dirty.current = true;
    setForm(updated);
    setDraftStatus('Есть локальные изменения…');
    window.clearTimeout(timer.current);
    timer.current = window.setTimeout(flush, 300);
  }

  // Explicit acknowledgement only updates the base revision locally; the
  // backend still checks it atomically at the next ordinary save.
  function acceptServerBase() {
    if (locked.current || state !== 'conflict' || !record) return;
    if (!window.confirm('Вы сверили обе версии? Следующее сохранение заменит поля серверной статьи вашей локальной версией, включая статус и расписание. Продолжить?')) return;
    data.current = { ...data.current, articleId: record.id, revision: record.revision, attempted: false };
    dirty.current = true;
    flush();
    setError('');
    setState('ready');
  }

  async function save() {
    if (locked.current || state !== 'ready' || initial.error || !hasForm) return;
    const current = data.current;
    if (current.articleId && (!record || record.id !== current.articleId || record.revision !== current.revision)) return;
    locked.current = true;
    setPending(true);
    setError('');
    // Persist even if this is the first click on an untouched new form.
    data.current = { ...current, attempted: true };
    dirty.current = true;
    flush();
    try {
      const result = await saveArticle(current.form, current.requestId, current.articleId ? record : undefined);
      if (result.ok !== true) throw new Error('Сервер не подтвердил сохранение.');
      const article = validatedArticle(result.article, current.articleId || undefined);
      const laterChanges = !sameForm(data.current.form, current.form);
      const serverForm = articleFormSchema.parse(article);
      data.current = {
        ...data.current, articleId: article.id, revision: article.revision, attempted: false,
        form: laterChanges ? data.current.form : serverForm,
      };
      setRecord(article);
      setState('ready');
      if (laterChanges) {
        // An asynchronous image insertion or other editor event may arrive
        // while the request is in flight. Never clear those later changes.
        flush();
        setError('Статья сохранена. Изменения, сделанные во время запроса, ещё нужно сохранить.');
        return;
      }
      setForm(serverForm);
      dirty.current = false;
      window.clearTimeout(timer.current);
      try {
        if (handle.current) removeRecovery(localStorage, handle.current);
      } catch {
        // Local cleanup must not transform a confirmed server save into an
        // ambiguous failure or trigger another POST.
        setDraftStatus('Статья сохранена на сервере. Локальную копию можно удалить из списка восстановления.');
        setStorageFailed(true);
        setError('Сохранение подтверждено сервером.');
        return;
      }
      location.assign('/redaktsiya/index.php');
    } catch (cause) {
      // Existing optimistic locking and creation idempotency are retained.
      // Unknown results, server errors and conflicts require a read first.
      const definiteRejection = cause instanceof AdminRequestError && cause.kind === 'http' &&
        cause.status !== undefined && cause.status >= 400 && cause.status < 500 && cause.status !== 409;
      if (!definiteRejection) setState('check');
      flush();
      setError(errorMessage(cause, 'Не удалось сохранить статью.'));
    } finally {
      locked.current = false;
      setPending(false);
    }
  }

  function download() {
    const blob = new Blob([JSON.stringify({ version: 1, ...data.current }, null, 2)], { type: 'application/json' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = 'nwd-article-recovery.json';
    link.click();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  return {
    form, record, loading, pending, error, draftStatus, hasForm, state,
    storageFailed, change, save, check, acceptServerBase, download,
    invalidRecovery: !!initial.error, articleId: data.current.articleId,
  };
}
