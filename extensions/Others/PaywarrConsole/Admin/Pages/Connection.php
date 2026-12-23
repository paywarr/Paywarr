<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\Directory;
use Paymenter\Extensions\Others\PaywarrConsole\InConsole;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrSettings;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

/** One connected service of the Integration Center: only its own part of Membership settings, with that page's fields, access and saving. */
class Connection extends PaywarrSettings
{
    use InConsole;

    protected static ?string $slug = 'integrations/{connection}';

    protected string $view = 'paywarr-console::connection';

    /** address => the integrations of Membership settings it shows; Discord has a tab of its own there. */
    private const PARTS = ['discord' => null, 'seerr' => ['seerr_', 'seerr2_', 'seerr3_'], 'tracearr' => ['play_', 'tracearr_'], 'tautulli' => ['play_', 'tautulli_'],
        'sonarr' => ['sonarr_'], 'radarr' => ['radarr_']];

    #[Locked]
    public string $connection = '';

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return parent::canAccess();
    }

    public function mount(string $connection = ''): void
    {
        abort_unless(array_key_exists($connection, self::PARTS), 404);
        $this->connection = $connection;
        parent::mount();
        // The browser gets this service's settings only.
        $this->data = array_intersect_key($this->data, array_flip($this->names()));
    }

    public function form(Schema $schema): Schema
    {
        $only = self::PARTS[$this->connection] ?? null;

        return $schema->statePath('data')->components($only === null
            ? $this->settingsSections(self::fields(), $this->names(), self::GROUPS['Discord'])
            : $this->connectionSections(self::fields(), $this->names(), $only));
    }

    public function getTitle(): string|Htmlable
    {
        return __($this->entry()[0]);
    }

    public function getSubheading(): ?string
    {
        return __($this->entry()[1]);
    }

    public function getSubNavigation(): array
    {
        return [];
    }

    /** @return list<string> the settings shown here */
    private function names(): array
    {
        $only = self::PARTS[$this->connection] ?? null;
        if ($only === null) {
            return Paywarr::SETTING_TABS['Discord'];
        }

        return array_values(array_filter(Paywarr::SETTING_TABS['Connections'], fn (string $name) => array_filter($only, fn (string $prefix) => str_starts_with($name, $prefix)) !== []));
    }

    /** @return array{0: string, 1: string} its name and what it does */
    private function entry(): array
    {
        foreach (Directory::CONNECTIONS as $name => [, $about]) {
            if (Directory::slug($name) === $this->connection) {
                return [$name, $about];
            }
        }

        return ['Integration Center', ''];
    }
}
