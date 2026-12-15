# Sourced by the integration runner. All other calendar concurrency tests
# continue with scheduler and queue-worker running.
run_daily_cron() {
    local rc=0 status program
    if [ "$DB" != sqlite ]; then
        artisan app:cron-job || rc=$?
        return "$rc"
    fi

    # The daily run is invoked explicitly here. A second scheduler invocation
    # or queue reservation can contend with its invoice transaction on SQLite.
    docker exec "$NAME" supervisorctl -c /etc/supervisord.conf stop scheduler queue-worker \
        || fail "could not stop background writers for explicit daily cron"
    for program in scheduler queue-worker; do
        status="$(docker exec "$NAME" supervisorctl -c /etc/supervisord.conf status "$program" || true)"
        grep -Eq "^$program[[:space:]]+STOPPED([[:space:]]|$)" <<<"$status" \
            || fail "daily cron writer did not stop: $status"
    done

    artisan app:cron-job || rc=$?

    # Restore even if the command fails; never skip the subsequent concurrency
    # assertions or log checks because a worker failed to restart.
    docker exec "$NAME" supervisorctl -c /etc/supervisord.conf start queue-worker scheduler \
        || fail "could not restore background writers after daily cron"
    for program in scheduler queue-worker; do
        status="$(docker exec "$NAME" supervisorctl -c /etc/supervisord.conf status "$program")" \
            || fail "could not inspect restored writer: $program"
        grep -Eq "^$program[[:space:]]+RUNNING([[:space:]]|$)" <<<"$status" \
            || fail "daily cron writer did not resume: $status"
    done
    return "$rc"
}
