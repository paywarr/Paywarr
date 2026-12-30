<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Server;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Paywarr\PlexReplacementPlan;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory;

/**
 * Paywarr → Libraries per product: which media servers and libraries each
 * product gives, with the libraries editable here.
 */
class PaywarrLibraries extends Page implements HasTable
{
    use \Paymenter\Extensions\Servers\Paywarr\Admin\InPaywarrMenu;

    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-film-line';

    protected static ?string $navigationLabel = 'Libraries per product';

    protected static ?string $title = 'Libraries per product';

    protected static ?string $slug = 'paywarr-libraries';

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.products.view');
    }

    public function getSubheading(): ?string
    {
        return 'Review the main media server and libraries for each product. Manage additional servers and their libraries in Edit product.';
    }

    protected function getHeaderActions(): array
    {
        return [\Paymenter\Extensions\Servers\Paywarr\Admin\PlexMigrationAction::make(), \Paymenter\Extensions\Servers\Paywarr\Admin\PlexMigrationAction::prepare()];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Product::query()
                ->whereHas('server', fn (Builder $query) => $query->where('extension', 'Paywarr'))
                ->with(['server', 'settings', 'category']))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')->label('Product')->description(fn (Product $record) => $record->category->name ?? '')->searchable(),
                TextColumn::make('server.name')->label('Paymenter server'),
                TextColumn::make('media')->label('Main media server')->state(fn (Product $record) => $this->mediaServers($record))->listWithLineBreaks()->placeholder('None chosen'),
                TextColumn::make('libraries')->label('Libraries on main server')->state(fn (Product $record) => $this->libraryNames($record))->listWithLineBreaks()->placeholder('The server\'s default'),
                TextColumn::make('details')->label('Product settings')->state(fn (Product $record) => $this->details($record))->listWithLineBreaks()->color('gray'),
            ])
            ->recordActions([
                Action::make('libraries')->label('Choose main server libraries')->icon('ri-film-line')
                    ->visible(fn (Product $record) => (bool) Auth::user()?->hasPermission('admin.products.update') && (bool) ($this->backend($record)['ok'] ?? false))
                    ->modalDescription('Applies to new invitations on the main server. Existing accounts keep their current access.')
                    ->fillForm(fn (Product $record) => ['library_ids' => array_map('strval', $this->ids($this->settings($record)['library_ids'] ?? null))])
                    ->schema(fn (Product $record) => [
                        CheckboxList::make('library_ids')->label('Libraries')->options($this->libraryOptions($record))->columns(2)
                            ->helperText('An empty selection uses the main server’s default libraries.'),
                    ])
                    ->action(function (Product $record, array $data) {
                        $record->settings()->updateOrCreate(['key' => 'library_ids'], ['type' => 'string', 'value' => json_encode(array_values($data['library_ids'] ?? []))]);
                        Notification::make()->title('Libraries saved')->success()->send();
                    }),
                Action::make('plexReplacement')->label('Review Plex replacement libraries')->icon('ri-film-line')
                    ->visible(fn (Product $record) => (bool) Auth::user()?->hasPermission('admin.products.update') && $this->replacementPlan($record) !== [])
                    ->modalDescription('Suggested matches are based on unique old library names. Confirm every intended library on the replacement server. Empty is not permitted; other servers are unchanged.')
                    ->fillForm(function (Product $record): array {
                        $plan = $this->replacementPlan($record);
                        $review = PlexReplacementPlan::productReview((int) $record->id);
                        $ids = $this->ids($this->settings($record)['library_ids'] ?? null);
                        return ['plan_id' => $plan['id'] ?? '', 'library_ids' => array_map('strval',
                            ($review['plan'] ?? null) === ($plan['id'] ?? '') ? $ids : PlexReplacementPlan::suggestSelection($ids, $plan['mapping'] ?? []))];
                    })
                    ->schema(fn (Product $record) => [
                        Hidden::make('plan_id'),
                        CheckboxList::make('library_ids')->label('Verified replacement libraries')->required()->columns(2)
                            ->options(array_column($this->replacementPlan($record)['new'] ?? [], 'name', 'id')),
                    ])
                    ->action(function (Product $record, array $data) {
                        abort_unless(Auth::user()?->hasPermission('admin.products.update'), 403);
                        try {
                            DB::transaction(function () use ($record, $data) {
                                $locked = Product::query()->with(['server.settings', 'settings'])->lockForUpdate()->findOrFail($record->id);
                                $ext = new Paywarr(Paywarr::serverSettings($locked->server));
                                $plan = $ext->adminPlexReplacement((int) $locked->server_id);
                                if (!$plan || !hash_equals((string) $plan['id'], (string) ($data['plan_id'] ?? ''))) {
                                    throw new \RuntimeException('The replacement changed. Reopen this action.');
                                }
                                $ids = PlexReplacementPlan::reviewSelection($data['library_ids'] ?? [], $plan['new']);
                                $before = $this->ids($this->settings($locked)['library_ids'] ?? null);
                                $previous = PlexReplacementPlan::productReview((int) $locked->id);
                                if (($previous['plan'] ?? null) === $plan['id']) {
                                    $before = $previous['before'];
                                }
                                $locked->settings()->updateOrCreate(['key' => 'library_ids'], ['type' => 'string', 'value' => json_encode(array_map('strval', $ids))]);
                                PlexReplacementPlan::rememberProduct((int) $locked->id, $plan['id'], $before, $ids);
                            });
                            PaywarrInventory::forget();
                            $this->resetTable();
                            Notification::make()->title('Replacement libraries reviewed')->body('Recover active customers in Customers → Access → Recover Plex access.')->success()->send();
                        } catch (\Throwable) {
                            Notification::make()->title('Replacement not applied')->body('Check the new server and its library selection, then reopen the action.')->danger()->send();
                        }
                    }),
                Action::make('plexAdditionalReplacement')->label('Review additional Plex replacement')->icon('ri-server-line')
                    ->visible(fn (Product $record) => (bool) Auth::user()?->hasPermission('admin.products.update') && $this->additionalReplacementOptions($record) !== [])
                    ->modalDescription('Choose one additional replacement server and explicitly confirm its libraries. The primary server and other additional selections are unchanged.')
                    ->schema(fn (Product $record) => [
                        Select::make('target')->label('Replacement server')->required()->live()->options($this->additionalReplacementOptions($record))
                            ->afterStateUpdated(fn (Set $set) => $set('library_ids', [])),
                        CheckboxList::make('library_ids')->label('Verified replacement libraries')->required()->columns(2)
                            ->options(fn (Get $get) => array_column($this->additionalReplacementPlan($record, (string) $get('target'))['new'] ?? [], 'name', 'id')),
                    ])
                    ->action(function (Product $record, array $data) {
                        abort_unless(Auth::user()?->hasPermission('admin.products.update'), 403);
                        try {
                            DB::transaction(function () use ($record, $data) {
                                $locked = Product::query()->with(['server.settings', 'settings'])->lockForUpdate()->findOrFail($record->id);
                                $target = (string) ($data['target'] ?? '');
                                if (!isset($this->additionalReplacementOptions($locked)[$target])) {
                                    throw new \RuntimeException('The product no longer includes this replacement.');
                                }
                                [$serverId, $planId] = explode(':', $target, 2);
                                $serverId = (int) $serverId;
                                $server = Server::query()->with('settings')->findOrFail($serverId);
                                $plan = (new Paywarr(Paywarr::serverSettings($server)))->adminPlexReplacement($serverId);
                                if (!$plan || !hash_equals((string) $plan['id'], $planId)) {
                                    throw new \RuntimeException('The replacement changed.');
                                }
                                $ids = PlexReplacementPlan::reviewSelection($data['library_ids'] ?? [], $plan['new']);
                                $raw = $this->settings($locked)['additional_library_ids'] ?? [];
                                $before = PlexReplacementPlan::additionalSelection($raw, $serverId);
                                $previous = PlexReplacementPlan::productReview((int) $locked->id, $serverId);
                                if (($previous['plan'] ?? null) === $plan['id']) {
                                    $before = $previous['before'];
                                }
                                $locked->settings()->updateOrCreate(['key' => 'additional_library_ids'], ['type' => 'array', 'value' => json_encode(PlexReplacementPlan::replaceAdditionalSelection($raw, $serverId, $ids))]);
                                PlexReplacementPlan::rememberProduct((int) $locked->id, $plan['id'], $before, $ids, $serverId);
                            });
                            PaywarrInventory::forget();
                            $this->resetTable();
                            Notification::make()->title('Additional Plex libraries reviewed')->success()->send();
                        } catch (\Throwable) {
                            Notification::make()->title('Additional replacement not applied')->body('Reopen the action and verify the replacement and its libraries.')->danger()->send();
                        }
                    }),
                Action::make('edit')->label('Edit product')->icon('ri-edit-line')->color('gray')
                    ->url(fn (Product $record) => route('filament.admin.resources.products.edit', ['record' => $record])),
            ]);
    }

    private function additionalReplacementOptions(Product $record): array
    {
        $ids = $this->ids($this->settings($record)['additional_server_ids'] ?? null);
        $options = [];
        foreach (Server::query()->whereIn('id', $ids)->where('extension', 'Paywarr')->with('settings')->get() as $server) {
            $plan = PlexReplacementPlan::staged((int) $server->id);
            $config = Paywarr::serverSettings($server);
            if (($plan['host'] ?? null) === strtolower(rtrim(trim((string) ($config['host'] ?? '')), '/'))) {
                $options[$server->id . ':' . $plan['id']] = (string) $server->name;
            }
        }

        return $options;
    }

    private function additionalReplacementPlan(Product $record, string $target): array
    {
        return isset($this->additionalReplacementOptions($record)[$target]) ? PlexReplacementPlan::staged((int) explode(':', $target, 2)[0]) : [];
    }

    private function replacementPlan(Product $record): array
    {
        $server = $record->server;
        if (!$server) {
            return [];
        }
        $config = Paywarr::serverSettings($server);
        if (($config['connection_type'] ?? '') !== 'plex' && ($config['media_type'] ?? '') !== 'plex') {
            return [];
        }
        $plan = PlexReplacementPlan::staged((int) $record->server_id);
        return ($plan['host'] ?? null) === strtolower(rtrim(trim((string) ($config['host'] ?? '')), '/')) ? $plan : [];
    }

    private function settings(Product $record): array
    {
        return ExtensionHelper::settingsToArray($record->settings);
    }

    private function ids($value): array
    {
        if (is_string($value) && str_starts_with(trim($value), '[')) {
            $value = json_decode($value, true);
        }

        return array_values(array_filter(array_map('intval', is_array($value) ? $value : explode(',', (string) $value))));
    }

    private function backend(Product $record): ?array
    {
        return PaywarrInventory::backendFor((int) $record->server_id);
    }

    private function mediaServers(Product $record): array
    {
        $backend = $this->backend($record);
        if ($backend === null || !$backend['ok']) {
            return [$backend ? __('Not answering') : '?'];
        }
        if ($backend['kind'] === 'silo') {
            return array_column($backend['servers'], 'name');
        }
        $chosen = $this->ids($this->settings($record)['server_ids'] ?? null);

        return array_values(array_map(fn ($s) => $s['name'] . ' (' . ucfirst($s['type']) . ')', array_filter($backend['servers'], fn ($s) => in_array($s['id'], $chosen, true))));
    }

    private function libraryNames(Product $record): array
    {
        $backend = $this->backend($record);
        $chosen = $this->ids($this->settings($record)['library_ids'] ?? null);
        if (!$chosen) {
            return [];
        }
        $names = [];
        foreach ($backend['libraries'] ?? [] as $library) {
            if (in_array($library['id'], $chosen, true)) {
                $names[] = $library['name'] . ($library['server'] !== '' ? ' · ' . $library['server'] : '');
            }
        }

        return $names ?: ['Chosen libraries no longer exist'];
    }

    /** Libraries of the product's media servers, for the checkboxes. */
    private function libraryOptions(Product $record): array
    {
        $backend = $this->backend($record);
        $servers = $backend && $backend['kind'] === 'wizarr' ? $this->ids($this->settings($record)['server_ids'] ?? null) : null;
        $options = [];
        foreach ($backend['libraries'] ?? [] as $library) {
            if ($servers === null || !$servers || in_array($library['server_id'], $servers, true)) {
                $options[(string) $library['id']] = $library['name'] . ($library['server'] !== '' ? ' · ' . $library['server'] : '');
            }
        }

        return $options;
    }

    private function details(Product $record): array
    {
        $settings = $this->settings($record);
        $lines = [];
        if ((int) ($settings['trial_days'] ?? 0) > 0) {
            $lines[] = 'Trial: ' . (int) $settings['trial_days'] . ' days';
        }
        if (($this->backend($record)['kind'] ?? null) === 'silo') {
            $lines[] = 'Main invitation expiry set in Silo';
        } elseif (($settings['link_lifetime'] ?? '') !== '') {
            $lifetime = $settings['link_lifetime'];
            $lines[] = 'Link valid ' . match ((string) $lifetime) {
                'never' => 'until used',
                '1' => 'for 1 day',
                default => 'for ' . (int) $lifetime . ' days',
            };
        }
        if (!empty($settings['require_discord']) && $settings['require_discord'] !== '0') {
            $lines[] = 'Discord members only';
        }

        return $lines;
    }
}
