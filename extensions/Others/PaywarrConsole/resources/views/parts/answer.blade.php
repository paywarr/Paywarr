<div class="c-ask" aria-live="polite">
    <button type="button" class="c-button" wire:click="ask" wire:loading.attr="disabled" wire:target="ask"><x-filament::icon icon="ri-pulse-line" /><span wire:loading.remove wire:target="ask">{{ __('Test the connection') }}</span><span wire:loading wire:target="ask">{{ __('Testing…') }}</span></button>
    @if ($this->answer)
        <p class="c-test" data-tone="{{ !empty($this->answer['unsure']) ? 'calm' : ($this->answer['ok'] ? 'good' : 'bad') }}" role="status"><x-filament::icon :icon="!empty($this->answer['unsure']) ? 'ri-question-line' : ($this->answer['ok'] ? 'ri-check-line' : 'ri-close-line')" /><span>{{ __($this->answer['text'], $this->answer['with'] ?? []) }}</span></p>
        @if (!$this->answer['ok'] && ($this->saved ?? null) === null)<label class="c-anyway"><input type="checkbox" class="fi-checkbox-input" wire:model="anyway"><span>{{ __('Continue without an answer. You can test it again later.') }}</span></label>@endif
    @endif
</div>
