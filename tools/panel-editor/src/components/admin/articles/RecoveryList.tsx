import { useEffect, useState } from 'react';
import { listRecoveries, recoveryHref, removeRecovery, type RecoveryHandle } from '@/features/articles/recovery';

export default function RecoveryList() {
  const [entries, setEntries] = useState<RecoveryHandle[]>([]);
  const [error, setError] = useState('');
  function refresh() {
    try {
      setEntries(listRecoveries(localStorage));
      setError('');
    } catch {
      setError('Хранилище браузера недоступно. Локальные копии нельзя проверить.');
    }
  }
  useEffect(() => {
    refresh();
    window.addEventListener('storage', refresh);
    window.addEventListener('pageshow', refresh);
    return () => {
      window.removeEventListener('storage', refresh);
      window.removeEventListener('pageshow', refresh);
    };
  }, []);
  function discard(handle: RecoveryHandle) {
    if (!window.confirm('Удалить эту локальную копию? Статья на сервере не изменится.')) return;
    try {
      removeRecovery(localStorage, handle);
      refresh();
    } catch {
      setError('Не удалось удалить локальную копию.');
    }
  }
  if (!entries.length && !error) return null;
  return (
    <section className="article-recovery" aria-labelledby="recovery-list-title">
      <h2 id="recovery-list-title">Локальные копии статей</h2>
      <p>Изменения в этом браузере, ещё не подтверждённые сервером. Новая статья всегда открывается пустой.</p>
      {error && <p role="alert">{error}</p>}
      <ul className="article-recovery-list">
        {entries.map(handle => (
          <li key={handle.key}>
            <div>
              <strong>{handle.entry.form.title || 'Без названия'}</strong>
              <small>{handle.entry.articleId ? 'Редактирование статьи' : 'Новая статья'} · {new Date(handle.entry.savedAt).toLocaleString('ru-RU')}</small>
            </div>
            <div className="article-recovery-links">
              <a href={recoveryHref(handle)}>Продолжить ↗</a>
              <button type="button" onClick={() => discard(handle)}>Удалить копию</button>
            </div>
          </li>
        ))}
      </ul>
    </section>
  );
}
