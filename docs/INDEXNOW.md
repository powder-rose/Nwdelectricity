# IndexNow on NWDElectricity

The PHP CLI runner at `tools/nwd-indexnow.php` replaces the Python runner on
Beget. It uses PHP 8.4 with cURL and DOM. It belongs outside public_html and
does not require a separate PHP web route or a database change.

## Install after merging and passing repository checks

Upload the exact merged Git blob to the account home directory (not public_html).
Use the explicit Beget runtime:

```sh
/usr/local/bin/php8.4 -l ~/Nwd-IndexNow.php
/usr/local/bin/php8.4 ~/Nwd-IndexNow.php --preview
/usr/local/bin/php8.4 ~/Nwd-IndexNow.php --install
```

Preview reads the sitemap and any existing private state without creating
files or submitting URLs. Installation never submits URLs; it publishes
the verification key and creates a baseline only if no baseline exists.
The runner, state, lock, key and last-run record live in
`~/.nwd-production/indexnow/`. The only new file in public_html is the
verification key text file. Existing keys and state are reused; conflicting
runner/key files are not overwritten. Stop on any error rather than resetting
the state.

In Beget CronTab, add one job (minutes `17,47`, other fields `*`).
Disable any previous Python IndexNow schedule before enabling the PHP job.
Do not change any other jobs. Command:

```sh
umask 077; /usr/local/bin/php8.4 "$HOME/.nwd-production/indexnow/nwd-indexnow.php" >> "$HOME/.nwd-production/indexnow/cron.log" 2>&1
```

The first ordinary run and later runs submit only additions and changed
nonempty lastmod values, at most 25 per execution. HTTP 200/202 advances
only the accepted batch, failures leave pending URLs in state. A missing
lastmod is not an edit; repeat edits with identical lastmod cannot be
detected. Removed URLs are not submitted. HTTP 202 means the receiving
endpoint accepted the request for validation, not that any URL is indexed.
A sitemap shrink of more than 25 percent requires investigation.
The runner refuses redirects and verifies TLS and the published key before
any submission. Never delete the state merely to clear an error.

Read `last-run.json` and `cron.log` in the private directory to verify jobs.
Keep a single active schedule. PHP installation and updates are separate from
the public site file-release manifest. To roll back, disable the IndexNow
CronTab job; retain the state/key and do not touch unrelated site files.

## Local checks

`scripts/test-indexnow.php` exercises the worker with fake responses and
temporary private files; it never sends real IndexNow requests. It is
registered as one PHP Quality Gate case. Use the existing PHP 7.3 and 8.4
gates before merging; PHP 8.4 is the production runtime.
