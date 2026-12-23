<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Models\User;
use Filament\Events\ServingFilament;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;

/**
 * One admin for Paymenter and Paywarr: another shell around the same Filament panel, and pages built around
 * what staff want to do. Every page, policy, form and action stays the existing one. Turned off, or with
 * "Classic admin" chosen, the panel is exactly as before.
 */
#[ExtensionMeta(
    name: 'Paywarr Console',
    description: 'Paywarr\'s own administration: one navigation, search and overview for shop, access, payments and integrations. The classic admin stays available.',
    version: '0.1.0',
    author: 'Paywarr',
    url: 'https://github.com/paywarr/Paywarr',
)]
class PaywarrConsole extends Extension
{
    public function getConfig($values = [])
    {
        return [
            ['name' => 'accent', 'label' => 'Accent color', 'type' => 'color', 'default' => '', 'required' => false,
                'description' => 'Empty = the look\'s own.'],
            ['name' => 'density', 'label' => 'Density', 'type' => 'select', 'options' => ['comfortable' => 'Comfortable', 'compact' => 'Compact'], 'default' => 'comfortable', 'required' => true,
                'description' => 'The start for everyone; each person can change it in the console.'],
            ['name' => 'board', 'label' => 'First dashboard', 'type' => 'select', 'options' => array_combine(array_keys(Board::STARTS), array_keys(Board::STARTS)), 'default' => 'Overview', 'required' => true,
                'description' => 'What people see until they choose or make their own.'],
            ['name' => 'first', 'label' => 'Staff start in', 'type' => 'select', 'options' => ['console' => 'The console', 'classic' => 'The classic admin'], 'default' => 'console', 'required' => true,
                'description' => 'Each person can switch at any time.'],
        ];
    }

    public function boot()
    {
        View::addNamespace('paywarr-console', __DIR__ . '/resources/views');
        app()->instance('paywarr.console', Shell::on(...));
        User::deleted(fn (User $user) => Prefs::forget($user->id));
        Event::listen(ServingFilament::class, fn () => StartInConsole::serving());
        foreach (Guide::THINGS as $thing => [$create, $edit]) {
            foreach (array_filter([$create, $edit]) as $page) {
                Livewire::component('paywarr-console-' . str(class_basename($page))->kebab(), __NAMESPACE__ . '\\Guided\\' . class_basename($page));
            }
        }
        Livewire::component('paywarr-console-palette', namespace\Livewire\Palette::class);
    }
}
