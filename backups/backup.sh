#!/bin/bash
set -euo pipefail
DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(dirname "$DIR")"
STAMP="$(date +%Y%m%d_%H%M%S)"
/Applications/XAMPP/xamppfiles/bin/mysqldump -u root trunk_lite > "$DIR/trunk_lite_${STAMP}.sql"
tar -czf "$DIR/uploads_${STAMP}.tar.gz" -C "$ROOT/assets" uploads
echo "Backup created: $DIR/trunk_lite_${STAMP}.sql & uploads_${STAMP}.tar.gz"
