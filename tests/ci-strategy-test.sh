#!/usr/bin/env bash
# Which checks a change gets (tools/ci-classify.sh), and that the gate refuses anything less (tools/ci-gate.sh).
set -euo pipefail
cd "$(dirname "$0")/.."
packs='paywarr-bento paywarr-cinema'
fail() { echo "FAIL: $*" >&2; exit 1; }
A=aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa
raw() { local f; for f in "$@"; do printf ':100644 100644 %s %s M\0%s\0' $A $A "$f"; done; }
plan() { bash tools/ci-classify.sh "${BASE-develop}" "${LABELS-}" "${PACKS-$packs}" ${STAGE+"$STAGE"}; }
is() { # expected "tier themes pages btcpay silo", then files
  local want="$1" got; shift
  got="$(raw "$@" | plan | sed -n 's/^\(tier\|themes\|pages\|btcpay\|silo\)=//p' | xargs)"
  want="$(xargs <<<"$want")"
  [[ "$got" = "$want" ]] || fail "$*: got '$got', wanted '$want'"
}
all='["paywarr","paywarr-bento","paywarr-cinema"]'
# Fast: texts, pictures, styles and a design's own views.
is 'fast [] false false false' docs/theme.md README.md CHANGELOG.md CLAUDE.md screenshots/a.png
is 'fast ["paywarr-cinema"] false false false' theme-packs/paywarr-cinema/appearance.css theme-packs/paywarr-cinema/views/home.blade.php theme-packs/paywarr-cinema/fonts/x.woff2 docs/theme.md
is "fast $all false false false" themes/paywarr/css/v2.css
is "fast $all false false false" theme-packs/common/common.css
is 'fast [] false false false' theme-packs/paywarr-removed/appearance.css
# Integration: code. PHP in a design is code, and so are the shared views with the forms and payments.
is 'integration ["paywarr-cinema"] true false false' theme-packs/paywarr-cinema/theme.php
is 'integration ["paywarr-cinema"] true false false' theme-packs/paywarr-cinema/views/parts/invoice/payment.blade.php
is "integration $all true false false" themes/paywarr/data/overview.php
is "integration $all true false false" themes/paywarr/views/parts/invoice/payment.blade.php
is "integration $all true false false" theme-packs/common/views/client/account/notifications.blade.php
is 'integration [] true false false' theme-packs/contract.php
is 'integration [] true false false' extensions/Others/PaywarrStats/PeopleStats.php
is 'integration [] true false true' extensions/Servers/Paywarr/Concerns/Trials.php
is 'integration [] true false false' tests/cases/theme-contract.php
is 'integration [] true false false' extensions/Others/PaywarrConsole/Board.php public/paywarr-console/console.css tests/console/browser.cjs
is 'integration ["paywarr-bento"] true false true' theme-packs/paywarr-bento/appearance.css extensions/Servers/Paywarr/Paywarr.php
# Full: money, access, sign-in, data changes, the image, the checks, and whatever no rule names.
for f in extensions/Gateways/PaywarrMoneroPay/LivePages.php extensions/Others/PaywarrStats/migrations/1.php public/paywarr/monero-stage.js \
  docker/Dockerfile docker/theme-test.cjs tools/ci-classify.sh tools/ci-gate.sh tools/paymenter-customer-theme.sh .github/workflows/ci.yml .github/actions/chromium/action.yml \
  .github/dependabot.yml install.sh paymenter-compat.json paymenter-candidate.json phpstan-baseline.neon admin-theme/originals.sha256 public/paywarr-admin/admin.css \
  tests/crypto/run.php tests/dev-pipeline-test.sh composer.json new-folder/file.md docs/run.sh theme-packs-other/a.css extensions/Others/New/New.php; do
  got="$(raw "$f" | plan)"; grep -qx 'tier=full' <<<"$got" || fail "$f is not full: $got"
done
is 'full [] true true false' extensions/Gateways/PaywarrBTCPay/CheckoutPages.php
# The built image opens every design for whatever can change them all or is unknown, else the changed ones and a sample.
opens() { # expected designs, then files
  local want="$1" got; shift
  got="$(raw "$@" | plan | sed -n 's/^designs=//p')"
  [[ "$got" = "$want" ]] || fail "designs for $*: got '$got', wanted '$want'"
}
opens "$all" docker/Dockerfile
opens "$all" themes/paywarr/css/v2.css extensions/Servers/Paywarr/Security/Logout.php
opens "$all" docker/theme-test.cjs
opens "$all" unknown/file docker/console-test.cjs
LABELS=release-candidate opens "$all" docs/theme.md
opens '["paywarr","paywarr-bento"]' extensions/Gateways/PaywarrMoneroPay/LivePages.php
opens '["paywarr","paywarr-bento"]' docker/console-test.cjs admin-theme/originals.sha256
opens "$all" theme-packs/paywarr-cinema/appearance.css extensions/Gateways/PaywarrMoneroPay/LivePages.php
opens '[]' docs/theme.md theme-packs/paywarr-cinema/appearance.css
# A draft waits with the built image until it is ready for review; a label still asks for it, and a draft never says "CI gate".
STAGE=draft is 'integration ["paywarr-cinema"] true true false' extensions/Gateways/PaywarrBTCPay/CheckoutPages.php theme-packs/paywarr-cinema/appearance.css
STAGE=draft is 'integration [] true true true' unknown/file
STAGE=draft is 'fast [] false false false' docs/theme.md
STAGE=ready is 'full [] true true true' unknown/file
LABELS=full-ci STAGE=draft is 'full [] true true true' docs/theme.md
for f in migrations/2026.php Security/Security.php AccessControl/AdmissionGuard.php ServiceEngine/OperationPolicy.php ShopGate.php Concerns/RequestRefunds.php; do
  is 'full [] true false true' "extensions/Servers/Paywarr/$f"
done
# One critical file among harmless ones decides, wherever it stands.
is 'full [] true false true' docs/theme.md extensions/Servers/Paywarr/Security/Logout.php theme-packs/paywarr-cinema/appearance.css
everything='full [] true true true'
is "$everything" docs/theme.md unknown/file
BASE=main is "$everything" docs/theme.md
BASE='' is "$everything" docs/theme.md
LABELS=bug,release-candidate is "$everything" docs/theme.md
LABELS=full-ci is "$everything" docs/theme.md
LABELS=not-full-ci-please is 'fast [] false false false' docs/theme.md
PACKS='' is "$everything" docs/theme.md
is "$everything" $'docs/a\nb.md'
[[ "$(printf '' | plan | sed -n 's/^tier=//p')" = full ]] || fail 'no files is not full'
[[ "$(printf 'garbage' | plan | sed -n 's/^tier=//p')" = full ]] || fail 'garbage is not full'
[[ "$(printf ':100644 100644 %s %s M\0' $A $A | plan | sed -n 's/^tier=//p')" = full ]] || fail 'a missing name is not full'
[[ "$(printf 'x\0docs/theme.md\0' | plan | sed -n 's/^tier=//p')" = full ]] || fail 'an unreadable entry is not full'
for modes in '000000 120000' '100644 100755' '000000 160000'; do
  got="$(printf ':%s %s %s T\0theme-packs/paywarr-cinema/appearance.css\0' "$modes" $A $A | plan)"
  grep -qx tier=full <<<"$got" || fail "mode $modes is not full"
done
# A real diff: a file moved out of a critical folder still counts as touching it, and output is safe for GITHUB_OUTPUT.
tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
g() { git -C "$tmp" -c user.name=t -c user.email=t@example.com "$@"; }
g init -q; mkdir -p "$tmp/extensions/Servers/Paywarr/Security" "$tmp/docs"; seq 50 > "$tmp/extensions/Servers/Paywarr/Security/A.php"; g add .; g commit -qm a
g mv extensions/Servers/Paywarr/Security/A.php docs/a.md; g commit -qm b
got="$(g diff --raw -z --no-renames --no-abbrev HEAD^1 HEAD | plan)"
grep -qx tier=full <<<"$got" || fail "a move out of Security is not full: $got"
[[ "$(wc -l <<<"$got")" = 7 ]] || fail "unexpected output: $got"
# A rule that names a path which does not exist any more protects nothing.
for path in $(grep -oE 'extensions/Servers/Paywarr/(Concerns/)?[A-Za-z]+\.php' tools/ci-classify.sh | sort -u) extensions/Servers/Paywarr/{migrations,Security,AccessControl,ServiceEngine,Jobs}; do
  [[ -e "$path" ]] || fail "the critical path $path moved; update tools/ci-classify.sh"
done

# The overlay installs what the image installs: the same patches and folders.
for script in $(sed -n 's#^.* \(sh\|php\) /tmp/\(paymenter-[a-z-]*\)\.\(sh\|php\) /app.*$#\2#p' docker/Dockerfile); do
  grep -qE "(^| )${script#paymenter-}( |;)|$script\.php" tests/overlay/entrypoint.sh || fail "tests/overlay/entrypoint.sh does not run $script"
done
[[ "$(sed -n 's#^.* \(sh\|php\) /tmp/paymenter-.*$#x#p' docker/Dockerfile | wc -l)" -ge 10 ]] || fail 'the patches in docker/Dockerfile were not found'
for folder in $(sed -n 's#^COPY --chown=nginx:nginx \([^ ]*\) /app/.*#\1#p' docker/Dockerfile); do
  grep -qE "(^| )$folder( |;)" tests/overlay/entrypoint.sh || fail "tests/overlay/entrypoint.sh does not install $folder"
done

# The gate.
if ! command -v jq >/dev/null; then echo 'jq is needed for the gate test' >&2; exit 1; fi
jobs='classify tests themes pages btcpay silo image previous-paymenter new-paymenter'
needs() { # tier themes pages btcpay silo, then job=result...
  local json; json="$(jq -n --arg t "$1" --arg th "$2" --arg p "$3" --arg b "$4" --arg s "$5" --arg jobs "$jobs" \
    '($jobs|split(" ")|map({key:.,value:{result:"skipped",outputs:{}}})|from_entries) | .classify={result:"success",outputs:{tier:$t,themes:$th,pages:$p,btcpay:$b,silo:$s}} | .tests.result="success"')"
  shift 5; local pair; for pair in "$@"; do json="$(jq --arg j "${pair%=*}" --arg r "${pair#*=}" '.[$j].result=$r' <<<"$json")"; done
  printf '%s' "$json"
}
passes() { NEEDS="$(needs "$@")" bash tools/ci-gate.sh >/dev/null || fail "gate refused: $*"; }
refuses() { if NEEDS="$(needs "$@")" bash tools/ci-gate.sh >/dev/null 2>&1; then fail "gate accepted: $*"; fi; }
passes fast '[]' false false false
passes fast '["paywarr-cinema"]' false false false themes=success
passes integration '[]' true false true pages=success silo=success
passes full '[]' true true true pages=success btcpay=success silo=success image=success previous-paymenter=success new-paymenter=success
refuses fast '["paywarr-cinema"]' false false false
refuses fast '[]' false false false image=failure
refuses fast '[]' false false false themes=cancelled
refuses integration '[]' false false false
refuses full '[]' false true true btcpay=success silo=success image=success previous-paymenter=success new-paymenter=success
refuses integration '[]' true false true pages=success
refuses '' '' '' '' ''
refuses fast '' false false false
refuses fast '[]' false '' false
refuses fast '[]' false false false classify=failure
for result in failure cancelled skipped; do
  refuses fast '[]' false false false tests=$result
  for job in btcpay silo image previous-paymenter new-paymenter; do
    refuses full '[]' true true true pages=success btcpay=success silo=success image=success previous-paymenter=success new-paymenter=success "$job=$result"
  done
done
# ci.yml and the gate know the same jobs, and the gate always runs.
ci=.github/workflows/ci.yml
listed="$(sed -n 's/^    needs: \[\(classify, .*\)\]$/\1/p' "$ci" | tr -d ' ' | tr ',' ' ')"
[[ "$listed" = "$jobs" ]] || fail "the gate waits for '$listed', not '$jobs'"
present="$(sed -n '/^jobs:/,$p' "$ci" | sed -n 's/^  \([a-z-]*\):$/\1/p' | grep -vx gate | xargs)"
[[ "$present" = "$jobs" ]] || fail "ci.yml has the jobs '$present'"
for job in $jobs; do grep -qE "^expect $job " tools/ci-gate.sh || fail "the gate does not check $job"; done
grep -A3 '^  gate:' "$ci" | grep -Fxq '    if: always()' || fail 'the gate can be skipped'
grep -Fxq "    name: \${{ github.event.pull_request.draft && 'CI gate (draft)' || 'CI gate' }}" "$ci" || fail 'a draft can show a green CI gate'
grep -Fq "STAGE: \${{ github.event.pull_request.draft && 'draft' || 'ready' }}" "$ci" || fail 'the rules do not know a draft'
grep -Fq 'types: [opened, synchronize, reopened, ready_for_review,' "$ci" || fail 'a draft that becomes ready gets no full CI'
if grep -q 'continue-on-error' .github/workflows/*.yml; then fail 'a job may fail unseen'; fi
grep -Fq "git show 'HEAD^1:tools/ci-classify.sh'" "$ci" || fail 'the rules are not read from the base branch'
echo 'Change classification and CI gate checks passed.'
