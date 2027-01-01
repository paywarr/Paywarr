{{-- Challenges the customer sees: $challenges with goal, mine, percent, done, awarded, leaderboard, updated and counted_from (a time when older plays are missing). --}}
@extendsFirst(['customer.frame', 'wizarr::customer.frame'])
@section('customer')
@if (!$challenges)
    {{ \Paymenter\Extensions\Servers\Paywarr\CustomerPage::blank($t('No challenge is running right now. We tell you when the next one starts.')) }}
@endif
@foreach ($challenges as $c)
    <div class="bg-background-secondary" style="border-radius:1rem;padding:1.2rem 1.4rem;margin-bottom:1rem">
        <div style="font-size:1.3rem;font-weight:800">🏆 {{ $c['title'] }}</div>
        <p style="opacity:.85;margin:.2rem 0 .8rem">{{ $c['goal_text'] }} {{ $t('Prize: :prize', ['prize' => $c['prize']]) }}</p>
        <div style="display:flex;justify-content:space-between;font-weight:600"><span>{{ $t('You: :value of :goal', ['value' => $c['mine'], 'goal' => $c['goal']]) }}</span><span>{{ $c['percent'] }}%</span></div>
        <div style="height:.7rem;border-radius:1rem;background:rgba(127,127,127,.25);margin:.4rem 0 1rem;overflow:hidden"><div style="height:100%;width:{{ $c['percent'] }}%;background:linear-gradient(90deg,#2563eb,#0891b2)"></div></div>
        @if ($c['done'])
            <p style="font-weight:700;margin-bottom:.8rem">{{ $c['awarded'] ? $t('You made it, and the prize is yours!') : $t('You made it! The prize comes when the challenge ends.') }}</p>
        @endif
        <div style="font-weight:700;margin-bottom:.3rem">{{ $t('Leaderboard') }}</div><div style="white-space:pre-line;opacity:.9">{{ $c['leaderboard'] ?: $t('Nobody yet. Be the first!') }}</div>
        @if (!empty($c['counted_from']))
            <div style="opacity:.8;font-size:.85rem;margin-top:.6rem">{{ $t('Counted from :date: there are more plays than can be read at once.', ['date' => date($t('M j'), $c['counted_from'])]) }}</div>
        @endif
        @if ($c['updated'])
            <div style="opacity:.6;font-size:.85rem;margin-top:.6rem">{{ $t('Updated :time', ['time' => date('H:i', $c['updated'])]) }}</div>
        @endif
    </div>
@endforeach
@endsection
