#!/bin/sh
# ---------------------------------------------------------------------------
# Creates the stayio database and imports schema + seed.
#
# Run from WSL:  sh tools/db-setup.sh
#
# Credentials come from the environment so they are never committed:
#   STAYIO_ADMIN_USER / STAYIO_ADMIN_PASS  an account that may CREATE DATABASE
#   STAYIO_DB_USER    / STAYIO_DB_PASS     the account the API will use
# Defaults match the local development box.
# ---------------------------------------------------------------------------
set -e

ADMIN_USER="${STAYIO_ADMIN_USER:-george}"
ADMIN_PASS="${STAYIO_ADMIN_PASS:?set STAYIO_ADMIN_PASS before running}"
DB_NAME="${STAYIO_DB_NAME:-stayio}"
DB_USER="${STAYIO_DB_USER:-stayio}"
# Must satisfy MySQL's validate_password policy (mixed case, digit, symbol,
# 8+ chars) or CREATE USER fails with ERROR 1819.
#
# Deliberately avoids '#', which MySQL option files read as a comment marker —
# a password containing one is silently truncated at that character — and '&',
# which needs escaping in shells. '_' satisfies the symbol requirement without
# being metacharacter anywhere it has to be written.
DB_PASS="${STAYIO_DB_PASS:-Stayio_Dev_2026}"

HERE=$(cd "$(dirname "$0")/.." && pwd)

# A defaults file keeps the password off the command line, where it would show
# up in `ps` and trigger MySQL's insecure-password warning.
CNF=$(mktemp)
chmod 600 "$CNF"
# Values are quoted so a password containing '#' is not truncated as a comment.
printf '[client]\nuser="%s"\npassword="%s"\n' "$ADMIN_USER" "$ADMIN_PASS" > "$CNF"
trap 'rm -f "$CNF"' EXIT INT TERM

# Refuse to destroy a database that already holds data.
#
# This script used to DROP DATABASE unconditionally, which will silently discard
# someone else's work if they happened to create the database first. It now looks
# before overwriting and requires STAYIO_FORCE_DROP=1 to proceed.
EXISTING=$(mysql --defaults-extra-file="$CNF" -N -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$DB_NAME';" 2>/dev/null || echo 0)

if [ "${EXISTING:-0}" -gt 0 ]; then
    ROWS=$(mysql --defaults-extra-file="$CNF" -N "$DB_NAME" -e \
        "SELECT COALESCE(SUM(table_rows), 0) FROM information_schema.tables
          WHERE table_schema = '$DB_NAME';" 2>/dev/null || echo 0)

    echo "!!  Database '$DB_NAME' already exists: $EXISTING tables, roughly $ROWS rows."

    if [ "${STAYIO_FORCE_DROP:-0}" != "1" ]; then
        echo "!!  Refusing to drop it. Nothing has been changed."
        echo "!!"
        echo "!!  To replace it, back it up first:"
        echo "!!      mysqldump -u<admin> -p <$DB_NAME> > $DB_NAME-backup.sql"
        echo "!!  then re-run with:"
        echo "!!      STAYIO_FORCE_DROP=1 STAYIO_ADMIN_PASS=... sh tools/db-setup.sh"
        exit 1
    fi

    echo "!!  STAYIO_FORCE_DROP=1 was set — dropping and rebuilding."
fi

echo "==> Creating database '$DB_NAME' and user '$DB_USER'"
mysql --defaults-extra-file="$CNF" <<SQL
DROP DATABASE IF EXISTS \`$DB_NAME\`;
CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL

# Every numbered file, in order.
#
# This used to import 01 and 02 only, which quietly produced an incomplete
# database: no per-role permission grants, no general ledger, so the Accounting
# module's GL tabs failed against tables that were never created. The README
# describes this script as the way back to a known state, and it was not one.
#
# Globbed rather than listed so a new file is picked up by adding it to sql/,
# and sorted so 10_ would not land before 02_.
for FILE in $(ls "$HERE"/sql/[0-9][0-9]_*.sql | sort); do
    echo "==> Importing $(basename "$FILE")"
    mysql --defaults-extra-file="$CNF" "$DB_NAME" < "$FILE"
done

echo "==> Verifying"
mysql --defaults-extra-file="$CNF" "$DB_NAME" -N -e "
SELECT CONCAT('base_tables = ', COUNT(*)) FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE';
SELECT CONCAT('views       = ', COUNT(*)) FROM information_schema.views
  WHERE table_schema = DATABASE();
SELECT CONCAT('procedures  = ', COUNT(*)) FROM information_schema.routines
  WHERE routine_schema = DATABASE();
SELECT CONCAT('triggers    = ', COUNT(*)) FROM information_schema.triggers
  WHERE trigger_schema = DATABASE();
"

echo "==> Row counts"
mysql --defaults-extra-file="$CNF" "$DB_NAME" -t -e "
SELECT
  (SELECT COUNT(*) FROM roles)                 AS roles,
  (SELECT COUNT(*) FROM users)                 AS users,
  (SELECT COUNT(*) FROM room_types)            AS rm_types,
  (SELECT COUNT(*) FROM rooms)                 AS rooms,
  (SELECT COUNT(*) FROM rate_plans)            AS rates,
  (SELECT COUNT(*) FROM availability_controls) AS avail,
  (SELECT COUNT(*) FROM menu_items)            AS menu,
  (SELECT COUNT(*) FROM menu_item_stations)    AS routed,
  (SELECT COUNT(*) FROM inventory_items)       AS inv,
  (SELECT COUNT(*) FROM stock_levels)          AS stock,
  (SELECT COUNT(*) FROM venues)                AS venues,
  (SELECT COUNT(*) FROM laundry_items)         AS laundry;
"

echo "==> Confirming the API account can connect"
CNF2=$(mktemp)
chmod 600 "$CNF2"
printf '[client]\nuser="%s"\npassword="%s"\n' "$DB_USER" "$DB_PASS" > "$CNF2"
mysql --defaults-extra-file="$CNF2" "$DB_NAME" -N -e "SELECT CONCAT('api login OK, rooms visible = ', COUNT(*)) FROM rooms;"
rm -f "$CNF2"

echo "==> Done."
