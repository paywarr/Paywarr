@php($o = 'paywarr-theme::overview.')
@php(extract((require base_path('themes/paywarr/data/overview.php'))()))
@php($shown = collect($renewals)->take(5)->values())
@php($days = fn (array $row): string => $row['days'] === 1 ? __($o . 'time.left_one') : __($o . 'time.left', ['count' => $row['days']]))
{{-- In a shop with media servers each server the customer has a user on, or can get one on, is a key before the subscriptions; media/more puts what is started there on its plate. --}}
@php($media = (require base_path('themes/paywarr/data/media.php'))())
@php($servers = collect($media['services'])->reject(fn ($row) => $row['extra'])->flatMap(fn ($row) => $row['servers'])->take(6))
@if($shown->isEmpty() && $servers->isEmpty())
<x-blank :title="__('services.no_services')"><a class="jd-btn" href="{{ route('home') }}#subscriptions" wire:navigate>{{ __($o . 'explore') }}</a></x-blank>
@else
{{-- A desk of keys: the pressed key and the instrument beside it are one. Radio fields, so it works without a script. --}}
<div @class(['jd-desk jd-well', 'has-servers' => $servers->isNotEmpty()])>
    <div class="jd-keys" role="radiogroup" aria-label="{{ $servers->isEmpty() ? __($o . 'renewals') : __('Your servers and renewals') }}">
        @include('media.keys')
        @foreach($shown as $row)
        <label class="jd-key"><input type="radio" name="jd-key" autocomplete="off" @checked($loop->first && $servers->isEmpty())><b>{{ $row['title'] }}<x-mark :tone="$row['tone']" /></b><span>{{ $row['progress'] !== null ? $days($row) : $row['status'] }}</span></label>
        @endforeach
        @if($nextDue)<label class="jd-key"><input type="radio" name="jd-key" autocomplete="off"><b>{{ $nextDue['title'] }}<x-mark tone="warning" /></b><span>{{ $nextDue['total'] }}</span></label>@endif
        @if($support)<label class="jd-key"><input type="radio" name="jd-key" autocomplete="off"><b>{{ __('navigation.tickets') }}<x-mark :tone="$tickets ? 'success' : 'inactive'" /></b><span>{{ $tickets ? trans_choice($o . 'waiting', $tickets, ['count' => $tickets]) : __('ticket.create_ticket') }}</span></label>@endif
    </div>
    <div class="jd-stages">
        @include('media.stages')
        @foreach($shown as $row)
        <section class="jd-stage jd-plate jd-rim">
            <div class="jd-say">
                <div>
                    <x-state :tone="$row['tone']" :text="$row['status']" />
                    <h2>{{ $row['title'] }}</h2>
                    <p>@if($row['renews']){{ __('services.renews_on') }} {{ $row['renews'] }}@if($row['price']), @endif @endif{{ $row['price'] }} {{ $row['period'] }}</p>
                    <p class="jd-acts"><a class="jd-btn" href="{{ $row['url'] }}" wire:navigate>{{ __('common.button.view') }}<span class="sr-only"> {{ $row['title'] }}</span></a></p>
                </div>
                @if($row['progress'] !== null)<p class="jd-big"><b>{{ $row['days'] }}</b><small>{{ trans_choice($o . 'days', $row['days']) }}</small></p>@endif
            </div>
            @if($row['progress'] !== null)<x-levels :$row />@endif
        </section>
        @endforeach
        @if($nextDue)
        <section class="jd-stage jd-plate jd-rim">
            <div class="jd-say">
                <div>
                    <x-state tone="warning" :text="$nextDue['status']" />
                    <h2>{{ $nextDue['title'] }}</h2>
                    <p>{{ __('invoices.due_date') }} {{ $nextDue['due'] }}</p>
                    <p class="jd-acts"><a class="jd-btn" href="{{ $nextDue['url'] }}" wire:navigate>{{ __($o . 'pay_now') }}</a></p>
                </div>
            </div>
            <dl class="jd-slip is-flat">@foreach($nextDue['items'] as $item)<div><dt>{{ $item }}</dt><dd></dd></div>@endforeach<div><dt>{{ __('invoices.total') }}</dt><dd>{{ $nextDue['total'] }}</dd></div></dl>
        </section>
        @endif
        @if($support)
        <section class="jd-stage jd-plate jd-rim">
            <div class="jd-say">
                <div>
                    <h2>{{ __('navigation.tickets') }}</h2>
                    <p>{{ $tickets ? trans_choice($o . 'waiting', $tickets, ['count' => $tickets]) : __($o . 'answers') }}</p>
                    <p class="jd-acts"><a class="jd-btn" href="{{ $tickets ? route('tickets') : route('tickets.create') }}" wire:navigate>{{ $tickets ? __('dashboard.view_all') : __('ticket.create_ticket') }}</a></p>
                </div>
            </div>
        </section>
        @endif
    </div>
</div>
@endif
@include('media.board', ['around' => true])
<div class="jd-cols is-wide">
    <x-faders />
    <section class="jd-open" aria-labelledby="jd-billing">
        <header class="jd-top"><h2 id="jd-billing">{{ __($o . 'billing') }}</h2><a class="jd-link" href="{{ route('invoices') }}" wire:navigate>{{ __('dashboard.view_all') }}</a></header>
        @if($billing)<ul class="jd-rows">@foreach($billing as $row)<x-bill :$row />@endforeach</ul>@else<p class="jd-mut">{{ __($o . 'no_billing') }}</p>@endif
    </section>
</div>
@include('dashboard.account-summary')
<div class="jd-hook">{!! hook('pages.dashboard.paywarr') !!}</div>
