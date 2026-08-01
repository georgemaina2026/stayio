#!/bin/sh
# ---------------------------------------------------------------------------
# Copies Protech POS into Stayio as the `pos/` subsystem.
#
#   sh tools/sync-pos.sh [source-dir]     default source: /mnt/c/apps/pos
#
# Written as a script rather than done by hand so re-syncing after upstream POS
# changes is one command, and so the transformations applied are documented
# rather than being invisible manual edits.
#
# What is copied:  app api classes m resources sql
# What is not:     dist/ and the release .zip files (a built artefact and 22MB
#                  of archives — Stayio builds its own), plus the POS's own
#                  index.html, app.js and workspace.json, which are replaced by
#                  Stayio's shell.
#
# Transformations applied afterwards:
#   1. url: 'api/...'  ->  url: 'pos/api/...'
#      The POS views hardcode 77 relative API paths. Served from Stayio's root
#      those would resolve to Stayio's own /api front controller, which knows
#      nothing of POS tasks and would answer 404 or 500 for every call.
#   2. The Font Awesome @font-face src in resources/css/fa.css is repointed
#      from the absolute /ext-7.7.0/... symlink path (which only exists in the
#      standalone POS webroot) to Stayio's staged copy under ext/.
# ---------------------------------------------------------------------------
set -e

SRC="${1:-/mnt/c/apps/pos}"
DEST=$(cd "$(dirname "$0")/.." && pwd)/pos

if [ ! -d "$SRC/app" ]; then
    echo "Source does not look like the POS: $SRC" >&2
    exit 1
fi

echo "==> Source:      $SRC"
echo "==> Destination: $DEST"

mkdir -p "$DEST"

for DIR in app api classes m resources sql; do
    if [ -d "$SRC/$DIR" ]; then
        printf '    copying %-10s ' "$DIR"
        rm -rf "$DEST/$DIR"
        cp -r "$SRC/$DIR" "$DEST/$DIR"
        echo "$(find "$DEST/$DIR" -type f | wc -l) files"
    fi
done

# Reference docs travel with the code; they describe the POS's own deployment.
for FILE in README.md DEPLOYMENT.md; do
    [ -f "$SRC/$FILE" ] && cp "$SRC/$FILE" "$DEST/UPSTREAM-$FILE"
done

echo "==> Rewriting API paths in POS views"
BEFORE=$(grep -rl "url: *'api/" "$DEST/app" --include=*.js 2>/dev/null | wc -l)

# Only the leading 'api/ is rewritten, so an already-migrated tree is a no-op.
find "$DEST/app" -name '*.js' -type f -exec \
    sed -i "s|url: *'api/|url: 'pos/api/|g" {} +

AFTER=$(grep -rc "url: 'pos/api/" "$DEST/app" --include=*.js 2>/dev/null | awk -F: '{s+=$2} END {print s+0}')
echo "    $BEFORE files touched, $AFTER call sites now point at pos/api/"

# Anything still relative would silently hit Stayio's front controller.
STRAY=$(grep -rn "url: *'api/" "$DEST/app" --include=*.js 2>/dev/null | wc -l)
if [ "$STRAY" -gt 0 ]; then
    echo "!!  $STRAY call sites still use a bare api/ path:" >&2
    grep -rn "url: *'api/" "$DEST/app" --include=*.js >&2
    exit 1
fi

echo "==> Demoting the POS shell from Viewport to Container"
# ProtechPos.view.Main is an Ext.container.Viewport, which sizes itself to the
# browser window and cannot be nested. Inside Stayio it lives in a card with
# layout:'fit', where a plain Container behaves identically — so the POS keeps
# its own tile launcher, topbar and all twelve modules, and becomes one module
# within Stayio rather than being reproduced by hand.
if [ -f "$DEST/app/view/Main.js" ]; then
    sed -i "s|extend: *'Ext.container.Viewport'|extend: 'Ext.container.Container'|" \
        "$DEST/app/view/Main.js"
    grep -n "extend:" "$DEST/app/view/Main.js" | head -1 | sed 's/^/    /'
fi

echo "==> Repointing Font Awesome font path"
if [ -f "$DEST/resources/css/fa.css" ]; then
    # /ext-7.7.0/... only resolves in the standalone POS webroot, where it is a
    # symlink. Stayio stages the framework at ext/ instead.
    sed -i "s|/ext-7.7.0/|/ext/|g" "$DEST/resources/css/fa.css"
    grep -o "url([^)]*)" "$DEST/resources/css/fa.css" | head -2 | sed 's/^/    /'
fi

echo "==> Done. POS subsystem is at pos/"
echo "    Its API still talks to the protech_pos database via pos/api/conn.php."
