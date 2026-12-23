<div wire:ignore>
    <dialog class="c-palette" data-c-palette-dialog aria-label="{{ __('Search or jump to') }}">
        <div class="c-palette-field"><x-filament::icon icon="ri-search-line" /><input type="text" role="combobox" aria-expanded="true" aria-controls="c-palette-list" aria-autocomplete="list" autocomplete="off" spellcheck="false" placeholder="{{ __('A page, a customer, an invoice…') }}" aria-label="{{ __('Search or jump to') }}"><kbd>esc</kbd></div>
        <div id="c-palette-list" role="listbox" class="c-palette-list" data-empty="{{ __('Nothing found. Try another word.') }}" data-looking="{{ __('Looking through records…') }}" data-pages="{{ __('Pages') }}" data-stars="{{ __('Your shortcuts') }}"></div>
        <p class="c-palette-help"><span><kbd>↑</kbd><kbd>↓</kbd> {{ __('move') }}</span><span><kbd>↵</kbd> {{ __('open') }}</span></p>
    </dialog>
</div>
