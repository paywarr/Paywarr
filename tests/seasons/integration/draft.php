<?php

// Christmas Calendar V2 in a real Paymenter, for customer IT_USER (who opened doors 1, 2, 4 and 9):
// the starter library installs once and never over a changed reward; a shuffle goes into a draft,
// never to customers; publishing changes only doors no customer opened and whose day has not come;
// locked doors stay; Discard leaves the plan; editing a reward later never changes a published door.
use App\Models\Property;
use App\Models\User;
use Paymenter\Extensions\Others\PaywarrSeasons\ChristmasCalendar;

$user = User::findOrFail((int) getenv('IT_USER'));
$year = (int) ChristmasCalendar::now()->format('Y');
$next = $year + 1;
$checks = [];

$checks['starter installed'] = ChristmasCalendar::installStarter() === 80 && count(ChristmasCalendar::rewards()) === 80;
ChristmasCalendar::saveReward(['name' => 'Changed cocoa'] + ChristmasCalendar::rewards()['starter-days-cocoa']);
$checks['installed once, changes kept'] = ChristmasCalendar::installStarter() === 0 && ChristmasCalendar::rewards()['starter-days-cocoa']['name'] === 'Changed cocoa';

// This year: opened doors, and in December the days that have come, never change.
$claims = ChristmasCalendar::opened($user, $year);
$before = ChristmasCalendar::plan($year);
$fixed = array_diff(range(1, 24), ChristmasCalendar::changeableDays($year));
$checks['opened doors are fixed'] = array_diff([1, 2, 4, 9], $fixed) === [];
if ($fixed === range(1, 24)) {
    // Christmas has passed this year: nothing may change, so a shuffle is refused.
    try {
        ChristmasCalendar::shuffleDraft($year);
        $checks['refused after Christmas'] = false;
    } catch (RuntimeException $e) {
        $checks['refused after Christmas'] = true;
    }
    ChristmasCalendar::copyIntoDraft($year, $year);
}
if ($fixed !== range(1, 24)) {
    ChristmasCalendar::shuffleDraft($year);
}
$checks['a shuffle reaches no customer'] = ChristmasCalendar::plan($year) === $before && ChristmasCalendar::draft($year) !== null;
$draft = ChristmasCalendar::draft($year)['doors'];
$done = ChristmasCalendar::publishDraft($year);
$after = ChristmasCalendar::plan($year);
$checks['publish keeps fixed doors'] = $done['kept'] === count($fixed) && array_intersect_key($after, array_flip($fixed)) === array_intersect_key($before, array_flip($fixed));
$checks['publish takes the draft elsewhere'] = array_diff_key($after, array_flip($fixed)) === array_diff_key($draft, array_flip($fixed));
$checks['the draft is gone'] = ChristmasCalendar::draft($year) === null;
$checks['what a customer got stays'] = isset($claims[1]) && ChristmasCalendar::opened($user, $year) === $claims;

// A legacy greeting can remain in the library, but cannot enter a fresh shuffle by default.
ChristmasCalendar::saveReward(['id' => '', 'name' => 'Legacy greeting', 'type' => 'note', 'amount' => 0, 'value' => 0] + ChristmasCalendar::rewards()['starter-days-cocoa']);
$checks['greetings excluded by default'] = !ChristmasCalendar::shuffleSettings()['allow_greetings'];
ChristmasCalendar::shuffleDraft($next);
$checks['all new doors offer gifts'] = !in_array('note', array_column(ChristmasCalendar::draft($next)['doors'], 'type'), true);
ChristmasCalendar::discardDraft($next);

// Next year: locks, one door, discard, and the library edited afterwards.
ChristmasCalendar::copyIntoDraft(null, $next);
$copied = ChristmasCalendar::draft($next)['doors'];
ChristmasCalendar::lockDoor($next, 5, true);
ChristmasCalendar::shuffleDraft($next);
$one = ChristmasCalendar::draft($next)['doors'];
$checks['a locked door stays'] = $one[5] === $copied[5] && $one[6] !== $copied[6];
ChristmasCalendar::shuffleDraft($next, 7);
$two = ChristmasCalendar::draft($next)['doors'];
$checks['one door shuffled alone'] = array_diff_key($two, [7 => 1]) === array_diff_key($one, [7 => 1]);
$plan = ChristmasCalendar::plan($next);
ChristmasCalendar::discardDraft($next);
$checks['discard leaves the plan'] = ChristmasCalendar::plan($next) === $plan && ChristmasCalendar::draft($next) === null;
ChristmasCalendar::shuffleDraft($next);
ChristmasCalendar::publishDraft($next);
$published = ChristmasCalendar::plan($next);
$reward = ChristmasCalendar::rewards()[$published[3]['reward']];
ChristmasCalendar::saveReward(['name' => 'Renamed later', 'amount' => $reward['type'] === 'note' || $reward['type'] === 'surprise' ? 0 : 99] + $reward);
$checks['a published door keeps its copy'] = ChristmasCalendar::plan($next)[3] === $published[3];

// A manual edit after shuffle cannot bypass the budget or consume the draft on failure.
ChristmasCalendar::saveDraftDoor($next, 3, ['type' => 'days', 'amount' => 2, 'text' => 'Two days']);
ChristmasCalendar::saveShuffleSettings(['max_value' => 1] + ChristmasCalendar::shuffleSettings());
$checks['over-budget publish refused'] = false;
try {
    ChristmasCalendar::publishDraft($next);
} catch (RuntimeException $e) {
    $checks['over-budget publish refused'] = str_contains($e->getMessage(), 'budget')
        && ChristmasCalendar::plan($next) === $published && ChristmasCalendar::draft($next) !== null;
}

// Put back: the plans of both years, the library, the odds and any draft.
Property::where('model_type', 'paywarr-seasons')->where('model_id', 0)
    ->whereIn('key', [ChristmasCalendar::REWARDS_KEY, ChristmasCalendar::SETTINGS_KEY, ChristmasCalendar::DRAFT_KEY . '-' . $year, ChristmasCalendar::DRAFT_KEY . '-' . $next,
        ChristmasCalendar::PLAN_KEY . '-' . $year, ChristmasCalendar::PLAN_KEY . '-' . $next])->delete();
echo json_encode(array_keys(array_filter($checks, fn ($ok) => !$ok))), "\n";
