# Stayio — Hospitality Management System

ExtJS 7.7 (Classic) · PHP 8.4 · MySQL 8.4

Property management for CHAK Guest House: rooms, reservations, folios, F&B point
of sale, kitchen display, housekeeping, inventory and night audit.

---

## Running it locally

Everything below assumes WSL2 with PHP 8.4 and MySQL 8.4, which is how this
machine is set up.

### 1. Database

```bash
STAYIO_ADMIN_PASS='<mysql-admin-password>' sh tools/db-setup.sh
```

Creates the `stayio` database, imports [sql/01_schema.sql](sql/01_schema.sql)
then [sql/02_seed.sql](sql/02_seed.sql), creates the `stayio` application
account, and verifies it can connect. Re-running drops and rebuilds, so it is
safe to use to get back to a known state.

Override any of `STAYIO_ADMIN_USER`, `STAYIO_DB_NAME`, `STAYIO_DB_USER`,
`STAYIO_DB_PASS` if the defaults do not suit.

### 2. Web server

For development, PHP's built-in server needs no privileges:

```bash
php -S 0.0.0.0:8973 -t . tools/dev-server.php
```

Then open <http://127.0.0.1:8973/>.

[tools/dev-server.php](tools/dev-server.php) reproduces the `.htaccess` rewrite
that the built-in server ignores, and returns a real 404 for missing assets
rather than the shell — serving `index.html` for a missing `.js` makes
Ext.Loader report `Unexpected token '<'`, which tells you nothing about the
actual problem.

> The built-in server is single-threaded, so one open SSE connection blocks
> every other request. The KDS stream needs Apache or Nginx to be exercised
> properly — see [tools/serve-setup.sh](tools/serve-setup.sh), which needs root.

### 3. Sign in

`02_seed.sql` creates these accounts, but **none of them has a usable
password**: each hash is Argon2id over a random secret that was discarded, so
it matches nothing. Assign your own:

```bash
php tools/set-password.php --all --random
```

That prints the generated passwords and appends them to
`credentials.local.txt`, which is gitignored. On a host with phpMyAdmin but no
shell, add `--sql` to get `UPDATE` statements to paste in instead.

| Username | Role                 | Sees |
| -------- | -------------------- | ---- |
| `admin`  | System Administrator | Everything |
| `fdesk`  | Front Desk Agent     | Front Desk, Rooms |
| `fbmgr`  | F&B Manager          | POS, Kitchen, Inventory |
| `chef`   | Head Chef            | Kitchen, Inventory |
| `server` | F&B Server           | POS |
| `hk`     | Housekeeping Manager | Housekeeping, Rooms |
| `audit`  | Night Auditor        | Night Audit, Front Desk |

Earlier versions of this table published a password for each account, which is
why the seed no longer contains one: a credential written into a public
repository is public, and replacing it with a different published credential
changes nothing.

Terminal PIN sign-in for POS and kitchen screens is off until you turn it on
per account — a PIN issues the same session as a password, so it is not
something to seed:

```bash
php tools/set-password.php admin --random --pin=random
```

Failed attempts are rate limited: ten per username and address within fifteen
minutes, fifty per address across all usernames, and twenty PINs per address
within ten minutes. Successes clear the per-username count but not the
per-address ones — otherwise a single valid credential could be used to reset
the address limit and guess at everything else indefinitely. A blocked request
gets `429` with a `Retry-After` header. See
[api/config/auth.php](api/config/auth.php) to change the numbers.

Behind a reverse proxy or CDN, set `STAYIO_TRUSTED_PROXIES` to its addresses or
CIDR blocks. Left unset, every limit keys on the proxy's own address, so one
abusive client exhausts the allowance for everyone; forwarded headers are
ignored unless the immediate peer is listed, because `X-Forwarded-For` is a
request header anyone can invent.

The module buttons in the header are built from the signed-in user's
permissions, so each account sees only what it can actually use.

---

## Layout

```
api/                 PHP API — no Composer; a PSR-4 autoloader over Stayio\
  Core/              Router, Request, Response, DB, Model, Controller
  Http/Controllers/  One per resource
  Http/Middleware/   JWTAuthenticator
  Models/            Table gateways; SQL lives here, not in controllers
  Services/          Business logic — folio posting, room status, kitchen routing
  Stream/kds.php     SSE endpoint, served directly (not through the router)
app/                 ExtJS application (Classic toolkit)
  field/             Custom data field types
  model/ store/      Data layer
  util/              Session, Api, Constants, Formatters
  view/              One folder per module
sql/                 01_schema.sql, 02_seed.sql — import in that order
  _archive/          The two original partial drafts, kept for reference
docs/                Specification; _drafts/ holds unfinished sketches
tools/               db-setup.sh, dev-server.php, serve-setup.sh
ext/                 ExtJS SDK (gitignored; staged from ../ext-7.7.0)
```

### Where the important rules live

- **Money** is `DECIMAL` in MySQL, which PDO returns as a *string* so no float
  rounding happens in transit. Models declare those fields as
  `type: 'stayio-decimal'` and convert at the boundary. See
  [app/field/Decimal.js](app/field/Decimal.js).
- **The business date** is the property's operating date and is advanced only by
  the night audit, never by the clock. A charge posted at 01:00 belongs to the
  previous business date. Read it via `SystemConfig::businessDate()`, not
  `CURDATE()`.
- **The folio ledger is append-only.** Corrections are reversing entries; nothing
  updates or deletes a `folio_transactions` row. That is what makes the night
  audit trustworthy, and why `folio_balance_view` can detect drift.
- **Room status is two fields.** `status` answers "can I sell it?" and
  `housekeeping_status` answers "is it clean?". They move independently — a
  dirty room is still sellable if housekeeping can reach it before arrival.
- **Routes require authentication by default.** Only a
  `$router->group(['auth' => false], …)` block is public, so a route added
  without thought fails closed. See [api/routes.php](api/routes.php).
- **Permissions** are JSON arrays on `roles`. `'*'` is superuser; `'folio.*'`
  covers `folio.post`. The same strings drive `Session#can()` on the client,
  which only hides controls — the server check is the one that counts.

---

## Building for production

```bash
sencha app build production
```

Uses [app.json](app.json). Swap the two `<script>` tags at the foot of
[index.html](index.html) for the microloader tag noted in the comment there.

Production **must** set these, or `JWTService` refuses to start rather than
issue forgeable tokens:

| Variable              | Purpose |
| --------------------- | ------- |
| `STAYIO_ENV`          | Set to `production` |
| `STAYIO_JWT_SECRET`   | Unique signing secret |
| `STAYIO_DB_HOST/NAME/USER/PASS` | Database connection |
| `STAYIO_BASE_PATH`    | Only if served from a subdirectory |

Avoid `#` in any password that reaches a MySQL option file — the parser treats
it as a comment and silently truncates the value.

---

## Status

All eight modules work, each verified against the running API and in the
browser.

| Module | What it does |
| ------ | ------------ |
| **Front Desk** | Bookings, room assignment, check-in/out, day sheet, folios |
| **Rooms** | Inventory, two-field status with transition guards |
| **POS** | The Protech POS in full — till, orders, credit customers, products, stock, purchases, suppliers, cashbook, accounting, reports, sales dashboard, POS admin — plus charging a bill to a guest's room |
| **Kitchen** | Station board, order routing, allergy escalation, expo pass |
| **Housekeeping** | Task generation, four-step lifecycle with inspection, minibar to folio |
| **Night Audit** | Pre-flight checks, end-of-day close, run history |
| **Admin** | Users, roles, credential resets, session control, audit trail |
| **Auth** | JWT, PIN terminals, single-use refresh rotation, RBAC |

Optional demo data: `mysql stayio < sql/03_demo_inhouse.sql` puts three guests
in house so the desk, the ledger and the room-charge flow have something real
to work against. It is re-runnable and resets cleanly.

### Not built

Events and banqueting, laundry, OTA channel management and ITIMS all have
schema, and some have partial services, but no controllers. Their routes are
**not** registered, so nothing 500s — they simply are not there yet. The draft
sketches for BEO totals, venue conflicts and deposit schedules are parked in
`docs/_drafts/`.

Inventory is available through the POS rather than as a Stayio-native module.
That was deliberate: the POS ships working stock control, purchasing and
suppliers against `protech_pos`, and duplicating it would create two stock
ledgers to reconcile.

### Known rough edges

- The KDS board polls every five seconds rather than using the SSE endpoint.
  PHP's built-in development server is single-threaded, so one held-open SSE
  connection blocks every other request. Set `useSse: true` on
  `Stayio.view.kds.KdsBoard` behind Apache or Nginx.
- The POS keeps its own database and its own mysqli/ADOdb stack. The two halves
  meet at the folio, over a cross-database query, since both live on the same
  MySQL server.
