# Service 016 — single-line power supply diagrams

The existing URL `/services/razrabotka-odnolineynoy-shemy/` keeps its
native DIAFAN rewrite and record ID. The approved visual mock is rendered
server-side, with a scoped overlay on the shared service shell, including
the original callback include, native feedback form 27, lead queue,
attribution, deduplication and existing frontend behaviour. The new
service identifier is `single-line`. Source for form metadata, success
and failure copy is `single_line_content.php`.

The illustrations show equipment categories, not customer documents.
Three report illustrations are reused directly from the tehotchet sprite.
The WebP hero is a generated temporary illustration approved for the
mock, not a photograph of a customer installation. Replace it with an
approved authentic photograph before production if required by the brief.
There is no fabricated example of an actual completed diagram.

## Local installation only

Run in the existing isolated Docker lab, which must use MySQL service
`db`, not a production database. Sync the changed repository files into
the lab's site snapshot first. Run:

```sh
php scripts/install-single-line.php --check --bootstrap-local
php scripts/install-single-line.php --bootstrap-local --backup=/tmp/private-directory/database.json
```

Set `NWD_LOCAL=1` for both commands. The backup directory must exist
outside the document root. `--bootstrap-local` permits creating the page
only in a local test DB if it is absent. Existing public rows, IDs and
sitemap entries are retained. The installer refuses an unexpected DB
host, non-transactional tables, an ambiguous rewrite, missing native
form fields, or unexpected price rows. Preflight does not write.
The price transformation replaces only the two existing document
development rows for 10,500 and 5,100 RUB with one linked entry at
"от 2 000 ₽", one small electrical panel, final PDF. Other price text
and row attributes are preserved. Both updates share one transaction.
The backup supports `--rollback=/tmp/private-directory/database.json`
and checks the live record fingerprint before restoration.

The new URL uses a minimal PriceSpecification instead of a fixed
price for every diagram. The service and prices page use the same
minimum price from the approved brief.

Run the existing PHP and frontend Quality Gate suites. No new suite
entries are required: the feedback contract, integrated feedback,
native service render and existing migration/price fixtures cover
the new mode. Production release preparation and live acceptance,
including a database backup and review of the production native
record, are intentionally separate from this local-only installer.
