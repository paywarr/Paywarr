<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\GatewayResource;
use App\Admin\Resources\GatewayResource\Pages\EditGateway as Page;
use App\Helpers\ExtensionHelper;
use App\Models\Gateway;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Paymenter\Extensions\Servers\Paywarr\Admin\Probes;
use Paymenter\Extensions\Servers\Paywarr\Admin\Standing;
use Paymenter\Extensions\Servers\Paywarr\StaffGateways;

class EditGateway extends Page
{
    use Guided {
        getHeaderActions as guidedActions;
    }

    private function gateway(): Gateway
    {
        $gateway = $this->getRecord();
        assert($gateway instanceof Gateway);

        return $gateway;
    }

    public function ask(): void
    {
        $gateway = $this->gateway()->load('settings');
        abort_unless(GatewayResource::canEdit($gateway) && Probes::testable($gateway), 403);
        Probes::gateway($gateway);
        Standing::forget();
    }

    /** The page shows what is known. It asks when somebody presses Test. */
    public function look(): void {}

    /** The panel above the fields: whether it answers, whether payments are heard of, and who can use it. */
    public function stand(): ?array
    {
        $gateway = $this->gateway();
        if (!class_exists(StaffGateways::class) || ($row = Standing::find("gateway:$gateway->id")) === null) {
            return null;
        }
        $staff = StaffGateways::has($gateway->extension);
        $lines = [[$staff ? 'ri-lock-line' : 'ri-group-line', $staff ? __('Only staff can pay with it') : __('Customers can pay with it'), null]];
        $values = ExtensionHelper::settingsToArray($gateway->settings()->get());
        foreach (ExtensionHelper::getConfig('gateway', $gateway->extension, $values) as $setting) {
            if (str_contains((string) $setting['name'], 'webhook')) {
                $lines[] = filled($values[$setting['name']] ?? null) ? ['ri-check-line', __('The webhook is filled in'), null] : ['ri-error-warning-line', __('The webhook is missing, so the shop does not hear about payments'), null];
            }
        }
        if ($staff) {
            $lines[] = ['ri-shopping-bag-3-line', __('Try it: buy something in the shop as yourself'), url('/')];
        }

        return ['icon' => 'ri-bank-card-line', 'tone' => ['good' => 'good', 'error' => 'bad'][$row['state']] ?? 'calm', 'title' => __(Standing::WORDS[$row['state']][0]), 'text' => $row['says'], 'test' => Probes::testable($gateway), 'lines' => $lines];
    }

    protected function afterSave(): void
    {
        Standing::forget();
        $this->dispatch('c-kept');
        $gateway = $this->gateway();
        if (class_exists(StaffGateways::class) && !StaffGateways::has($gateway->extension) && Probes::forTests($gateway->extension, ExtensionHelper::settingsToArray($gateway->settings()->get()))) {
            Notification::make()->warning()->persistent()->title(__('Customers can use a key for tests'))->body(__('They get what they order without paying. Put in the real key, or choose Only staff.'))->send();
        }
    }

    protected function getHeaderActions(): array
    {
        if (!class_exists(StaffGateways::class) || !StaffGateways::works()) {
            return $this->guidedActions();
        }
        $staff = fn (): bool => StaffGateways::has($this->gateway()->extension);

        return [
            Action::make('openToCustomers')->label('Open to customers')->icon('ri-door-open-line')->visible($staff)->requiresConfirmation()
                ->modalDescription(__('Every customer can choose it when they pay, from now on.'))
                ->action(function (): void {
                    abort_unless(GatewayResource::canEdit($this->gateway()), 403);
                    $why = StaffGateways::open($this->gateway());
                    $why === null ? Notification::make()->success()->title(__('Customers can pay with it now.'))->send()
                        : Notification::make()->danger()->persistent()->title(__('Still only for staff'))->body(__($why['text'], $why['with']))->send();
                }),
            Action::make('onlyStaff')->label('Only staff')->icon('ri-lock-line')->color('gray')->visible(fn () => !$staff())->requiresConfirmation()
                ->modalDescription(__('Customers cannot choose it any more. Payments that are under way still arrive.'))
                ->action(function (): void {
                    abort_unless(GatewayResource::canEdit($this->gateway()), 403);
                    $why = StaffGateways::close($this->gateway());
                    $why === null ? Notification::make()->success()->title(__('Only staff can pay with it'))->send()
                        : Notification::make()->danger()->persistent()->title(__('Customers can still use it'))->body(__($why))->send();
                }),
            ...$this->guidedActions(),
        ];
    }
}
