#!/bin/sh
set -eu

for pgbin in /usr/lib/postgresql/*/bin; do
  if [ -d "$pgbin" ]; then
    PATH="$pgbin:$PATH"
  fi
done
export PATH

SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
BACKEND_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$BACKEND_DIR/.." && pwd)"

SOCKET_DIR="$(mktemp -d /tmp/subly-php-pg.XXXXXXXX)"
DB_DIR="$SOCKET_DIR/db"
PGPORT=5490
PGUSER="$(id -un)"

cleanup() {
  if [ -f "$DB_DIR/postmaster.pid" ]; then
    pg_ctl -D "$DB_DIR" -m immediate stop >/dev/null 2>&1 || true
  fi
  rm -rf "$SOCKET_DIR"
}
trap cleanup EXIT

initdb -D "$DB_DIR" -U "$PGUSER" -A trust --encoding=UTF8 --locale=C.UTF-8 >/dev/null
pg_ctl -D "$DB_DIR" -o "-h '' -k $SOCKET_DIR -p $PGPORT" -l "$SOCKET_DIR/postgres.log" start >/dev/null

export PGHOST="$SOCKET_DIR"
export PGPORT="$PGPORT"
export PGUSER="$PGUSER"
export PGDATABASE="postgres"

psql -X -v ON_ERROR_STOP=1 \
  -f "$REPO_ROOT/tests/bootstrap.sql" \
  -f "$REPO_ROOT/sql/001.sql" \
  -f "$REPO_ROOT/sql/002.sql" \
  -f "$REPO_ROOT/sql/004.sql" \
  -f "$REPO_ROOT/tests/rls.sql" >/dev/null

export DATABASE_URL="postgresql://${PGUSER}@localhost/postgres?host=${SOCKET_DIR}&port=${PGPORT}"
export APP_ENV="${APP_ENV:-test}"
export APP_SECRET="${APP_SECRET:-test-only-not-for-prod}"
export APP_ALLOWED_ORIGINS="${APP_ALLOWED_ORIGINS:-http://localhost:3000}"
export APP_ENFORCE_ORIGIN="${APP_ENFORCE_ORIGIN:-false}"
export CORS_ALLOW_ORIGIN="${CORS_ALLOW_ORIGIN:-^https?://(localhost|127\.0\.0\.1)(:[0-9]+)?\$}"
export CRON_SECRET="${CRON_SECRET:-test-cron-secret-value}"
export SUPABASE_URL="${SUPABASE_URL:-https://test.supabase.invalid}"
export SUPABASE_PUBLISHABLE_KEY="${SUPABASE_PUBLISHABLE_KEY:-test-publishable-key}"
export SUPABASE_SERVICE_ROLE_KEY="${SUPABASE_SERVICE_ROLE_KEY:-test-service-role-key}"
export RESEND_API_KEY="${RESEND_API_KEY:-test-resend-key}"
export MAIL_FROM="${MAIL_FROM:-noreply@subly.invalid}"
export VAPID_PUBLIC_KEY="${VAPID_PUBLIC_KEY:-test-vapid-public}"
export VAPID_PRIVATE_KEY="${VAPID_PRIVATE_KEY:-test-vapid-private}"
export VAPID_CONTACT="${VAPID_CONTACT:-mailto:ops@subly.invalid}"
export LOCK_DSN="${LOCK_DSN:-in-memory}"
cd "$BACKEND_DIR"
vendor/bin/phpunit --testsuite Integration
