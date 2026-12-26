{{-- A page in the client area's look: a heading, a notice or error, and the content. --}}
<div class="container mt-14" style="max-width:40rem"><h1 style="font-size:1.8rem;font-weight:800;margin-bottom:.8rem">{{ $title }}</h1>
    @if (($notice ?? '') !== '')
        <p style="padding:.8rem 1rem;border-radius:.7rem;background:rgba(34,197,94,.12);margin-bottom:1rem">{{ $notice }}</p>
    @endif
    @if (($error ?? '') !== '')
        <p style="padding:.8rem 1rem;border-radius:.7rem;background:rgba(239,68,68,.12);margin-bottom:1rem">{{ $error }}</p>
    @endif
    @yield('customer')
</div>
