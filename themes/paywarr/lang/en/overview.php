<?php

// The member overview shared by the designs. English only; other languages fall back to it.
return [
    'all_settled' => 'Everything is paid. Nothing needs your attention.',
    'due_one' => ':invoice of :amount is due :when.',
    'outstanding' => 'Outstanding',
    'nothing_due' => 'Nothing due',
    'next_renewal' => 'Next renewal',
    'no_renewal' => 'No renewals',
    'days' => 'day|days',
    'in_days' => '{0} today|{1} tomorrow|[2,*] in :count days',
    'renewals' => 'Renewals',
    'billing' => 'Billing',
    'no_billing' => 'No invoices yet. They appear here as soon as you order.',
    'no_services' => 'No active services. Explore the plans to get started.',
    'pay_now' => 'Pay now',
    'explore' => 'Explore plans',
    'secure' => 'You see the full amount before you pay.',
    'included' => 'Included',
    // Meridian's own front page texts, used when the theme fields are empty. They name no trade.
    'hero_badge' => 'Member area',
    'hero_title' => 'Everything you subscribe to, in one calm place.',
    'hero_text' => 'Choose a plan, pay the way you prefer and manage every renewal, invoice and request from one account.',
    'hero_button' => 'View plans',
    'steps' => ['Choose the plan that fits you.', 'Pay with a method you prefer. Access follows a confirmed payment.', 'Manage renewals, invoices and support from your account.'],
    'steps_title' => 'Three steps from here',
    'plans_title' => 'Plans',
    // For a shop without media plans; the questions in home.php are about watching.
    'faq' => [
        ['question' => 'When does my plan start?', 'answer' => 'Access follows a confirmed payment. You can see how far it is under Services.'],
        ['question' => 'Where are my invoices?', 'answer' => 'Under Invoices in your account, paid and unpaid.'],
        ['question' => 'Can I cancel?', 'answer' => 'Open the plan under Services. If it can be cancelled, you do it there.'],
    ],
    'secure_title' => 'Clear prices',
];
