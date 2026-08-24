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

if [ ! -d "$HERE/ext" ]; then
    echo "!!  ext/ is missing. It is gitignored; stage the SDK first:" >&2
    echo "!!      cp -r ../ext-7.7.0 ext" >&2
    exit 1
fi

if ! command -v sencha >/dev/null 2>&1; then
    echo "!!  Sencha Cmd is not on PATH." >&2
    echo "!!  Without it the app would ship in development mode: several hundred" >&2
    echo "!!  separate script requests, which shared hosting will not serve fast" >&2
    echo "!!  enough for the app to start." >&2
    exit 1
fi

rm -rf "$DIST"
mkdir -p "$DIST"

# --- Frontend --------------------------------------------------------------

echo "==> Building the frontend (sencha app build production)"
cd "$HERE"
sencha app build production

BUILT="$HERE/build/production/Stayio"

if [ ! -f "$BUILT/index.html" ]; then
    echo "!!  The build produced no index.html at $BUILT" >&2
    exit 1
fi

echo "==> Copying the built frontend"
cp -r "$BUILT/." "$DIST/"

# --- Backend ---------------------------------------------------------------

echo "==> Copying the API"
cp -r "$HERE/api" "$DIST/api"

# Never ship the local config: it holds this machine's credentials, and the
# example is what the target host copies from.
rm -f "$DIST/api/config/local.php"
rm -rf "$DIST/api/logs"

echo "==> Copying the POS subsystem"
cp -r "$HERE/pos" "$DIST/pos"
rm -f "$DIST/pos/api/config/mpesa.php"
rm -rf "$DIST/pos/api/logs"
mkdir -p "$DIST/pos/api/logs"

echo "==> Copying schema and reference data"
mkdir -p "$DIST/sql"
cp "$HERE/sql/01_schema.sql" "$HERE/sql/02_seed.sql" \
   "$HERE/sql/04_permissions_update.sql" "$DIST/sql/"

# The demo guests are development fixtures, not something to seed a real
# property with.
echo "    (03_demo_inhouse.sql deliberately excluded — development fixture)"

# --- Server configuration --------------------------------------------------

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
  1. cp api/config/local.example.php api/config/local.php  and fill it in
  2. import sql/01_schema.sql then 02_seed.sql then 04_permissions_update.sql
  3. change every seeded password

The application refuses to issue tokens until jwt.secret is set to a unique
value, so step 1 is not optional.
EOF

# --- Package ---------------------------------------------------------------

cd "$DIST"
ZIP="$HERE/stayio-$VERSION.zip"
rm -f "$ZIP"

if command -v zip >/dev/null 2>&1; then
    zip -qr "$ZIP" .
    echo "==> $ZIP  ($(du -h "$ZIP" | cut -f1))"
else
    echo "!!  zip is not installed; dist/ is ready to upload as-is." >&2
fi

echo "==> dist/ is $(du -sh "$DIST" | cut -f1)"
echo "==> Done."
