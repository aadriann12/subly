#!/bin/sh
set -eu
# Disposable local cluster, single loopback port, SCRAM only. No Supabase access.
cd "$(dirname "$0")/../.."
work=$(mktemp -d /tmp/subly-symfony.XXXXXXXX)
umask 077
export PGHOST=127.0.0.1 PGPORT=55489 PGDATABASE=postgres PGUSER="$(id -un)"
export SC_LOCAL_DB=1 SC_TEST_SOCKET=127.0.0.1
unset PGHOSTADDR PGSERVICE DATABASE_URL
openssl rand -hex 32 >"$work/password"
export PGPASSWORD="$(cat "$work/password")"
initdb -D "$work/db" -A scram-sha-256 --pwfile="$work/password" >/dev/null
pg_ctl -D "$work/db" -o "-h 127.0.0.1 -k '' -p 55489" -l "$work/postgres.log" start
trap 'pg_ctl -D "$work/db" stop' EXIT
psql -X -v ON_ERROR_STOP=1 -f tests/bootstrap.sql -f runtime/tests/auth.sql -f sql/001.sql -f sql/002.sql -f sql/004.sql -f sql/006.sql -f sql/007.sql -f tests/rls.sql -f sql/005.sql
npm run integration
npm run rules
export SC_TEST_OUTPUT="$work"
php -r 'require "runtime/vendor/autoload.php"; (new Symfony\Bundle\FrameworkBundle\Console\Application(new App\Kernel("test", false)))->run();' -- cache:clear
php runtime/tests/check.php
php runtime/bin/console api:openapi:export > "$work/openapi.json"
node_modules/.bin/vitest run tests/contract.test.ts
echo "Local OpenAPI schema: $work/openapi.json"
