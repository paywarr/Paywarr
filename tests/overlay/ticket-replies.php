<?php

// The number at Tickets in the customer's menu, against a real Paymenter: php artisan tinker --execute='require "/pw-source/tests/overlay/ticket-replies.php";'
// An answer from staff counts once per ticket until the customer opens it; staff looking at it, and other customers, change nothing.

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Paymenter\Extensions\Servers\Paywarr\TicketReplies;

$same = function (mixed $want, mixed $got, string $what): void {
    if ($want !== $got) {
        throw new RuntimeException($what . ': ' . json_encode(['expected' => $want, 'got' => $got]));
    }
};
$person = fn (string $name): User => User::create(['first_name' => $name, 'last_name' => 'Test', 'email' => $name . '-' . uniqid() . '@example.com', 'password' => 'x']);
[$customer, $other, $staff] = [$person('customer'), $person('other'), $person('staff')];
$ticket = fn (User $user): Ticket => tap(Ticket::create(['user_id' => $user->id, 'subject' => 'Help', 'status' => 'open', 'priority' => 'low']), fn ($t) => $t->messages()->create(['user_id' => $user->id, 'message' => 'Hello']));
$answer = fn (Ticket $t, User $by) => $t->messages()->create(['user_id' => $by->id, 'message' => 'Answer']);
$open = function (User $as, Ticket $t): void {
    Auth::setUser($as);
    TicketReplies::open($t->fresh());
};
[$first, $second, $foreign] = [$ticket($customer), $ticket($customer), $ticket($other)];
$count = fn (): int => TicketReplies::unread($customer);

$same(0, $count(), 'no answer yet');
$answer($first, $staff);
$same(1, $count(), 'one answer');
$answer($first, $staff);
$same(1, $count(), 'two answers in one ticket');
$answer($second, $staff);
$answer($foreign, $staff);
$same(2, $count(), 'two tickets, and not another customer\'s');
$open($staff, $first);
$same(2, $count(), 'staff looked');
session()->put('impersonating', true);
$open($customer, $first);
session()->forget('impersonating');
$same(2, $count(), 'staff looked as the customer');
$open($customer, $first);
$same(1, $count(), 'opened one');
$answer($first, $staff);
$same(2, $count(), 'answered again');
$open($customer, $first);
$answer($second, $customer);
$same(0, $count(), 'the customer wrote back');
$answer($second, $staff);
$second->update(['status' => 'closed']);
$same(0, $count(), 'closed');
echo 'ticket-replies-ok';
