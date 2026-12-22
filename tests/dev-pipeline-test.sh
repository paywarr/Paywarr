#!/usr/bin/env bash
# Keep routine develop pushes non-publishing and all publication gates intact.
set -euo pipefail
cd "$(dirname "$0")/.."
wf=.github/workflows
fail() { echo "FAIL: $*" >&2; exit 1; }
push_section() {
  awk '/^  push:/{p=1; next} p && /^  [^ ]/{exit} p && /^[^ #]/{exit} p {print}' "$1"
}
for file in "$wf/channel-build.yml" "$wf/develop-candidate.yml"; do
  if push_section "$file" | grep -qw develop; then
    fail "$file must not build/publish on routine develop pushes"
  fi
done
channel="$wf/channel-build.yml"
grep -q '^  workflow_dispatch:' "$channel" || fail 'explicit dev dispatch missing'
push_section "$wf/tests.yml" | grep -qw develop || fail 'routine develop tests missing'
# No wildcard branch push or broad push trigger on the publisher.
! push_section "$channel" | grep -q '^    branches' || fail 'publisher must not listen to branch pushes'
test "$(push_section "$channel" | grep -c "tags: \['dev-\*', 'beta-v\*'\]")" = 1 || fail 'publisher tags must remain explicit'
test "$(grep -Fc "if: (github.event_name == 'push' || github.event_name == 'workflow_dispatch') && github.repository == 'paywarr/Paywarr'" "$channel")" = 2 || fail 'publisher event/repository guards changed'
grep -Fq "if: github.event_name == 'push' || github.event_name == 'workflow_dispatch'" "$channel" || fail 'publication policy guard missing'
push_section "$channel" | grep -Fq "tags: ['dev-*', 'beta-v*']" || fail 'explicit channel tags missing'
grep -q '^  pull_request:' "$wf/tests.yml" || fail 'PR tests removed'
grep -q '^  workflow_call:' "$wf/tests.yml" || fail 'reusable tests removed'
push_section "$wf/tests.yml" | grep -qw main || fail 'main push tests removed'
grep -q '^  workflow_dispatch:' "$wf/develop-candidate.yml" || fail 'manual candidate checks removed'
candidate="$wf/develop-candidate.yml"
# Pull requests have one standalone full Tests workflow; manual candidate
# dispatch still runs Tests. Fail if the candidate is allowed to ignore a
# failed manual suite or a skipped guard.
grep -Fq "if: github.event_name == 'workflow_dispatch'" "$candidate" || fail 'duplicate PR suite or missing manual suite condition'
grep -Fq 'uses: ./.github/workflows/tests.yml' "$candidate" || fail 'manual candidate suite removed'
grep -Fq 'needs: [guard, tests]' "$candidate" || fail 'candidate dependency contract missing'
grep -Fq "!cancelled() && needs.guard.result == 'success'" "$candidate" || fail 'candidate may bypass guard'
grep -Fq "github.event_name == 'pull_request' && needs.tests.result == 'skipped'" "$candidate" || fail 'PR candidate no longer runs independently'
grep -Fq "github.event_name == 'workflow_dispatch' && needs.tests.result == 'success'" "$candidate" || fail 'manual candidate bypasses tests'
grep -Fq "cancel-in-progress: \${{ github.event_name == 'pull_request' }}" "$candidate" || fail 'obsolete PR candidate cancellation missing'
grep -Fq 'bash tools/verify-channel-image.sh' "$candidate" || fail 'candidate image gates removed'
grep -Fq 'push: false' "$candidate" || fail 'candidate must remain non-publishing'
grep -Fq 'type=gha,scope=paywarr-channel' "$candidate" || fail 'candidate base layer reuse missing'
grep -Fq 'cache-to: type=gha,scope=paywarr-develop-candidate,' "$candidate" || fail 'candidate cache must have separate scope'
grep -Fq 'SECURITY_REFRESH=' "$candidate" || fail 'candidate security refresh missing'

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
echo 'Batched develop pipeline and retained publication gates passed.'
