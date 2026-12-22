<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use App\Admin\Resources\ServerResource;
use App\Admin\Resources\ServerResource\Pages\CreateServer;
use App\Admin\Resources\ServerResource\Pages\EditServer;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Js;
use Paymenter\Extensions\Servers\Paywarr\PlexClient;
use Paymenter\Extensions\Servers\Paywarr\PlexReplacementPlan;
use Paymenter\Extensions\Servers\Paywarr\PlexServerCredential;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Throwable;

final class ConnectPlexServer extends Action
{
    private const SESSION = 'paywarr.plex.server-setup';

    public static function getDefaultName(): ?string
    {
        return 'connectPlexServer';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label('Sign in with Plex')
            ->icon('ri-login-box-line')
            ->modalHeading('Connect your Plex server')
            ->visible(fn (): bool => $this->authorizationContext() !== null)
            ->mountUsing(function (Schema $schema): void {
                $context = $this->authorizationContext();
                abort_unless($context !== null, 403);
                session()->forget(self::SESSION);
                try {
                    $pin = PlexClient::startPin(Paywarr::plexClientId());
                    session()->put(self::SESSION, ['pin' => $pin, 'at' => time(), 'context' => $context]);
                } catch (Throwable) {
                    Notification::make()->title('Could not start Plex sign-in')->body('Try again or enter your Plex address and token manually.')->danger()->send();
                    throw new Halt();
                }
                $schema->fill();
            })
            ->steps([
                Step::make('Sign in')->schema([
                    Text::make('Replacing a server? The existing Paywarr record is kept. After saving, open Migrate Plex server in Customers or Libraries per product. Review the proposed mappings and confirm once.'),
                    Text::make('Open Plex in a new tab and sign in with the account that owns your server. Return here once Plex approves the sign-in.'),
                    Actions::make([
                        Action::make('openPlex')->label('Open Plex sign-in')
                            ->url(fn () => session(self::SESSION . '.pin.url'), shouldOpenInNewTab: true),
                    ]),
                    Html::make(fn () => $this->approvalWatcher()),
                ])->afterValidation(fn () => $this->discoverServers()),
                Step::make('Choose server')->schema([
                    Select::make('server')->label('Plex connection')->required()
                        ->options(fn (): array => session(self::SESSION . '.servers', []))
                        ->helperText('These connections were tested from Paymenter.'),
                ]),
            ])
            ->modalSubmitActionLabel('Use this server')
            ->action(fn (array $data, Set $set, Get $get) => $this->applyConnection((string) ($data['server'] ?? ''), $set, $get));
    }

    /**
     * Asks plex.tv every few seconds, from the browser, whether the sign-in was approved, and then moves on by itself.
     * The browser only learns that it was; the next step reads the token on the server, as the Next button does.
     */
    private function approvalWatcher(): string
    {
        $pin = session(self::SESSION . '.pin');
        if (!is_array($pin) || !ctype_digit((string) ($pin['id'] ?? ''))) {
            return '';
        }
        $url = Js::from('https://plex.tv/api/v2/pins/' . $pin['id'] . '?code=' . rawurlencode((string) $pin['code']));
        $client = Js::from(Paywarr::plexClientId());

        return <<<HTML
            <p class="text-sm text-gray-500 dark:text-gray-400" role="status" x-data="{
                done: false,
                async check() {
                    if (this.done || document.hidden) return;
                    try {
                        const r = await fetch({$url}, { headers: { Accept: 'application/json', 'X-Plex-Client-Identifier': {$client} } });
                        if (!r.ok || !(await r.json()).authToken) return;
                    } catch (e) { return; }
                    this.done = true;
                    const wizard = this.\$el.closest('.fi-sc-wizard');
                    if (wizard) Alpine.\$data(wizard).requestNextStep();
                },
                init() { this.timer = setInterval(() => this.check(), 3000); this.end = setTimeout(() => clearInterval(this.timer), 15 * 60 * 1000); },
                destroy() { clearInterval(this.timer); clearTimeout(this.end); },
            }"><span x-show="!done">Waiting for Plex to approve the sign-in. This moves on by itself.</span><span x-show="done" x-cloak>Signed in. Looking for your servers…</span></p>
            HTML;
    }

    private function discoverServers(): void
    {
        $flow = $this->flow();
        try {
            $token = isset($flow['token'])
                ? Crypt::decryptString($flow['token'])
                : PlexClient::pinToken(Paywarr::plexClientId(), $flow['pin']['id'], $flow['pin']['code']);
            $servers = [];
            if ($token !== null) {
                foreach (PlexClient::serversOf(Paywarr::plexClientId(), $token) as $server) {
                    if ($server['ok']) {
                        $address = $server['uri'];
                        $servers[$address] = $server['name'] . ' · ' . ($server['local'] ? 'Local' : 'Remote') . ' · ' . $address
                            . ($server['ms'] !== null ? ' · ' . $server['ms'] . ' ms' : '');
                    }
                }
                $flow['token'] = Crypt::encryptString($token);
                $flow['servers'] = $servers;
                session()->put(self::SESSION, $flow);
            }
        } catch (Throwable) {
            Notification::make()->title('Could not load Plex servers')->body('Try again or use a manual connection.')->danger()->send();
            throw new Halt();
        }
        if ($token === null || !$servers) {
            Notification::make()->title($token === null ? 'Plex sign-in is waiting for approval' : 'Paymenter could not reach a Plex server from this account')
                ->body($token === null ? 'Approve the sign-in in the Plex tab, then continue here.' : 'Check the server’s network or use a manual connection.')->warning()->send();
            throw new Halt();
        }
    }

    private function applyConnection(string $address, Set $set, Get $get): void
    {
        $flow = $this->flow();
        if ($get('settings.connection_type') !== 'plex' || !isset($flow['servers'][$address], $flow['token'])) {
            Notification::make()->title('Choose a Plex connection from the list')->warning()->send();
            throw new Halt();
        }
        try {
            $token = Crypt::decryptString($flow['token']);
            $client = new PlexClient($address, $token, Paywarr::plexClientId());
            $info = $client->test();
            $libraries = $client->shareLibraries($info['machine']);
            if ($libraries === []) {
                throw new \RuntimeException('No Plex libraries could be verified.');
            }
            $credential = PlexServerCredential::seal($address, $token);
            $review = $this->replacementSummary($info['machine'], $libraries);
            $page = $this->getLivewire();
            if ($page instanceof EditServer) {
                $old = Paywarr::serverSettings($page->getRecord());
                PlexReplacementPlan::stage((int) $page->getRecord()->getKey(), (string) ($old['host'] ?? ''), $address, $info['machine'], $libraries);
            }
        } catch (Throwable) {
            Notification::make()->title('The Plex connection could not be verified')->body('Choose another address or use a manual connection.')->danger()->send();
            throw new Halt();
        }
        $set('settings.host', $address);
        $set('settings.api_key', $credential);
        if (blank($get('settings.public_url'))) {
            $set('settings.public_url', 'https://app.plex.tv/');
        }
        session()->forget(self::SESSION);
        Notification::make()->title('Plex connection ready')->body('Save the server to finish setup. ' . $review)->success()->send();
    }

    private function replacementSummary(string $machine, array $libraries): string
    {
        $page = $this->getLivewire();
        if (!$page instanceof EditServer) {
            return count($libraries) . ' libraries verified.';
        }
        $old = Paywarr::serverSettings($page->getRecord());
        $snapshot = PlexReplacementPlan::snapshot((string) ($old['host'] ?? ''));
        if (($snapshot['machine'] ?? null) === $machine) {
            return 'Same Plex machine; review the connection before saving.';
        }
        if (empty($snapshot['libraries'])) {
            return count($libraries) . ' new libraries verified. No old inventory is available; manually review product and customer library selections before re-inviting.';
        }
        $plan = PlexReplacementPlan::libraries($snapshot['libraries'], $libraries);

        return count($plan['matched']) . ' library name matches and ' . count($plan['review'])
            . ' unmatched or ambiguous. These are suggestions only; review Libraries per product and customer overrides before re-inviting.';
    }

    private function authorizationContext(): ?string
    {
        $page = $this->getLivewire();
        if ($page instanceof CreateServer && ServerResource::canCreate()) {
            return 'create:' . auth()->id();
        }
        if ($page instanceof EditServer && ServerResource::canEdit($page->getRecord())) {
            return 'edit:' . $page->getRecord()->getKey() . ':' . auth()->id();
        }

        return null;
    }

    private function flow(): array
    {
        $context = $this->authorizationContext();
        abort_unless($context !== null, 403);
        $flow = session(self::SESSION);
        if (!is_array($flow) || ($flow['context'] ?? null) !== $context || time() - $flow['at'] > 15 * 60) {
            session()->forget(self::SESSION);
            Notification::make()->title('Plex sign-in expired')->body('Close this window and start again.')->warning()->send();
            throw new Halt();
        }

        return $flow;
    }
}
