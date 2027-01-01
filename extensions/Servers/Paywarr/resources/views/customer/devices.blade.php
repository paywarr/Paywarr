{{-- What plays now ($streams, may be stopped), the devices of the last 30 days ($devices) and a new password ($services). --}}
@extendsFirst(['customer.frame', 'wizarr::customer.frame'])
@section('customer')
@php($line = 'display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:.6rem 0;border-top:1px solid rgba(127,127,127,.2)')
<div class="bg-background-secondary" style="border-radius:1rem;padding:1.1rem 1.3rem;margin-bottom:1rem"><div style="font-weight:700;font-size:1.1rem;margin-bottom:.6rem">{{ $t('Playing now') }}</div>
    @foreach ($streams as $s)
        @php($profile = is_array($s['profile'] ?? null) ? ($s['profile']['name'] ?? '') : ($s['profile'] ?? ''))
        <div style="{{ $line }}"><div><div style="font-weight:600">{{ trim((string) ($s['show_title'] ?? '')) !== '' ? $s['show_title'] . ' · ' . ($s['media_title'] ?? '') : ($s['media_title'] ?? '') }}</div><div style="opacity:.7;font-size:.9rem">{{ trim(($s['device'] ?? '') . ' · ' . ($s['player'] ?? ''), ' ·') }}{{ trim((string) $profile) !== '' ? ' · ' . $t('profile :name', ['name' => $profile]) : '' }}@if (!empty($s['started_at'])) · {{ $t('since :time', ['time' => date('H:i', strtotime((string) $s['started_at']))]) }}@endif</div></div>
            @if (!empty($s['id']))<form method="post">@csrf<input type="hidden" name="stop" value="{{ $s['id'] }}"><button type="submit" class="border border-neutral rounded-lg px-3 py-1">{{ $t('Stop') }}</button></form>@endif</div>
    @endforeach
    @if (array_filter(array_column($streams, 'id')))
        <p style="opacity:.7;font-size:.85rem;margin-top:.6rem">{{ $t('Something you don\'t recognise? Stop it and choose a new password below.') }}</p>
    @elseif (!$streams)
        <p style="opacity:.8">{{ ($unavailable ?? false) ? $t('Your playback can\'t be checked right now. Please try again later.') : ($available ? $t('Nothing is playing on your users right now.') : $t('This isn\'t available on this server.')) }}</p>
    @endif
</div>
<div class="bg-background-secondary" style="border-radius:1rem;padding:1.1rem 1.3rem;margin-bottom:1rem"><div style="font-weight:700;font-size:1.1rem;margin-bottom:.6rem">{{ $t('Devices, last 30 days') }}</div>
    @forelse (array_slice($devices, 0, 30) as $d)
        <div style="{{ $line }}"><div><div style="font-weight:600">{{ $d['device'] }}</div><div style="opacity:.7;font-size:.9rem">{{ trim($d['player'] . ' · ' . $d['server'], ' ·') }}{{ !empty($d['profiles']) ? ' · ' . $t('profiles: :list', ['list' => implode(', ', array_keys($d['profiles']))]) : '' }}</div></div>
            <div style="text-align:right;opacity:.8;font-size:.9rem">{{ date($t('M j, H:i'), $d['last']) }}<br>{{ $d['plays'] === 1 ? $t('1 play') : $t(':count plays', ['count' => $d['plays']]) }}</div></div>
    @empty
        <p style="opacity:.8">{{ $t('No plays in the last 30 days.') }}</p>
    @endforelse
</div>
<div class="bg-background-secondary" style="border-radius:1rem;padding:1.1rem 1.3rem;margin-bottom:1rem"><div style="font-weight:700;font-size:1.1rem;margin-bottom:.6rem">{{ $t('Password') }}</div>
    <p style="opacity:.8;margin-bottom:.4rem">{{ $t('Opens a page where you choose a new password for your user (Jellyfin and Emby). Devices then need to log in again. On Plex, change the password of your Plex account.') }}</p>
    @forelse ($services as $service)
        <div style="{{ $line }}"><div style="font-weight:600">{{ $service->product->name ?? '' }}</div><form method="post">@csrf<input type="hidden" name="password" value="{{ (int) $service->id }}"><button type="submit" class="bg-primary text-white font-semibold rounded-lg px-3 py-1">{{ $t('Choose a new password') }}</button></form></div>
    @empty
        {{ \Paymenter\Extensions\Servers\Paywarr\CustomerPage::blank($t('No subscription yet.')) }}
    @endforelse
</div>
@endsection
