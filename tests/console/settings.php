<?php

// All settings: every one is found, each group is saved without touching the rest, and each form only by who may.
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Setup;
use Paymenter\Extensions\Others\PaywarrConsole\SettingGroups;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

ini_set('memory_limit', '512M'); // Thirty pages in one process; a shop opens one at a time.
$check = function (bool $right, string $what): void {
    if (!$right) {
        throw new RuntimeException($what);
    }
};
// The image has no PHPUnit, so what Livewire checks itself cannot be used here.
$fine = function ($page, string $what) use ($check) {
    $check($page->errors()->isEmpty(), "$what: " . $page->errors()->toJson());

    return $page;
};
DB::beginTransaction();
try {
    $person = function (?array $permissions): User {
        $role = Role::forceCreate(['name' => 'settings-' . bin2hex(random_bytes(4)), 'permissions' => $permissions]);

        return User::forceCreate(['first_name' => 'Settings', 'last_name' => 'Test', 'email' => $role->name . '@example.com', 'password' => 'x', 'role_id' => $role->id]);
    };
    // What is stored, by row: a changed "updated_at" alone is no change.
    $rows = fn () => DB::table('settings')->orderBy('id')->get()->mapWithKeys(fn ($row) => ["$row->settingable_type:$row->settingable_id:$row->key" => $row->value])->all()
        + array_combine(array_map(fn (string $key) => "paywarr::$key", array_keys($ours = Paywarr::globalSettings() ?? [])), array_map(fn ($one) => is_scalar($one) ? $one : json_encode($one), $ours));
    $differs = fn (array $before, array $after) => array_values(array_unique(array_map(fn (string $key) => substr($key, strrpos($key, ':') + 1),
        array_keys(array_diff_assoc(array_map('strval', $after), array_map('strval', $before)) + array_diff_key($before, $after)))));

    auth()->login($person(['*']));
    $index = Setup::index();
    $names = array_map(fn (array $one) => substr($one['id'], strpos($one['id'], '.') + 1), $index);
    // Paymenter's own Discord sign-in is left out while it is off (Discord is under Integrations), and shown while it is on.
    $older = ['oauth_discord', 'oauth_discord_client_id', 'oauth_discord_client_secret'];
    $check(array_intersect($older, $names) === [], 'Discord has two places');
    config(['settings.oauth_discord' => true]);
    $check(count(array_filter(Setup::index(), fn (array $one) => in_array(substr($one['id'], 5), $older, true) && $one['group'] === 'discord')) === 3, 'the older Discord sign-in cannot be turned off');
    config(['settings.oauth_discord' => false]);
    $paymenter = array_diff(array_column(array_merge(...array_values(App\Classes\Settings::settings())), 'name'), $older);
    $check(array_diff($paymenter, $names) === [], 'settings of Paymenter are missing: ' . implode(', ', array_diff($paymenter, $names)));
    $rules = array_diff(array_merge(...array_values(array_diff_key(Paywarr::SETTING_TABS, ['Connections' => 0]))), Paywarr::secretKeys());
    $gone = array_diff($rules, $names, ...array_column(Paymenter\Extensions\Servers\Paywarr\Connections::types(), 'keys'));
    $check($gone === [], 'rules of Paywarr are missing: ' . implode(', ', $gone));
    $check(array_intersect(Paywarr::secretKeys(), $names) === [], 'a connection\'s secret is among the settings');
    $check(array_filter(array_diff($names, array_filter($names, fn ($n) => str_starts_with($n, 'theme_'))), fn ($n) => !isset(SettingGroups::ALL[SettingGroups::of($n)][3][$n])) === [], 'a setting has no name of its own');

    Setting::updateOrCreate(['key' => 'mail_password', 'settingable_type' => null], ['value' => 'hunter2-saved', 'encrypted' => true, 'type' => 'string']);
    Setting::updateOrCreate(['key' => 'mail_disable', 'settingable_type' => null], ['value' => true, 'type' => 'boolean']);
    App\Providers\SettingsProvider::flushCache();
    App\Providers\SettingsProvider::getSettings();

    // Nothing changed: nothing is written. The saved password never reaches the page.
    $before = $rows();
    $page = Livewire::test(Setup::class);
    $check(!str_contains($page->html(), 'hunter2-saved') && !str_contains(json_encode($page->snapshot), 'hunter2-saved'), 'a saved password is in the page');
    $fine($page->call('save'), 'refused');
    $check($rows() === $before, 'saving nothing wrote ' . implode(', ', $differs($before, $rows())));

    // One setting from each group, one at a time; only that one is stored.
    $new = ['data.company_name' => 'Another shop', 'data.bill_to_text' => 'VAT 123', 'data.mail_from_name' => 'The shop', 'data.cronjob_invoice' => 9, 'data.cronjob_order_cancel' => 8, 'data.ticket_client_closing_disabled' => true,
        'data.registration_disabled' => true, 'data.pagination' => 33, 'data.cronjob_delete_email_logs' => 77, 'ours.pause_max_days' => 17, 'ours.friend_pass' => true, 'ours.welcome_text' => 'Hello there',
        'ours.discord_grace_hours' => '36', 'ours.cleanup_disable_days' => 45, 'ours.remind_trial' => !(Paywarr::globalSettings()['remind_trial'] ?? false), 'data.mail_password' => 'a-new-one'];
    foreach ($new as $id => $value) {
        [$form, $name] = explode('.', $id);
        $before = $rows();
        $fine(Livewire::test(Setup::class)->set($id, $value)->call('save'), 'refused');
        $changed = $differs($before, $rows());
        $check($changed === [$name], "$id wrote " . (implode(', ', $changed) ?: 'nothing'));
        $form === 'ours' && $check(Paywarr::globalSettings()[$name] == $value, "$id is not kept");
    }

    // A shop that has the older Discord sign-in on turns it off here, and then it is gone from the page.
    Setting::updateOrCreate(['key' => 'oauth_discord', 'settingable_type' => null], ['value' => true, 'type' => 'boolean']);
    App\Providers\SettingsProvider::flushCache();
    App\Providers\SettingsProvider::getSettings();
    $page = Livewire::test(Setup::class);
    $check(str_contains($page->html(), 'data-c-field="data.oauth_discord"'), 'the older Discord sign-in is on and not shown');
    $fine($page->set('data.oauth_discord', false)->call('save'), 'refused');
    App\Providers\SettingsProvider::flushCache();
    App\Providers\SettingsProvider::getSettings();
    $check(!config('settings.oauth_discord') && !str_contains(Livewire::test(Setup::class)->html(), 'data-c-field="data.oauth_discord"'), 'the older Discord sign-in is not off');

    // What was empty before stops nobody, but a key that the new choice needs is asked for.
    $page = Livewire::test(Setup::class)->set('data.captcha', 'turnstile')->call('save');
    $check($page->errors()->has('data.captcha_site_key') && $page->errors()->has('data.captcha_secret'), 'robot protection is on without its keys');

    // Two people at once: the second does not put the first one's change back.
    $first = Livewire::test(Setup::class);
    $second = Livewire::test(Setup::class);
    $fine($first->set('data.company_name', 'From the first')->set('ours.pause_per_year', 3)->call('save'), 'refused');
    $fine($second->set('data.mail_from_name', 'From the second')->set('ours.pause_max_days', 11)->call('save'), 'refused');
    $value = fn (string $key) => Setting::whereNull('settingable_type')->where('key', $key)->value('value');
    $check($value('company_name') === 'From the first' && $value('mail_from_name') === 'From the second', 'one person undid the other\'s change');
    $check([(int) Paywarr::globalSettings()['pause_per_year'], (int) Paywarr::globalSettings()['pause_max_days']] === [3, 11], 'one person undid the other\'s rule');

    // One form is refused: the other is saved, and the page says which field.
    $page = Livewire::test(Setup::class)->set('data.app_url', 'no address')->set('ours.pause_max_days', 12)->call('save');
    $check($page->errors()->has('data.app_url') && $page->get('group') === 'shop' && str_contains(json_encode($page->effects), 'c-setting'), 'the refused field is not shown');
    $check((int) Paywarr::globalSettings()['pause_max_days'] === 12 && $value('app_url') !== 'no address', 'a refused form took the other with it');
    $fine($page->call('undo'), 'refused');
    $check($page->get('data.app_url') !== 'no address', 'undo keeps what was typed');

    // The mark of what was loaded is not the browser's to change.
    try {
        Livewire::test(Setup::class)->set('loaded', []);
        $check(false, 'the browser changed what was loaded');
    } catch (\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException) {
    }

    // Who may only look at Paymenter's settings, and who may only change Paywarr's.
    auth()->login($person(['admin.settings.view']));
    $before = $rows();
    $look = Livewire::test(Setup::class);
    $check(!str_contains($look->html(), 'data-c-field="ours.'), 'Paywarr\'s settings are shown without the permission');
    $look->set('data.company_name', 'Not allowed')->call('save');
    $check($rows() === $before, 'who may only look has saved');

    auth()->login($person(['admin.servers.update']));
    $ours = Livewire::test(Setup::class);
    $check(!str_contains($ours->html(), 'data-c-field="data.'), 'Paymenter\'s settings are shown without the permission');
    $fine($ours->set('ours.pause_max_days', 13)->set('data.company_name', 'Not allowed')->call('save'), 'refused');
    $check((int) Paywarr::globalSettings()['pause_max_days'] === 13 && $value('company_name') === 'From the first', 'the wrong form was saved');

    auth()->login($person(['admin.tickets.view']));
    $check(!Setup::canAccess(), 'the ticket desk opens the settings');
} finally {
    DB::rollBack();
    App\Providers\SettingsProvider::flushCache();
}
echo 'only-what-was-changed';
