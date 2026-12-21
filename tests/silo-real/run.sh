#!/usr/bin/env bash
# Fresh, disposable Silo; never use an existing server or bind-mount real data.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
IMAGE=ghcr.io/silo-server/silo-server:a12a0d609bc0908f49ae41b0b2cb502a98d132fb
NAME="paywarr-silo-contract-$$"
PORT=18090
WORK="$(mktemp -d)"
cleanup() {
  docker rm -f -v "$NAME" >/dev/null 2>&1 || true
  rm -rf "$WORK"
}
trap cleanup EXIT
mkdir "$WORK/media"
source "$ROOT/tools/ci-pull-image.sh"
ci_pull_image "$IMAGE"
docker image inspect --format 'Pinned Silo repo digests: {{json .RepoDigests}}' "$IMAGE"
docker run -d --name "$NAME" -p "127.0.0.1:$PORT:8080" \
  -e "SECRET_KEY=$(openssl rand -base64 48)" -e "SILO_PUBLIC_URL=http://127.0.0.1:$PORT" \
  -e ENABLE_REDIS=true -e ENABLE_MEILISEARCH=false -e SILO_NET_TCP_CONGESTION=off -e SILO_NET_TCP_SEND_BUFFER=off \
  -v "$WORK/media:/mnt/media:ro" "$IMAGE" >/dev/null
for _ in $(seq 1 90); do
  if curl -fsS --max-time 3 "http://127.0.0.1:$PORT/api/v2/system/setup" >/dev/null 2>&1; then
    SILO_FIXTURE_URL="http://127.0.0.1:$PORT" php "$ROOT/tests/silo-real/contract.php"
    exit 0
  fi
  sleep 3
done
echo "Disposable Silo did not become ready" >&2
docker inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$NAME" >&2
exit 1
