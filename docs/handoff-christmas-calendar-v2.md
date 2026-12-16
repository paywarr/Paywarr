# Handoff: Christmas Calendar V2 (PR #133)

For whoever continues this work (ChatGPT, Codex or a person). Branch
`feat/christmas-calendar-v2`, draft PR #133 to `develop`. Don't merge it,
and don't release it to stable or latest, without the owner's approval.

## What is done

- **Reward library** (`Rewards.php`, admin `SeasonsRewards`): 80 starter
  rewards (40/18/12/7/3), each with id, name, description, type, amount,
  rarity, icon or picture, category, tags, value, active. You can create, edit,
  duplicate, turn off and filter rewards. Installing the starter library never
  overwrites a reward and can be run again. Only gifts Paywarr can give:
  free days, free requests, invoice discount, codes, friend codes, surprise,
  greeting.
- **Odds** (`Rewards::oddsProblem`, `settings`, `feasibility`): 53/28/13/5/1
  by default and 0/0/70/25/5 for door 24. Decimals are allowed and the sum
  must be exactly 100. Rules cover type limits, minimum Rare/Epic/Legendary,
  no duplicates and a budget.
- **Shuffle** (`Rewards::shuffle`): 24 distinct rewards, door 24 drawn first,
  locked doors kept, and one door at a time. Impossible rules are refused
  with the reason. It uses `random_int`.
- **Draft and Publish** (`ChristmasCalendar::shuffleDraft`, `lockDoor`,
  `saveDraftDoor`, `copyIntoDraft`, `discardDraft`, `publishDraft`): every
  change goes to `calendar-draft-<year>`. Publish only changes doors no
  customer opened and whose day has not come (`changeableDays`). It holds a
  cache lock so it can't run twice at once. Doors keep a snapshot of their
  reward.
- **Admin** (`SeasonsCalendar`): the tabs are Overview, Reward Library,
  Odds & Rules and Calendar Builder. Preview, Customer's gifts and Year are
  page header actions. Builder doors show icon, name, rarity, gift and value.
- **Winners** (`SeasonsWinners`, `CalendarReport::claims`,
  `ChristmasCalendar::claims`): every opened door with customer, door,
  reward, rarity, time and status, plus search and filters. It is read-only.
- **Customer page** (`ChristmasCalendar::page`, `hero`, `doors`, `winnings`,
  `oddsBox`, `countdown`, `styles`):
  - Theme colours via `hsl(var(--color-*))`.
  - Opened doors show a picture or icon, name, rarity and value, with a
    reveal animation for the door just opened.
  - The hero counts opened and missed doors and has a progress bar.
  - Winnings are in their own scroll box.
  - The odds are the calendar's actual shares, not per-open chances, with
    door 24's own odds when it draws on opening.
  - Danish lines are in `lang/da.json`. The owner asked for them for this
    feature, although CLAUDE.md says no new Danish lines.
  - Locked doors contain nothing of their reward (unit test "a locked door
    shows nothing").
- **Menu**: `SeasonsWinners` sits next to `SeasonsCalendar` and
  `SeasonsRewards` in `PaywarrMenu` (Events hub).

## Storage and migrations

Nothing new in the database. The `Property` rows (`model_type`
`paywarr-seasons`, `model_id` 0) are:

- `calendar-plan-<year>`
- `calendar-rules`
- `calendar-rewards`
- `calendar-shuffle`
- `calendar-draft-<year>`

Per customer there are `seasons_calendar_<year>` and
`seasons_calendar_discount`. Existing plans, such as 2026's, work unchanged.

## Tests

- Unit: `php tests/seasons/run.php` (CI job `tests`).
- Integration with a real Paymenter, Docker, MariaDB or SQLite:
  `tests/seasons/integration/run.sh`.
  - Scenarios plus `draft.php` (starter, draft, publish, protection of
    opened doors).
  - `browser.cjs` (Playwright): the customer page, admin preview and gifts,
    year, rewards, Odds & Rules, Calendar Builder, Shuffle, Publish, Winners,
    and phone width in light and dark.
- CI uploads screenshots as the artifact `seasons-screenshots-<db>` when
  `SHOT` is set (it is in the workflow).
- There is no local PHP or Docker in the environment the first agent used;
  everything was verified in GitHub Actions.

## Open points and known limits

- Review after #132 (develop c0df61b). On cfe6727 Livewire mounted
  mountedActionSchema0.day, but the inactive tab hid the entire modal.
  3705996 moved EmbeddedTable outside the tabs. CI then passed Preview,
  Customer's gifts and Year. Rewards had no dialog or table in the DOM.
  Rewards and Winners now explicitly render EmbeddedTable. Check the
  first starter on page one, since the table has 25 rows per page.
  Both CI accessibility snapshots on 9d24d62 show Filament confirmations
  as alertdialog. The Gift pool form uses dialog.
- Publish and open share a cache lock per year. Use a shared atomic cache
  across workers. Publishing writes the plan and removes the draft in one
  transaction, rolling back if the shop date changes during the write.
  Opens retain the user row lock. Check the PR checks for both databases.
- Shuffle counts frozen doors from the current plan and estimates legacy
  values. Publish rechecks the budget, type limits and duplicate IDs on
  the combined plan. Minimums cannot select a rarity with zero odds.
- Not built:
  - combined gifts (a surprise gives one gift);
  - per-reward limits (only per type);
  - upload credits, freeleech or bonus points (Paywarr can't give them).
- Danish dates use PHP's English month names ("16. Dec 2026").

## Manual checks before release

1. Admin → Events → Christmas rewards: install the starter library. Then
   edit, duplicate and turn off a reward.
2. Christmas calendar → Year: next year. Then Odds & Rules, Calendar
   Builder → Shuffle, Shuffle one door, Lock, Discard, Shuffle, Publish.
3. On a shop in December: open a door as a customer. Check the reveal, Your
   winnings, the countdown, then the light and dark themes and a phone.
4. Christmas winners: the door shows with status Given.
