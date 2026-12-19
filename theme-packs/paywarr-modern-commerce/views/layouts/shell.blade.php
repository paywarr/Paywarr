{{-- Modern Commerce: a shop's header in two lines, the page, and a full footer. --}}
@if($privateGuest)
<x-navigation.private />
@else
<x-navigation />
@endif
<div class="mc-body">
    <main @class(['mc-door' => $privateGuest])>@if($privateGuest)<x-rack :shelves="[]" />@endif @include('parts.layout.content')</main>
</div>
<x-navigation.footer />
<x-confirmation />
<x-notification />
<x-impersonating />
