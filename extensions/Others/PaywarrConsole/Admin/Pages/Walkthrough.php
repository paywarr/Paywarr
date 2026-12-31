<?php

namespace Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages;

use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Locked;
use Paymenter\Extensions\Others\PaywarrConsole\Drafts;
use Paymenter\Extensions\Others\PaywarrConsole\MailServer;
use Paymenter\Extensions\Others\PaywarrConsole\Steps;
use Paymenter\Extensions\Servers\Paywarr\Admin\Pages\PaywarrSettings;
use Paymenter\Extensions\Servers\Paywarr\Connections;

/**
 * A group of settings asked for step by step. It is the settings page with another face: the same fields, rights and saving,
 * so nothing is kept here that is not kept there.
 *
 * @property-read Schema $walk
 */
class Walkthrough extends Setup
{
    use Drafts;
    use Steps;

    protected static ?string $slug = 'start/{guide}';

    protected string $view = 'paywarr-console::walkthrough';

    /** guide => [title, about, icon, last button, Paymenter's settings, Paywarr's] */
    public const GUIDES = [
        'shop' => ['The basics of the shop', 'Name, language and currency. All of it can be changed later.', 'ri-store-2-line', 'Save',
            ['company_name', 'app_url', 'app_language', 'default_currency', 'timezone'], []],
        'mail' => ['Mail', 'So invoices, invitations and answers arrive.', 'ri-mail-line', 'Turn mail on',
            ['mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_from_name', 'mail_from_address'], ['welcome_mail', 'remind_link', 'remind_renewal', 'news_mail']],
    ];

    #[Locked]
    public string $guide = '';

    /** Asked for on the way and not saved. @var array<string, mixed> */
    public array $extra = [];

    #[Locked]
    public ?array $answer = null;

    /** What became of the test mail. */
    #[Locked]
    public ?array $sent = null;

    /** Go on although the server does not answer. */
    public bool $anyway = false;

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function canAccess(): bool
    {
        return self::mayChange('data');
    }

    public function mount(string $guide = ''): void
    {
        abort_unless(isset(self::GUIDES[$guide]), 404);
        $this->guide = $guide;
        $this->load();
        if ($guide === 'mail') {
            $this->data['mail_disable'] = false; // The last button turns it on.
            $this->data['mail_from_name'] = filled($this->data['mail_from_name'] ?? null) ? $this->data['mail_from_name'] : config('settings.company_name');
            $host = (string) ($this->data['mail_host'] ?? '');
            $this->extra = ['provider' => $host === '' ? null : (array_flip(array_map(fn (array $one) => $one[2], MailServer::PROVIDERS))[$host] ?? 'other'),
                'to' => auth()->user()?->email];
        }
        if ($guide === 'shop' && $this->data['app_url'] === 'http://localhost') {
            $this->data['app_url'] = request()->getSchemeAndHttpHost(); // Nobody has said; it is checked before it is saved.
        }
        if ($draft = static::drafts($this->draftOf())[0] ?? null) {
            $this->takeUpDraft($draft['id']);
            foreach (['ours', 'extra'] as $part) {
                $this->$part = array_replace($this->$part, (array) ($this->data["draft_$part"] ?? []));
                unset($this->data["draft_$part"]);
            }
        }
    }

    /** The browser's time zone, while nobody has chosen one. */
    public function zone(string $zone): void
    {
        if ($this->guide === 'shop' && ($this->data['timezone'] ?? '') === 'UTC' && in_array($zone, \DateTimeZone::listIdentifiers(), true)) {
            $this->data['timezone'] = $zone;
        }
    }

    public function walk(Schema $schema): Schema
    {
        return $schema->columns(1)->components($this->guide === '' ? [] : [$this->wizard($this->guide === 'mail' ? $this->mail() : $this->shop(), self::GUIDES[$this->guide][3], 'save')]);
    }

    private function shop(): array
    {
        return [
            'Name and address' => ['ri-store-2-line', 'The first thing customers see', 1, [$this->part('data', ['company_name', 'app_url'])]],
            'Language and currency' => ['ri-global-line', 'Used until a customer chooses another', 1, [$this->part('data', ['app_language', 'default_currency', 'timezone'])]],
        ];
    }

    private function mail(): array
    {
        /** @var view-string $answer Registered in PaywarrConsole::boot(), which static analysis does not run. */
        $answer = 'paywarr-console::parts.answer';
        /** @var view-string $sent */
        $sent = 'paywarr-console::parts.sent';

        return [
            'Provider' => ['ri-server-line', 'It fills in the server for you', 1, [
                Radio::make('extra.provider')->label(__('Who sends your mail?'))->options(array_map(fn (array $one) => __($one[0]), MailServer::PROVIDERS))
                    ->descriptions(array_map(fn (array $one) => __($one[1]), MailServer::PROVIDERS))->required()->live()
                    ->afterStateUpdated(function (?string $state): void {
                        [, , $host, $port] = MailServer::PROVIDERS[$state] ?? ['', '', '', ''];
                        if ($host !== '') {
                            [$this->data['mail_host'], $this->data['mail_port']] = [$host, $port];
                        }
                        $this->answer = null;
                    }),
            ]],
            'Sign-in' => ['ri-key-2-line', 'Your provider has it under SMTP', 1, [$this->part('data', ['mail_host', 'mail_port', 'mail_username', 'mail_password']), View::make($answer)], function (): void {
                $this->mustAnswer();
                $this->sender();
            }],
            'Sender' => ['ri-at-line', 'Who the mail is from', 1, [$this->part('data', ['mail_from_name', 'mail_from_address']),
                TextInput::make('extra.to')->label(__('Send a test to'))->email(), View::make($sent)]],
            'Mail to customers' => ['ri-mail-send-line', 'The ones used the most', 1, [$this->part('ours', self::GUIDES['mail'][5])]],
        ];
    }

    /** The settings page's own fields, where they always are. */
    private function part(string $form, array $names): Group
    {
        $settings = $form === 'data' ? self::theirs() : PaywarrSettings::ruleFields();
        $inputs = [];
        foreach ($names as $name) {
            if (isset($settings[$name])) {
                // Paymenter's test mail uses what is saved, not what is typed here.
                $inputs[] = $this->input($form, $name, array_diff_key($settings[$name], ['action' => 0]));
            }
        }

        return Group::make($inputs)->statePath($form);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Form::make([EmbeddedSchema::make('walk')])->id('walk')->livewireSubmitHandler('save')]);
    }

    protected function answered(): Schema
    {
        return $this->walk;
    }

    public function ask(): void
    {
        abort_unless(self::canAccess() && $this->guide === 'mail', 403);
        $this->anyway = false;
        $this->answer = ($values = $this->typed()) === null ? ['ok' => false, 'text' => Connections::NEW_ADDRESS] : MailServer::signIn($values);
    }

    public function sendTest(): void
    {
        abort_unless(self::canAccess() && $this->guide === 'mail', 403);
        $to = (string) ($this->extra['to'] ?? '');
        $this->sent = match (true) {
            !filter_var($to, FILTER_VALIDATE_EMAIL) || !filter_var((string) ($this->data['mail_from_address'] ?? ''), FILTER_VALIDATE_EMAIL) => ['ok' => false, 'text' => 'Fill in the sender\'s address and who the test goes to.'],
            ($values = $this->typed()) === null => ['ok' => false, 'text' => Connections::NEW_ADDRESS],
            default => MailServer::send($values, $to),
        };
    }

    /** What is typed, with the saved password if none is. That one goes only to the server it was saved for. */
    private function typed(): ?array
    {
        $values = array_intersect_key($this->data ?? [], array_flip(self::GUIDES['mail'][4]));
        if (blank($values['mail_host'] ?? null)) {
            return null;
        }
        if (blank($values['mail_password'] ?? null)) {
            if ($this->isSaved('mail_password') && mb_strtolower(trim((string) $values['mail_host'])) !== mb_strtolower((string) config('settings.mail_host'))) {
                return null;
            }
            $values['mail_password'] = config('settings.mail_password');
        }

        return $values;
    }

    private function mustAnswer(): void
    {
        if ($this->anyway) {
            return;
        }
        $this->ask();
        if (!$this->answer['ok']) {
            throw new Halt();
        }
    }

    /** Most accounts send as the address they sign in with. */
    private function sender(): void
    {
        if (blank($this->data['mail_from_address'] ?? null) && filter_var($user = (string) ($this->data['mail_username'] ?? ''), FILTER_VALIDATE_EMAIL)) {
            $this->data['mail_from_address'] = $user;
        }
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);
        $this->walk->getState(); // Every step's own rules, also one that was jumped over.
        parent::save();
        if ($this->getErrorBag()->isEmpty()) {
            $this->dropDraft((string) $this->draft);
            $this->redirect(Start::getUrl(), navigate: true);
        }
    }

    public function startOver(): void
    {
        $this->dropDraft((string) $this->draft);
        $this->redirect(static::getUrl(['guide' => $this->guide]), navigate: true);
    }

    protected function draftOf(): string
    {
        return "guide:$this->guide";
    }

    protected function mayKeep(): bool
    {
        return self::canAccess();
    }

    protected function draftWhere(): string
    {
        return 'Only you can see it. Keys and passwords are not kept.';
    }

    /** Only what this guide asks for, and no password. */
    protected function withoutSecrets(array $data): array
    {
        [, , , , $theirs, $ours] = self::GUIDES[$this->guide];
        $plain = array_filter(array_intersect_key(self::theirs(), array_flip($theirs)), fn (array $setting) => !self::isSecret($setting));

        return array_intersect_key($data, $plain) + ['draft_ours' => array_intersect_key($this->ours, array_flip($ours)), 'draft_extra' => array_intersect_key($this->extra, ['provider' => 0, 'to' => 0])];
    }

    public function getTitle(): string|Htmlable
    {
        return __(self::GUIDES[$this->guide][0] ?? 'Getting started');
    }
}
