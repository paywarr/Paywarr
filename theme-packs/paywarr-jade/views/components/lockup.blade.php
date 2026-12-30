{{-- What happens after the choice: one plate for each step, its line as long as the way is walked. --}}
@php($steps = __('paywarr-theme::overview.steps'))
<section {{ $attributes->merge(['class' => 'jd-sect jd-lockup']) }}>
    <h2>{{ __('paywarr-theme::overview.steps_title') }}</h2>
    <ol class="jd-stops">@foreach($steps as $step)<li style="--jd-at: {{ $loop->iteration }}; --jd-of: {{ $loop->count }}">{{ $step }}</li>@endforeach</ol>
</section>
