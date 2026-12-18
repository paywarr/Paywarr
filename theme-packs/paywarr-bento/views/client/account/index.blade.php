<div class="bn-page bn-grid bn-you">
    <header class="bn-tile is-sun"><img src="{{ auth()->user()->avatar }}" alt=""><h1>{{ auth()->user()->name }}</h1></header>
    <section class="bn-tile">@include('parts.account.profile')</section>
</div>
