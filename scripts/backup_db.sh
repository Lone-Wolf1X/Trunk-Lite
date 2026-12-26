#!/usr/bin/env bash
set -euo pipefail

# Automated MySQL backup with 14-day retention (cron-ready)
APP_DIR="${APP_DIR:-/var/www/trunk-lite}"
BACKUP_DIR="${BACKUP_DIR:-$APP_DIR/backups}"
DB_NAME="${DB_NAME:-trunk_lite}"
DB_USER="${DB_USER:-root}"
STAMP="$(date +%Y%m%d_%H%M%S)"
OUT="$BACKUP_DIR/${DB_NAME}_${STAMP}.sql.gz"

mkdir -p "$BACKUP_DIR"

if [ -n "${DB_PASS:-}" ]; then
  MYSQL_PWD="$DB_PASS" mysqldump -u "$DB_USER" --single-transaction --routines --triggers "$DB_NAME" | gzip -9 > "$OUT"
else
  mysqldump -u "$DB_USER" --single-transaction --routines --triggers "$DB_NAME" | gzip -9 > "$OUT"
fi

# Verify non-empty archive
if [ ! -s "$OUT" ]; then
  echo "ERROR: Backup archive is empty: $OUT" >&2
  rm -f "$OUT"
  exit 1
fi

# Retain last 14 days
find "$BACKUP_DIR" -name "${DB_NAME}_*.sql.gz" -type f -mtime +14 -delete
echo "BACKUP_OK=$OUT"
