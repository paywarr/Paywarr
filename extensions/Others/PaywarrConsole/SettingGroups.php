<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

/**
 * Where each setting is on the settings page, and what it is called there. What a setting is, may hold and is kept as comes
 * from Paymenter and Paywarr; one that is not here (a design's own, or a newer version's) is shown with its own name.
 */
final class SettingGroups
{
    /** id => [name, icon, about, [setting => [name, words people also search for]]] */
    public const ALL = [
        'shop' => ['The shop', 'ri-store-2-line', 'Name, language and what visitors see.', [
            'company_name' => ['Shop name', 'firmanavn'],
            'app_url' => ['Shop address', 'url domain domæne'],
            'timezone' => ['Time zone', 'clock klokken'],
            'app_language' => ['Default language', 'sprog'],
            'allowed_languages' => ['Languages customers can choose', ''],
            'logo' => ['Logo for light backgrounds', ''],
            'logo_dark' => ['Logo for dark backgrounds', ''],
            'favicon' => ['Icon in the browser tab', ''],
            'app_icon' => ['Icon on the phone\'s home screen', 'pwa'],
            'tos' => ['Link to the terms of sale', 'vilkår terms'],
            'showcase' => ['Show the selection to visitors', ''],
            'coming_soon' => ['Show "Coming soon" to visitors', ''],
        ]],
        'design' => ['Design', 'ri-palette-line', 'The chosen design and its own settings. Theme Studio changes colors, type and pages with a preview.', [
            'theme' => ['Design', 'theme tema skabelon'],
        ]],
        'invoices' => ['Invoices and credit', 'ri-bill-line', 'Numbers, look and the customers\' balance.', [
            'bill_to_text' => ['Text with your details', 'cvr'],
            'invoice_number_format' => ['Form of the invoice number', ''],
            'invoice_number' => ['Next invoice number', ''],
            'invoice_number_padding' => ['Fewest digits in the invoice number', ''],
            'invoice_proforma' => ['Use proforma invoices', ''],
            'immutable_invoices_enabled' => ['Sent invoices cannot be changed', ''],
            'invoice_snapshot' => ['Keep the customer\'s details on the invoice', ''],
            'notes_client_visible' => ['Customers can see credit notes', ''],
            'credit_note_number_format' => ['Form of the credit note number', ''],
            'credit_note_number' => ['Next credit note number', ''],
            'credit_note_number_padding' => ['Fewest digits in the credit note number', ''],
            'credits_enabled' => ['Customers can have a balance', 'credit kredit'],
            'credits_minimum_deposit' => ['Smallest deposit', ''],
            'credits_maximum_deposit' => ['Largest deposit', ''],
            'credits_maximum_credit' => ['Largest balance', ''],
            'credits_auto_use' => ['Use the balance automatically', ''],
            'credits_on_downgrade' => ['Give balance when changing to a cheaper product', ''],
            'refund_action' => ['When an invoice is refunded in full', ''],
        ]],
        'money' => ['Currency and tax', 'ri-percent-line', 'The currency you sell in, and whether prices include tax. Rates are under Taxes once tax is on and saved.', [
            'default_currency' => ['Default currency', ''],
            'tax_enabled' => ['Calculate tax', 'vat'],
            'tax_type' => ['Prices are', 'vat inclusive exclusive inkl ekskl'],
        ]],
        'mail' => ['Mail', 'ri-mail-line', 'How the shop sends mail, and who it is from.', [
            'mail_disable' => ['Switch off all mail', ''],
            'mail_host' => ['Mail server', 'smtp'],
            'mail_port' => ['Mail server: port', 'smtp'],
            'mail_encryption' => ['Mail server: encryption', 'smtp tls ssl'],
            'mail_username' => ['Mail server: user name', 'smtp login'],
            'mail_password' => ['Mail server: password', 'smtp kode'],
            'mail_from_address' => ['Sender\'s address', 'from'],
            'mail_from_name' => ['Sender\'s name', 'from'],
            'mail_header' => ['Paymenter\'s mail header', ''],
            'mail_footer' => ['Paymenter\'s mail footer', ''],
            'mail_css' => ['Paymenter\'s mail CSS', ''],
            'welcome_mail' => ['Send Paywarr\'s welcome mail', ''],
            'welcome_text' => ['Your own words in the welcome mail', ''],
        ]],
        'reminders' => ['Reminders', 'ri-alarm-line', 'The mails that send themselves.', [
            'cronjob_invoice' => ['Send the invoice before it is due (days)', ''],
            'cronjob_invoice_reminder' => ['Paymenter\'s reminder before it is due (days)', ''],
            'remind_renewal' => ['Paywarr\'s reminder 3 days before, if the invoice is unpaid', ''],
            'remind_link' => ['Remind of the invitation after 2 days', ''],
            'remind_trial' => ['Remind that the trial ends in 2 days', ''],
            'cart_reminder_hours' => ['Unpaid order: first reminder after (hours)', ''],
            'cart_reminder_again_hours' => ['Unpaid order: second reminder after (hours)', ''],
            'new_episodes' => ['New episodes of what the customer follows', ''],
            'news_day' => ['Weekly news on the server', ''],
            'news_mail' => ['Send the week\'s news as mail too', ''],
            'survey' => ['Ask whether the customer is satisfied', 'nps'],
        ]],
        'subscriptions' => ['Subscriptions and requests', 'ri-repeat-line', 'What happens without payment, pauses and requests.', [
            'cronjob_order_cancel' => ['Cancel an unpaid order after (days)', ''],
            'cronjob_order_suspend' => ['Suspend when the invoice is overdue (days)', ''],
            'cronjob_order_terminate' => ['Delete the access when the invoice is overdue (days)', ''],
            'pause_per_year' => ['Customers may pause (times a year)', ''],
            'pause_max_days' => ['Longest pause (days)', ''],
            'streams_over_limit' => ['Too many streams at once', ''],
            'requests_page_for' => ['Who may request titles?', ''],
            'more_requests_url' => ['Link to buy more requests', ''],
            'request_refund_days' => ['Give unused requests back after (days)', ''],
        ]],
        'loyalty' => ['Loyalty', 'ri-heart-line', 'Rewards for customers who stay or come back.', [
            'referral_percent' => ['Invite a friend: discount on the friend\'s first month (%)', ''],
            'referral_products' => ['Invite a friend: for these products', ''],
            'referral_reward_months' => ['Invite a friend: free months when the friend has paid', ''],
            'friend_pass' => ['Friend pass', ''],
            'winback_days' => ['Come back: send a code after (days)', ''],
            'winback_percent' => ['Come back: discount on the first month (%)', ''],
            'winback_valid_days' => ['Come back: the code is valid for (days)', ''],
            'anniversary_months' => ['Anniversary every (months)', ''],
            'anniversary_reward' => ['Anniversary gift', ''],
            'anniversary_amount' => ['Anniversary: days or percent', ''],
        ]],
        'support' => ['Support', 'ri-customer-service-2-line', 'Conversations, departments and answers by mail.', [
            'tickets_disabled' => ['Switch off tickets', ''],
            'ticket_departments' => ['Departments', ''],
            'report_department' => ['Problems with a title go to', ''],
            'ticket_client_closing_disabled' => ['Customers cannot close a ticket themselves', ''],
            'cronjob_close_ticket' => ['Close a ticket without an answer after (days)', ''],
            'ticket_mail_piping' => ['Customers can answer by mail', 'imap'],
            'ticket_mail_host' => ['Inbox: server', 'imap'],
            'ticket_mail_port' => ['Inbox: port', 'imap'],
            'ticket_mail_email' => ['Inbox: address', 'imap'],
            'ticket_mail_password' => ['Inbox: password', 'imap'],
        ]],
        'login' => ['Sign-in and security', 'ri-lock-line', 'Who can make an account, and how they sign in.', [
            'registration_disabled' => ['Close for new accounts', ''],
            'sign_in_with' => ['Customers sign in with', 'discord login register password'],
            'mail_must_verify' => ['The mail address must be confirmed before buying', 'verify'],
            'captcha' => ['Protection against robots', 'spam'],
            'captcha_site_key' => ['Robot protection: public key', ''],
            'captcha_secret' => ['Robot protection: secret key', ''],
            'session_validation' => ['Sign out when the connection changes', 'session'],
            'trusted_proxies' => ['Trusted proxies', 'cloudflare ip'],
            'oauth_google' => ['Sign in with Google', ''],
            'oauth_google_client_id' => ['Google: Client ID', ''],
            'oauth_google_client_secret' => ['Google: Client Secret', ''],
            'oauth_github' => ['Sign in with GitHub', ''],
            'oauth_github_client_id' => ['GitHub: Client ID', ''],
            'oauth_github_client_secret' => ['GitHub: Client Secret', ''],
        ]],
        'discord' => ['Discord rules', 'ri-discord-line', 'What being in your Discord decides. Signing in with Discord, the bot and the channels are connected under Integrations.', [
            'discord_gate_shop' => ['Only members of your Discord can see the shop', ''],
            'discord_suspend_leavers' => ['Suspend when the customer leaves the Discord', ''],
            'discord_grace_hours' => ['Time to come back (hours)', ''],
            // Paymenter's own sign-in: only here while a shop still has it on (Setup::theirs()).
            'oauth_discord' => ['The older Discord sign-in, only for existing accounts', ''],
            'oauth_discord_client_id' => ['The older Discord sign-in: Client ID', ''],
            'oauth_discord_client_secret' => ['The older Discord sign-in: Client Secret', ''],
        ]],
        'operations' => ['Daily run and clean-up', 'ri-brush-line', 'When the daily work is done, and what is tidied away.', [
            'cronjob_time' => ['Daily run at', 'cron'],
            'cleanup_disable_days' => ['Switch off users without a subscription after (days)', ''],
            'cleanup_delete_days' => ['Delete them after a further (days)', ''],
            'cronjob_delete_email_logs' => ['Delete mail log older than (days)', ''],
            'system_email_address' => ['System mail address', ''],
        ]],
        'advanced' => ['Advanced', 'ri-tools-line', 'Rarely used. Leave them if you are in doubt.', [
            'pagination' => ['Rows per page', ''],
            'gravatar_default' => ['Picture for people without their own', 'gravatar'],
            'debug' => ['Debugging (only for a short time)', 'debug'],
        ]],
    ];

    /** The group of a setting: its own, the design's, or the last one. */
    public static function of(string $name): string
    {
        foreach (self::ALL as $id => [, , , $fields]) {
            if (isset($fields[$name])) {
                return $id;
            }
        }

        return str_starts_with($name, 'theme') ? 'design' : 'advanced';
    }
}
