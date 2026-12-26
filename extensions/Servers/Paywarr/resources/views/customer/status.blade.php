{{-- Service status, for everyone: $active notices, $planned maintenance, $servers with name, up, percent and days, $past notices. --}}
@extendsFirst(['customer.frame', 'wizarr::customer.frame'])
@section('customer')
@use('Paymenter\Extensions\Servers\Paywarr\Paywarr')
@forelse ($active as $n)
    <div style="padding:1rem 1.2rem;border-radius:.9rem;margin-bottom:.8rem;background:{{ $n['kind'] === 'outage' ? 'rgba(239,68,68,.14)' : 'rgba(245,158,11,.14)' }}">
        <div style="font-weight:700">{{ $n['title'] }}</div><div style="opacity:.85;white-space:pre-line">{{ $n['text'] }}</div>
        <div style="opacity:.6;font-size:.85rem;margin-top:.3rem">{{ $t('Since :date', ['date' => date($t('M j, H:i'), $n['starts'])]) }}{{ $n['ends'] ? ' · ' . $t('until :date', ['date' => date($t('M j, H:i'), $n['ends'])]) : '' }}</div></div>
@empty
    <p style="padding:1rem 1.2rem;border-radius:.9rem;background:rgba(34,197,94,.12);margin-bottom:.8rem">{{ $t('Everything is running.') }}</p>
@endforelse
@if ($planned)
    <h2 style="font-size:1.1rem;font-weight:700;margin:1.4rem 0 .6rem">{{ $t('Planned maintenance') }}</h2>
    @foreach ($planned as $n)
        <div style="padding:.8rem 1.2rem;border-radius:.9rem;margin-bottom:.6rem;background:rgba(245,158,11,.10)">
            <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap"><span style="font-weight:700">{{ $n['title'] }}</span><span data-paywarr-in="{{ $n['in'] }}" style="opacity:.8">{{ Paywarr::timeUntil($n['in']) }}</span></div>
            <div style="opacity:.7;font-size:.9rem">{{ $n['when'] }}{{ !empty($n['mode']) ? ' · ' . $t('the client area and the shop are closed') : '' }}</div>
            @if ($n['text'] !== '')
                <div style="opacity:.85;white-space:pre-line;margin-top:.3rem">{{ $n['text'] }}</div>
            @endif
        </div>
    @endforeach
    {!! Paywarr::countdownScript() !!}
@endif
@if ($servers)
    <div style="display:grid;gap:.5rem;margin:1.2rem 0">
        @foreach ($servers as $server)
            <div style="padding:.7rem 1rem;border-radius:.7rem" class="bg-background-secondary"><div style="display:flex;justify-content:space-between;gap:1rem">
                <span>{{ $server['name'] }}</span><span><span style="opacity:.7;font-size:.9rem;margin-right:.8rem">{{ $server['percent'] !== null ? $t(':percent% up, 30 days', ['percent' => $server['percent']]) : '' }}</span><span style="font-weight:600;color:{{ $server['up'] ? '#22c55e' : '#ef4444' }}">{{ $server['up'] ? $t('Running') : $t('Down') }}</span></span></div>
                {!! $server['days'] !== null ? Paywarr::uptimeBars($server['days']) : '' !!}</div>
        @endforeach
    </div>
@endif
@if ($past)
    <h2 style="font-size:1.1rem;font-weight:700;margin:1.4rem 0 .6rem">{{ $t('The last 14 days') }}</h2>
    @foreach ($past as $n)
        <div style="padding:.5rem 0;border-top:1px solid rgba(127,127,127,.2)"><span style="font-weight:600">{{ $n['title'] }}</span> <span style="opacity:.6;font-size:.9rem">· {{ date($t('M j, H:i'), $n['starts']) }} – {{ date($t('M j, H:i'), $n['ends']) }}</span></div>
    @endforeach
@endif
@endsection
