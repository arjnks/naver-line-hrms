#!/usr/bin/env bash
set -euo pipefail

# Daily encrypted MariaDB + private employee documents backup script.
# Schedule via root/backup cron at 02:00 Asia/Dubai.

TIMESTAMP="$(date -u +%Y%m%dT%H%M%SZ)"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/naver-line-hrms}"
DB_NAME="${DB_NAME:-naver_line_hrms}"
DB_USER="${DB_USER:-hrms_backup}"
DOCS_DIR="${DOCS_DIR:-/var/www/hrms-api/storage/app/private/documents}"
GPG_PASSPHRASE_FILE="${GPG_PASSPHRASE_FILE:-/etc/naver-line-backup.key}"
OFFSITE_S3_URI="${OFFSITE_S3_URI:-}"
ALERT_WEBHOOK_URL="${ALERT_WEBHOOK_URL:-}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"

notify_failure() {
  if [[ -n "$ALERT_WEBHOOK_URL" ]]; then
    curl -fsS -X POST -H 'Content-Type: application/json' \
      -d "{\"text\":\"NAVER LINE HRMS backup failed at ${TIMESTAMP}\"}" \
      "$ALERT_WEBHOOK_URL" || true
  fi
}
trap notify_failure ERR

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

DB_ARCHIVE="${BACKUP_DIR}/db-${TIMESTAMP}.sql.gz"
DOCS_ARCHIVE="${BACKUP_DIR}/docs-${TIMESTAMP}.tar.gz"

mysqldump --single-transaction --routines --triggers -u "$DB_USER" "$DB_NAME" | gzip -9 > "$DB_ARCHIVE"
gpg --batch --yes --symmetric --cipher-algo AES256 --passphrase-file "$GPG_PASSPHRASE_FILE" -o "${DB_ARCHIVE}.gpg" "$DB_ARCHIVE"
rm -f "$DB_ARCHIVE"

if [[ -d "$DOCS_DIR" ]]; then
  tar -czf "$DOCS_ARCHIVE" -C "$(dirname "$DOCS_DIR")" "$(basename "$DOCS_DIR")"
  gpg --batch --yes --symmetric --cipher-algo AES256 --passphrase-file "$GPG_PASSPHRASE_FILE" -o "${DOCS_ARCHIVE}.gpg" "$DOCS_ARCHIVE"
  rm -f "$DOCS_ARCHIVE"
fi

if [[ -n "$OFFSITE_S3_URI" ]]; then
  aws s3 cp "${DB_ARCHIVE}.gpg" "${OFFSITE_S3_URI}/db/" --sse AES256
  if [[ -f "${DOCS_ARCHIVE}.gpg" ]]; then
    aws s3 cp "${DOCS_ARCHIVE}.gpg" "${OFFSITE_S3_URI}/docs/" --sse AES256
  fi
fi

find "$BACKUP_DIR" -type f -name '*.gpg' -mtime +"$RETENTION_DAYS" -delete
echo "Backup completed successfully: ${TIMESTAMP}"
