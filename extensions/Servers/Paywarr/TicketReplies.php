<?php

namespace Paymenter\Extensions\Servers\Paywarr;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** The number at Tickets in the customer's menu: tickets with an answer the customer has not opened. */
final class TicketReplies
{
    /** On the customer: the last message seen in each answered ticket, as JSON. */
    private const SEEN = 'paywarr_ticket_replies_seen';

    public static function unread(User $user): int
    {
        $answered = self::answered($user);

        return count(array_diff_assoc($answered, array_intersect_key(self::seen($user), $answered)));
    }

    /** The customer opened $ticket. Staff who look at it, also as the customer, leave the number alone. */
    public static function open(Ticket $ticket): void
    {
        $user = Auth::user();
        if (!$user instanceof User || (int) $ticket->user_id !== (int) $user->id || session()->has('impersonating')) {
            return;
        }
        $answered = self::answered($user);
        $seen = self::seen($user);
        $last = $answered[$ticket->id] ?? null;
        if ($last === null || ($seen[$ticket->id] ?? null) === $last) {
            return;
        }
        // Tickets that no longer wait for the customer are forgotten, so the list stays short.
        $user->properties()->updateOrCreate(['key' => self::SEEN], ['name' => 'Ticket replies seen', 'value' => json_encode([$ticket->id => $last] + array_intersect_key($seen, $answered))]);
    }

    /** @return array<int, int> ticket => its last message, for the tickets staff answered last */
    private static function answered(User $user): array
    {
        return TicketMessage::query()->whereIn('ticket_id', Ticket::query()->where('user_id', $user->id)->where('status', 'replied')->select('id'))
            ->groupBy('ticket_id')->selectRaw('ticket_id, max(id) as last')->pluck('last', 'ticket_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<int, int> */
    private static function seen(User $user): array
    {
        $seen = json_decode((string) $user->properties()->where('key', self::SEEN)->value('value'), true);

        return is_array($seen) ? array_map('intval', $seen) : [];
    }
}
