import { z } from 'zod';
import type { ArticleForm } from './model';

const prefix = 'nwd-editorial-recovery:';
export const legacyDraftKey = 'nwd-editorial-new-article';
export const uuid = /^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/;

// Recovery is not a server-side validation step: even an over-limit or
// incomplete form must survive a reload, without trimming its text.
const recoveryForm = z.object({
  title: z.string(),
  slug: z.string(),
  content: z.string(),
  image: z.string(),
  imageAlt: z.string(),
  category: z.string(),
  status: z.enum(['draft', 'published', 'scheduled']),
  scheduledAt: z.string().nullable().default(null),
  seoTitle: z.string(),
  seoDescription: z.string(),
});
const entrySchema = z.object({
  version: z.literal(1),
  token: z.string().regex(uuid),
  articleId: z.string().regex(uuid).nullable(),
  revision: z.number().int().positive().nullable(),
  requestId: z.string().regex(uuid),
  attempted: z.boolean(),
  savedAt: z.string(),
  form: recoveryForm,
}).refine(entry => (entry.articleId === null) === (entry.revision === null));

export type RecoveryEntry = z.infer<typeof entrySchema>;
export type RecoveryData = Pick<RecoveryEntry, 'articleId' | 'revision' | 'requestId' | 'attempted' | 'form'>;
export type RecoveryHandle = { key: string; raw: string; entry: RecoveryEntry };
type StorageAccess = Pick<Storage, 'getItem' | 'setItem' | 'removeItem' | 'key' | 'length'>;

function decode(key: string, raw: string): RecoveryHandle | null {
  try {
    const value = JSON.parse(raw);
    if (key === legacyDraftKey) {
      const legacy = z.object({
        form: recoveryForm,
        requestId: z.string().regex(uuid),
        savedAt: z.string(),
      }).safeParse(value);
      if (!legacy.success) return null;
      const entry: RecoveryEntry = {
        ...legacy.data,
        version: 1,
        token: legacy.data.requestId,
        articleId: null,
        revision: null,
        attempted: true,
      };
      return { key, raw, entry };
    }
    const result = entrySchema.safeParse(value);
    return result.success && key === prefix + result.data.token
      ? { key, raw, entry: result.data } : null;
  } catch {
    return null;
  }
}

export function readRecovery(storage: StorageAccess, token: string, articleId: string | null) {
  if (token !== 'legacy' && !uuid.test(token)) return null;
  const key = token === 'legacy' ? legacyDraftKey : prefix + token;
  const raw = storage.getItem(key);
  const handle = raw === null ? null : decode(key, raw);
  return handle?.entry.articleId === articleId ? handle : null;
}

export function listRecoveries(storage: StorageAccess): RecoveryHandle[] {
  const handles: RecoveryHandle[] = [];
  for (let index = 0; index < storage.length; index++) {
    const key = storage.key(index);
    if (!key || !(key === legacyDraftKey || key.startsWith(prefix))) continue;
    const raw = storage.getItem(key);
    const handle = raw === null ? null : decode(key, raw);
    if (handle) handles.push(handle);
  }
  return handles.sort((a, b) => b.entry.savedAt.localeCompare(a.entry.savedAt));
}

export function recoveryHref(handle: RecoveryHandle): string {
  const { entry, key } = handle;
  const params = new URLSearchParams(entry.articleId ? { edit: entry.articleId } : { new: '1' });
  params.set('recover', key === legacyDraftKey ? 'legacy' : entry.token);
  return '/redaktsiya/index.php?' + params;
}

// Another tab may have continued the same recovery link. Fork rather than
// knowingly replacing its snapshot. Remove only the exact snapshot we own.
export function writeRecovery(
  storage: StorageAccess,
  previous: RecoveryHandle | null,
  data: RecoveryData,
  createToken: () => string,
  now = new Date().toISOString(),
): RecoveryHandle {
  let token = previous?.entry.token;
  if (!previous || previous.key === legacyDraftKey || storage.getItem(previous.key) !== previous.raw) {
    do { token = createToken(); } while (storage.getItem(prefix + token) !== null);
  }
  const entry = entrySchema.parse({ ...data, version: 1, token, savedAt: now });
  const key = prefix + entry.token;
  const raw = JSON.stringify(entry);
  storage.setItem(key, raw);
  if (storage.getItem(key) !== raw) throw new Error('Recovery write not confirmed.');
  if (previous?.key === legacyDraftKey) {
    // Migrate only after successfully writing the new copy.
    try { removeRecovery(storage, previous); } catch { /* keep the original */ }
  }
  return { key, raw, entry };
}

export function removeRecovery(storage: StorageAccess, handle: RecoveryHandle): boolean {
  if (storage.getItem(handle.key) !== handle.raw) return false;
  storage.removeItem(handle.key);
  return true;
}

export function sameForm(left: ArticleForm, right: ArticleForm): boolean {
  return JSON.stringify(recoveryForm.parse(left)) === JSON.stringify(recoveryForm.parse(right));
}

// A revision mismatch is never silently rebased. A found creation request
// must also be explicitly linked to its already-created server article.
export function recoveryDecision(
  data: Pick<RecoveryData, 'articleId' | 'revision'>,
  current: { id: string; revision: number } | null,
): 'ready' | 'conflict' | 'missing' {
  if (!data.articleId) return current ? 'conflict' : 'ready';
  if (!current || data.articleId !== current.id) return 'missing';
  return data.revision === current.revision ? 'ready' : 'conflict';
}
