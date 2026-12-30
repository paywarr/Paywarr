<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Js;
use Paymenter\Extensions\Servers\Paywarr\Admin\PaywarrInventory;
use Paymenter\Extensions\Servers\Paywarr\PlexClient;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

/**
 * Optional audit of Plex shares and the subscriptions they belong to.
 * Subscription servers are configured through Paymenter's Servers resource.
 */
class PaywarrPlex extends Page implements HasTable
{
    use \Paymenter\Extensions\Servers\Paywarr\Admin\InPaywarrMenu;

    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-film-line';

    protected static ?string $navigationLabel = 'Plex share audit';

    protected static ?string $title = 'Plex share audit';

    protected static ?string $slug = 'paywarr-plex';

    private const PIN_MINUTES = 15;

    private const SYNC_CACHE = 'paywarr:plex:sync:2';

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.servers.update');
    }

    public static function shouldRegisterNavigation(): bool
    {
        $ext = new Paywarr([]);

        return filled($ext->config('plex_url')) || filled($ext->config('plex_token')) || $ext->plexConfigured();
    }

    private function ext(): Paywarr
    {
        return new Paywarr([]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            // While a sign-in waits, the section asks at once and every few seconds (plexCheck): in this tab, and in the
            // Plex window when plex.tv sends it back here. The button is for a phone that paused the tab.
            Section::make()->extraAttributes(fn () => session()->has('paywarr.plex.pin') ? ['wire:init' => 'plexCheck', 'wire:poll.3s' => 'plexCheck'] : [])->schema([
                Text::make(fn () => $this->summary()),
                Actions::make([
                    Action::make('checkNow')->label('I have approved it')->icon('ri-check-line')->color('warning')->action(fn () => $this->plexCheck(true)),
                    Action::make('cancelSignIn')->label('Cancel')->color('gray')->link()->action(function () {
                        session()->forget('paywarr.plex.pin');
                        $this->redirect(static::getUrl());
                    }),
                ])->visible(fn () => session()->has('paywarr.plex.pin')),
            ]),
            // On table pages Filament renders the header actions' dialogs inside the table.
            EmbeddedTable::make(),
        ]);
    }

    private function summary(): string
    {
        if (session()->has('paywarr.plex.pin')) {
            return 'Waiting for Plex… Approve Paywarr in the Plex window. On a phone: come back to this tab afterwards.';
        }
        $ext = $this->ext();
        if (!$ext->plexConfigured()) {
            return filled($ext->config('plex_token'))
                ? 'Plex sign-in is saved. Choose Find Plex and select a reachable server to load its shares.'
                : 'To review Plex shares here, sign in with Plex and select a server. Set up customer access separately under Servers.';
        }
        if ($names = $this->mediaServers()) {
            return __('Reads who has a share on :servers, with the connection under Servers. Nothing has to be entered here.', ['servers' => implode(', ', $names)]);
        }
        $info = Cache::get('paywarr:plex:info');

        return 'Plex: ' . $ext->config('plex_url') . ($info ? ' · ' . $info['name'] . ' (Plex ' . $info['version'] . ', owner ' . $info['owner'] . ')' : '')
            . '. Review Plex shares and their associated subscriptions.';
    }

    /** The media servers read here, by name; none when Plex is behind Wizarr. @return list<string> */
    private function mediaServers(): array
    {
        return array_column(array_filter($this->ext()->plexSources(), fn (array $source) => !$source['own']), 'name');
    }

    /** Signing in here is for a shop without a Plex media server, and for the reserve it may still have. */
    private function ownConnection(): bool
    {
        return $this->mediaServers() === [] || filled($this->ext()->config('plex_token'));
    }

    /* ---------- the table ---------- */

    public function table(Table $table): Table
    {
        return $table
            ->records(fn (?string $search, array $filters) => $this->rows($search, $filters))
            ->paginated(false)
            ->searchable()
            ->columns([
                TextColumn::make('username')->label('Plex user')->description(fn (array $record) => $record['email']),
                TextColumn::make('server')->label('Server')->visible(fn () => count($this->mediaServers()) > 1),
                TextColumn::make('state')->label('')->badge()
                    ->formatStateUsing(fn (string $state) => self::states()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'paying' => 'success', 'not_paying' => 'danger', 'no_subscription' => 'warning', default => 'gray'
                    }),
                TextColumn::make('owner')->label('Subscription')
                    ->state(fn (array $record) => $record['owner'] ? $record['owner']['customer'] . ' · ' . $record['owner']['product'] . ' #' . $record['owner']['service'] : '—')
                    ->description(fn (array $record) => $record['owner'] ? ucfirst((string) $record['owner']['status']) : null),
            ])
            ->filters([SelectFilter::make('state')->label('Show')->options(self::states())])
            ->recordActions([
                Action::make('unshare')->label('Remove the share')->icon('ri-user-unfollow-line')->color('danger')->requiresConfirmation()
                    ->visible(fn (array $record) => $record['share_id'] !== null && $record['state'] !== 'paying')
                    ->modalDescription(fn (array $record) => 'Removes ' . $record['username'] . '\'s share on Plex. They keep their Plex account; your server is gone from it.'
                        . ($record['owner'] ? ' Subscription #' . $record['owner']['service'] . ' is not changed.' : ''))
                    ->action(function (array $record) {
                        try {
                            $this->ext()->plexRemoveShare((string) $record['share_id'], $record['username']);
                            Notification::make()->title('Share removed')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title('Not removed')->body($e->getMessage())->danger()->send();
                        }
                        Cache::forget(self::SYNC_CACHE);
                        $this->resetTable();
                    }),
            ])
            ->emptyStateHeading(fn () => match (true) {
                !$this->ext()->plexConfigured() => 'Plex audit is not connected',
                $this->unread !== '' => __('Who has a share is unknown'),
                default => 'No matching Plex shares',
            })
            ->emptyStateDescription(fn () => $this->unread ?: ($this->ext()->plexConfigured() ? 'No Plex shares or subscriptions match this view.' : null));
    }

    /** @return array<string, string> */
    private static function states(): array
    {
        return ['not_paying' => 'Share, subscription not active', 'no_subscription' => 'Share without a subscription', 'not_shared' => 'Customer without a share', 'paying' => 'Paying'];
    }

    /** Why the shares could not be read in this request: an empty list is then unknown, not "nobody". */
    private string $unread = '';

    private function rows(?string $search, array $filters): array
    {
        if (!$this->ext()->plexConfigured()) {
            return [];
        }

        try {
            ['rows' => $rows, 'failed' => $failed] = Cache::remember(self::SYNC_CACHE, 60, fn () => $this->ext()->plexSync(PaywarrInventory::get()));
            $this->unread = (string) (reset($failed) ?: '');
            foreach ($failed as $name => $why) {
                Notification::make('plex-' . md5((string) $name))->title(__(':server could not be read', ['server' => $name]))->body($why)->warning()->send();
            }
        } catch (Throwable $e) {
            $this->unread = $e->getMessage();
            Notification::make()->title('Plex could not be read')->body($e->getMessage())->danger()->send();

            return [];
        }
        $state = $filters['state']['value'] ?? null;
        $out = [];
        foreach ($rows as $row) {
            if ($state && $row['state'] !== $state) {
                continue;
            }
            if ($search && !str_contains(mb_strtolower($row['username'] . ' ' . $row['email'] . ' ' . ($row['owner']['customer'] ?? '')), mb_strtolower($search))) {
                continue;
            }
            $out[$row['key']] = $row;
        }

        return $out;
    }

    /* ---------- signing in, finding and testing ---------- */

    protected function getHeaderActions(): array
    {
        $ext = $this->ext();
        return [
            Action::make('signIn')->label('Sign in with Plex')->icon('ri-login-box-line')->color(fn () => $ext->plexConfigured() ? 'gray' : 'warning')
                ->visible(fn () => $this->ownConnection())
                ->extraAttributes(['x-on:click' => "window.paywarrPlex = window.open('about:blank', 'paywarr-plex', 'width=600,height=720')"])
                ->action(function () {
                    try {
                        $pin = PlexClient::startPin(Paywarr::plexClientId(), back: static::getUrl());
                    } catch (Throwable $e) {
                        $this->js('window.paywarrPlex && window.paywarrPlex.close()');
                        Notification::make()->title('plex.tv could not be reached')->body($e->getMessage())->danger()->send();

                        return;
                    }
                    session()->put('paywarr.plex.pin', ['id' => $pin['id'], 'code' => $pin['code'], 'at' => time()]);
                    $this->js('if (window.paywarrPlex) { window.paywarrPlex.location = ' . Js::from($pin['url']) . ' } else { window.open(' . Js::from($pin['url']) . ') }');
                }),
            Action::make('find')->label('Find Plex')->icon('ri-search-line')->color(fn () => $ext->config('plex_token') && !$ext->config('plex_url') ? 'warning' : 'gray')
                ->visible(fn () => $this->ownConnection() && filled($ext->config('plex_token')))
                ->modalHeading('Your Plex servers')->modalSubmitActionLabel('Use this one')
                ->fillForm(['server' => null])
                ->schema(fn () => $this->findSchema())
                ->action(function (array $data) {
                    $uri = (string) ($data['server'] ?? '');
                    if (!in_array($uri, (array) session('paywarr.plex.found', []), true)) {
                        Notification::make()->title('Choose a server')->warning()->send();

                        return;
                    }
                    $this->useServer($uri, null);
                }),
            Action::make('manual')->label('Address and token')->icon('ri-edit-line')->color('gray')
                ->visible(fn () => $this->ownConnection())
                ->modalDescription('Instead of signing in: the address Paymenter reaches Plex on, and the owner\'s Plex token.')
                ->fillForm(fn () => ['url' => $ext->config('plex_url')])
                ->schema([
                    TextInput::make('url')->label('Address')->required()->maxLength(255)->regex('~^https?://[^\s/@]+(:\d+)?/?$~')->placeholder('http://192.168.1.10:32400'),
                    TextInput::make('token')->label('Plex token')->password()->revealable()->maxLength(200)->autocomplete('off')
                        ->helperText('Leave empty to keep the stored one.'),
                ])
                ->action(fn (array $data) => $this->useServer(rtrim((string) $data['url'], '/'), filled($data['token'] ?? null) ? (string) $data['token'] : null)),
            Action::make('test')->label('Test')->icon('ri-pulse-line')->color('gray')
                ->visible(fn () => $ext->plexConfigured())
                ->action(function () {
                    foreach ($this->ext()->plexSources() as $source) {
                        try {
                            $info = $this->ext()->plexTest($source['url'], $source['token']);
                            if ($source['own']) {
                                Cache::put('paywarr:plex:info', $info, 86400);
                            }
                            $owns = $this->ext()->plex($source['url'], $source['token'])->owns($info['machine']);
                            Notification::make()->title(__($owns ? ':server answers' : ':server answers, but its shares cannot be read', ['server' => $info['name']]))
                                ->body($owns ? 'Plex ' . $info['version'] . ' · ' . $info['owner'] : __('The token is not from the account that owns the server. Connect it again as its owner.'))->status($owns ? 'success' : 'warning')->send();
                        } catch (Throwable $e) {
                            Notification::make()->title(__(':server does not answer', ['server' => $source['name']]))->body($e->getMessage())->danger()->send();
                        }
                    }
                }),
            Action::make('sync')->label('Synchronise')->icon('ri-refresh-line')
                ->visible(fn () => $ext->plexConfigured())
                ->action(function () {
                    Cache::forget(self::SYNC_CACHE);
                    PaywarrInventory::forget();
                    $this->resetTable();
                    Notification::make()->title('Plex shares refreshed')->success()->send();
                }),
        ];
    }

    /** The account's direct connections and their reachability from Paymenter. */
    private function findSchema(): array
    {
        $token = (string) $this->ext()->config('plex_token');
        try {
            $found = Cache::remember('paywarr:plex:servers:' . hash('sha256', $token), 30, fn () => PlexClient::serversOf(Paywarr::plexClientId(), $token));
            $reachable = array_column(array_filter($found, fn ($s) => $s['ok']), 'uri');
            $help = $found === [] ? 'Plex did not list a direct connection for a server owned by this account.'
                : ($reachable ? 'Choose an address Paymenter can reach.' : 'Paymenter could not reach these addresses. Check the network or use Address and token.');
        } catch (Throwable $e) {
            $found = $reachable = [];
            $help = $e->getMessage();
        }
        session()->put('paywarr.plex.found', $reachable);

        return [Select::make('server')->label('Found')->required()->helperText($help)
            ->options(collect($found)->mapWithKeys(fn ($s) => [$s['uri'] => implode(' · ', array_filter([$s['name'], $s['uri'], $s['version'] !== '' ? 'Plex ' . $s['version'] : null,
                $s['local'] ? 'local' : null, $s['ok'] ? ($s['ms'] !== null ? $s['ms'] . ' ms' : null) : 'not reachable from Paymenter']))])->all())
            ->disableOptionWhen(fn (string $value) => !in_array($value, $reachable, true))];
    }

    /** Saves the address (and a typed token) after testing it. */
    private function useServer(string $uri, ?string $token): void
    {
        $ext = $this->ext();
        try {
            $info = $ext->plexTest($uri, $token ?? (string) $ext->config('plex_token'));
        } catch (Throwable $e) {
            Notification::make()->title('Not saved: Plex does not answer')->body($e->getMessage())->danger()->send();

            return;
        }
        Paywarr::updateGlobalSettings(['plex_url' => $uri, 'plex_token' => $token]);
        Cache::put('paywarr:plex:info', $info, 86400);
        Cache::forget(self::SYNC_CACHE);
        session()->forget('paywarr.plex.found');
        Notification::make()->title('Plex saved')->body($info['name'] . ' · Plex ' . $info['version'])->success()->send();
        $this->redirect(static::getUrl());
    }

    /** While a sign-in waits: asks plex.tv every few seconds; the token goes straight to the settings (encrypted). */
    public function plexCheck(bool $asked = false): void
    {
        $pin = session('paywarr.plex.pin');
        if (!is_array($pin)) {
            return;
        }
        if (time() - (int) ($pin['at'] ?? 0) > self::PIN_MINUTES * 60) {
            session()->forget('paywarr.plex.pin');
            Notification::make()->title('The Plex sign-in timed out. Please try again.')->warning()->send();
            $this->redirect(static::getUrl());

            return;
        }
        try {
            $token = PlexClient::pinToken(Paywarr::plexClientId(), (string) $pin['id'], (string) $pin['code']);
        } catch (Throwable $e) {
            if ($asked) {
                Notification::make()->title('plex.tv could not be asked')->body($e->getMessage())->warning()->send();
            }

            return; // plex.tv busy: the next check tries again
        }
        if ($token === null) {
            if ($asked) {
                Notification::make()->title('Not approved yet')->body('Approve Paywarr in the Plex window, then press the button again.')->warning()->send();
            }

            return;
        }
        session()->forget('paywarr.plex.pin');
        Paywarr::updateGlobalSettings(['plex_token' => $token]);
        Cache::forget(self::SYNC_CACHE);
        // Here in the Plex window (plex.tv sent it back): show it in the page that opened it, and close.
        $this->js('window.paywarrPlex && window.paywarrPlex.close(); if (window.opener && !window.opener.closed && window.opener.location.host === location.host) { window.opener.location.reload(); window.close(); }');
        Notification::make()->title('Signed in with Plex')->body($this->ext()->config('plex_url') ? 'The new token is used.' : 'Now press "Find Plex" and choose your server.')->success()->send();
        $this->redirect(static::getUrl());
    }
}
