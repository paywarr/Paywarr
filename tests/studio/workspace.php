<?php

// What Studio's page answers the browser: opening, saving, a second editor, copies, files, versions and a draft that cannot be read.
// Execute inside tests/overlay after installing the Console fixtures. All changes roll back.
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Admin\Pages\ThemeStudio;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Designs;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Preview;

require_once base_path('themes/paywarr/data/studio/Layout.php');
$ok = function (bool $right, string $what): void {
    if (!$right) {
        throw new RuntimeException($what);
    }
};
$open = function (string $design, string $copy = ''): ThemeStudio {
    $page = new ThemeStudio();
    [$page->design, $page->storyline, $page->openedCopy] = [$design, true, $copy];

    return $page;
};
DB::beginTransaction();
try {
    $staff = User::firstOrFail();
    $staff->setRelation('role', new Role(['permissions' => ['*']]));
    auth()->setUser($staff);
    $design = 'paywarr-default';
    foreach (array_keys(Designs::all()) as $name) {
        if (Designs::supportsLayout($name)) {
            $setup = $open($name)->openWorkspace();
            $ok(json_encode($setup) !== false && count($setup['parents']) === 6 && isset($setup['document']['motion'], $setup['widgets'], $setup['menus'], $setup['parents'][$name]['base']['accent']), "Opening $name");
            $ok(count(array_filter($setup['parents'], fn (array $one) => empty($one['menu']))) === 0, 'Every design says what its menu looks like');
        }
    }

    // Classic Crimson is a separate form from Storyline. A stale form may save
    // disjoint edits but cannot overwrite an overlapping field or the layout.
    $classic = new ThemeStudio();
    $classic->design = 'paywarr-crimson';
    $initial = Designs::snapshot($classic->design);
    $baseline = $initial['published'];
    $classic->rev = $initial['revision'];
    $classic->saved = Preview::show($classic->design, $baseline);
    $classic->steps = [$classic->saved];
    $saveForm = new ReflectionMethod(ThemeStudio::class, 'saveFormDraft');
    $document = \Paywarr\Studio\Layout::blank($classic->design);
    $document['tokens']['radius'] = 6;
    $ok(Designs::saveDraft($classic->design, ['hero_title' => 'Remote title'] + $baseline, $classic->rev, $document) !== null, 'First Crimson draft');
    $ok($saveForm->invoke($classic, ['crimson_depth' => 'flat'] + $baseline), 'The stale Crimson form can save a disjoint field');
    $saved = Designs::snapshot($classic->design);
    $ok($saved['draft']['values']['hero_title'] === 'Remote title'
        && $saved['draft']['values']['crimson_depth'] === 'flat'
        && $saved['layout'] === $document
        && $saved['published'] === $baseline
        && $classic->steps === [], 'Crimson keeps both field edits, the layout and the published settings');
    $ok(!$saveForm->invoke($classic, ['hero_title' => 'Overlapping edit'] + $baseline)
        && Designs::snapshot($classic->design)['revision'] === $saved['revision'], 'A genuine Crimson conflict leaves the saved draft alone');
    $ok($saveForm->invoke($classic, $baseline)
        && Designs::snapshot($classic->design)['revision'] === $saved['revision'], 'An unchanged stale form does not rewrite the saved draft');
    $ok(Designs::discardDraft($classic->design, $saved['revision']), 'Remove the Crimson fixture draft');

    // Two editors: the second learns what the first left, and its next save is against that.
    [$one, $two] = [$open($design), $open($design)];
    $document = $one->openWorkspace()['document'];
    $two->openWorkspace();
    $mine = ['tokens' => ['radius' => 6], 'motion' => 'calm'] + $document;
    $ok(isset($one->writeWorkspace($mine)['saved']), 'First save');
    $answer = $two->writeWorkspace(['tokens' => ['scale' => 110]] + $document);
    $ok(($answer['conflict'] ?? false) && $answer['theirs']['tokens'] === ['radius' => 6] && $answer['theirs']['motion'] === 'calm', 'The second editor gets the first one\'s draft');
    $both = ['tokens' => ['radius' => 6, 'scale' => 110]] + $mine;
    $ok(isset($two->writeWorkspace($both)['saved']), 'Saving what was combined');

    // Movement is the design's own field, so its other settings page and the shop agree.
    $published = $two->writeWorkspace($both, true, 'Rounder');
    $ok(isset($published['live']) && $published['version'] >= 2 && Designs::published($design)[Designs::movementField($design)] === 'calm', 'Publishing writes movement where the design reads it');
    $versions = $two->workspaceVersions();
    $ok($versions[0]['note'] === 'Rounder' && $versions[0]['by'] === $staff->name, 'The version has a note and a name');
    $restored = $two->restoreWorkspace($versions[1]['number']);
    $ok(!isset($restored['document']['tokens']) && Designs::snapshot($design)['live']['tokens']['radius'] === 6, 'An earlier version comes back in the draft only');
    $ok(isset($two->discardWorkspace()['discarded']) && Designs::draft($design) === null, 'The draft can be put away');

    // What cannot be published says why, and stays a draft.
    $wrong = ['css' => ['global' => 'body { position: fixed; }'], 'tokens' => ['ink' => '#777777', 'background' => '#888888']] + $document;
    $kinds = array_column($two->reviewWorkspace($wrong)['problems'], 'kind');
    $ok(in_array('css', $kinds, true) && in_array('colour', $kinds, true), 'The problems are listed');
    $ok(isset($two->writeWorkspace($wrong, true)['error']) && isset($two->writeWorkspace($wrong)['saved']), 'A draft may have mistakes, the shop may not');
    $two->discardWorkspace();
    $smuggled = ['pages' => ['home' => ['regions' => ['main' => [['id' => 'x1', 'type' => 'loyalty.stamps', 'version' => 1, 'at' => ['mobile' => ['props' => ['columns' => '1fr) } </style>']]]]]]]]] + $document;
    $ok(isset($two->writeWorkspace($smuggled, true)['error']) && isset($two->writeWorkspace($smuggled)['error']), 'A document does not vouch for its own unknown parts');

    // A copy on another design, with what the owner changed; publishing it takes the shop there and leaves the first design's draft alone.
    $two->writeWorkspace(['tokens' => ['radius' => 2]] + $document);
    $id = bin2hex(random_bytes(16));
    $moved = ['parent' => 'paywarr-nova', 'tokens' => ['radius' => 24]] + $document + ['child' => ['id' => $id, 'name' => 'Winter']];
    $ok(isset($two->writeWorkspace($moved)['saved']) && isset(Designs::copies()[$id]), 'A copy on another design');
    $out = $two->writeWorkspace($moved, true);
    $theme = App\Models\Setting::whereNull('settingable_type')->where('key', 'theme')->first()->value;
    $ok(isset($out['live']) && $theme === 'paywarr-nova' && Designs::snapshot('paywarr-nova')['live']['tokens']['radius'] === 24, 'The copy is what the shop shows');
    $ok(Designs::snapshot($design)['layout']['tokens']['radius'] === 2, 'The first design\'s draft is as it was');

    // To a file and back, as a new copy.
    $file = $two->exportWorkspace($moved)['file'];
    $in = $open($design);
    $in->openWorkspace();
    $theme = $in->importWorkspace($file);
    $ok($theme['document']['tokens'] === ['radius' => 24] && $theme['document']['child']['name'] === 'Winter' && $theme['document']['child']['id'] !== $id, 'A theme from a file is a copy of its own');
    $ok(isset($in->writeWorkspace($theme['document'])['saved']), 'And can be saved');
    foreach (['', '{}', '{"paywarr-theme":1,"design":"nope","values":[],"document":{}}', str_replace('"radius": 24', '"radius": "24"', $file)] as $bad) {
        $ok(isset($in->importWorkspace($bad)['error']), 'A file that is not a theme is refused');
    }
    $ok(isset($in->deleteWorkspaceCopy($theme['document']['child']['id'])['deleted']) && count(Designs::copies()) === 1, 'A copy can be deleted');

    // A damaged draft opens on what customers see, and its text can be kept.
    $row = Designs::draft($design)['layout'];
    DB::table('paywarr_layouts')->where('id', $row)->update(['document' => '{"schema":99}']);
    $broken = $open($design);
    $setup = $broken->openWorkspace();
    $ok($setup['broken'] === true && $setup['document']['pages'] !== null && $broken->rawWorkspace()['file'] === '{"schema":99}', 'A draft that cannot be read');
    $ok(isset($broken->writeWorkspace($setup['document'])['saved']) && !$open($design)->openWorkspace()['broken'], 'Starting again from the shop');

    // Without the right to publish everything else works.
    $staff->setRelation('role', new Role(['permissions' => ['admin.settings.update', 'admin.studio.edit', 'admin.studio.preview']]));
    $page = $open($design);
    $ok($page->openWorkspace()['may'] === ['publish' => false, 'restore' => false, 'import' => false], 'The browser knows what this role may do');
    foreach ([fn () => $page->writeWorkspace($document, true), fn () => $page->restoreWorkspace('000001'), fn () => $page->importWorkspace($file)] as $call) {
        try {
            $call();
            $refused = false;
        } catch (Symfony\Component\HttpKernel\Exception\HttpException $error) {
            $refused = $error->getStatusCode() === 403;
        }
        $ok($refused, 'A role without the permission is refused by the server');
    }
    echo "studio-workspace-ok\n";
} finally {
    DB::rollBack();
}
