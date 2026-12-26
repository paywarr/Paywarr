@php
    use Paymenter\Extensions\Others\PaywarrConsole\Figures;
    use Paymenter\Extensions\Others\PaywarrConsole\Person;
    [$word, $tone] = Person::standing($person);
@endphp
<dl class="c-facts">
    @isset($monthly)<div><dt>{{ __('Monthly recurring') }}</dt><dd>{{ implode(' + ', Figures::lines($monthly)) }}</dd></div>@endisset
    @if ($invoices !== null)<div><dt>{{ __('Paid so far') }}</dt><dd>{{ implode(' + ', Figures::lines($paid)) }}</dd></div><div @if ($owes) data-tone="warn" @endif><dt>{{ __('Owes') }}</dt><dd>{{ implode(' + ', Figures::lines($owes)) }}</dd></div>@endif
    @if ($access !== null)<div><dt>{{ __('Shop access') }}</dt><dd class="is-word">{{ ['none' => __('No application'), 'pending' => __('Has applied'), 'invited' => __('Invited'), 'approved' => __('Approved'), 'declined' => __('Declined'), 'revoked' => __('Revoked')][$access] ?? $access }}</dd></div>@endif
</dl>
@if ($invoices !== null && array_sum($rhythm) > 0)
    @php($most = max($rhythm))
    <section class="c-rhythm"><h2>{{ __('Paid, month by month') }} <small>{{ Figures::currency() }}</small></h2><ol>@foreach ($rhythm as $month => $sum)<li @class(['is-none' => $sum <= 0]) style="--h: {{ round($sum / $most, 3) }}; --i: {{ $loop->index }}" title="{{ Figures::money($sum) }}"><i></i><b>{{ $sum > 0 ? number_format($sum) : '' }}</b><span>{{ \Carbon\Carbon::createFromFormat('!Y-m', $month)->translatedFormat('M') }}</span></li>@endforeach</ol></section>
@endif
@if ($services !== null)
    <section class="c-block"><h2>{{ __('Subscriptions') }}</h2>
        <ul class="c-rows">@forelse ($services as $service)<li><a href="{{ \App\Admin\Resources\ServiceResource::getUrl('edit', ['record' => $service]) }}" wire:navigate><strong>{{ $service->product?->name }}</strong><small>{{ $service->cancellation ? __('Ends') : ($service->status === 'active' ? __('Renews') : __('Until')) }} {{ $service->expires_at?->translatedFormat('j M Y') ?? '—' }}</small><b class="c-word" data-tone="{{ ['active' => 'good', 'pending' => 'warn', 'suspended' => 'bad'][$service->status] ?? 'calm' }}">{{ __(ucfirst($service->status)) }}</b></a></li>@empty<li class="c-empty"><p>{{ __('No subscriptions yet.') }}</p></li>@endforelse</ul></section>
@endif
@if ($invoices !== null)
    <section class="c-block"><h2>{{ __('Invoices') }}</h2>
        <ul class="c-rows">@forelse ($invoices->take($full ? 50 : 4) as $invoice)<li><a href="{{ \App\Admin\Resources\InvoiceResource::getUrl('edit', ['record' => $invoice]) }}" wire:navigate><strong>{{ $invoice->number ?? '#' . $invoice->id }}</strong><small>{{ $invoice->created_at->translatedFormat('j M Y') }}</small><span>{{ $invoice->formattedTotal }}</span><b class="c-word" data-tone="{{ $invoice->status === 'paid' ? 'good' : ($invoice->status === 'pending' && $invoice->due_at?->isPast() ? 'bad' : ($invoice->status === 'pending' ? 'warn' : 'calm')) }}">{{ $invoice->status === 'pending' && $invoice->due_at?->isPast() ? __('Late') : __(ucfirst($invoice->status)) }}</b></a></li>@empty<li class="c-empty"><p>{{ __('No invoices yet.') }}</p></li>@endforelse</ul></section>
@endif
@if ($tickets !== null && ($full || $tickets->isNotEmpty()))
    <section class="c-block"><h2>{{ __('Conversations') }}</h2>
        <ul class="c-rows">@forelse ($tickets->take($full ? 20 : 3) as $ticket)<li><a href="{{ \App\Admin\Resources\TicketResource::getUrl('edit', ['record' => $ticket]) }}" wire:navigate><strong>{{ $ticket->subject }}</strong><small>{{ $ticket->updated_at->diffForHumans() }}</small><b class="c-word" data-tone="{{ $ticket->status === 'open' ? 'warn' : 'calm' }}">{{ __(ucfirst($ticket->status)) }}</b></a></li>@empty<li class="c-empty"><p>{{ __('No conversations yet.') }}</p></li>@endforelse</ul></section>
@endif
@if ($full)
    <section class="c-block c-story"><h2>{{ __('Story so far') }}</h2><ol>@foreach ($events as [$when, $icon, $text])<li><x-filament::icon :icon="$icon" /><span>{{ $text }}</span><time datetime="{{ $when?->toIso8601String() }}">{{ $when?->translatedFormat('j M Y') }}</time></li>@endforeach</ol></section>
@endif
