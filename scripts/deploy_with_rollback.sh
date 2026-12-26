#!/usr/bin/env bash
set -euo pipefail

# Safe deploy gate with automatic rollback when health check fails
APP_DIR="${APP_DIR:-/var/www/trunk-lite}"
HEALTH_URL="${HEALTH_URL:-https://nextgeninnovations.com.np/trunk/api/v1/health}"
SNAPSHOT="/tmp/trunk_predeploy_$(date +%Y%m%d_%H%M%S).tar.gz"

echo "1) Creating pre-deploy rollback snapshot..."
tar -czf "$SNAPSHOT" -C "$APP_DIR" api includes admin seller index.php checkout.php payment.php .htaccess

rollback() {
  echo "ROLLBACK TRIGGERED! Restoring $SNAPSHOT..." >&2
  tar -xzf "$SNAPSHOT" -C "$APP_DIR"
  exit 1
}

echo "2) Running PHP syntax lint gate..."
while IFS= read -r -d '' phpfile; do
  php -l "$phpfile" >/dev/null || rollback
done < <(find "$APP_DIR" -maxdepth 4 -name '*.php' -not -path '*/vendor/*' -print0)

echo "3) Checking live API health endpoint..."
HTTP_CODE="$(curl -sS -o /tmp/trunk_health.json -w '%{http_code}' --max-time 8 "$HEALTH_URL" || echo '000')"
if [ "$HTTP_CODE" != "200" ]; then
  rollback
fi
grep -q '"ok":true' /tmp/trunk_health.json || rollback

echo "DEPLOY_VERIFIED=1 HEALTH_HTTP=$HTTP_CODE SNAPSHOT=$SNAPSHOT"
