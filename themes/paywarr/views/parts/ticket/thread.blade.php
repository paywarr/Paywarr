<div class="flex flex-col gap-4 max-h-[60vh] overflow-y-auto pr-4" wire:poll.10s>
    @foreach ($ticket->messages()->with('user')->get() as $index => $message)
    <div class="bg-background-secondary hover:bg-background-secondary/80 border border-neutral p-4 rounded-lg w-full max-w-[80%]  {{ $message->user_id === $ticket->user_id ? 'ml-auto' : 'mr-auto' }}"
        @if ($loop->last) x-data x-init="$nextTick(() => $el.scrollIntoView({ block: 'end' }))" @endif>
        <div class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <img src="{{ $message->user->avatar }}" class="size-8 rounded-full border border-neutral bg-background" alt="{{ $message->user->name }} avatar" />
                <div class="flex flex-col">
                    <h2 class="text-lg font-semibold">{{ $message->user->name }}</h2>
                    <p class="text-sm text-gray-500">{{ $message->created_at->diffForHumans() }}</p>
                </div>
            </div>
        </div>
        <div class="mt-2 prose dark:prose-invert break-words max-w-full">{!! Str::markdown($message->message, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'renderer' => [
            'soft_break' => "<br>"
            ]
            ]) !!}</div>
        <div class="flex flex-wrap gap-x-2">
            @foreach($message->attachments as $attachment)
            <div class="mt-2">
                <a href="{{ route('tickets.attachments.show', $attachment) }}"
                    class="text-sm rounded-md bg-gray-100 flex items-center dark:bg-gray-800 p-1 w-fit">
                    @if($attachment->canPreview())
                    <img src="{{ route('tickets.attachments.show', $attachment) }}"
                        alt="{{ $attachment->filename }}" class="max-w-full">
                    @else
                    <x-ri-attachment-2 class="inline-block mr-1 size-4" />
                    {{ $attachment->filename }}
                    @endif
                </a>
            </div>
            @endforeach
        </div>
    </div>
    @endforeach
</div>
