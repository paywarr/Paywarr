#!/usr/bin/env bash
# One gate of a built image, by its name in tools/image-gates.sh:
#   bash tools/image-gate.sh paywarr:candidate auth mariadb
set -euo pipefail
cd "$(dirname "$0")/.."
image="${1:?image}" gate="${2:?gate}"; shift 2
source tools/ci-pull-image.sh
case "$gate" in
  core) bash docker/smoke-test.sh "$image" core ;;
  designs) bash docker/smoke-test.sh "$image" designs "$@" ;;
  auth) bash docker/auth-test.sh "$image" "${1:?database}" ;;
  upgrade)
    release=ghcr.io/lolles1911/paywarr:v2.28.0
    ci_pull_image "$release"
    baseline="$(docker image inspect "$release" --format '{{index .RepoDigests 0}}')"
    test -n "$baseline"
    bash docker/upgrade-test.sh "$baseline" "$image" "${1:?database}" ;;
  scan)
    ci_pull_image aquasec/trivy:0.58.1
    docker run --rm -v /var/run/docker.sock:/var/run/docker.sock aquasec/trivy:0.58.1 image --scanners vuln --ignore-unfixed --severity CRITICAL --exit-code 1 "$image" ;;
  *) echo "Unknown gate: $gate" >&2; exit 2 ;;
esac
echo "Gate passed in ${SECONDS}s: $gate $*"
