<?php

// The verification link from the last mail Paymenter logged for MAIL_TO (Admin > Email Logs), as the customer receives it.
$to = (string) getenv('MAIL_TO');
$body = (string) App\Models\EmailLog::where('to', $to)->where('body', 'like', '%/email/verify/%')->latest('id')->value('body');
preg_match('~https?://[^"\'\s<>]+/email/verify/[^"\'\s<>]+~', html_entity_decode($body), $m);
echo "\nLINK " . ($m[0] ?? '') . "\n";
echo 'DIAG to=' . $to . ' user=' . var_export(App\Models\User::where('email', $to)->exists(), true) . ' logs=' . App\Models\EmailLog::where('to', $to)->count()
    . ' all_logs=' . App\Models\EmailLog::count() . ' mail_disable=' . var_export(config('settings.mail_disable'), true)
    . ' template=' . var_export(App\Models\NotificationTemplate::where('key', 'email_verification')->value('enabled'), true) . "\n";
