# Editorial statistics

The existing authenticated visits tab renders the report. It reads the same DIAFAN tables and keeps the editor navigation, article links and DIAFAN history. No schema, tracking client, lead processing or Boykov Services export changes are required by the report.

## Counting rules

- A preset covers 1, 7, 30 or 90 calendar days including today in Moscow. The custom range must fit inside the last 90 days. The database interval ends at the next midnight, exclusive.
- A site visit is an entry row. Only entries have a source. The main cards, article rankings, popular pages and leads always use the local database. A missing day before the first retained view is shown as a gap. Leads have a separate history.
- Local source groups use the stored landing referrer or UTM value. Exact domains remain visible. A search domain is an approximation of organic traffic. Without Metrika, selecting a source switches to visits because the database cannot link later page views back to their entry.
- With a complete Metrika snapshot the source graph uses Metrika for both visits and page views. Its counts are never added to the site counters. Leading days before the first reported visit are treated as unknown. Robot filtering is available only in the comparison dialog when the separate filtered report covers the selection. It does not identify competitors.

## Optional private reports

The web process reads aggregates only. It never contacts external services. Configure NWD_STATISTICS_DIR as an absolute directory outside the web root, via environment or the existing private configuration. The default is $HOME/.nwd-production when HOME is available. Restrict access to the site account. No credentials or snapshots belong in Git.

- IndexNow reads indexnow/last-run.json and the last 64 KiB of indexnow/cron.log. Shows up to 100 distinct runs. An HTTP response describes a batch, not the index status of its pages. See INDEXNOW.md.
- For Metrika, the optional tools/nwd-statistics-metrika.php collector runs separately under CLI PHP 7.3+ with cURL. Install privately and provide NWD_METRIKA_TOKEN via the job environment with read access to counter 114341229. Ensure the counter uses Moscow time. Use the same private directory for both processes. A periodic job can run hourly. The collector requests two 90-day reports and atomically replaces statistics/metrika.json only after verifying the totals. Reports older than 24 hours, incomplete or for a different counter are ignored. No scheduled job is installed by this change.
- Page indexing reads statistics/index.json from a separate export. The file must contain host equal to nwdelectricity.ru and a pages array. Each row has a relative path starting with one slash, a date (YYYY-MM-DD) and optional name, google, ya and bing text fields. Use В индексе for confirmed inclusion. Missing values display a dash. This branch does not query webmaster accounts automatically.

## Offline checks

Run from the repository root.

```sh
php scripts/test-panel-statistics.php
node scripts/test-panel-statistics.cjs
```

The PHP test is registered in the offline suite. The two tests use fixtures without production credentials, a database connection or network access.
