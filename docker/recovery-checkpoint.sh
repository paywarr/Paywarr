#!/usr/bin/env bash
# Offline local checkpoint. Never stops containers, edits deployments, or imports DBs.
set -euo pipefail
umask 077
fail() { printf '%s\n' "$*" >&2; exit 1; }
usage() { fail 'Usage: recovery-checkpoint.sh capture CONTAINER NEW_DIRECTORY [OFFLINE_MARIADB_DUMP] | verify DIRECTORY | extract DIRECTORY NEW_DIRECTORY'; }
files() {
  printf '%s\n' image.json image.tar var.tar uploads.tar
  if [[ "$(jq -er .database image.json)" = mariadb ]]; then printf '%s\n' database.sql; fi
}
validate() {
  jq -e '(.image | type=="string" and test("^ghcr\\.io/(paywarr|lolles1911)/paywarr@sha256:[0-9a-f]{64}$")) and (.image_id | type=="string" and test("^sha256:[0-9a-f]{64}$")) and (.database=="sqlite" or .database=="mariadb")' image.json >/dev/null
}
verify() (
  cd "$1"
  validate
  mapfile -t parts < <(files)
  for part in "${parts[@]}" SHA256SUMS; do
    [[ -f "$part" && ! -L "$part" ]] || fail "Missing or unexpected checkpoint file: $part"
  done
  sha256sum "${parts[@]}" | cmp -s - SHA256SUMS || fail 'Checkpoint checksum mismatch.'
  [[ -s image.tar ]] || fail 'Offline image archive missing.'
  tar -tf var.tar >/dev/null
  tar -tf uploads.tar >/dev/null
  if [[ "$(jq -r .database image.json)" = mariadb ]]; then [[ -s database.sql ]] || fail 'Database dump missing.'; fi
)
case "${1-}" in
  capture)
    [[ $# = 3 || $# = 4 ]] || usage
    container="$2"; destination="$3"; dump="${4-}"
    [[ "$container" =~ ^[a-zA-Z0-9][a-zA-Z0-9_.-]*$ ]] || fail 'Invalid container name.'
    [[ "$(docker inspect --format '{{.State.Running}}' "$container")" = false ]] || fail 'Stop the application container before capture.'
    id="$(docker inspect --format '{{.Image}}' "$container")"
    [[ "$id" =~ ^sha256:[0-9a-f]{64}$ ]] || fail 'Cannot identify current image.'
    refs="$(docker image inspect "$id" --format '{{range .RepoDigests}}{{println .}}{{end}}')"
    ref="$(grep -E '^ghcr\.io/(paywarr|lolles1911)/paywarr@sha256:[0-9a-f]{64}$' <<<"$refs" | sort -u | sed -n '1p')"
    [[ -n "$ref" && "$(docker image inspect "$ref" --format '{{.Id}}')" = "$id" ]] || fail 'A verified registry digest is required.'
    mounts="$(docker inspect --format '{{range .Mounts}}{{println .Destination}}{{end}}' "$container")"
    for required in /app/var /app/storage/app/public; do
      grep -Fxq "$required" <<<"$mounts" || fail "Required mount missing: $required"
    done
    while IFS= read -r mount; do
      case "$mount" in ''|/app/var|/app/storage/app/public|/app/storage/logs) ;; *) fail "Additional mount requires a separate complete backup: $mount";; esac
    done <<<"$mounts"
    env="$(docker inspect --format '{{range .Config.Env}}{{println .}}{{end}}' "$container")"
    db=sqlite
    if grep -Eq '^DB_HOST=.+$' <<<"$env"; then db=mariadb; fi
    unset env
    if [[ "$db" = mariadb ]]; then
      [[ -n "$dump" && -f "$dump" && -s "$dump" && ! -L "$dump" ]] || fail 'Provide a complete MariaDB/MySQL dump taken while application writers were stopped.'
    else
      [[ -z "$dump" ]] || fail 'External SQL dump not expected for SQLite.'
    fi
    mkdir -m 700 -- "$destination" || fail 'Destination must be new.'
    trap 'rm -rf -- "$destination"' EXIT
    mkdir "$destination/var" "$destination/uploads"
    docker cp "$container:/app/var/." "$destination/var"
    docker cp "$container:/app/storage/app/public/." "$destination/uploads"
    [[ "$(docker inspect --format '{{.State.Running}}' "$container")" = false ]] || fail 'Container started during checkpoint.'
    [[ -s "$destination/var/.env" ]] || fail 'Encryption key file not captured.'
    if [[ "$db" = sqlite ]]; then [[ -s "$destination/var/database.sqlite" ]] || fail 'SQLite database not captured.'; fi
    jq -n --arg ref "$ref" --arg id "$id" --arg db "$db" --arg at "$(date -u +%Y-%m-%dT%H:%M:%SZ)" \
      '{image:$ref,image_id:$id,database:$db,created_at:$at}' > "$destination/image.json"
    docker image save -o "$destination/image.tar" "$id"
    [[ -s "$destination/image.tar" ]] || fail 'Offline image archive missing.'
    tar -cf "$destination/var.tar" -C "$destination/var" .
    tar -cf "$destination/uploads.tar" -C "$destination/uploads" .
    rm -rf "$destination/var" "$destination/uploads"
    if [[ "$db" = mariadb ]]; then cp -- "$dump" "$destination/database.sql"; fi
    (cd "$destination"; mapfile -t parts < <(files); sha256sum "${parts[@]}" > SHA256SUMS)
    verify "$destination"
    chmod 600 "$destination/"*
    trap - EXIT
    printf 'Checkpoint verified: %s\n' "$destination"
    ;;
  verify)
    [[ $# = 2 ]] || usage
    verify "$2"
    echo 'Checkpoint integrity verified (database restoration still requires a restore test).'
    ;;
  extract)
    [[ $# = 3 ]] || usage
    source_dir="$(cd "$2" && pwd -P)"
    verify "$source_dir"
    mkdir -m 700 -- "$3" || fail 'Restore destination must be new.'
    destination="$(cd "$3" && pwd -P)"
    trap 'rm -rf -- "$destination"' EXIT
    mkdir "$destination/var" "$destination/uploads"
    tar --no-same-owner -xf "$source_dir/var.tar" -C "$destination/var"
    tar --no-same-owner -xf "$source_dir/uploads.tar" -C "$destination/uploads"
    cp "$source_dir/image.json" "$destination/"
    if [[ "$(jq -r .database "$source_dir/image.json")" = mariadb ]]; then cp "$source_dir/database.sql" "$destination/"; fi
    trap - EXIT
    printf 'Restored to new directories. Deploy separately with image: %s\n' "$(jq -r .image "$destination/image.json")"
    ;;
  *) usage ;;
esac
