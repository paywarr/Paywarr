@php($record = (require base_path('themes/paywarr/data/records.php'))['service'])
<div class="mc-page">
    <h1>{{ __('services.services') }}</h1>
    <table class="mc-ledger">
        <thead><tr><th scope="col">{{ __('services.services') }}</th><th scope="col">{{ __('services.status') }}</th><th scope="col">{{ __('services.renews_on') }}</th><th scope="col">{{ __('services.price') }}</th></tr></thead>
        <tbody>
            @forelse($services as $service)
            @php($row = $record($service))
            <tr><th scope="row"><a href="{{ $row['url'] }}" wire:navigate>{{ $row['title'] }}</a></th><td><x-status :tone="$row['tone']">{{ $row['status'] }}</x-status></td><td @class(['mc-none' => !$row['renews']])>{{ $row['renews'] ?? '–' }}</td><td>{{ $row['price'] }} <small>{{ $row['period'] }}</small></td></tr>
            @empty
            <tr><td colspan="4">{{ __('services.no_services') }}</td></tr>
            @endforelse
        </tbody>
    </table>
    {{ $services->links() }}
</div>
