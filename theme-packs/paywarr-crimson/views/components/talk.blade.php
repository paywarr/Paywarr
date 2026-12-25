{{-- The newest open conversation, or the way to start one. --}}
@php($talk = (require base_path('themes/paywarr/data/talk.php'))())
<section class="cr-pane cr-talk" aria-labelledby="cr-talk">
    <h2 class="cr-h" id="cr-talk">{{ $talk ? Str::limit($talk['title'], 60) : __('navigation.tickets') }}</h2>
    @forelse($talk['messages'] ?? [] as $message)
    <p @class(['cr-msg', $message['mine'] ? 'cr-you' : 'cr-them'])><small>{{ $message['name'] }}, {{ $message['when'] }}</small>{{ $message['text'] }}</p>
    @empty
    <p class="cr-soft">{{ __('paywarr-theme::overview.answers') }}</p>
    @endforelse
    <div class="cr-row"><a class="cr-btn cr-sm" href="{{ $talk['url'] ?? route('tickets.create') }}" wire:navigate>{{ $talk ? __('ticket.reply') : __('ticket.create_ticket') }}</a></div>
</section>
