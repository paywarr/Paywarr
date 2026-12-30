{{-- Requests by stage, in the order they go through; each number shows its requests below. Under it, which services answered. --}}
<div class="pw-flow">
    <style>
        .pw-flow{display:grid;gap:1rem}
        .pw-flow ol{display:grid;grid-template-columns:repeat(auto-fit,minmax(8.5rem,1fr));gap:.5rem;margin:0;padding:0;list-style:none}
        .pw-flow button{display:flex;flex-direction:column;gap:.15rem;width:100%;height:100%;min-height:4.5rem;padding:.75rem .9rem;border:1px solid color-mix(in srgb,currentColor 16%,transparent);border-radius:.75rem;text-align:start;transition:border-color .15s}
        .pw-flow button:hover{border-color:color-mix(in srgb,currentColor 45%,transparent)}
        .pw-flow button[aria-pressed=true]{border-color:currentColor;box-shadow:inset 0 0 0 1px currentColor}
        .pw-flow strong{font-size:1.5rem;line-height:1.2;font-weight:650;font-variant-numeric:tabular-nums}
        .pw-flow span{font-size:.82rem}
        .pw-flow ul{display:flex;flex-wrap:wrap;gap:.35rem 1.25rem;margin:0;padding:0;list-style:none;font-size:.85rem}
    </style>
    <ol aria-label="{{ __('Requests by stage') }}">
        @foreach ($stages as $key => [$label, $count])
            <li><button type="button" wire:click="showStage('{{ $key }}')" aria-pressed="{{ $now === $key ? 'true' : 'false' }}"><strong>{{ $count }}</strong><span>{{ __($label) }}</span></button></li>
        @endforeach
    </ol>
    @if ($sources)
        <ul aria-label="{{ __('Services') }}">
            @foreach ($sources as $source)
                <li><b>{{ $source['name'] }}</b>:
                    {{ match ($source['state']) { 'ready' => __('answers'), 'old' => __('does not answer now, last read'), default => __('does not answer') } }}
                    @if ($source['at'] && $source['state'] !== 'away'){{ \Carbon\Carbon::createFromTimestamp($source['at'])->diffForHumans() }}@endif
                    @if ($source['text'] !== '')<br>{{ $source['text'] }}@endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
