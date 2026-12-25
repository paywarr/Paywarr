<?php

namespace Paymenter\Extensions\Others\PaywarrConsole;

/** Paywarr's own words for a setting cover every kind of media server at once. These say it for the one in question. */
final class Explain
{
    public static function setting(string $setting, bool $silo): ?string
    {
        return match ($setting) {
            'max_streams' => $silo ? 'Silo stops what goes over the limit. Empty: no limit.' : 'Empty: no limit. Tracearr or Tautulli has to be connected to count the streams.',
            'extra_users_max' => 'More users on one subscription, sold with a Custom Option. Empty: none.',
            'extra_users_share_streams' => 'On: everyone on a subscription shares the limit. Off: each user has it.',
            'link_lifetime' => 'How long a customer has to use the invitation.',
            'seerr_included' => $silo ? 'Every customer may ask for new titles in Silo. Off: sell it with a Custom Option.' : 'Every customer may ask for new titles. Off: sell it with a Custom Option.',
            'direct_arr_requests' => 'Send requests straight to Sonarr and Radarr, without Seerr.',
            'trial_days' => 'The trial starts when the customer has made their account.',
            'gift_months' => 'What the buyer paid is spread over this many payments of a membership. With monthly plans that is this many months free.',
            'extra_requests' => 'How many more requests one of this gives, on top of the customer’s request package and for as long as it lasts.',
            'require_discord' => 'Only members of your Discord server can buy it.',
            'discord_role_id' => 'Given while the subscription is active, and taken back when it ends.',
            default => null,
        };
    }

    /** What can be chosen, with what was chosen earlier and is gone since: seen, so it can be taken away. */
    public static function withGone(array $options, mixed $chosen): array
    {
        foreach (is_array($chosen) ? $chosen : [] as $id) {
            if (is_scalar($id) && !isset($options[$id])) {
                $options[$id] = __(':id (no longer on the server)', ['id' => $id]);
            }
        }

        return $options;
    }
}
