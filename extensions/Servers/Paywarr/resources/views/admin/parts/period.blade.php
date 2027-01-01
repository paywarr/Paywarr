{{-- $periods value => name; $chosen; $call the page's method. --}}
<div class="i-seg" role="group" aria-label="{{ __('Period') }}">
    @foreach ($periods as $value => $text)<button type="button" wire:click="{{ $call }}({{ \Illuminate\Support\Js::from($value) }})" aria-pressed="{{ (string) $value === (string) $chosen ? 'true' : 'false' }}">{{ $text }}</button>@endforeach
</div>
