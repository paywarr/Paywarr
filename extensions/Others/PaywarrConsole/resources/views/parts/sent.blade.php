<div class="c-ask" aria-live="polite">
    <button type="button" class="c-button" wire:click="sendTest" wire:loading.attr="disabled" wire:target="sendTest"><x-filament::icon icon="ri-mail-send-line" /><span wire:loading.remove wire:target="sendTest">{{ __('Send the test') }}</span><span wire:loading wire:target="sendTest">{{ __('Sending…') }}</span></button>
    @if ($this->sent)<p class="c-test" data-tone="{{ !empty($this->sent['unsure']) ? 'calm' : ($this->sent['ok'] ? 'good' : 'bad') }}" role="status"><x-filament::icon :icon="$this->sent['ok'] ? 'ri-check-line' : 'ri-close-line'" /><span>{{ __($this->sent['text'], $this->sent['with'] ?? []) }}</span></p>@endif
</div>
