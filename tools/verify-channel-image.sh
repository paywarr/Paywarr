#!/usr/bin/env bash
# Two independent lanes: fresh-install/auth and migration/rollback/security.
# Both use the same local candidate, isolated test containers and distinct ports.
set -euo pipefail
cd "$(dirname "$0")/.."
logs="$(mktemp -d)"
trap 'rm -rf "$logs"' EXIT
fresh() {
  PORT=8899 bash docker/smoke-test.sh paywarr:channel-candidate
  PORT=8897 bash docker/auth-test.sh paywarr:channel-candidate sqlite
  PORT=8897 bash docker/auth-test.sh paywarr:channel-candidate mariadb
}
migration() {
  source tools/ci-pull-image.sh
  ci_pull_image ghcr.io/lolles1911/paywarr:v2.28.0
  baseline="$(docker image inspect ghcr.io/lolles1911/paywarr:v2.28.0 --format '{{index .RepoDigests 0}}')"
  test -n "$baseline"
  PORT=8898 bash docker/upgrade-test.sh "$baseline" paywarr:channel-candidate sqlite
  PORT=8898 bash docker/upgrade-test.sh "$baseline" paywarr:channel-candidate mariadb
  ci_pull_image aquasec/trivy:0.58.1
  docker run --rm -v /var/run/docker.sock:/var/run/docker.sock aquasec/trivy:0.58.1 image --scanners vuln --ignore-unfixed --severity CRITICAL --exit-code 1 paywarr:channel-candidate
}
# Explicitly launch independent subshells outside conditionals so errexit
# applies to every gate. Always collect both exit statuses before returning.
(fresh) >"$logs/fresh.log" 2>&1 &
fresh_pid=$!
(migration) >"$logs/migration.log" 2>&1 &
migration_pid=$!
fresh_rc=0
migration_rc=0
wait "$fresh_pid" || fresh_rc=$?
wait "$migration_pid" || migration_rc=$?
echo "=== Fresh install and auth (exit $fresh_rc) ==="
cat "$logs/fresh.log"
echo "=== Upgrade, rollback and security (exit $migration_rc) ==="
cat "$logs/migration.log"
if (( fresh_rc != 0 || migration_rc != 0 )); then
  echo 'Candidate verification failed; publishing blocked.' >&2
  exit 1
fi
echo 'Both candidate verification lanes passed.'
