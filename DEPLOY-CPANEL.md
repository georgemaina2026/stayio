# Deploying Stayio to cPanel

Written for shared cPanel hosting, the same arrangement the Protech POS runs on
at `pos.protechconcepts.co.ke`.

Read the two blockers first. Both are things you cannot fix after uploading.

---

## Check these before you build anything

### 1. PHP 8.1 or newer

Thirty-two files use readonly promoted constructor properties, so **8.0 will not
parse them** — you would get a blank page, not a helpful error.

cPanel → **MultiPHP Manager** → select the domain → set **PHP 8.2** (or 8.1/8.3).
Then cPanel → **Select PHP Version** → **Extensions** and confirm these are
ticked:

| Extension | Needed for |
| --------- | ---------- |
| `pdo_mysql` | the whole API |
| `mysqli` | the POS subsystem, which predates PDO here |
| `json` | on by default in 8.x |
| `mbstring` | string handling |
| `curl` | ITIMS submission, M-Pesa |
| `gd` | QR codes on POS receipts |
| `openssl` | JWT signing |

### 2. MySQL 8.0+ or MariaDB 10.2+

This is the one that catches people out. Many cPanel accounts still run
**MySQL 5.7 or MariaDB 10.1**, and the schema will not import on either.

Two features require it:

- `WITH RECURSIVE` — used to open availability for a date range, in
  `sql/02_seed.sql`, `AvailabilityService` and `ReportingService`
- `DEFAULT (JSON_ARRAY())` — four columns in `sql/01_schema.sql`

Check before anything else. In **phpMyAdmin → SQL**:

```sql
SELECT VERSION();
```

MySQL below 8.0.13, or MariaDB below 10.2, means the import fails partway and
leaves a half-built database. Ask your host to upgrade; most can move an account
to a newer MySQL on request. Do not work around it by editing the schema —
recursive CTEs are load-bearing in availability, and rewriting them is a
different piece of work.

---

## 1. Build the release

Run this **locally**, not on the server. It needs Sencha Cmd, which shared
hosting does not have.

```bash
sh tools/build-release.sh 1.0.0
```

This produces `dist/` and `stayio-1.0.0.zip`.

**Do not skip this and upload the working tree.** In development the app loads
through `Ext.Loader` as several hundred separate script requests. That is fine
over localhost and fatal over shared hosting — the POS deployment stalled on
exactly this, taking so long to pull the framework that the boot watchdog fired
before the app had started. The production build collapses it into one bundle.

The script checks its own prerequisites first and refuses rather than producing
a broken bundle. Two things it may ask for:

**`ext/` must hold the SDK, not the runtime.** It is gitignored (~500MB), and
development only ever loads `ext/build/`, so it is easy to have an `ext/` that
runs the app perfectly and cannot build it. Stage the full SDK:

```bash
cp -r ../ext-7.7.0 ext
```

The SDK is a superset of the runtime, so development keeps working afterwards.
The version must match the one `workspace.json` declares (7.7.0.31); the script
compares them and stops if they differ, because building against different
sources than you develop against is how a production-only bug gets made.

**Sencha Cmd must be on PATH.** On Windows that is usually
`~/bin/Sencha/Cmd`.

The build ends with a set of checks on its own output — that `index.html` is
non-empty, that it loads a script, and that no unresolved `${...}` property
reached the file names. These exist because Sencha Cmd will write a **zero-byte
index.html and still report success**, which on the server looks exactly like a
correctly deployed blank page.

If `zip` is not installed the script falls back to PowerShell's
`Compress-Archive`, then to `tar.gz`. Whichever it used, it prints the path of
the archive it wrote.

---

## 2. Create the databases

cPanel → **MySQL® Databases**. Create two, because the POS keeps its own
care2x-derived schema:

| Create | Connect as |
| ------ | ---------- |
| `stayio` | `cpanelacct_stayio` |
| `protech_pos` | `cpanelacct_protech_pos` |

cPanel prefixes both the database and the user with your account name, and **the
prefix counts toward MySQL's 32-character limit** — so the name you type is not
the name you connect to. Copy the full names exactly as cPanel shows them.

Create one user, give it ALL PRIVILEGES on both, and keep the password to hand.
Avoid `#` in it: MySQL option files read `#` as a comment and silently truncate
the value, which produces an access-denied error that looks like a wrong
password.

---

## 3. Upload

cPanel → **File Manager**, or SFTP.

**Prefer a subdomain** (`stayio.yourdomain.co.ke` → `public_html/stayio`) over a
subdirectory. A subdomain means the app sits at a document root, which is the
arrangement everything here assumes — relative asset paths resolve, and the API
sits at `/api` with nothing to strip.

Upload `stayio-1.0.0.zip` into the document root and use File Manager's
**Extract**. Uploading the unzipped tree file-by-file over shared hosting takes
a very long time; a single zip does not.

Afterwards the root should contain `index.html`, `api/`, `pos/`, `sql/`,
`resources/`, `classic/` and `.htaccess`.

---

## 4. Import the schema

phpMyAdmin → select the `stayio` database → **Import**, in this order:

1. `sql/01_schema.sql` — tables, views, procedures, triggers
2. `sql/02_seed.sql` — roles, outlets, users, room types, rooms, menu, stock
3. `sql/04_permissions_update.sql` — per-role permission grants
4. `sql/05_ledger.sql` — general ledger and credit customers
5. `sql/06_rate_limiting.sql` — failed-attempt limits on sign-in

Step 5 is included in `01_schema.sql` for a fresh import, so running it is only
strictly necessary on a database created before it existed. It is harmless to
run either way. Skipping it does not break anything — the limiter fails open —
but it does mean `/api/auth/pin` accepts unlimited guesses at a six-digit
credential, and `/api/health` will say `"rate_limiting":"off"`.

If phpMyAdmin times out on the first file, use **cPanel → Terminal** if your
host offers it:

```bash
mysql -u cpanelacct_stayio -p cpanelacct_stayio < sql/01_schema.sql
```

For the POS, import `pos/sql/protech_pos.sql` into the second database if you
are carrying its data across. Skip it if you are not using the POS.

Then **delete the `sql/` directory from the server.** The `.htaccess` blocks it,
but a schema dump has no business on a public host once imported.

---

## 5. Configure

The application reads its settings from environment variables, and **cPanel
gives PHP no environment** — so every one of them would come back empty and the
app would fall back to development defaults. Use the config file instead:

```bash
cp api/config/local.example.php api/config/local.php
```

Edit it with File Manager and set:

```php
'database' => [
    'host'     => 'localhost',
    'database' => 'cpanelacct_stayio',
    'username' => 'cpanelacct_stayio',
    'password' => 'the password from step 2',
],
'jwt' => [
    'secret' => '<64 hex characters, unique to this host>',
],
```

Generate the secret locally:

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

**This step is not optional.** The application refuses to issue tokens while the
secret is left at the shipped placeholder on any host that is not plainly local,
and says so in the response — tokens anyone can forge are worse than an outage.
If you see this, `local.php` is missing or unedited:

```json
{"success":false,"error":"A unique JWT signing secret must be configured before this host can issue tokens..."}
```

The POS needs the same treatment, for the same reason:

```bash
cp pos/api/config/local.example.php pos/api/config/local.php
```

Set at least the password for the `pos_app` account there. **There is no
fallback**: `conn.php` deliberately ships without a default password, because a
default would be one published in the repository and used on precisely the
hosts that cannot set an environment variable. If it is missing the POS answers
in plain text saying so, rather than failing as a blank 500.

Create the account itself with `tools/pos-db-user.sh`, and copy
`pos/api/config/mpesa.php.example` to `mpesa.php` with your Daraja credentials
if you are taking M-Pesa.

---

## 6. Set the passwords

`sql/02_seed.sql` creates seven accounts, **none of which can be signed in
to**. Every hash in it is Argon2id over a random secret that was discarded, so
there is nothing to guess and nothing to change — but there is also no way in
until you assign passwords.

If the host gives you a shell (cPanel → **Terminal**):

```bash
php tools/set-password.php --all --random
```

Most shared accounts do not. Run it locally with `--sql` instead, which needs
no database connection:

```bash
php tools/set-password.php --all --random --sql
```

It prints the passwords, and `UPDATE` statements to paste into phpMyAdmin →
**SQL**. Keep the passwords: they are not recoverable from the statements. They
are also appended to `credentials.local.txt`, which is gitignored — do not
upload that file.

PIN sign-in for POS and kitchen terminals is off until you enable it per
account. A PIN issues the same session as a password, so treat it as one:

```bash
php tools/set-password.php chef --random --pin=random
```

Thereafter **Admin → Users → Reset password** handles rotation from inside the
application, and revokes that user's sessions as it goes.

---

## 7. Check it works

Open the site. You should get the login screen.

If something is wrong, in this order:

| Symptom | Cause |
| ------- | ----- |
| Blank white page | PHP version too low, or a parse error. Check cPanel → **Errors**. |
| "Startup failed … Ext is not defined" | The page was opened from a subdirectory, or the build was skipped. |
| 500 on login, JSON message about the signing secret | `local.php` missing or unedited — step 5. |
| 500 on login, "Internal server error" | Database credentials. Check cPanel → **Errors** for the PDO message. |
| Login works, every module empty | `.htaccess` not applied. Ask your host to confirm `AllowOverride All`. |
| Very slow first load | `mod_deflate` not enabled. Ask your host — the bundle is ~2MB uncompressed. |

The API answers a health check without authentication:

```
https://stayio.yourdomain.co.ke/api/health
```

`{"success":true,"data":{"status":"ok","database":"ok"}}` means PHP and MySQL are
both reachable, which isolates most of the table above.

---

## 8. Schedule the background work

cPanel → **Cron Jobs**. Neither is required for the app to function, but both
are needed for the integrations to do anything:

```
# ITIMS submissions, every 15 minutes
*/15 * * * * cd ~/public_html/stayio && php tools/queue-worker.php itims

# OTA availability push, every 5 minutes
*/5 * * * * cd ~/public_html/stayio && php tools/queue-worker.php ota
```

Adjust the path, and use the **full path to the 8.x binary** — cPanel's default
`php` is often an older version than the one your domain is set to:

```
/opt/cpanel/ea-php82/root/usr/bin/php
```

---

## What will not work on shared hosting

Worth knowing before you promise any of it:

- **The kitchen display's SSE stream.** Shared hosting kills long-running
  requests, usually within 30–120 seconds. The KDS board polls every five
  seconds instead and works fine; leave `useSse` off.
- **M-Pesa callbacks** need a public HTTPS URL that Safaricom can reach. A
  subdomain with Let's Encrypt (cPanel → **SSL/TLS Status** → AutoSSL) satisfies
  this.
- **Long imports and reports** run into `max_execution_time`, typically 30s. The
  night audit is fine; a year-end report over a large property may not be.

---

## Releasing an update

```bash
sh tools/build-release.sh 1.0.1
```

Upload and extract over the existing root. `local.php` and
`pos/api/config/mpesa.php` are excluded from the build, so your configuration
survives — that is deliberate.

`index.html` is served with `no-cache` and the built assets are fingerprinted,
so a release takes effect on the next page load without anyone clearing a cache.
