<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use Closure;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Throwable;

/** Tries a mail server with values that are not saved, the way Laravel itself connects to it. */
final class MailServer
{
    public const KEYS = ['mail_host', 'mail_port', 'mail_username', 'mail_password'];

    /** provider => [name, about, server, port] */
    public const PROVIDERS = [
        'gmail' => ['Gmail or Google Workspace', 'Needs an app password', 'smtp.gmail.com', '587'],
        'microsoft' => ['Microsoft 365', 'SMTP has to be allowed for the account', 'smtp.office365.com', '587'],
        'other' => ['Another mail server', 'A web host, Postmark, Mailgun and others', '', '587'],
    ];

    /** Signs in and leaves again. @return array{ok: bool, text: string, with?: array<string, string>, unsure?: bool} */
    public static function signIn(array $values): array
    {
        return self::attempt(function () use ($values): array {
            $transport = Mail::createSymfonyTransport(self::config($values));
            if ($transport instanceof SmtpTransport) {
                $transport->start();
                $transport->stop();
            }

            return ['ok' => true, 'text' => 'The mail server accepts the sign-in.'];
        });
    }

    public static function send(array $values, string $to): array
    {
        return self::attempt(function () use ($values, $to): array {
            $mailer = Mail::build(self::config($values));
            assert($mailer instanceof Mailer);
            $mailer->html('<p>' . e(__('This is a test from your shop. Mail works.')) . '</p>', fn ($mail) => $mail->to($to)
                ->from((string) ($values['mail_from_address'] ?? ''), (string) ($values['mail_from_name'] ?? ''))->subject(__('Test from :shop', ['shop' => (string) config('app.name')])));

            return ['ok' => true, 'text' => 'The mail server took the test for :to. Look in the inbox, and in spam.', 'with' => ['to' => $to]];
        });
    }

    private static function config(array $values): array
    {
        return ['transport' => 'smtp', 'host' => trim((string) $values['mail_host']), 'port' => (int) ($values['mail_port'] ?: 587), 'username' => $values['mail_username'] ?? null,
            'password' => $values['mail_password'] ?? null, 'timeout' => 8];
    }

    /** The server's own words can hold the user name, so they are not repeated. */
    private static function attempt(Closure $do): array
    {
        try {
            return $do();
        } catch (TransportExceptionInterface $e) {
            $said = $e->getMessage();

            return ['ok' => false, 'text' => match (true) {
                (bool) preg_match('/authenticat|\b53[0458]\b/i', $said) => 'The mail server refuses the user name or the password. Gmail and Microsoft need an app password, not the usual one.',
                (bool) preg_match('/ssl|tls|certificate|crypto/i', $said) => 'No secure connection could be made. Use port 587, or 465 if your provider says so.',
                (bool) preg_match('/connection|timed out|getaddrinfo|resolve/i', $said) => 'The mail server cannot be reached. Check its name and the port.',
                (bool) preg_match('/\b55\d\b/', $said) => 'The mail server refuses the sender or the recipient. The sender has to belong to the account.',
                default => 'The mail server answered with an error.',
            }];
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'unsure' => true, 'text' => 'The test could not finish. The details are in the error log.'];
        }
    }
}
