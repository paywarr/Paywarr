@php(extract((require base_path('themes/paywarr/data/dashboard.php'))()))
<div class="hub hub-dashboard">
    <x-navigation.breadcrumb />
    @include('dashboard.heading')
    {!! hook('pages.dashboard.top') !!}
    @if(in_array($layout = theme('dashboard_layout', 'design'), ['single', 'rail', 'board'], true))
    @include('dashboard.arranged')
    @else
    @include('dashboard.content')
    @endif
    {!! hook('pages.dashboard') !!}
</div>
