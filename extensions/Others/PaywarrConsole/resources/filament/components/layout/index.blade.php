{{-- Filament's page layout: the console's shell, or Filament's own file for the classic admin. --}}
@if (\Paymenter\Extensions\Others\PaywarrConsole\Shell::on())
    @include('paywarr-console::shell')
@else
    {!! view()->file(\Composer\InstalledVersions::getInstallPath('filament/filament') . '/resources/views/components/layout/index.blade.php', \Illuminate\Support\Arr::except(get_defined_vars(), ['__data', '__path', '__env', 'app', 'errors'])) !!}
@endif
