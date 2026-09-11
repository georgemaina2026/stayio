#!/bin/sh
# ---------------------------------------------------------------------------
# Creates a least-privilege MySQL account for the POS subsystem.
#
#   STAYIO_ADMIN_PASS='...' sh tools/pos-db-user.sh
#
# The standalone POS connected as `george`, an account with full rights over
# every database on this server, with the password written into a file inside
# the webroot. This account can reach protech_pos and nothing else.
#
# It is also granted SELECT on the three stayio tables the room-charge bridge
# reads, so a restaurant bill can be charged to an in-house guest's folio
# without giving the POS write access to hotel data. The single INSERT it does
# need — the folio charge itself — goes through Stayio's own API, not directly.
# ---------------------------------------------------------------------------
set -e

ADMIN_USER="${STAYIO_ADMIN_USER:-george}"
ADMIN_PASS="${STAYIO_ADMIN_PASS:?set STAYIO_ADMIN_PASS before running}"
POS_DB="${POS_DB_NAME:-protech_pos}"
POS_USER="${POS_DB_USER:-pos_app}"
# No default.
#
# This creates the account, so a default here is the password the account
# actually gets -- published with the source, and identical on every install
# that did not override it. pos/api/conn.php had the same fault and lost it for
# the same reason.
#
# Generated when unset rather than refused: the operator needs a password here,
# and one made up under time pressure is worse than one made of random bytes.
if [ -n "$POS_DB_PASS" ]; then
    POS_PASS="$POS_DB_PASS"
    POS_PASS_GENERATED=0
else
    POS_PASS=$(LC_ALL=C tr -dc 'A-Za-z0-9' < /dev/urandom | head -c 24)
    POS_PASS_GENERATED=1
fi
HOTEL_DB="${STAYIO_DB_NAME:-stayio}"

CNF=$(mktemp)
chmod 600 "$CNF"
printf '[client]\nuser="%s"\npassword="%s"\n' "$ADMIN_USER" "$ADMIN_PASS" > "$CNF"
trap 'rm -f "$CNF"' EXIT INT TERM

echo "==> Creating '$POS_USER'@'localhost' scoped to $POS_DB"
mysql --defaults-extra-file="$CNF" <<SQL
CREATE USER IF NOT EXISTS '$POS_USER'@'localhost' IDENTIFIED BY '$POS_PASS';
ALTER USER '$POS_USER'@'localhost' IDENTIFIED BY '$POS_PASS';

GRANT SELECT, INSERT, UPDATE, DELETE ON \`$POS_DB\`.* TO '$POS_USER'@'localhost';

-- Read-only reach into the hotel side, for the in-house guest lookup the
-- room-charge flow needs. Deliberately SELECT only, and only these tables.
GRANT SELECT ON \`$HOTEL_DB\`.reservations       TO '$POS_USER'@'localhost';
GRANT SELECT ON \`$HOTEL_DB\`.reservation_rooms  TO '$POS_USER'@'localhost';
GRANT SELECT ON \`$HOTEL_DB\`.rooms              TO '$POS_USER'@'localhost';
GRANT SELECT ON \`$HOTEL_DB\`.guests             TO '$POS_USER'@'localhost';
GRANT SELECT ON \`$HOTEL_DB\`.folios             TO '$POS_USER'@'localhost';
GRANT SELECT ON \`$HOTEL_DB\`.system_config      TO '$POS_USER'@'localhost';

FLUSH PRIVILEGES;
SQL

echo "==> Verifying"
CNF2=$(mktemp)
chmod 600 "$CNF2"
printf '[client]\nuser="%s"\npassword="%s"\n' "$POS_USER" "$POS_PASS" > "$CNF2"

mysql --defaults-extra-file="$CNF2" "$POS_DB" -N -e \
    "SELECT CONCAT('pos_app -> $POS_DB OK, products = ', COUNT(*)) FROM care_tz_drugsandservices;"
mysql --defaults-extra-file="$CNF2" -N -e \
    "SELECT CONCAT('pos_app -> $HOTEL_DB read OK, rooms = ', COUNT(*)) FROM \`$HOTEL_DB\`.rooms;"

echo "==> Confirming it CANNOT reach an unrelated database"
if mysql --defaults-extra-file="$CNF2" -N -e "SELECT COUNT(*) FROM care2x.user_list;" >/dev/null 2>&1; then
    echo "!!  WARNING: pos_app can read care2x — privileges are too broad." >&2
else
    echo "    care2x correctly denied."
fi

rm -f "$CNF2"

# The generated password is the only copy: it exists nowhere else, and the POS
# cannot connect until it is written into its config.
if [ "$POS_PASS_GENERATED" = "1" ]; then
    echo
    echo "==> A password was generated for '$POS_USER'. Record it now:"
    echo
    echo "        $POS_PASS"
    echo
    echo "    Put it in pos/api/config/local.php as the 'password' value"
    echo "    (copy pos/api/config/local.example.php if it is not there yet)."
    echo "    Nothing else has a copy; re-run this script to set a new one."
fi

echo "==> Done."
