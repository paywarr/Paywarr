<?php

// Use disposable overlay accounts. Both live readers and previews run in the same process.
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PaywarrThemeStudio\Preview;
use Paywarr\Studio\Audience;

require_once base_path('themes/paywarr/data/studio/Layout.php');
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
        $invoice = DB::table('invoices')->insertGetId([
            'number' => '9900' . $i, 'user_id' => $owner->id, 'status' => 'paid',
            'currency_code' => config('settings.default_currency'), 'created_at' => now()->subDay(),
            'due_at' => now(),
        ]);
        foreach ([['succeeded', now()], ['failed', now()], ['succeeded', now()->subYear()]] as [$status, $date]) {
            DB::table('invoice_transactions')->insert([
                'invoice_id' => $invoice, 'amount' => 80 + $i, 'refunded_amount' => 2.45,
                'status' => $status, 'created_at' => $date,
            ]);
        }
    }
    auth()->setUser($owners[0]);
    $first = Audience::current();
    if ($first->stage() !== 'unpaid' || !str_contains(json_encode($first->rows('shop.invoices')), '98000')) {
        throw new RuntimeException('Missing owned invoice');
    }
    auth()->setUser($owners[1]);
    $second = Audience::current();
    $values = json_encode($second->rows('shop.invoices'));
    if (!str_contains($values, '98001') || str_contains($values, '98000') || $first->rows('shop.invoices') !== null) {
        throw new RuntimeException('Account boundary lost');
    }
    if (array_column($second->rows('stats.spend'), 'title') !== ['78.55 ' . config('settings.default_currency')] || $first->rows('stats.spend') !== null) {
        throw new RuntimeException('Unexpected net payment total');
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    $live = Audience::readOnlyPreview($owners[1]);
    $real = Preview::fragments('paywarr-default', \Paywarr\Studio\Layout::blank('paywarr-default'), 'invoices', 'unpaid', audience: $live, shelves: []);
    $invoice = $real['invoices'];
    if (!str_contains($invoice, '98001') || str_contains($invoice, '98000') || str_contains($invoice, '1042') || str_contains($invoice, '<form')) {
        throw new RuntimeException('Live preview must show only owned invoice data in an inert slot');
    }
    foreach (DB::getQueryLog() as $query) {
        if (!preg_match('/^select\b/i', $query['query'])) {
            throw new RuntimeException('Live preview wrote data');
        }
    }
    DB::flushQueryLog();
    for ($i = 0; $i < 20; $i++) {
        $second->rows('shop.invoices');
        $second->rows('stats.spend');
        Audience::sample('active')->rows('shop.invoices');
    }
    if (DB::getQueryLog()) {
        throw new RuntimeException('Repeated or synthetic invoice widget queried live data');
    }
    echo "studio-isolation-ok\n";
} finally {
    DB::rollBack();
}
