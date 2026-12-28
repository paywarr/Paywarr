<?php

use App\Models\Invoice;
use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Others\PaywarrSeasons\ChristmasCalendar;

$service = Service::findOrFail((int) getenv('IT_SERVICE'));
$user = $service->user;
$price = (float) $service->price;
$invoice = fn () => Invoice::create(['user_id' => $user->id, 'currency_code' => 'USD', 'status' => 'pending', 'due_at' => $service->expires_at]);
$line = fn (Invoice $invoice) => (float) $invoice->items()->create(['reference_type' => Service::class, 'reference_id' => $service->id,
    'price' => $price, 'quantity' => $service->quantity, 'description' => 'Monthly'])->price;
$waiting = fn () => array_values(array_map(fn ($reward) => $reward['percent'],
    array_filter(ChristmasCalendar::rewardHistory($user), fn ($reward) => $reward['state'] === 'waiting')));

DB::beginTransaction();
try {
    $user->properties()->updateOrCreate(['key' => ChristmasCalendar::DISCOUNT_KEY], ['name' => 'Christmas calendar discount',
        'value' => json_encode(['rewards' => [
            ['percent' => 20, 'until' => time() + 86400, 'queued' => true],
            ['percent' => 25, 'until' => time() + 86400, 'queued' => true],
        ]], JSON_THROW_ON_ERROR)]);
    DB::beginTransaction();
    try {
        $rollbackPrice = $line($invoice());
    } finally {
        DB::rollBack();
    }
    $afterRollback = $waiting();
    $first = $invoice();
    $prices = [$line($first), $line($first)];
    $afterFirst = $waiting();
    $first->update(['status' => Invoice::STATUS_CANCELLED]);
    $afterCancellation = $waiting();
    $prices[] = $line($invoice());
    echo json_encode([$rollbackPrice, $afterRollback, $prices, $afterFirst, $afterCancellation, $waiting()], JSON_THROW_ON_ERROR), "\n";
} finally {
    DB::rollBack();
}
