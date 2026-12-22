<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use App\Admin\Resources\ServerResource;
use App\Admin\Resources\ProductResource;
use App\Models\Product;
use App\Models\Server;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrChecks;

final class DashboardSetup
{
    public static function render(): string
    {
        if (!ServerResource::canCreate()) {
            return '';
        }

        if (Server::where('extension', 'Paywarr')->exists()) {
            if (!ProductResource::canCreate() || !PaywarrChecks::canAccess()
                || Product::whereHas('server', fn ($query) => $query->where('extension', 'Paywarr'))->exists()) {
                return '';
            }

            return view()->file(__DIR__ . '/../resources/views/admin/dashboard-setup.blade.php', [
                'createProductUrl' => ProductResource::getUrl('create'),
                'checksUrl' => PaywarrChecks::getUrl(),
            ])->render();
        }

        return view()->file(__DIR__ . '/../resources/views/admin/dashboard-setup.blade.php', [
            'createUrl' => ServerResource::getUrl('create'),
        ])->render();
    }
}
