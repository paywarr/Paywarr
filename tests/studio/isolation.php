<?php

// Use disposable overlay accounts. Both live readers and previews run in the same process.
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Paywarr\Studio\Audience;

require_once base_path('themes/paywarr/data/studio/Audience.php');
DB::beginTransaction();
try {
    $owners = User::orderBy('id')->limit(2)->get();
    if ($owners->count() !== 2) {
        throw new RuntimeException('Two fixture accounts required');
    }
    foreach ($owners as $i => $owner) {
        DB::table('invoices')->insert([
            'number' => '9800' . $i, 'user_id' => $owner->id, 'status' => 'pending',
            'currency_code' => config('settings.default_currency'), 'created_at' => now()->addHour(),
            'due_at' => $i ? now()->addWeek() : now()->subDay(),
        ]);
    }
    auth()->setUser($owners[0]);
    $first = Audience::current();
    if ($first->stage() !== 'unpaid' || !str_contains(implode(' ', $first->rows('shop.invoices')), '98000')) {
        throw new RuntimeException('Missing owned invoice');
    }
    auth()->setUser($owners[1]);
    $second = Audience::current();
    $values = implode(' ', $second->rows('shop.invoices'));
    if (!str_contains($values, '98001') || str_contains($values, '98000') || $first->rows('shop.invoices') !== null) {
        throw new RuntimeException('Account boundary lost');
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    for ($i = 0; $i < 20; $i++) {
        $second->rows('shop.invoices');
        Audience::sample('active')->rows('shop.invoices');
    }
    if (DB::getQueryLog()) {
        throw new RuntimeException('Repeated or synthetic invoice widget queried live data');
    }
    echo "studio-isolation-ok\n";
} finally {
    DB::rollBack();
}
