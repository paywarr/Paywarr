{{-- What the member has paid, month by month: recorded payments only. Each month is a radio field that shows its amount. --}}
@php($paid = (require base_path('themes/paywarr/data/payments.php'))())
@php($o = 'paywarr-theme::overview.')
<section class="jd-plate jd-pad jd-rim jd-paid" aria-labelledby="jd-paid">
    <header class="jd-top"><h2 id="jd-paid">{{ __($o . 'paid') }}</h2></header>
    @if($paid)
    @php($top = max(1, max(array_column($paid['months'], 'amount'))))
    <p class="jd-mut"><b>{{ $paid['total'] }}</b> {{ __($o . 'paid_year') }}</p>
    <div class="jd-faders" role="radiogroup" aria-labelledby="jd-paid">
        @foreach($paid['months'] as $month)<label style="--jd-v: {{ round(max(0, $month['amount']) / $top, 3) }}; --jd-k: {{ $loop->index }}"><input type="radio" name="jd-month" autocomplete="off" @checked($loop->last)><span class="jd-slot"><i></i></span><small>{{ $month['name'] }}</small><b>{{ $month['text'] }}</b></label>@endforeach
    </div>
    @else
    <p class="jd-mut">{{ __($o . 'none_paid') }}</p>
    @endif
</section>
