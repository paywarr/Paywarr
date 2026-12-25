#!/usr/bin/env bash
# The gates of a built image (tools/image-gates.sh, image-gate.sh, image-load.sh) without Docker or downloads:
# together they are every check and every design, each one can fail, and no other image is accepted.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
fail() { echo "FAIL: $*" >&2; exit 1; }
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/docker" "$tmp/tools" "$tmp/bin" "$tmp/theme-packs/paywarr-a" "$tmp/theme-packs/paywarr-b"
cp "$ROOT"/tools/image-*.sh "$tmp/tools/"
echo 'ci_pull_image() { :; }' > "$tmp/tools/ci-pull-image.sh"
for test in smoke auth upgrade; do printf '#!/usr/bin/env bash\necho "%s $*" >> "$RAN"; [[ "$FAIL" != %s ]]\n' $test $test > "$tmp/docker/$test-test.sh"; done
cat > "$tmp/bin/docker" <<'SH'
#!/usr/bin/env bash
case "$1 ${2-}" in
  'image inspect') if [[ "$3" = paywarr:candidate ]]; then echo "$LOADED"; else echo 'release@sha256:abc'; fi ;;
  run*) echo "scan ${*: -1}" >> "$RAN"; [[ "$FAIL" != scan ]] ;;
  load*) cat >/dev/null ;;
  *) exit 92 ;;
esac
SH
printf '#!/usr/bin/env bash\ncat "${@: -1}"\n' > "$tmp/bin/zstd"
chmod +x "$tmp/bin/"*
export PATH="$tmp/bin:$PATH" RAN="$tmp/ran" FAIL='' LOADED=''
cd "$tmp"
gates() { bash tools/image-gates.sh "$@"; }
run() { read -ra words <<<"$1"; bash tools/image-gate.sh paywarr:candidate "${words[@]}" >/dev/null; }

while IFS= read -r gate; do run "$gate" || fail "the gate $gate"; done < <(gates all | jq -r '.[]')
wanted='auth paywarr:candidate mariadb
auth paywarr:candidate sqlite
scan paywarr:candidate
smoke paywarr:candidate core
smoke paywarr:candidate designs default paywarr
smoke paywarr:candidate designs paywarr-a
smoke paywarr:candidate designs paywarr-b
upgrade release@sha256:abc paywarr:candidate mariadb
upgrade release@sha256:abc paywarr:candidate sqlite'
[[ "$(sort "$RAN")" = "$wanted" ]] || fail "the gates together are: $(sort "$RAN")"
[[ "$(gates older '["paywarr-b"]')" = '["core","auth sqlite","auth mariadb","designs paywarr-b"]' ]] || fail 'the older Paymenter'
for bad in '[]' '["paywarr-gone"]' '"paywarr-a"' '[1]' 'x'; do if gates all "$bad" >/dev/null 2>&1; then fail "accepted the designs $bad"; fi; done
if gates some >/dev/null 2>&1; then fail 'accepted an unknown set'; fi
while IFS='|' read -r FAIL gate; do
  if run "$gate"; then fail "$gate passed while its test failed"; fi
done <<<'smoke|core
smoke|designs paywarr-a
auth|auth mariadb
upgrade|upgrade sqlite
scan|scan'
FAIL=''
for bad in 'nothing' 'auth' 'upgrade'; do if run "$bad" 2>/dev/null; then fail "accepted the gate '$bad'"; fi; done

id="sha256:$(printf 'a%.0s' {1..64})"; echo image > saved
LOADED="$id" bash tools/image-load.sh saved "$id" || fail 'the built image is refused'
if LOADED="sha256:other" bash tools/image-load.sh saved "$id" 2>/dev/null; then fail 'accepted another image'; fi
if LOADED='' bash tools/image-load.sh saved '' 2>/dev/null; then fail 'accepted an image without an ID'; fi
if LOADED="$id" bash tools/image-load.sh missing "$id" 2>/dev/null; then fail 'accepted a missing file'; fi

# docker/smoke-test.sh runs both parts when it is given none (the stable release, a new Paymenter).
smoke="$ROOT/docker/smoke-test.sh"
grep -Fxq 'part="${2:-all}"' "$smoke" && grep -Fxq 'designs=(default paywarr "${packs[@]}")' "$smoke" || fail 'a smoke test without a part is not everything'
if bash "$smoke" image some 2>/dev/null || bash "$smoke" image designs 2>/dev/null || bash "$smoke" image designs paywarr-gone 2>/dev/null; then fail 'the smoke test accepted an unknown part'; fi
echo 'Image gates: complete, each can fail, and only the built image is accepted.'
