#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
export TRACE="$WORK/trace"
export STATE="$WORK/state"
NAME=fixture
docker() {
    [[ "$1 $2 $3 $4 $5" = "exec fixture supervisorctl -c /etc/supervisord.conf" ]] || return 1
    shift 5
    case "$1" in
      stop) printf 'stop %s\n' "$*" >>"$TRACE"; echo STOPPED >"$STATE";;
      start) printf 'start %s\n' "$*" >>"$TRACE"; echo RUNNING >"$STATE";;
      status) printf '%s %s\n' "$2" "$(cat "$STATE")";;
      *) return 1;;
    esac
}
fail() { echo "FAIL: $*" >&2; exit 1; }
artisan() {
    [[ "$*" = app:cron-job ]] || return 1
    printf 'cron %s\n' "$(cat "$STATE")" >>"$TRACE"
    [[ "$(cat "$STATE")" = STOPPED || "$DB" = mariadb ]]
    return "$CRON_RC"
}
source "$ROOT/tests/seasons/integration/cron-isolation.sh"
DB=sqlite CRON_RC=0
echo RUNNING >"$STATE"
run_daily_cron
[[ "$(cat "$TRACE")" = $'stop stop scheduler queue-worker\ncron STOPPED\nstart start queue-worker scheduler' ]] || fail "wrong SQLite writer sequence"
[[ "$(cat "$STATE")" = RUNNING ]] || fail "SQLite writers were not restored"
: >"$TRACE"
CRON_RC=7
rc=0
run_daily_cron || rc=$?
[[ "$rc" = 7 && "$(cat "$STATE")" = RUNNING ]] || fail "failed cron must restore writers and propagate status"
: >"$TRACE"
DB=mariadb CRON_RC=0
run_daily_cron
[[ "$(cat "$TRACE")" = 'cron RUNNING' ]] || fail "MariaDB writers should not be touched"
echo 'Daily cron isolation contract passed'
