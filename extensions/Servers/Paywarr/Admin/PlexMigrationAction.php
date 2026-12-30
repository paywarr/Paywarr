<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use App\Exceptions\DisplayException;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

final class PlexMigrationAction
{
    private static function allowed(): bool
    {
        $user = Auth::user();

        return (bool) ($user?->hasPermission('admin.products.update') && $user->hasPermission('admin.services.update'));
    }

    private static function description(string $target): string
    {
        if ($target === '') {
            return 'Choose a saved replacement server to preview its affected products and active subscriptions.';
        }
        try {
            $preview = PlexMigration::preview($target);
            $old = array_column($preview['plan']['old'], 'name', 'id');
            $new = array_column($preview['plan']['new'], 'name', 'id');
            $lines = [$preview['active'] . ' active subscription(s) on affected products; actual eligibility is checked at recovery.'];
            foreach (array_slice($preview['rows'], 0, 30) as $row) {
                $before = implode(', ', array_map(fn ($id) => $old[$id] ?? ('#' . $id), $row['before']));
                $after = implode(', ', array_map(fn ($id) => $new[$id] ?? ('#' . $id), $row['after']));
                $reviewed = ($row['review']['plan'] ?? null) === $preview['plan']['id'];
                $lines[] = $row['name'] . ($row['scope'] ? ' (additional)' : '') . ': '
                    . ($row['after'] ? ($reviewed ? 'Already reviewed: ' . $after : ($before ?: 'Default') . ' → ' . $after) : 'Manual library review required');
            }
            if (count($preview['rows']) > 30) {
                $lines[] = 'Additional products not shown. Review individually if you need to inspect every mapping.';
            }

            return implode(' | ', $lines);
        } catch (\Throwable) {
            return 'Preview unavailable. Verify the saved replacement server.';
        }
    }

    private static function canPrepare(): bool
    {
        return self::allowed() && (bool) Auth::user()?->hasPermission('admin.servers.update');
    }

    public static function prepare(): Action
    {
        return Action::make('preparePlexMigration')->label('Prepare Plex migration')->icon('ri-server-line')->color('gray')
            ->visible(fn () => self::canPrepare() && PlexMigration::unpreparedOptions() !== [])
            ->modalDescription('Use only if you already replaced the physical Plex server by editing its connection. If the previous inventory is not recorded, review libraries manually. This action never grants access or changes the connection.')
            ->schema([
                Select::make('server')->label('Saved replacement connection')->required()->options(fn () => PlexMigration::unpreparedOptions()),
                TextInput::make('old_host')->label('Previous internal address (optional)')->maxLength(500)
                    ->helperText('Looks up the old local library inventory only; no request is sent to that address. Leave empty if unknown.'),
                Toggle::make('confirmed')->label('I replaced the physical Plex server, not just its IP or token')->required(),
            ])
            ->modalSubmitActionLabel('Prepare replacement')
            ->action(function (array $data): void {
                abort_unless(self::canPrepare(), 403);
                if (empty($data['confirmed'])) {
                    return;
                }
                try {
                    PlexMigration::prepare((int) ($data['server'] ?? 0), (string) ($data['old_host'] ?? ''));
                    PaywarrInventory::forget();
                    Notification::make()->title('Plex replacement prepared')->body('Open Migrate Plex server. If no old inventory is available, review the product libraries first.')->success()->send();
                } catch (DisplayException $e) {
                    Notification::make()->title('Replacement not prepared')->body($e->getMessage())->warning()->send();
                } catch (\Throwable) {
                    Notification::make()->title('Replacement not prepared')->body('Verify the saved Plex address and owner token.')->danger()->send();
                }
            });
    }

    public static function make(): Action
    {
        return Action::make('migratePlexServer')->label('Migrate Plex server')->icon('ri-server-line')
            ->visible(fn () => self::allowed() && PlexMigration::options() !== [])
            ->modalHeading('Migrate Plex server')
            ->modalDescription('Keep the same Paywarr server, products, subscriptions and payments. Match complete library selections by unique names. Missing, ambiguous or implicit all-library selections are left for review. Existing remote shares are not revoked; invitations are not emailed automatically.')
            ->modalWidth('3xl')
            ->schema([
                Select::make('target')->label('Saved Plex replacement')->options(fn () => PlexMigration::options())->required()->live()
                    ->afterStateUpdated(function (Set $set, $state): void {
                        try {
                            $set('preview_hash', PlexMigration::preview((string) $state)['hash']);
                        } catch (\Throwable) {
                            $set('preview_hash', '');
                        }
                    }),
                Hidden::make('preview_hash')->required(),
                Text::make(fn (Get $get) => self::description((string) $get('target'))),
                Toggle::make('products')->label('Migrate matching product libraries')->default(true),
                Toggle::make('customers')->label('Recover active subscriptions')->default(true),
                Toggle::make('overrides')->label('Map individual customer libraries when every name matches')->default(true)
                    ->helperText('Unmatched overrides and extra seats still need individual review. At most 50 subscriptions per interactive operation.'),
            ])
            ->modalSubmitActionLabel('Confirm migration')
            ->action(function (array $data): void {
                abort_unless(self::allowed(), 403);
                try {
                    $result = PlexMigration::apply((string) ($data['target'] ?? ''), (string) ($data['preview_hash'] ?? ''),
                        (bool) ($data['products'] ?? false), (bool) ($data['customers'] ?? false),
                        (bool) ($data['overrides'] ?? false), (string) Auth::user()?->email);
                    PaywarrInventory::forget();
                    Cache::forget('paywarr:admin:problems');
                    $body = $result['review'];
                    if ($result['remaining']) {
                        $body[] = $result['remaining'] . ' further subscriptions: use selected-customer recovery.';
                    }
                    $body[] = 'Verify invitations and Plex acceptance separately. Existing links can be resent.';
                    Notification::make()->title($result['products'] . ' product mappings ready, ' . $result['customers'] . ' subscriptions processed')
                        ->body(implode("\n", array_slice($body, 0, 25)))->persistent()
                        ->{($result['review'] || $result['remaining']) ? 'warning' : 'success'}()->send();
                } catch (DisplayException $e) {
                    Notification::make()->title('Migration not started')->body($e->getMessage())->warning()->send();
                } catch (\Throwable) {
                    Notification::make()->title('Migration interrupted')->body('Review saved progress and reopen the preview before retrying.')->danger()->send();
                }
            });
    }
}
