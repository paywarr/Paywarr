<?php

// Paywarr Admin Theme. Display metadata only, never instantiate third-party code.

namespace App\Admin\Support;

final class PaywarrCatalog
{
    public static function provider(string $extension, array $settings): ?string
    {
        if ($extension !== 'Paywarr') {
            return $extension;
        }
        $type = $settings['connection_type'] ?? '';
        if ($type === '') {
            $type = ($settings['backend'] ?? '') === 'own'
                ? ($settings['media_type'] ?? 'jellyfin') : ($settings['backend'] ?? '');
        }

        return ['jellyfin' => 'Jellyfin', 'emby' => 'Emby', 'silo' => 'Silo', 'plex' => 'Plex'][$type] ?? null;
    }

    public static function writeSetting(string $extension, array $settings, string $key): bool
    {
        return array_key_exists($key, $settings) || ($extension !== 'Paywarr' && self::module($extension) === null);
    }

    public static function module(string $extension, bool $da = false): ?array
    {
        return match ($extension) {
            'PaywarrStats' => ['Paywarr Stats', $da ? 'Afspilning, historik og statistik' : 'Playback, history and viewing trends'],
            'PaywarrSeasons' => ['Paywarr Seasons', $da ? 'Kalender, afstemninger og effekter' : 'Calendar, votes and effects'],
            default => null,
        };
    }
}
