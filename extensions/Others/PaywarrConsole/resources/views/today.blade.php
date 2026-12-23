<div class="c-page c-today {{ $editing ? 'is-editing' : '' }}">
    {{-- What a new shop still has to do; the same as on the classic dashboard. --}}
    @if (class_exists(\Paymenter\Extensions\Servers\Paywarr\Admin\DashboardSetup::class))<div class="c-setup-next">{!! \Paymenter\Extensions\Servers\Paywarr\Admin\DashboardSetup::render() !!}</div>@endif
    <header class="c-hello"><h1>{{ $hello }}, {{ auth()->user()->first_name }}</h1><p>{{ now()->translatedFormat(__('l j F')) }}</p>
        <div class="c-hello-do">
            <label class="c-pick"><span class="c-sr">{{ __('Dashboard') }}</span><select wire:change="choose($event.target.value)">@foreach ($boards as $name)<option value="{{ $name }}" @selected($name === $board)>{{ in_array($name, $ownBoards, true) ? $name : __($name) }}</option>@endforeach</select></label>
            <div class="c-seg" role="group" aria-label="{{ __('Period') }}">@foreach ([14, 30, 90] as $span)<button type="button" wire:click="span({{ $span }})" aria-pressed="{{ $days === $span ? 'true' : 'false' }}">{{ trans_choice(':count days', $span) }}</button>@endforeach</div>
            <button type="button" class="c-button {{ $editing ? 'is-main' : '' }}" wire:click="edit({{ $editing ? 'false' : 'true' }})"><x-filament::icon icon="{{ $editing ? 'ri-check-line' : 'ri-layout-masonry-line' }}" />{{ $editing ? __('Done') : __('Arrange') }}</button>
        </div></header>
    @if ($editing)
        <section class="c-studio" aria-label="{{ __('Dashboard Studio') }}">
            <div class="c-studio-board" x-data="{ name: @js($own ? $board : '') }" wire:key="studio-{{ $board }}-{{ $own ? 'own' : 'shared' }}">
                <h2>{{ __('Dashboard Studio') }}</h2>
                <p>{{ $own ? __('Yours alone. Every change is saved at once.') : __('A shared start. Your first change makes it your own copy.') }}</p>
                <form x-on:submit.prevent="$wire.{{ $own ? 'rename' : 'copy' }}(name)"><label class="c-field"><span class="c-sr">{{ __('Name') }}</span><input type="text" maxlength="40" required x-model="name" placeholder="{{ __('Name of your dashboard') }}"></label><button class="c-button">{{ $own ? __('Rename') : __('Save as mine') }}</button></form>
                <p class="c-links">
                    @if ($own)<button type="button" class="c-button" x-on:click="$wire.copy(@js(\Illuminate\Support\Str::limit($board, 32, '')) + ' ' + @js(__('copy')))"><x-filament::icon icon="ri-file-copy-line" />{{ __('Copy') }}</button>@endif
                    <button type="button" class="c-button" wire:click="export"><x-filament::icon icon="ri-download-2-line" />{{ __('Export') }}</button>
                    <label class="c-button c-file"><x-filament::icon icon="ri-upload-2-line" />{{ __('Import') }}<input type="file" accept="application/json,.json" wire:model="file"></label>
                    @if ($own)<button type="button" class="c-button is-danger" wire:click="drop" wire:confirm="{{ __('Delete the dashboard :name?', ['name' => $board]) }}"><x-filament::icon icon="ri-delete-bin-line" />{{ isset(\Paymenter\Extensions\Others\PaywarrConsole\Board::STARTS[$board]) ? __('Back to the shared one') : __('Delete') }}</button>@endif
                </p>
            </div>
            <div class="c-studio-parts"><h3>{{ __('Add a part') }}</h3>
                <ul>@forelse ($free as $id => $part)<li><button type="button" wire:click="add('{{ $id }}')"><x-filament::icon icon="ri-add-line" /><span><strong>{{ $part['name'] }}</strong><small>{{ $part['about'] }}</small></span></button></li>@empty<li class="c-note">{{ __('Everything is on the dashboard already.') }}</li>@endforelse</ul></div>
        </section>
    @endif
    <div class="c-board" @if ($editing) data-c-sort @endif>
        @forelse ($shown as $part)
            <section class="c-part is-{{ $part['class'] ? 'widget' : $part['w'] }}" style="--span: {{ $part['s'] }}" wire:key="{{ $board }}-{{ $part['w'] }}-{{ $part['w'] === 'money' ? $days : '' }}" data-part="{{ $part['w'] }}" aria-label="{{ $part['name'] }}">
                @if ($editing)
                    <div class="c-tools" role="group" aria-label="{{ $part['name'] }}"><span draggable="true" data-c-grip title="{{ __('Drag to move') }}"><x-filament::icon icon="ri-draggable" />{{ $part['name'] }}</span>
                        <button type="button" wire:click="move('{{ $part['w'] }}', -1)" @disabled($loop->first) aria-label="{{ __('Move earlier') }}"><x-filament::icon icon="ri-arrow-left-line" /></button>
                        <button type="button" wire:click="move('{{ $part['w'] }}', 1)" @disabled($loop->last) aria-label="{{ __('Move later') }}"><x-filament::icon icon="ri-arrow-right-line" /></button>
                        <button type="button" wire:click="size('{{ $part['w'] }}', -1)" @disabled($part['s'] <= $part['least']) aria-label="{{ __('Narrower') }}"><x-filament::icon icon="ri-subtract-line" /></button>
                        <output aria-label="{{ __('Width') }}">{{ $part['s'] }}/12</output>
                        <button type="button" wire:click="size('{{ $part['w'] }}', 1)" @disabled($part['s'] >= 12) aria-label="{{ __('Wider') }}"><x-filament::icon icon="ri-add-line" /></button>
                        <button type="button" wire:click="remove('{{ $part['w'] }}')" aria-label="{{ __('Take off the dashboard') }}"><x-filament::icon icon="ri-close-line" /></button></div>
                @endif
                @if ($part['failed'])<div class="c-empty is-bad"><strong>{{ $part['name'] }}</strong><p>{{ __('This part could not be read. The rest of the page is right.') }}</p></div>
                @elseif ($part['class'])@livewire($part['class'], key($part['w']))
                @else @include('paywarr-console::parts.board.' . $part['w'], $part['data'])
                @endif
            </section>
        @empty
            <div class="c-empty"><x-filament::icon icon="ri-layout-masonry-line" /><strong>{{ __('This dashboard is empty') }}</strong><p>{{ __('Choose Arrange and add the parts you want to see.') }}</p></div>
        @endforelse
    </div>
</div>
