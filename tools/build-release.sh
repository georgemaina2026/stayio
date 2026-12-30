#!/bin/sh
# ---------------------------------------------------------------------------
# Packages Stayio for cPanel (or any plain LAMP host).
#
#     sh tools/build-release.sh [version]
#
# Produces dist/ and stayio-<version>.zip, containing only what the server
# needs to run.
#
# The important step is the Sencha production build. In development the app
# loads through Ext.Loader as several hundred individual .js requests, which is
# fine over localhost and ruinous over shared hosting — the sibling POS
# deployment stalled on exactly this, taking so long to pull the framework that
# the boot watchdog fired before the app started. The build collapses all of it
# into one bundle.
# ---------------------------------------------------------------------------
set -e

VERSION="${1:-$(date +%Y.%m.%d)}"
HERE=$(cd "$(dirname "$0")/.." && pwd)
DIST="$HERE/dist"

echo "==> Stayio release $VERSION"

# --- Preflight -------------------------------------------------------------

# ext/ must be the SDK, not the trimmed runtime.
#
# Development mode only ever loads ext/build/, so it is easy to end up with an
# ext/ that contains build/ and nothing else — the app runs perfectly and the
# build then fails with "Unable to load required framework: ext@null", which
# does not obviously point back to here. Checking for the directory is not
# enough; check for the parts only the SDK carries.
if [ ! -d "$HERE/ext" ] || [ ! -f "$HERE/ext/package.json" ] || [ ! -d "$HERE/ext/cmd" ]; then
    if [ -d "$HERE/ext/build" ] && [ ! -f "$HERE/ext/package.json" ]; then
        echo "!!  ext/ holds only the prebuilt runtime that development mode loads." >&2
        echo "!!  A production build needs the full SDK: framework sources under" >&2
        echo "!!  classic/ and Cmd support files under cmd/." >&2
    else
        echo "!!  ext/ is missing or incomplete. It is gitignored (~500MB)." >&2
    fi
    echo "!!" >&2
    echo "!!  Stage the SDK named in workspace.json:" >&2
    echo "!!      cp -r ../ext-7.7.0 ext" >&2
    echo "!!" >&2
    echo "!!  The SDK is a superset of the runtime, so development mode keeps" >&2
    echo "!!  working afterwards." >&2
    exit 1
fi

if [ ! -f "$HERE/workspace.json" ]; then
    echo "!!  workspace.json is missing — Sencha Cmd cannot resolve the framework" >&2
    echo "!!  without it and fails with \"ext@null\"." >&2
    exit 1
fi

# A framework version other than the one workspace.json declares builds against
# different sources than development runs against, which is how a bug that only
# appears in production gets made.
# Read both versions without sed backreferences: pull the quoted value out
# with grep -o, which keeps this readable and avoids escaping the pattern
# through two layers.
ext_version() {
    sed 's://.*::' "$1" | grep -A3 '"ext"' | grep '"version"'          | grep -o '[0-9][0-9.]*' | head -1
}

WANT=$(ext_version "$HERE/workspace.json")
HAVE=$(grep -m1 '"version"' "$HERE/ext/package.json" | grep -o '[0-9][0-9.]*' | head -1)

if [ -n "$WANT" ] && [ -n "$HAVE" ] && [ "$WANT" != "$HAVE" ]; then
    echo "!!  Framework version mismatch:" >&2
    echo "!!      workspace.json expects $WANT" >&2
    echo "!!      ext/ provides         $HAVE" >&2
    echo "!!  Stage the matching SDK, or update workspace.json if the move is" >&2
    echo "!!  deliberate." >&2
    exit 1
fi

echo "==> Framework: ext $HAVE"

if ! command -v sencha >/dev/null 2>&1; then
    echo "!!  Sencha Cmd is not on PATH." >&2
    echo "!!  Without it the app would ship in development mode: several hundred" >&2
    echo "!!  separate script requests, which shared hosting will not serve fast" >&2
    echo "!!  enough for the app to start." >&2
    exit 1
fi

rm -rf "$DIST"
mkdir -p "$DIST"

# Clear the previous Sencha output too. A failed build leaves partial
# artifacts behind, and the copy step below cannot tell them from fresh
# ones - an earlier run here shipped directories literally named
# "${build.id}" that a broken config had produced.
rm -rf "$HERE/build/production"

# --- Frontend --------------------------------------------------------------

echo "==> Building the frontend (sencha app build production)"
cd "$HERE"

# Sencha Cmd reports some failures as an [ERR] line while still exiting 0, so
# set -e alone will not stop the script — it would go on to package a dist/
# with no application in it. Check the log as well as the exit status.
BUILD_LOG="$HERE/build-release.log"
# $? after a pipeline is tee’s status, not the build’s, so carry the real
# one out through a file. POSIX sh has no PIPESTATUS.
STATUS_FILE="$HERE/.sencha-status"
rm -f "$STATUS_FILE"
set +e
{ sencha app build production 2>&1; echo $? > "$STATUS_FILE"; } | tee "$BUILD_LOG"
set -e
SENCHA_STATUS=$(cat "$STATUS_FILE" 2>/dev/null || echo 1)
rm -f "$STATUS_FILE"

if [ "$SENCHA_STATUS" -ne 0 ] || grep -q '^\[ERR\]' "$BUILD_LOG"; then
    echo "!!  The Sencha build failed. The log is at $BUILD_LOG" >&2
    grep '^\[ERR\]' "$BUILD_LOG" >&2 || true
    exit 1
fi

BUILT="$HERE/build/production/Stayio"

if [ ! -f "$BUILT/index.html" ]; then
    echo "!!  The build produced no index.html at $BUILT" >&2
    exit 1
fi

# An existing index.html is not the same as a working one. Sencha Cmd
# writes a ZERO-BYTE page, with only a warning, when it cannot find the
# element it injects the application into - so the build "succeeds" and
# the result is a blank screen on the server. Check the content.
if [ ! -s "$BUILT/index.html" ]; then
    echo "!!  The built index.html is empty." >&2
    echo "!!  Cmd could not find <script id=\"microloader\"> in the input" >&2
    echo "!!  page named by production.indexHtmlPath in app.json." >&2
    exit 1
fi

if ! grep -q "<script" "$BUILT/index.html"; then
    echo "!!  The built index.html loads no script, so it cannot start." >&2
    exit 1
fi

# Unresolved Ant properties reach the output as literal directory names.
if ls "$BUILT" | grep -q "[$]{"; then
    echo "!!  Unresolved build properties in the output:" >&2
    ls "$BUILT" | grep "[$]{" >&2
    exit 1
fi

echo "==> Copying the built frontend"
cp -r "$BUILT/." "$DIST/"

# --- Backend ---------------------------------------------------------------

# Note the trailing "/." on every source below.
#
# "cp -r src dst" copies src INTO dst when dst already exists, giving
# dst/src. The Sencha build emits pos/resources/css into its output (those
# stylesheets are in the manifest), so $DIST/pos exists by the time this
# runs and the plain form produced dist/pos/pos - burying chart.umd.min.js
# and every POS font one level too deep. The build still reported success.
# "src/." copies the contents and behaves the same either way.
echo "==> Copying the API"
mkdir -p "$DIST/api"
cp -r "$HERE/api/." "$DIST/api/"

# Never ship the local config: it holds this machine's credentials, and the
# example is what the target host copies from.
rm -f "$DIST/api/config/local.php"
rm -rf "$DIST/api/logs"

echo "==> Copying the POS subsystem"
mkdir -p "$DIST/pos"
cp -r "$HERE/pos/." "$DIST/pos/"
rm -f "$DIST/pos/api/config/mpesa.php"
# Same reasoning as api/config/local.php: this host's POS credentials
# must not travel with the release. The target copies the example.
rm -f "$DIST/pos/api/config/local.php"
rm -rf "$DIST/pos/api/logs"
mkdir -p "$DIST/pos/api/logs"

echo "==> Copying the tools the host needs"
mkdir -p "$DIST/tools"

# An allowlist, not `cp -r tools`.
#
# The release shipped no tools/ at all, while RELEASE.txt, DEPLOY-CPANEL.md and
# the seed comment all told the operator to run `php tools/set-password.php` on
# the server -- against a file that was not there. Since the seed deliberately
# ships accounts nobody can sign in to, that left no way in.
#
# Copied wholesale it would also carry db-setup.sh, which DROPs the database
# and rebuilds it from the seed. That belongs nowhere near a host holding real
# reservations, and a production webroot is exactly where someone would find it
# and try it.
for TOOL in set-password.php queue-worker.php pos-db-user.sh; do
    cp "$HERE/tools/$TOOL" "$DIST/tools/"
    echo "    $TOOL"
done

echo "    (db-setup.sh, build-release.sh, dev-server.php, serve-setup.sh and"
echo "     sync-pos.sh are development tools and stay out of the release)"

echo "==> Copying schema and reference data"
mkdir -p "$DIST/sql"

# Every numbered file, not a hand-listed subset.
#
# This shipped 01, 02 and 04 only, so a release carried no general ledger and
# no rate limiting: the Accounting module's GL tabs queried tables that were
# never created, and sign-in accepted unlimited guesses. The same hardcoded
# list had already gone stale in tools/db-setup.sh.
for FILE in $(ls "$HERE"/sql/[0-9][0-9]_*.sql | sort); do
    cp "$FILE" "$DIST/sql/"
    echo "    $(basename "$FILE")"
done

# --- Server configuration --------------------------------------------------

# Spot-check files the app cannot start without. Every one of these has
# been missing from a build that otherwise reported success.
for required in \
    "index.html" \
    "app.js" \
    "api/index.php" \
    "api/bootstrap.php" \
    "pos/api/conn.php" \
    "pos/resources/chart.umd.min.js" \
    "sql/01_schema.sql"
do
    if [ ! -s "$DIST/$required" ]; then
        echo "!!  Missing or empty in the release: $required" >&2
        exit 1
    fi
done

if [ -d "$DIST/pos/pos" ] || [ -d "$DIST/api/api" ]; then
    echo "!!  A directory was copied into itself (dist/pos/pos or"  >&2
    echo "!!  dist/api/api). The copy steps above need src/. form." >&2
    exit 1
fi

echo "==> Writing .htaccess"

cat > "$DIST/.htaccess" <<'HTACCESS'
# Stayio — Apache configuration for shared hosting.
# Requires AllowOverride All on the document root, which cPanel grants.

<IfModule mod_rewrite.c>
    RewriteEngine On

    # The SSE stream must reach the file directly: the router's
    # single-response lifecycle cannot model a held-open connection.
    RewriteCond %{REQUEST_FILENAME} -f
    RewriteRule ^api/Stream/kds\.php$ - [L]

    # Everything else under /api goes through the front controller.
    RewriteRule ^api/ api/index.php [QSA,L]

    # The POS keeps its own flat endpoints; leave real files alone.
    RewriteCond %{REQUEST_FILENAME} -f [OR]
    RewriteCond %{REQUEST_FILENAME} -d
    RewriteRule ^ - [L]

    # A missing FILE is a 404, not the shell.
    #
    # Without this every absent asset answers 200 with the HTML of index.html.
    # A stylesheet that 404s is obvious in the console; one that returns HTML
    # with a 200 is silently ignored by the browser and the page just renders
    # unstyled. That is exactly how a landing page uploaded here with its own
    # relative asset paths looked like a broken application rather than a
    # missing file.
    #
    # Matched on extension, so client-side routes -- which have none -- still
    # reach the shell below.
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule \.(css|js|map|png|jpe?g|gif|svg|webp|ico|woff2?|ttf|eot|json|txt|xml|md|html?|pdf|zip|gz|tar|sql|log|bak)$ - [R=404,L]

    # Any other path is a client-side route: serve the shell.
    RewriteRule ^ index.html [L]
</IfModule>

# Compression. The single largest cause of a failed first load on shared
# hosting is an uncompressed framework bundle: the POS deployment served 2.35MB
# at roughly 38KB/s and the boot watchdog fired before the app existed.
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml
    AddOutputFilterByType DEFLATE application/javascript application/x-javascript
    AddOutputFilterByType DEFLATE application/json application/xml
    AddOutputFilterByType DEFLATE image/svg+xml
</IfModule>

<IfModule mod_expires.c>
    ExpiresActive On
    # The build fingerprints its assets, so a long cache is safe for them.
    ExpiresByType application/javascript "access plus 1 year"
    ExpiresByType text/css              "access plus 1 year"
    ExpiresByType font/woff2            "access plus 1 year"
    ExpiresByType image/png             "access plus 30 days"
    ExpiresByType image/svg+xml         "access plus 30 days"
    # index.html must never be cached, or a release ships and nobody sees it.
    ExpiresByType text/html             "access plus 0 seconds"
</IfModule>

<IfModule mod_headers.c>
    # Caching via mod_headers as well as mod_expires below.
    #
    # mod_expires is not enabled on every cPanel account -- it is off on the
    # one this ships to, so the 597 KB gzipped bundle was being refetched on
    # every visit while the mod_expires block sat there doing nothing.
    # mod_headers is enabled there, so this is the one that actually bites.
    #
    # Safe because the build fingerprints these filenames: a new release is a
    # new URL, so a year-long cache is never stale.
    <FilesMatch "\.(css|js|woff2?|ttf|eot|svg|png|jpe?g|gif|webp|ico)$">
        Header set Cache-Control "public, max-age=31536000, immutable"
    </FilesMatch>

    # index.html must never be cached, or a release ships and nobody sees it.
    <FilesMatch "^index\.html$">
        Header set Cache-Control "no-cache, must-revalidate"
    </FilesMatch>

    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
    # Do not cache API responses: a cached folio balance is a wrong one.
    <FilesMatch "^index\.php$">
        Header always set Cache-Control "no-store"
    </FilesMatch>
</IfModule>

# Nothing below these is a public endpoint.
RedirectMatch 404 ^/sql/
# The PHP tools refuse to run over HTTP themselves, but pos-db-user.sh is a
# static file: Apache would hand out its contents verbatim, including the
# MySQL statements it runs.
RedirectMatch 404 ^/tools/
# tools/set-password.php writes the generated passwords here and chmods it
# 0600, so Apache cannot read it and answers 403. That is one permission bit
# away from publishing a list of passwords, so block the path as well.
RedirectMatch 404 ^/credentials\.local\.txt$
RedirectMatch 404 ^/api/(Core|Http|Models|Services|Support|config)/
RedirectMatch 404 ^/pos/(classes|sql)/
RedirectMatch 404 ^/pos/api/(config|logs)/
RedirectMatch 404 /\.(git|env)

Options -Indexes
HTACCESS

# --- Notes travelling with the build --------------------------------------

cat > "$DIST/RELEASE.txt" <<EOF
Stayio $VERSION
Built $(date '+%Y-%m-%d %H:%M:%S')

Requires PHP 8.1 or newer and MySQL 8.0+ / MariaDB 10.2+.
See DEPLOY-CPANEL.md in the repository for the full procedure.

Before this will serve a request:

  1. cp api/config/local.example.php api/config/local.php  and fill in the
     database credentials and a unique jwt.secret
  2. cp pos/api/config/local.example.php pos/api/config/local.php  and set the
     POS database password
  3. import the SQL in numeric order:

       01_schema.sql            tables, views, procedures, triggers
       02_seed.sql              property, roles, users, rooms, rate plans, menu
       03_demo_inhouse.sql      SAMPLE DATA - resident guests, open folios,
                                reservations. Import it for a demo; skip it for
                                a real property.
       04_permissions_update.sql per-role permission grants
       05_ledger.sql            general ledger, chart of accounts, credit customers
       06_rate_limiting.sql     failed-sign-in limits

  4. set the account passwords - every account in 02_seed.sql ships with a hash
     nobody knows, so none of them can be signed in to until you do:

       php tools/set-password.php --all --random --sql

     Run that locally, keep the passwords it prints, and paste the UPDATE
     statements into phpMyAdmin.

Steps 1 and 2 are not optional: the application refuses to issue tokens while
jwt.secret is the shipped placeholder, and neither database connects without a
password. Step 4 is not optional either - there is no default login.
EOF

# --- Package ---------------------------------------------------------------

cd "$DIST"
ZIP="$HERE/stayio-$VERSION.zip"
rm -f "$ZIP"

# A single archive matters: extracting one zip in cPanel File Manager takes
# seconds, where uploading this tree file by file over shared hosting takes
# a very long time. Fall back through what is actually available rather
# than leaving the user to upload 18MB of loose files.
if command -v zip >/dev/null 2>&1; then
    zip -qr "$ZIP" .
elif command -v powershell >/dev/null 2>&1 && command -v cygpath >/dev/null 2>&1; then
    # Git Bash paths are POSIX ("/c/apps/..."); PowerShell needs the
    # Windows form, and rejects the other with a path-not-found error
    # that names a path nobody wrote.
    echo "    (zip not installed; using PowerShell Compress-Archive)"
    WIN_DIST=$(cygpath -w "$DIST")
    WIN_ZIP=$(cygpath -w "$ZIP")
    powershell -NoProfile -Command "Compress-Archive -Path '$WIN_DIST\*' -DestinationPath '$WIN_ZIP' -Force" >/dev/null
elif command -v tar >/dev/null 2>&1; then
    ZIP="$HERE/stayio-$VERSION.tar.gz"
    rm -f "$ZIP"
    echo "    (no zip available; writing a tar.gz instead)"
    tar -czf "$ZIP" .
else
    echo "!!  No archiver found; dist/ is ready to upload as-is." >&2
    ZIP=""
fi

if [ -n "$ZIP" ] && [ -f "$ZIP" ]; then
    echo "==> $ZIP  ($(du -h "$ZIP" | cut -f1))"
fi

echo "==> dist/ is $(du -sh "$DIST" | cut -f1)"
echo "==> Done."
