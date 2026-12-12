#!/usr/bin/env bash
set -euo pipefail

# Encrypted MariaDB backup restore verification script.
# Usage: ./restore-verify.sh /var/backups/naver-line-hrms/db-20261212T020000Z.sql.gz.gpg

ENCRYPTED_FILE="${1:?Pass path to .sql.gz.gpg backup file}"
VERIFY_DB="${VERIFY_DB:-naver_line_hrms_restore_test}"
DB_USER="${DB_USER:-root}"
GPG_PASSPHRASE_FILE="${GPG_PASSPHRASE_FILE:-/etc/naver-line-backup.key}"

TMP_SQL_GZ="$(mktemp /tmp/hrms-restore-XXXXXX.sql.gz)"
trap 'rm -f "$TMP_SQL_GZ"' EXIT

gpg --batch --yes --decrypt --passphrase-file "$GPG_PASSPHRASE_FILE" -o "$TMP_SQL_GZ" "$ENCRYPTED_FILE"

mysql -u "$DB_USER" -e "DROP DATABASE IF EXISTS \`${VERIFY_DB}\`; CREATE DATABASE \`${VERIFY_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
gunzip -c "$TMP_SQL_GZ" | mysql -u "$DB_USER" "$VERIFY_DB"

TABLE_COUNT="$(mysql -N -s -u "$DB_USER" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${VERIFY_DB}';")"
USER_COUNT="$(mysql -N -s -u "$DB_USER" -e "SELECT COUNT(*) FROM \`${VERIFY_DB}\`.users;")"

echo "Restore verification passed: ${TABLE_COUNT} tables, ${USER_COUNT} users in ${VERIFY_DB}."
mysql -u "$DB_USER" -e "DROP DATABASE \`${VERIFY_DB}\`;"
