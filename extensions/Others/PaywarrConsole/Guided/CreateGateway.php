<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Guided;

use App\Admin\Resources\GatewayResource;
use App\Admin\Resources\GatewayResource\Pages\CreateGateway as Page;
use App\Models\Gateway;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\Drafts;
use Paymenter\Extensions\Others\PaywarrConsole\Map;
use Paymenter\Extensions\Servers\Paywarr\Admin\Probes;
use Paymenter\Extensions\Servers\Paywarr\StaffGateways;
use Throwable;

/** A payment method, step by step. The fields are the gateway's own, so one nobody here has heard of has a guide too. */
class CreateGateway extends Page
{
    use Drafts;
    use Guided {
        steps as plainSteps;
    }

    #[Locked]
    public ?array $answer = null;

    /** Go on although it does not answer. */
    public bool $anyway = false;

    protected function steps(array $loose): array
    {
        $steps = $this->plainSteps($loose);
        if (!class_exists(StaffGateways::class)) {
            return $steps;
        }
        /** @var view-string $answer Registered in PaywarrConsole::boot(), which static analysis does not run. */
        $answer = 'paywarr-console::parts.answer';
        $steps['Connection'][3][] = View::make($answer)->visible(fn () => Probes::beforeSaving($this->chosen()));
        $steps['Connection'][3][] = Text::make(__('It can be tested once it is saved.'))->visible(fn () => $this->chosen() !== '' && !Probes::beforeSaving($this->chosen()));
        $steps['Connection'][4] = fn () => $this->mustAnswer();
        if (StaffGateways::works()) {
            $steps['Who can use it'] = ['ri-door-open-line', 'Everybody, or only staff until it is tried', 1, [
                Radio::make('who')->label('Who can pay with it?')->required()->dehydrated(false)->default('customers')
                    ->options(['customers' => __('Customers, at once'), 'staff' => __('Only staff, until I open it')])
                    ->descriptions(['customers' => __('They can choose it as soon as it is saved.'), 'staff' => __('You can buy something and pay with it first. Customers do not see it.')])
                    ->disableOptionWhen(fn (string $value) => $value === 'customers' && $this->forTests())
                    ->helperText(fn () => $this->forTests() ? __('The key is for tests, so customers cannot be let in yet: they would get what they order without paying.') : null),
            ]];
        }

        return $steps;
    }

    private function chosen(): string
    {
        return (string) ($this->data['extension'] ?? '');
    }

    private function forTests(): bool
    {
        return Probes::forTests($this->chosen(), (array) ($this->data['settings'] ?? []));
    }

    public function ask(): void
    {
        abort_unless(GatewayResource::canCreate(), 403);
        $this->anyway = false;
        $this->answer = Probes::beforeSaving($this->chosen()) ? Probes::typed($this->chosen(), (array) ($this->data['settings'] ?? [])) : null;
    }

    public function updatedDataExtension(): void
    {
        $this->answer = null;
        $this->anyway = false;
    }

    private function mustAnswer(): void
    {
        if ($this->forTests()) {
            $this->data['who'] = 'staff';
        }
        if ($this->anyway || !Probes::beforeSaving($this->chosen())) {
            return;
        }
        $this->ask();
        if (!$this->answer['ok'] && !$this->answer['unsure']) {
            throw new Halt();
        }
    }

    protected function handleRecordCreation(array $data): Model
    {
        if (!class_exists(StaffGateways::class) || !StaffGateways::works()) {
            return parent::handleRecordCreation($data);
        }
        // Said before it exists, so no customer sees it in between. A key for tests is never open to them, whatever was chosen.
        $extension = (string) $data['extension'];
        StaffGateways::put($extension, ($this->data['who'] ?? '') === 'staff' || Probes::forTests($extension, (array) ($data['settings'] ?? [])));
        try {
            return parent::handleRecordCreation($data);
        } catch (Throwable $e) {
            if (!Gateway::where('extension', $extension)->exists()) {
                StaffGateways::put($extension, false);
            }
            throw $e;
        }
    }

    protected function afterCreate(): void
    {
        $this->dropDraft((string) $this->draft);
        $gateway = $this->getRecord();
        if ($gateway instanceof Gateway && class_exists(Probes::class) && Probes::testable($gateway)) {
            Probes::gateway($gateway->load('settings'));
        }
    }

    protected function getCreatedNotification(): ?Notification
    {
        $gateway = $this->getRecord();
        if (!$gateway instanceof Gateway || !class_exists(StaffGateways::class)) {
            return parent::getCreatedNotification();
        }

        return Notification::make()->success()->title(__('Saved'))->body(StaffGateways::has($gateway->extension) ? __('Only staff can pay with it. Buy something in the shop to try it.') : __('Customers can pay with it now.'));
    }

    protected function getRedirectUrl(): string
    {
        $url = GatewayResource::getUrl('edit', ['record' => $this->getRecord()]);

        return $this->fromCenter ? Map::fromCenter($url) : $url;
    }

    /** Which of a gateway's settings are secret is not always said, so only what cannot be one is kept. */
    protected function withoutSecrets(array $data): array
    {
        $plain = array_filter((array) ($data['settings'] ?? []), is_bool(...));

        return ['settings' => $plain] + array_intersect_key($data, ['name' => 0, 'extension' => 0, 'who' => 0]);
    }

    protected function draftWhere(): string
    {
        return 'Only you can see it. Keys and passwords are not kept.';
    }
}
