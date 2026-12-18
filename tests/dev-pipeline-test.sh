#!/usr/bin/env bash
# Keep routine develop pushes on one tested publication pipeline.
set -euo pipefail
cd "$(dirname "$0")/.."
wf=.github/workflows
fail() { echo "FAIL: $*" >&2; exit 1; }
push_section() {
  awk '/^  push:/{p=1; next} p && /^  [^ ]/{exit} p && /^[^ #]/{exit} p {print}' "$1"
}
for file in "$wf/tests.yml" "$wf/develop-candidate.yml"; do
  if push_section "$file" | grep -qw develop; then
    fail "$file duplicates the develop publication pipeline"
  fi
done
channel="$wf/channel-build.yml"
push_section "$channel" | grep -qw develop || fail 'automatic develop publication missing'
push_section "$channel" | grep -Fq "tags: ['dev-*', 'beta-v*']" || fail 'explicit channel tags missing'
grep -q '^  pull_request:' "$wf/tests.yml" || fail 'PR tests removed'
grep -q '^  workflow_call:' "$wf/tests.yml" || fail 'reusable tests removed'
push_section "$wf/tests.yml" | grep -qw main || fail 'main push tests removed'
grep -q '^  workflow_dispatch:' "$wf/develop-candidate.yml" || fail 'manual candidate checks removed'
grep -Fq 'needs: [policy, tests]' "$channel" || fail 'publication no longer depends on tests'
grep -Fq 'uses: ./.github/workflows/tests.yml' "$channel" || fail 'publication missing reusable suite'
grep -Fq 'bash tools/verify-channel-image.sh' "$channel" || fail 'parallel verification is not required by publisher'
verify=tools/verify-channel-image.sh
for gate in 'docker/smoke-test.sh' 'docker/auth-test.sh paywarr:channel-candidate sqlite' 'docker/auth-test.sh paywarr:channel-candidate mariadb' 'paywarr:channel-candidate sqlite' 'paywarr:channel-candidate mariadb' 'docker/upgrade-test.sh' 'trivy:0.58.1'; do
  grep -Fq "$gate" "$verify" || fail "missing candidate gate: $gate"
done
for gate in 'org.opencontainers.image.revision' 'org.opencontainers.image.version' 'DOCKER_CONFIG="$anon" docker pull' 'refs/heads/develop'; do
  grep -Fq "$gate" "$channel" || fail "missing publication gate: $gate"
done
grep -Fq 'cache-from: type=gha,scope=paywarr-channel' "$channel" || fail 'Docker layer cache missing'
grep -Fq 'SECURITY_REFRESH=' "$channel" || fail 'security refresh missing'
echo 'Single develop pipeline and retained publication gates passed.'
