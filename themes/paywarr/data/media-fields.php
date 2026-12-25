<?php

// The dashboard's parts about media servers, each with its own switch, the same in every design. A part that is off is
// not drawn and not asked for (showsMedia() in Concerns/MediaExperience.php). Shops without media servers have none of them.
return (static function (): array {
    $fields = [];
    foreach ([
        'servers' => ['The servers, their state and the way in', 'Off: the way in is still in the menu, under "For you to do" and on the subscription\'s own page.'],
        'continue' => ['Continue watching', ''],
        'playing' => ['What plays now', ''],
        'stats' => ['The last 30 days, series and days in a row', 'Needs Paywarr Stats.'],
        'episodes' => ['New episodes of series they follow', ''],
        'requests' => ['Their requests', 'Needs Seerr, or a server that takes requests itself.'],
        'coming' => ['Coming soon', 'Needs Sonarr or Radarr.'],
        'new' => ['New on the server', ''],
        'popular' => ['Popular now', ''],
        'because' => ['Because you watched', 'From what others on the same servers watched. No names are shown.'],
        'library' => ['What is in the libraries', ''],
        'community' => ['Invitations, gifts and challenges', ''],
    ] as $part => [$label, $description]) {
        $fields[] = ['name' => 'media_' . $part, 'page' => 'dashboard', 'label' => $label, 'type' => 'checkbox', 'group' => 'Media servers',
            'default' => true, 'database_type' => 'boolean', 'description' => $description];
    }

    return $fields;
})();
