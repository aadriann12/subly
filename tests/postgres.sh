#!/bin/sh
set -eu
SC_TEST_SOCKET="$(mktemp -d /tmp/subly.XXXXXXXX)"
export SC_TEST_SOCKET
export PGHOST="$SC_TEST_SOCKET" PGPORT=5489 PGDATABASE=postgres
initdb -D "$SC_TEST_SOCKET/db" -A trust
pg_ctl -D "$SC_TEST_SOCKET/db" -o "-h '' -k $SC_TEST_SOCKET -p 5489" -l "$SC_TEST_SOCKET/postgres.log" start
trap 'pg_ctl -D "$SC_TEST_SOCKET/db" stop' EXIT
psql -X -v ON_ERROR_STOP=1 -f tests/bootstrap.sql -f sql/001.sql -f sql/002.sql -f sql/004.sql -f sql/006.sql -f sql/007.sql -f tests/rls.sql
npm run integration
