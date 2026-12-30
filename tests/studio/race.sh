# Sourced only inside the disposable Console overlay. Both processes use the same initial revision.
studio_design='paywarr-default'
studio_class='\Paymenter\Extensions\Others\PaywarrThemeStudio\Designs'
studio_rev="$(artisan tinker --execute="echo $studio_class::snapshot(\"$studio_design\")[\"revision\"];" | tail -n 1)"
[[ "$studio_rev" =~ ^[0-9a-f]{64}$ ]]
studio_race="$(mktemp -d)"
for writer in one two; do
  artisan tinker --execute="echo $studio_class::saveDraft(\"$studio_design\", [], \"$studio_rev\") ? \"saved\" : \"conflict\";" > "$studio_race/$writer" &
  if [[ "$writer" == one ]]; then first=$!; else second=$!; fi
done
wait "$first"
wait "$second"
test "$(for result in "$studio_race/one" "$studio_race/two"; do tail -n 1 "$result"; echo; done | sort | xargs)" = 'conflict saved'
test "$(artisan tinker --execute="echo (int) $studio_class::discardDraft(\"$studio_design\", $studio_class::snapshot(\"$studio_design\")[\"revision\"]);" | tail -n 1)" = 1
