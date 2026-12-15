#!/usr/bin/env bash
# Exercise the exact publication gate orchestrator without Docker or external downloads.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/docker" "$tmp/tools" "$tmp/bin"
cp "$ROOT/tools/verify-channel-image.sh" "$tmp/tools/"
cat > "$tmp/docker/smoke-test.sh" <<'SH'
#!/usr/bin/env bash
set -eu
touch "$TEST_STATE/smoke"
# A serial implementation cannot pass this rendezvous.
for _ in $(seq 1 250); do
  if [[ -e "$TEST_STATE/upgrade" ]]; then exit 0; fi
  sleep .02
done
exit 91
SH
cat > "$tmp/docker/auth-test.sh" <<'SH'
#!/usr/bin/env bash
set -eu
touch "$TEST_STATE/auth-$2"
[[ "$2" != "$FAIL_AUTH" ]]
SH
cat > "$tmp/docker/upgrade-test.sh" <<'SH'
#!/usr/bin/env bash
set -eu
[[ "$1" == 'fixture-baseline@sha256:abc' && "$2" == 'paywarr:channel-candidate' ]]
touch "$TEST_STATE/upgrade" "$TEST_STATE/upgrade-$3"
[[ "$3" != "$FAIL_UPGRADE" ]]
SH
cat > "$tmp/tools/ci-pull-image.sh" <<'SH'
ci_pull_image() { :; }
SH
cat > "$tmp/bin/docker" <<'SH'
#!/usr/bin/env bash
set -eu
case "$1" in
  image) printf '%s\n' 'fixture-baseline@sha256:abc' ;;
  run) touch "$TEST_STATE/scan"; [[ "$FAIL_SCAN" != 1 ]] ;;
  *) exit 92 ;;
esac
SH
chmod +x "$tmp/bin/docker"
export PATH="$tmp/bin:$PATH"
export FAIL_AUTH='' FAIL_UPGRADE='' FAIL_SCAN=0
run_case() {
  export TEST_STATE="$tmp/$1"
  mkdir "$TEST_STATE"
  (cd "$tmp" && bash tools/verify-channel-image.sh)
}
run_case success
for check in smoke auth-sqlite auth-mariadb upgrade-sqlite upgrade-mariadb scan; do
  test -f "$TEST_STATE/$check"
done
export FAIL_AUTH=mariadb
if run_case auth-failure; then echo 'Auth failure accepted' >&2; exit 1; fi
test -f "$TEST_STATE/scan"
export FAIL_AUTH='' FAIL_UPGRADE=sqlite
if run_case upgrade-failure; then echo 'Upgrade failure accepted' >&2; exit 1; fi
test -f "$TEST_STATE/auth-mariadb"
export FAIL_UPGRADE='' FAIL_SCAN=1
if run_case scan-failure; then echo 'Scan failure accepted' >&2; exit 1; fi
echo 'Parallel gates rendezvous and fail-closed checks passed.'
