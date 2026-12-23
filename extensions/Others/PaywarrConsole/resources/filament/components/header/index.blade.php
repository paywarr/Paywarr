@props(['actions' => [], 'actionsAlignment' => null, 'breadcrumbs' => [], 'heading' => null, 'subheading' => null])
{{-- Filament's page heading in the console: the same hooks and actions, its words in the reader's language. --}}
@php
    use Filament\Support\Facades\FilamentView;
    use Filament\View\PanelsRenderHook;
    $scopes = $this->getRenderHookScopes();
    $say = fn ($words) => is_string($words) ? __($words) : $words;
    $title = \Paymenter\Extensions\Others\PaywarrConsole\Map::heading($this, $heading); $under = $say($subheading);
@endphp
<header {{ $attributes->class(['fi-header', 'fi-header-has-subheading' => filled($subheading)]) }}>
    <div>
        {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_BEFORE, scopes: $scopes) }}
        @if (filled($title))<h1 class="fi-header-heading">{{ $title }}</h1>@endif
        {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_HEADING_AFTER, scopes: $scopes) }}
        @if (filled($under))<p class="fi-header-subheading">{{ $under }}</p>@endif
    </div>
    <div class="fi-header-actions-ctn">
        {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE, scopes: $scopes) }}
        @if ($actions)<x-filament::actions :actions="$actions" :alignment="$actionsAlignment" />@endif
        {{ FilamentView::renderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, scopes: $scopes) }}
    </div>
</header>
