<?php

// Getting started and its guides: a new shop is set up from nothing, a wrong answer stops, a guide that was left is taken up again
// without its password, and nothing outside a guide is written. The mail server is a stub in a process of its own.
use App\Models\Product;
use App\Models\Role;
use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use App\Providers\SettingsProvider;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Connection;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Start;
use Paymenter\Extensions\Others\PaywarrConsole\Admin\Pages\Walkthrough;
use Paymenter\Extensions\Others\PaywarrConsole\FirstStart;
use Paymenter\Extensions\Others\PaywarrConsole\Guided\CreateServer;
use Paymenter\Extensions\Servers\Paywarr\Admin\MailServer;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

ini_set('memory_limit', '512M');
$check = function (bool $right, string $what): void {
    if (!$right) {
        throw new RuntimeException($what);
    }
};
$stub = tempnam(sys_get_temp_dir(), 'smtp');
file_put_contents($stub, <<<'PHP'
<?php
$server = stream_socket_server('tcp://127.0.0.1:0');
echo stream_socket_get_name($server, false), "\n";
while ($c = @stream_socket_accept($server, 60)) {
    fwrite($c, "220 stub\r\n");
    while (($line = fgets($c)) !== false) {
        $say = fn (string $words) => fwrite($c, "$words\r\n");
        if (stripos($line, 'EHLO') === 0) { $say("250-stub\r\n250 AUTH PLAIN"); }
        elseif (stripos($line, 'AUTH PLAIN') === 0) { $say(str_ends_with((string) base64_decode(substr(trim($line), 11)), "\0right") ? '235 ok' : '535 wrong for secret-user'); }
        elseif (stripos($line, 'DATA') === 0) { $say('354 go'); while (($l = fgets($c)) !== false && rtrim($l) !== '.'); $say('250 taken'); }
        elseif (stripos($line, 'QUIT') === 0) { $say('221 bye'); break; }
        else { $say('250 ok'); }
    }
    fclose($c);
}
PHP);
$process = proc_open(['php', $stub], [1 => ['pipe', 'w']], $pipes);
[$host, $port] = explode(':', trim((string) fgets($pipes[1])));

DB::beginTransaction();
try {
    $person = function (array $permissions): User {
        $role = Role::forceCreate(['name' => 'guides-' . bin2hex(random_bytes(4)), 'permissions' => $permissions]);

        return User::forceCreate(['first_name' => 'Guide', 'last_name' => 'Test', 'email' => $role->name . '@example.com', 'password' => 'x', 'role_id' => $role->id]);
    };
    $fresh = function (): void {
        SettingsProvider::flushCache();
        SettingsProvider::getSettings();
        request()->attributes->remove('paywarr.console.start');
    };
    $rows = fn () => DB::table('settings')->orderBy('id')->get()->mapWithKeys(fn ($row) => ["$row->settingable_type:$row->settingable_id:$row->key" => $row->value])->all();
    $item = fn (string $id) => array_column(FirstStart::items(), null, 'id')[$id] ?? null;

    // A shop nobody has touched.
    auth()->login($person(['*']));
    App\Models\Service::query()->delete();
    Product::query()->update(['hidden' => true]);
    Server::where('extension', 'Paywarr')->update(['extension' => 'Gone']);
    App\Models\Gateway::query()->delete();
    foreach (['company_name' => 'Paymenter', 'mail_disable' => true, 'mail_host' => '', 'mail_password' => ''] as $key => $value) {
        Setting::updateOrCreate(['key' => $key, 'settingable_type' => null], ['value' => $value, 'type' => is_bool($value) ? 'boolean' : 'string', 'encrypted' => $key === 'mail_password']);
    }
    $fresh();
    $check(array_column(FirstStart::items(), 'id') === ['shop', 'media', 'product', 'payment', 'mail', 'discord'], 'the order: ' . implode(', ', array_column(FirstStart::items(), 'id')));
    $check(array_filter(array_diff_key(array_column(FirstStart::items(), 'done', 'id'), ['discord' => 0])) === [], 'an empty shop has something ready');
    $check(FirstStart::open(), 'an empty shop is not asked to start');
    $check(str_contains(Livewire::test(Start::class)->html(), 'data-c-start="payment"'), 'the page does not name payment');

    // The basics.
    $before = $rows();
    $shop = Livewire::test(Walkthrough::class, ['guide' => 'shop']);
    $check($rows() === $before, 'opening a guide wrote something');
    $shop->set('data.company_name', 'A new shop')->set('data.app_url', 'https://shop.example.com')->call('save');
    $check($shop->errors()->isEmpty(), 'the basics are refused: ' . $shop->errors()->toJson());
    $wrote = array_map(fn ($key) => substr($key, strrpos($key, ':') + 1), array_keys(array_diff_assoc($rows(), $before)));
    $check(array_diff($wrote, ['company_name', 'app_url']) === [], 'the basics wrote ' . implode(', ', $wrote));
    $fresh();
    $check($item('shop')['done'], 'the basics are not ready');

    // Mail: a wrong password stops, in words that repeat nothing; another server never gets the saved one.
    $mail = Livewire::test(Walkthrough::class, ['guide' => 'mail']);
    $mail->set('extra.provider', 'gmail');
    $check($mail->get('data.mail_host') === 'smtp.gmail.com', 'the provider does not fill in the server');
    $mail->set('data.mail_host', $host)->set('data.mail_port', $port)->set('data.mail_username', 'secret-user')->set('data.mail_password', 'wrong')->call('ask');
    $check($mail->get('answer')['ok'] === false && !str_contains($mail->get('answer')['text'], 'secret-user') && str_contains($mail->get('answer')['text'], 'app password'), 'a wrong password: ' . json_encode($mail->get('answer')));
    $check(MailServer::signIn(['mail_host' => '127.0.0.1', 'mail_port' => '1', 'mail_username' => 'a', 'mail_password' => 'b'])['text'] === 'The mail server cannot be reached. Check its name and the port.', 'a server that is away');
    $check(Setting::where('key', 'mail_host')->whereNull('settingable_type')->value('value') !== $host, 'a test saved the server');

    // Left half way: the answers come back, the password does not, and is nowhere in what is kept.
    $mail->set('data.mail_password', 'right')->call('keepDraft');
    $kept = DB::table('properties')->where('key', 'like', 'draft:%')->pluck('value')->implode(' ');
    $check(str_contains($kept, 'secret-user') && !str_contains($kept, '"right"') && !str_contains($kept, 'mail_password'), 'the draft: ' . $kept);
    $fresh();
    $check($item('mail')['begun'] && !$item('mail')['done'], 'the draft is not shown');
    $mail = Livewire::test(Walkthrough::class, ['guide' => 'mail']);
    $check($mail->get('data.mail_host') === $host && blank($mail->get('data.mail_password')) && $mail->get('extra.provider') === 'gmail', 'the draft was not taken up');
    $mail->set('data.mail_password', 'right')->call('ask');
    $check($mail->get('answer')['ok'] === true, 'the right password: ' . json_encode($mail->get('answer')));
    $mail->set('data.mail_from_name', 'A new shop')->set('data.mail_from_address', 'shop@example.com')->set('extra.to', 'me@example.com')->call('sendTest');
    $check($mail->get('sent')['ok'] === true, 'the test mail: ' . json_encode($mail->get('sent')));
    $before = Paywarr::globalSettings();
    $mail->set('ours.remind_renewal', !$mail->get('ours.remind_renewal'))->call('save');
    $check($mail->errors()->isEmpty(), 'mail is refused: ' . $mail->errors()->toJson());
    $after = Paywarr::globalSettings();
    $check(array_keys(array_diff_assoc(array_map('json_encode', $after), array_map('json_encode', $before))) === ['remind_renewal'], 'mail wrote other rules');
    $fresh();
    $check($item('mail')['done'] && !$item('mail')['begun'], 'mail is not ready');
    $mail = Livewire::test(Walkthrough::class, ['guide' => 'mail']);
    $check(!str_contains(json_encode($mail->snapshot), '"right"'), 'the saved password is in the page');
    $mail->call('ask');
    $check($mail->get('answer')['ok'] === true, 'the saved password is not used');
    $mail->set('data.mail_host', 'localhost')->call('ask');
    $check($mail->get('answer')['ok'] === false && str_contains($mail->get('answer')['text'], 'address is new'), 'the saved password goes to another server: ' . json_encode($mail->get('answer')));

    // A media server and a connection that were left: no key is kept.
    $server = Livewire::withQueryParams(['connection_type' => 'jellyfin'])->test(CreateServer::class);
    $server->set('data.settings.host', 'http://jellyfin:8096')->set('data.settings.api_key', 'server-key')->call('keepDraft');
    $connection = Livewire::withQueryParams(['new' => 1])->test(Connection::class, ['connection' => 'sonarr']);
    $connection->set('data.values.sonarr_url', 'http://sonarr:8989')->set('data.values.sonarr_api_key', 'sonarr-key')->call('keepDraft');
    $kept = DB::table('properties')->where('key', 'like', 'draft:%')->pluck('value')->implode(' ');
    $check(str_contains($kept, 'jellyfin:8096') && str_contains($kept, 'sonarr:8989'), 'a draft was not kept: ' . $kept);
    $check(!str_contains($kept, 'server-key') && !str_contains($kept, 'sonarr-key'), 'a key is in a draft');
    $check(Livewire::withQueryParams(['new' => 1])->test(Connection::class, ['connection' => 'sonarr'])->get('data.values.sonarr_url') === 'http://sonarr:8989', 'the connection was not taken up');

    // Each step only for who may set it up.
    auth()->login($person(['admin.products.create', 'admin.products.viewAny']));
    $fresh();
    $check(array_column(FirstStart::items(), 'id') === ['product'], 'somebody with products sees ' . implode(', ', array_column(FirstStart::items(), 'id')));
    $check(!Walkthrough::canAccess(), 'the settings guides are open without the right');
    auth()->login($person(['admin.settings.view']));
    $fresh();
    $check(!Walkthrough::canAccess(), 'somebody who may only see settings may use a guide');
} finally {
    DB::rollBack();
    SettingsProvider::flushCache();
    proc_terminate($process);
    unlink($stub);
}
echo 'from-nothing-to-ready';
