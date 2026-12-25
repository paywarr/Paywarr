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
push_section "$channel" | grep -qw develop || fail 'merged develop commits are no longer tested'
push_section "$channel" | grep -Fq "tags: ['dev-*', 'beta-v*']" || fail 'explicit channel tags missing'
ci="$wf/ci.yml"
grep -q '^  pull_request:' "$ci" && grep -Fq 'uses: ./.github/workflows/tests.yml' "$ci" || fail 'PR tests removed'
# One entry for pull requests: a second workflow with its own trigger would escape the gate or repeat work.
for file in "$wf"/*.yml; do
  if [[ "$file" != "$ci" ]] && grep -qE '^  pull_request(_target)?:' "$file"; then fail "$file runs on pull requests beside ci.yml"; fi
done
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
grep -Fxq '  cancel-in-progress: true' "$ci" || fail 'superseded PR runs are not cancelled'
grep -Fq 'uses: ./.github/workflows/image.yml' "$candidate" || fail 'candidate image gates removed'
grep -Fq 'cache: paywarr-develop-candidate' "$candidate" || fail 'candidate cache must have separate scope'
image="$wf/image.yml"
if grep -Eq 'docker push|push: true|packages: write|login-action' "$image" "$candidate" "$wf/previous-paymenter.yml"; then fail 'the checks can publish'; fi
grep -Fq 'push: false' "$image" || fail 'candidate must remain non-publishing'
grep -Fq 'type=gha,scope=paywarr-channel' "$image" || fail 'candidate base layer reuse missing'
grep -Fq 'SECURITY_REFRESH=' "$image" || fail 'candidate security refresh missing'
[[ "$(grep -c 'docker/build-push-action' "$image")" = 1 ]] || fail 'the image is not built once'
grep -Fq 'gate: ${{ fromJSON(needs.build.outputs.gates) }}' "$image" || fail 'the gates do not come from tools/image-gates.sh'
grep -Fq 'bash tools/image-load.sh "$RUNNER_TEMP/image/image.tar.zst" "$ID"' "$image" || fail 'a gate may check another image'

# Images are published on request only: a tag, never a merge. A running publisher is never cancelled.
grep -Fq "if: github.event_name == 'push' && startsWith(github.ref, 'refs/tags/') && github.repository == 'paywarr/Paywarr'" "$channel" || fail 'a merge can publish an image'
grep -Fq "cancel-in-progress: \${{ !startsWith(github.ref, 'refs/tags/') }}" "$channel" || fail 'a publisher can be cancelled'
grep -Fq 'needs: [policy, tests, image]' "$channel" || fail 'publication no longer depends on tests'
grep -Fq 'uses: ./.github/workflows/tests.yml' "$channel" || fail 'publication missing reusable suite'
# What is published is the image every gate loaded, with every design.
grep -Fq 'uses: ./.github/workflows/image.yml' "$channel" || fail 'publication without the image gates'
if grep -Eq '^ +(gates|designs):' "$channel"; then fail 'publication with fewer gates or designs'; fi
grep -A3 '      gates:' "$image" | grep -Fxq '        default: all' || fail 'not every gate by default'
grep -A3 '      designs:' "$image" | grep -Fxq "        default: ''" || fail 'not every design by default'
grep -Fq 'ID: ${{ needs.image.outputs.id }}' "$channel" && grep -Fq 'bash tools/image-load.sh "$RUNNER_TEMP/image/image.tar.zst" "$ID"' "$channel" || fail 'the published image may be another'
[[ "$(grep -c 'packages: write' "$channel")" = 1 ]] || fail 'more than the publisher may write packages'
for gate in 'org.opencontainers.image.revision' 'org.opencontainers.image.version' 'DOCKER_CONFIG="$anon" docker pull' 'refs/heads/develop'; do
  grep -Fq "$gate" "$channel" || fail "missing publication gate: $gate"
done
grep -Fq 'cache: paywarr-channel' "$channel" || fail 'Docker layer cache missing'
# Every Paymenter version listed as tested stays covered: the pinned one by the candidate, the others here.
pinned="$(sed -n 's/^ARG PAYMENTER_VERSION=v//p' docker/Dockerfile)"
matrix="$(sed -n 's/^ *paymenter: \[\(.*\)\]$/\1/p' "$wf/previous-paymenter.yml")"
themes="$(sed -n 's/^ *paymenter: \[\(.*\)\]$/\1/p' "$ci")"
for version in $(tr -d '[:space:]' < paymenter-compat.json | sed -n 's/.*"tested":\[\([^]]*\)\].*/\1/p' | tr -d '"' | tr ',' ' '); do
  [[ "$version" = "$pinned" || " ${matrix//,/ } " = *" v$version "* ]] || fail "Paymenter $version is listed as tested but no job covers it"
  [[ " ${themes//,/ } " = *" v$version "* ]] || fail "changed designs are not opened in Paymenter $version"
done
echo 'Single develop pipeline and retained publication gates passed.'
