#!/usr/bin/env bash
# Proof of the calendar's ledger (Ledger.php), sourced by a script that has it() (a PHP file here, run in Paymenter with
# IT_* variables), pass(), fail(), $WORK and $DB. LEDGER_PEOPLE and LEDGER_WORKERS set its size.
echo "The calendar's ledger ($DB)"
PEOPLE="${LEDGER_PEOPLE:-100}"
WORKERS="${LEDGER_WORKERS:-20}"
led() { it ledger.php "$@"; }
# many <door(s)> [IT_X=y ...]: every customer opens the door(s), WORKERS at the same moment. Prints outcome: count, and seconds.
many() {
  local doors=$1 pids=() at i; shift
  at=$(( $(date +%s) + ${LEDGER_WAIT:-12} ))
  for (( i = 0; i < WORKERS; i++ )); do led IT_DO=open IT_DOOR="$doors" IT_OF="$WORKERS" IT_PART="$i" IT_AT="$at" "$@" > "$WORK/many.$i" & pids+=("$!"); done
  for i in "${pids[@]}"; do wait "$i" || fail "an opening worker failed"; done
  cat "$WORK"/many.* | jq -sc '{did: (map(.did | to_entries[]) | group_by(.key) | map({(.[0].key): (map(.value) | add)}) | add), seconds: (((map(.to) | max) - (map(.from) | min)) * 100 | round / 100)}'
}
want() { [ "$(jq -c "$2" <<<"$1")" = "$3" ] || fail "$4: $1"; }

r="$(led IT_DO=setup IT_PEOPLE="$PEOPLE")"
want "$r" '[.people == .may, .on]' '[true,false]' "customers"

r="$(many 1,2,3)"; old="$(jq .seconds <<<"$r")"
want "$r" .did "{\"opened\":$((PEOPLE * 3))}" "opening the old way"
want "$(led IT_DO=tables)" . false "a shop without limits has no tables"
pass "off: $((PEOPLE * 3)) doors open as before, and the shop has no new tables ($old s)"

whole="$(led IT_DO=first | jq -r .value)"
led IT_DO=break >/dev/null
want "$(led IT_DO=switch)" '[(.problems | length), .on]' '[1,false]' "a record that cannot be read"
led IT_DO=break IT_MEND="$whole" >/dev/null
want "$(led IT_DO=copy)" '[.copied, .problems, .customers_untouched, .rows]' "[3,[],true,$((PEOPLE * 3))]" "copying the rest"
want "$(led IT_DO=copy)" '[.copied, .problems, .rows]' "[0,[],$((PEOPLE * 3))]" "copying again"
want "$(led IT_DO=check)" .wrong '[]' "the copy"
pass "switching on makes the tables and copies: a record it cannot read is told and keeps the switch off; mended, every door is there once, also when it runs again"
want "$(led IT_DO=switch)" '[.problems, .on]' '[[],true]' "switching on"

at=$(( $(date +%s) + 14 )); pids=()
for i in $(seq 1 25); do led IT_DO=open IT_DOOR=4 IT_TIMES=2 IT_AT="$at" > "$WORK/same.$i" & pids+=("$!"); done
for i in "${pids[@]}"; do wait "$i" || fail "a worker failed"; done
r="$(cat "$WORK"/same.* | jq -sc 'map(.did | to_entries[]) | group_by(.key) | map({(.[0].key): (map(.value) | add)}) | add')"
want "$r" . '{"opened":1,"refused:opened":49}' "50 openings of one door"
pass "50 openings of one customer's door at once: one gift, 49 refused"

led IT_DO=plan IT_PLAN='{"5":{"type":"days","amount":2},"6":{"type":"code","amount":20},"7":{"type":"discount","amount":30},"8":{"type":"surprise","amount":0,"choices":[{"type":"days","amount":1,"weight":50},{"type":"days","amount":7,"weight":50}]},"9":{"type":"days","amount":5},"10":{"type":"surprise","amount":0,"choices":[{"type":"days","amount":3,"weight":10},{"type":"days","amount":4,"weight":60},{"type":"discount","amount":20,"weight":30}]}}' >/dev/null
led IT_DO=limits IT_LIMITS='{"stock":{"days:2":5000,"code:20":5000,"discount:30":5000},"budget":50000}' >/dev/null
for door in 5 6 7; do
  r="$(led IT_DO=fail IT_DOOR="$door")"
  want "$r" '[.left_behind, .then_opened, .failed_after_writes >= 4]' '[[],true,true]' "door $door failing after every write"
done
pass "free days, a code and a discount, each failing after every single write in turn: nothing is left behind, then the door opens"

want "$(led IT_DO=limits IT_LIMITS='{"stock":{"days:5":10}}')" . '{"days:5":10}' "what is left"
r="$(many 9)"; want "$r" .did "{\"opened\":$PEOPLE}" "a gift there are 10 of"
r="$(led IT_DO=check IT_DOOR=9)"
want "$r" '[.wrong, .stock, .door]' "[[],{\"days:5\":0},{\"days:5\":10,\"note:0 stock\":$((PEOPLE - 10))}]" "exactly 10"
pass "$PEOPLE customers and 10 gifts: exactly 10 given, the others a greeting"

spent="$(jq .spent <<<"$r")"
led IT_DO=limits IT_LIMITS="{\"budget\":$(( spent / 100 + 60 ))}" >/dev/null
r="$(many 8)"; want "$r" .did "{\"opened\":$PEOPLE}" "a budget of 60 days more"
r="$(led IT_DO=check IT_DOOR=8)"
want "$r" "[.wrong, .spent + .stock.budget, .stock.budget < 100]" "[[],$(( (spent / 100 + 60) * 100 )),true]" "the budget"
pass "a budget of 60 free days: spent to the last day and never past it"

# Many doors with the same few limited gifts, in any order, while drafts are published.
led IT_DO=plan IT_PLAN="$(jq -nc '[range(11; 21)] | map({key: tostring, value: {type: "surprise", amount: 0, choices: [{type: "days", amount: 3, weight: 30}, {type: "days", amount: 4, weight: 30}, {type: "discount", amount: 20, weight: 20}, {type: "requests", amount: 3, weight: 20}]}}) | from_entries')" >/dev/null
led IT_DO=limits IT_LIMITS='{"stock":{"days:3":'$((PEOPLE * 2 / 5))',"days:4":'$((PEOPLE / 4))',"discount:20":'$((PEOPLE * 3 / 10))',"requests:3":'$((PEOPLE * 7 / 20))'},"each":{"days:3":1},"instead":"pool"}' >/dev/null
at=$(( $(date +%s) + ${LEDGER_WAIT:-12} ))
led IT_DO=publish IT_AT="$at" IT_UNTIL="$(( at + 20 ))" > "$WORK/publish" & publisher=$!
r="$(many 11,12,13,14,15,16,17,18,19,20)"; wait "$publisher" || fail "the publisher failed"
slow=0
if [ "$DB" = sqlite ]; then
  # One door at a time in the whole shop: under this load some wait past the lock's 10 seconds, as they do without the
  # ledger. They get nothing and press again.
  slow="$(jq '.did["error:LockTimeoutException "] // 0' <<<"$r")"
  want "$r" '.did | del(.["error:LockTimeoutException "]) | keys' '["opened"]' "ten doors each while publishing"
  want "$(many 11,12,13,14,15,16,17,18,19,20)" .did.opened "$([ "$slow" = 0 ] && echo null || echo "$slow")" "pressing again"
else
  want "$r" .did "{\"opened\":$((PEOPLE * 10))}" "ten doors each while publishing"
fi
p="$(cat "$WORK/publish")"; want "$p" "[.published > 0, .errors - [\"$([ "$DB" = sqlite ] && echo 'LockTimeoutException ')\"]]" '[true,[]]' "publishing"
r="$(led IT_DO=check IT_TEXTS=1)"
want "$r" '[.wrong + .too_many, .doors == .rows, (.stock | map(select(. != 0)) | length)]' '[[],true,0]' "opened doors against the published plan"
pass "$((PEOPLE * 10)) openings in any order during $(jq .published <<<"$p") publishes: no opened door changed, no limit passed, $slow had to press again"

r="$(many 21,22,23)"; want "$r" .did "{\"opened\":$((PEOPLE * 3))}" "the new way without limits"
pass "$((PEOPLE * 3)) doors without a limit: $(jq .seconds <<<"$r") s (the old way: $old s)"

led IT_DO=limits IT_LIMITS="{\"stock\":{\"days:5\":$((PEOPLE / 2 + 10))}}" >/dev/null
led IT_DO=plan IT_PLAN='{"24":{"type":"days","amount":5}}' >/dev/null
before="$(led IT_DO=check)"
want "$(led IT_DO=off)" .on false "switching off"
r="$(many 8,9,14,22)"; want "$r" .did "{\"refused:opened\":$((PEOPLE * 4))}" "doors opened with the ledger, after going back"
[ "$(led IT_DO=check)" = "$before" ] || fail "going back gave something again"
led IT_DO=open IT_DOOR=24 IT_OF=2 IT_PART=0 >/dev/null
want "$(led IT_DO=check)" '.doors - .rows' "$((PEOPLE / 2))" "doors opened after going back"
want "$(led IT_DO=switch)" '[.copied, .problems, .on]' "[$((PEOPLE / 2)),[],true]" "on again"
want "$(led IT_DO=check)" '[.wrong, .doors - .rows, .stock]' '[[],0,{"days:5":0}]' "on again: doors and stock"
pass "going back: every door stays opened and gives nothing again; on again, the doors and gifts from between are counted"
