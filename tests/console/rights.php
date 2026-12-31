<?php

// Who sees what, for each permission alone, for none and for all: the menu holds exactly the pages that say yes themselves.
use App\Admin\Resources\RoleResource;
use App\Models\Role;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Paymenter\Extensions\Others\PaywarrConsole\Map;

Filament::setCurrentPanel(Filament::getPanel('admin'));
$user = User::where('email', 'smoke@example.com')->firstOrFail();
$classes = Map::unplaced();
foreach (Map::GOALS as [, , $items]) {
    array_push($classes, ...array_keys(array_merge(...array_values($items))));
}
$permissions = array_keys(Arr::dot(array_merge_recursive(config('permissions.role'), ...array_filter(Event::dispatch('permissions', []), 'is_array'))));
$wrong = [];
$sizes = [];
foreach (['', ...$permissions] as $permission) {
    Auth::setUser((clone $user)->setRelation('role', new Role(['name' => 'One', 'permissions' => array_filter([$permission])])));
    request()->attributes->remove('paywarr.console.map');
    request()->attributes->remove('paywarr.console.prefs');
    $own = [];
    foreach ($classes as $class) {
        try {
            if (class_exists($class) && $class::shouldRegisterNavigation() && $class::canAccess()) {
                $own[] = $class::getUrl();
            }
        } catch (Symfony\Component\Routing\Exception\RouteNotFoundException) {
            continue; // Its extension is off.
        }
    }
    $menu = [];
    foreach (Map::goals() as $id => $goal) {
        foreach ($goal['items'] as $item => $entry) {
            array_push($menu, ...array_column($entry['pages'], 'url'));
            if ($entry['url'] !== $entry['pages'][0]['url']) {
                $wrong[] = "$permission: $id, $item does not open its first page";
            }
        }
    }
    sort($own);
    sort($menu);
    if ($own !== $menu) {
        $wrong[] = "$permission: missing " . implode(' ', array_diff($own, $menu)) . '; too many ' . implode(' ', array_diff($menu, $own));
    }
    if (count(Map::bar()) !== min(4, count(Map::goals()))) {
        $wrong[] = "$permission: the bar on a phone";
    }
    $sizes[$permission] = count($menu);
}
if ($wrong || count($permissions) < 100 || $sizes['*'] < 75 || $sizes[''] >= $sizes['*']) {
    throw new RuntimeException(implode("\n", $wrong) ?: 'too little to compare: ' . json_encode($sizes));
}
echo 'rights-agree';
