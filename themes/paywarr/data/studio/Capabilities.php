<?php

namespace Paywarr\Studio;

/** What this shop has connected. Decides whether a part can be shown, and tells staff where to fix it; never who may see something. */
final class Capabilities
{
    /** @return array<string, array{name: string, fix: string}> */
    public static function all(): array
    {
        return [
            'media' => ['name' => 'a media server', 'fix' => 'Connect one under Integration Center'],
            'requests' => ['name' => 'a request service', 'fix' => 'Connect Seerr under Integration Center'],
            'stats' => ['name' => 'a statistics program', 'fix' => 'Connect Tracearr or Tautulli under Integration Center'],
            'seasons' => ['name' => 'Paywarr Seasons', 'fix' => 'Turn it on under Extensions'],
        ];
    }

    public static function has(string $name): bool
    {
        static $known = [];

        return $known[$name] ??= (static function () use ($name): bool {
            $connections = '\Paymenter\Extensions\Servers\Paywarr\Connections';
            try {
                return match ($name) {
                    'media' => \App\Models\Server::where('extension', 'Paywarr')->where('enabled', true)->exists(),
                    'seasons' => \App\Models\Extension::where('extension', 'PaywarrSeasons')->where('type', 'other')->where('enabled', true)->exists(),
                    'requests' => class_exists($connections) && $connections::working('seerr') !== [],
                    'stats' => class_exists($connections) && $connections::working($connections::watchKind()) !== [],
                    default => false,
                };
            } catch (\Throwable $error) {
                report($error);

                return false;
            }
        })();
    }
}
