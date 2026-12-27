<?php

namespace Paywarr\Studio;

/** Details of the customer in view inside a text: {{service.renews|short|no date yet}} = field, format, words when it is not known. */
final class Details
{
    public const PATTERN = '/\{\{([a-z][a-z0-9_.-]{0,60})(?:\|([^|{}]{0,40}))?(?:\|([^|{}]{0,120}))?\}\}/';

    /** @return array<string, array{name: string, group: string, help: string, formats: array<string, string>, fallback: string}> */
    public static function all(): array
    {
        $dates = ['long' => '14 January', 'short' => '14/01', 'days' => 'in 19 days'];
        $detail = static fn (string $name, string $group, string $help, string $fallback, array $formats = ['plain' => 'As written']) => compact('name', 'group', 'help', 'formats', 'fallback');

        return [
            'customer.first' => $detail('First name', 'Customer', 'What the customer is called', 'there'),
            'customer.credit' => $detail('Account credit', 'Customer', 'Money ready to use', 'no credit'),
            'service.name' => $detail('Subscription', 'Subscription', 'The next one to renew', 'your plan'),
            'service.renews' => $detail('Renewal date', 'Subscription', 'When the next payment is taken', 'no date yet', $dates),
            'service.count' => $detail('Number of subscriptions', 'Subscription', 'Those that are active', 'none'),
            'invoice.total' => $detail('Amount due', 'Billing', 'The oldest unpaid invoice', 'nothing'),
            'invoice.due' => $detail('Due date', 'Billing', 'When that invoice has to be paid', 'no date', $dates),
            'shop.name' => $detail('Shop name', 'Shop', 'From your settings', 'our shop'),
        ] + Extensions::of('details');
    }

    /** Escaped text, with the details put in. */
    public static function text(string $text, Audience $audience): string
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '';
        $at = 0;
        preg_match_all(self::PATTERN, $text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($found as $match) {
            $html .= $escape(substr($text, $at, $match[0][1] - $at));
            $value = $audience->detail($match[1][0], (string) ($match[2][0] ?? ''));
            $html .= $escape($value ?? (string) (($match[3][0] ?? '') !== '' ? $match[3][0] : __(self::all()[$match[1][0]]['fallback'] ?? '')));
            $at = $match[0][1] + strlen($match[0][0]);
        }

        return $html . $escape(substr($text, $at));
    }

    /** The fields a text names that nobody provides now. @return array<int, string> */
    public static function unknown(string $text): array
    {
        preg_match_all(self::PATTERN, $text, $found);

        return array_values(array_diff(array_unique($found[1]), array_keys(self::all())));
    }

    public static function date(\DateTimeInterface $date, string $format): string
    {
        return match ($format) {
            'short' => $date->format('d/m'),
            'days' => (static function () use ($date): string {
                $days = (int) (new \DateTimeImmutable('today', $date->getTimezone()))->diff((new \DateTimeImmutable('@' . $date->getTimestamp()))->setTimezone($date->getTimezone())->setTime(0, 0))->format('%r%a');

                return $days > 0 ? __('in :count days', ['count' => $days]) : ($days === 0 ? __('today') : __(':count days ago', ['count' => -$days]));
            })(),
            default => $date instanceof \Carbon\CarbonInterface ? $date->isoFormat('D MMMM') : $date->format('j F'),
        };
    }
}
