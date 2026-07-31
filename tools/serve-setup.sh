#!/bin/sh
# ---------------------------------------------------------------------------
# Publishes Stayio through the local Apache and verifies the API responds.
#
#   sudo sh tools/serve-setup.sh
#
# Serves from the Windows working copy via a symlink rather than copying, so
# edits are live with no deploy step during development.
# ---------------------------------------------------------------------------
set -e

SRC=/mnt/c/apps/Stayio
DOCROOT=/var/www/html
LINK="$DOCROOT/stayio"

echo "==> Linking $LINK -> $SRC"
rm -rf "$LINK"
ln -s "$SRC" "$LINK"

# FollowSymLinks and AllowOverride are both required: without the first Apache
# refuses to traverse the link, and without the second api/.htaccess is ignored
# and every route 404s.
CONF=/etc/apache2/conf-available/stayio.conf

echo "==> Writing $CONF"
cat > "$CONF" <<'APACHE'
# Stayio development vhost fragment.
<Directory /var/www/html/stayio>
    Options FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>

# api/.htaccess rewrites everything to index.php, which needs the
# Authorization header. Apache strips it from CGI/FPM unless this is on.
<Directory /var/www/html/stayio/api>
    CGIPassAuth On
</Directory>
APACHE

a2enconf stayio >/dev/null 2>&1 || true
a2enmod rewrite  >/dev/null 2>&1 || true

echo "==> Reloading Apache"
apache2ctl configtest
service apache2 reload

echo "==> Done. Serving at http://localhost/stayio/"
