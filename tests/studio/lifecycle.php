<?php

// Execute inside tests/overlay after installing the Console fixtures. All changes roll back.
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Designs;
use Paywarr\Studio\Layout;

require_once base_path('themes/paywarr/data/studio/Layout.php');
DB::beginTransaction();
try {
    $design = 'paywarr-default';
    $snapshot = Designs::snapshot($design);
    $values = $snapshot['published'];
    $base = $snapshot['revision'];
    $doc = Layout::blank($design);
    $doc['pages']['home']['regions']['main'][] = ['type' => 'core.text', 'version' => 1, 'id' => 'first', 'props' => ['text' => 'One']];
    // Copies must not acquire the parent's draft or publish pointer.
    $key = bin2hex(random_bytes(16));
    $copyRev = Designs::saveCopy($key, 'Harbor winter', $doc, null);
    if (!$copyRev || Designs::saveCopy($key, 'Lost', $doc, null) !== null) {
        throw new RuntimeException('Child creation conflict missed');
    }
    $other = $doc;
    $other['parent'] = 'paywarr-nova';
    $changed = Designs::saveCopy($key, 'Harbor summer', $other, $copyRev);
    $copy = Designs::copyDraft($key);
    if (!$changed || $copy['document'] !== $other || $copy['name'] !== 'Harbor summer'
        || Designs::saveCopy($key, 'Lost', $doc, $copyRev) !== null
        || Designs::snapshot($design)['revision'] !== $base) {
        throw new RuntimeException('Copy or parent revision isolation failed');
    }
    foreach ([['../copy', 'Name', $doc], [$key, '', $doc], [$key, 'Bad', ['parent' => '../theme'] + $doc]] as [$id, $name, $entry]) {
        try {
            Designs::saveCopy($id, $name, $entry, $changed);
            throw new RuntimeException('Invalid copy accepted');
        } catch (InvalidArgumentException $expected) {
        }
    }
    $rev = Designs::saveDraft($design, $values, $base, $doc);
    if (!$rev || Designs::saveDraft($design, $values, $base, $doc) || Designs::snapshot($design)['layout'] !== $doc) {
        throw new RuntimeException('Draft race or lost layout');
    }
    if (Designs::snapshot($design)['live'] !== Layout::blank($design)) {
        throw new RuntimeException('Draft leaked');
    }
    if (!Designs::publish($design, $values, $rev, false, 'First', $doc)
        || Designs::publish($design, $values, $base, false, '', $doc)
        || Designs::snapshot($design)['live'] !== $doc) {
        throw new RuntimeException('Publication race or lost layout');
    }
    $after = Designs::snapshot($design);
    try {
        Designs::publish($design, $values, $after['revision'], false, '', ['schema' => 99]);
        throw new RuntimeException('Invalid schema published');
    } catch (InvalidArgumentException $expected) {
    }
    if (Designs::snapshot($design)['revision'] !== $after['revision'] || count(Designs::versions($design)) !== 2) {
        throw new RuntimeException('Invalid save changed live data or missing baseline');
    }
    $design = 'paywarr-crimson';
    $requestDefault = 'From the opening request';
    Event::listen(Designs::EVENT, static function (string $parent) use (&$requestDefault): array {
        return $parent === 'paywarr-crimson'
            ? [['name' => 'revision_test_field', 'type' => 'text', 'default' => $requestDefault]]
            : [];
    });
    $opened = Designs::snapshot($design);
    $requestDefault = 'From the save request';
    $duringSave = Designs::snapshot($design);
    if ($opened['published']['revision_test_field'] === $duringSave['published']['revision_test_field']
        || $opened['revision'] !== $duringSave['revision']) {
        throw new RuntimeException('Request-dependent defaults caused a false draft conflict');
    }
    $saved = Designs::saveDraft($design, $opened['published'], $opened['revision']);
    if (!$saved || Designs::saveDraft($design, $opened['published'], $opened['revision']) !== null) {
        throw new RuntimeException('A fresh draft must save while an actual stale draft still conflicts');
    }
    Setting::updateOrCreate(['key' => 'theme_paywarr-crimson_revision_test_field', 'settingable_type' => null], [
        'type' => 'string', 'value' => 'Changed in published settings',
    ]);
    if (Designs::saveDraft($design, $opened['published'], $saved) !== null) {
        throw new RuntimeException('A change to stored theme settings must still invalidate the revision');
    }
    echo "studio-lifecycle-ok\n";
} finally {
    DB::rollBack();
}
