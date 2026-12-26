{{-- Around Paywarr's own customer pages: heading, a notice or an error, and the page's content. --}}
<div class="pd-page is-plain">
    <header class="pd-head"><h1>{{ $title }}</h1></header>
    @if(($notice ?? '') !== '')<p class="pd-note" data-tone="success" role="status">{{ $notice }}</p>@endif
    @if(($error ?? '') !== '')<p class="pd-note" data-tone="error" role="alert">{{ $error }}</p>@endif
    @yield('customer')
</div>
