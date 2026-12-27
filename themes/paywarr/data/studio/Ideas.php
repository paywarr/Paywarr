<?php

namespace Paywarr\Studio;

/** Ready-made changes for a stage in the customer's story. Each is a few parts and where they go; the editor gives them new ids and makes one undo step. */
final class Ideas
{
    /** @return array<string, array{name: string, help: string, page: string, region: string, stage: string, needs?: string, nodes: array<int, array<string, mixed>>}> */
    public static function all(): array
    {
        $part = static fn (string $type, array $props, string $stage = '', string $variant = '') => ['type' => $type, 'version' => 1, 'props' => $props]
            + ($stage === '' ? [] : ['when' => ['stages' => [$stage]]]) + ($variant === '' ? [] : ['variant' => $variant]);
        $ideas = [
            'back' => ['name' => 'Win former customers back', 'help' => 'An offer on Home that only people whose plan has ended can see', 'page' => 'dashboard', 'region' => 'main', 'stage' => 'expired',
                'nodes' => [$part('core.banner', ['text' => 'Welcome back, {{customer.first||you}}. Start again and keep your settings.', 'button' => 'Start again', 'link' => 'shop'], 'expired', 'strong')]],
            'due' => ['name' => 'Help people who owe', 'help' => 'A calm explanation above the invoices, only while a payment waits', 'page' => 'billing', 'region' => 'top', 'stage' => 'unpaid',
                'nodes' => [$part('core.text', ['title' => '{{invoice.total||An amount}} is waiting', 'text' => 'Pay below and your access continues. Write to us if something is wrong.'], 'unpaid', 'card')]],
            'first' => ['name' => 'Greet new customers', 'help' => 'A large welcome, until they have bought a plan', 'page' => 'dashboard', 'region' => 'main', 'stage' => 'new',
                'nodes' => [$part('core.hero', ['title' => 'Welcome, {{customer.first||there}}', 'text' => 'Pick a plan and be ready in a few minutes.', 'button' => 'See plans', 'link' => 'shop'], 'new')]],
            'next' => ['name' => 'Show when it renews', 'help' => 'The days until the next payment, for customers with a plan', 'page' => 'dashboard', 'region' => 'main', 'stage' => 'active',
                'nodes' => [$part('shop.renewal', [], '', 'card')]],
            'overview' => ['name' => 'Everything at a glance', 'help' => 'Subscriptions and invoices side by side, for customers with several', 'page' => 'dashboard', 'region' => 'main', 'stage' => 'many',
                'nodes' => [$part('core.columns', ['columns' => 2], 'many') + ['children' => [$part('shop.subscriptions', []), $part('shop.invoices', [])]]]],
            'continue' => ['name' => 'Pick up where they left', 'help' => 'What the customer has started, at the top of Home', 'page' => 'dashboard', 'region' => 'main', 'stage' => 'active', 'needs' => 'stats',
                'nodes' => [$part('media.continue', [])]],
            'sale' => ['name' => 'Announce a sale', 'help' => 'A line at the top of the front page', 'page' => 'home', 'region' => 'hero', 'stage' => 'guest',
                'nodes' => [$part('core.banner', ['text' => 'Write your offer here.', 'button' => 'See plans', 'link' => 'shop'], '', 'strong')]],
        ];
        foreach (Extensions::of('ideas') as $key => $idea) {
            if (is_string($idea['name'] ?? null) && is_string($idea['page'] ?? null) && is_string($idea['region'] ?? null) && is_array($idea['nodes'] ?? null) && in_array($idea['stage'] ?? null, Audience::STAGES, true)) {
                $ideas[$key] = array_intersect_key($idea, array_flip(['name', 'help', 'page', 'region', 'stage', 'needs', 'nodes'])) + ['help' => ''];
            }
        }

        return $ideas;
    }
}
