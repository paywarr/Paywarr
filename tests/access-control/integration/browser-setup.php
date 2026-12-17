<?php

declare(strict_types=1);

use App\Models\Server;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Paymenter\Extensions\Servers\Wizarr\AccessControl\AdmissionActions;

// The HTTP fixture deliberately exercises Paymenter's default theme. The
// Chromium fixture also verifies the Paywarr theme's private navigation.
Setting::updateOrCreate(['key' => 'theme', 'settingable_type' => null], ['value' => 'paywarr']);
Cache::forget('settings');
Server::firstOrCreate(['extension' => 'Wizarr'], ['name' => 'Access preview', 'type' => 'server', 'enabled' => true]);
$admin = User::where('email', 'admin@example.com')->firstOrFail();
Auth::setUser($admin);
$user = User::forceCreate(['first_name' => 'Shop', 'last_name' => 'Customer', 'email' => 'recipient@example.com',
    'password' => bcrypt('Portal-pass-12345'), 'email_verified_at' => now()]);
// This disposable code stays in the test process and out of screenshots and logs.
$invite = AdmissionActions::review()->issue($user->email, null, 2);
$registration = AdmissionActions::review()->issue('new-registration@example.com', null, 2);
echo $invite['token'], ' ', $registration['token'], "\n";
