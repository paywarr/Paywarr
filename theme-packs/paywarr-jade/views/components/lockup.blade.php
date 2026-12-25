{{-- What happens after the choice: one bolt of the lock for each step. --}}
@php($steps = __('paywarr-theme::overview.steps'))
@php($arc = function (int $at, int $of, float $r): string { [$a, $b] = [deg2rad($at * 360 / $of - 87), deg2rad(($at + 1) * 360 / $of - 93)]; return sprintf('M%.2f %.2fA%s %s 0 %d 1 %.2f %.2f', cos($a) * $r, sin($a) * $r, $r, $r, $of < 2 ? 1 : 0, cos($b) * $r, sin($b) * $r); })
<section {{ $attributes->merge(['class' => 'jd-sect jd-lockup']) }}>
    <div class="jd-dial" aria-hidden="true"><svg viewBox="-100 -100 200 200">@foreach($steps as $step)<path class="jd-arc" d="{{ $arc($loop->index, count($steps), 84) }}" /><path class="jd-seam" d="{{ $arc($loop->index, count($steps), 74.6) }}" />@endforeach</svg><span class="jd-hub"><x-mark tone="success" /></span></div>
    <div><h2>{{ __('paywarr-theme::overview.steps_title') }}</h2><ol class="jd-stops">@foreach($steps as $step)<li>{{ $step }}</li>@endforeach</ol></div>
</section>
