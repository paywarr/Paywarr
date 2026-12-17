<?php

// The verification link from the last mail Paymenter logged for MAIL_TO (Admin > Email Logs), as the customer receives it.
$body = (string) App\Models\EmailLog::where('to', getenv('MAIL_TO'))->latest('id')->value('body');
preg_match('~https?://[^"\'\s<>]+/email/verify/[^"\'\s<>]+~', html_entity_decode($body), $m);
echo "\nLINK " . ($m[0] ?? '') . "\n";
