# Admin article publication sorting

The article list in `/redaktsiya/index.php` has a date selector with **Сначала новые**
(default) and **Сначала ранние**. The label is **Дата создания** for drafts and
**Дата публикации** for the other tabs.

- Published articles use `panel_article.published_at`.
- Scheduled articles use `panel_schedule.scheduled_at`, including in the All tab.
- The Drafts tab uses `panel_article.created_at` in the selected direction.
- In the All tab, drafts and records without a publication date follow dated
  records in both directions. They use creation time descending, then ID.
- Matching publication timestamps use creation time descending, then ID.
- Sorting runs in SQL before the existing 25-item pagination. Search, category
  filtering and status tabs remain available. Changing the sort resets page to 1.
- Cards display publication or scheduled date with the year and Moscow time.
- Saving an edit does not affect the publication order. No date, revision,
  schedule, draft content or CMS setting is rewritten by this release.

## Original publication sorting release

Apply the delivered archive using its `apply.ps1` with PowerShell
`-NoProfile -ExecutionPolicy Bypass -File`. The installer verifies baseline hashes,
backs up existing files under `.local/patch-backups/article-sort-*`, and refuses
unknown local modifications. It installs prebuilt editor assets; npm and database
migrations are not needed to apply the archive.

The committed editor CSS contains a manually appended sticky-toolbar rule from
an earlier release. This patch preserves that rule and all existing document
styles byte-for-byte, changing only article-list rules. A full frontend rebuild
also regenerates unrelated document assets: review generated diffs before using
them for another release.

Publish the reviewed patch with:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\tools\article-sort\publish-github.ps1" -ProjectRoot $project
```

The publisher prints a SHA-pinned Beget command and saves it to
`$env:TEMP\nwd-article-sort-beget.txt`. Run that exact command in Beget SSH after
both GitHub checks succeed. The deployer:

1. Takes the shared deployment lock and a private file backup.
2. Verifies source/live hashes and the existing editor schema.
3. Replaces only `redaktsiya/lib/articles.php`, `assets/editor.css`,
   `assets/editor.js`, and `index.php`, using atomic renames per file.
4. Runs read-only MySQL integration checks and verifies served assets/login.
5. Restores replaced files on a failed check.

There is no service restart, schema migration, scheduler invocation or draft
write. Open editors continue to use their loaded assets. After saving current
work, refresh the article **list** to load the new selector.

## Verification

```sh
php tools/article-sort/test-list.php
php scripts/check-article-sort.php /path/to/installed/site --preflight
php scripts/check-article-sort.php /path/to/installed/site
python3 scripts/check-repository.py
php scripts/lint-php.php
```

`test-list.php` requires PDO SQLite and mbstring. It uses only an in-memory SQL
adapter and fixture records; it never includes project config. It covers both
sort directions, scheduled dates overriding historical publication dates, over
25 items per status, filters, missing dates, stable ties, rescheduling, edits and
invalid sort inputs. It does not replace a MySQL integration check.

`check-article-sort.php` needs the installed site's PHP 7.3/mysqli configuration.
It only reads schema/data. Its integration check uses a read-only consistent
transaction and checks two adjacent pages for every status and direction. It
prints no article titles or credentials.

During preparation, the real React article-list component was also mounted in
an isolated DOM with mocked HTTP responses to check the selector, scheduled
card dates, page reset, tab changes and pagination. A browser/layout check of the
user's local installation remains necessary after application.
