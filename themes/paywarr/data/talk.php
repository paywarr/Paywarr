<?php

// The member's newest open conversation with the shop and its last messages, or null.
// In a view: @php($talk = (require base_path('themes/paywarr/data/talk.php'))())
return function (int $last = 2): ?array {
    $ticket = auth()->user()->tickets()->where('status', '!=', 'closed')->latest('updated_at')->first();
    if (!$ticket) {
        return null;
    }
    $messages = $ticket->messages()->with('user')->latest('created_at')->limit($last)->get()->reverse();

    return ['title' => $ticket->subject, 'url' => route('tickets.show', $ticket), 'messages' => $messages->map(fn ($message): array => [
        'mine' => $message->user_id === $ticket->user_id,
        'name' => (string) ($message->user->name ?? ''),
        'when' => $message->created_at->diffForHumans(),
        // As plain text: the conversation itself shows links and lists.
        'text' => Str::limit(Str::squish(html_entity_decode(strip_tags(Str::markdown((string) $message->message, ['html_input' => 'strip'])))), 220),
    ])->values()->all()];
};
