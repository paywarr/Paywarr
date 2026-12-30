{{-- What happens after the choice: a slab for each step. --}}
@php(require base_path('themes/paywarr/data/texts.php'))
<section {{ $attributes->class('cr-fs cr-how') }}>
    <h2 class="cr-h2">{{ __('paywarr-theme::overview.steps_title') }}</h2>
    <ol>@foreach(__('paywarr-theme::overview.steps') as $step)<li class="cr-pane"><x-cells :of="3" :in="$loop->index" :now="$loop->index" />{{ $step }}</li>@endforeach</ol>
</section>
