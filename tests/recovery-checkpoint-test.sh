#!/usr/bin/env bash
# Test offline checkpoint contract without touching a real installation.
set -euo pipefail
cd "$(dirname "$0")/.."
script="$PWD/docker/recovery-checkpoint.sh"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/bin"
cat > "$tmp/bin/docker" <<'MOCK'
#!/usr/bin/env bash
set -euo pipefail
case "$1 $2" in
  'inspect --format')
    case "$3" in
      '{{.State.Running}}') echo "${MOCK_RUNNING:-false}" ;;
      '{{.Image}}') echo "sha256:$(printf 'a%.0s' {1..64})" ;;
      '{{range .Config.Env}}{{println .}}{{end}}') printf 'DB_HOST=%s\nDB_PASSWORD=not-for-output\n' "${MOCK_DB_HOST:-}" ;;
      '{{range .Mounts}}{{println .Destination}}{{end}}') printf '/app/var\n/app/storage/app/public\n/app/storage/logs\n%s\n' "${MOCK_MOUNT:-}" ;;
      *) exit 1 ;;
    esac ;;
  'image inspect')
    case "$5" in
      '{{range .RepoDigests}}{{println .}}{{end}}') echo "ghcr.io/paywarr/paywarr@sha256:$(printf 'b%.0s' {1..64})" ;;
      '{{.Id}}') echo "sha256:$(printf 'a%.0s' {1..64})" ;;
      *) exit 1 ;;
    esac ;;
  'image save')
    [[ "$3" = -o ]]
    printf 'offline image data' > "$4"
    ;;
  cp\ *)
    case "$2" in
      *:/app/var/.) printf 'APP_KEY=test-key\n' > "$3/.env"; printf 'sqlite-test' > "$3/database.sqlite" ;;
      *:/app/storage/app/public/.) printf 'upload' > "$3/logo.png" ;;
      *) exit 1 ;;
    esac ;;
  *) exit 1 ;;
esac
MOCK
chmod +x "$tmp/bin/docker"
export PATH="$tmp/bin:$PATH"
refuse() { if "$@" >/dev/null 2>&1; then echo "Unexpected success: $*" >&2; exit 1; fi; }
MOCK_RUNNING=true refuse bash "$script" capture demo "$tmp/running"
[[ ! -e "$tmp/running" ]]
MOCK_MOUNT=/app/themes/custom refuse bash "$script" capture demo "$tmp/custom"
MOCK_DB_HOST=db refuse bash "$script" capture demo "$tmp/missing-dump"
bash "$script" capture demo "$tmp/backup"
bash "$script" verify "$tmp/backup"
[[ -s "$tmp/backup/image.tar" ]]
refuse bash "$script" capture demo "$tmp/backup"
bash "$script" extract "$tmp/backup" "$tmp/restore"
grep -Fxq 'APP_KEY=test-key' "$tmp/restore/var/.env"
grep -Fxq 'sqlite-test' "$tmp/restore/var/database.sqlite"
grep -Fxq 'upload' "$tmp/restore/uploads/logo.png"
refuse bash "$script" extract "$tmp/backup" "$tmp/restore"
printf 'tamper' >> "$tmp/backup/var.tar"
refuse bash "$script" verify "$tmp/backup"
printf 'CREATE TABLE sample (id INT);\n' > "$tmp/db.sql"
MOCK_DB_HOST=db bash "$script" capture demo "$tmp/maria" "$tmp/db.sql"
bash "$script" verify "$tmp/maria"
bash "$script" extract "$tmp/maria" "$tmp/maria-restore"
cmp "$tmp/db.sql" "$tmp/maria-restore/database.sql"
echo 'Recovery checkpoint contract passed.'
