<?php

namespace Paymenter\Extensions\Servers\Paywarr;

/**
 * Several sources of watch data read as one: a Tautulli per Plex server. What the second and later ones call their
 * streams, servers, people and posters gets their number in front ("2~…"), so an answer goes back to the one it came from.
 * If one does not answer, neither does this: half the plays would look like customers who watch nothing.
 */
final class PlaySources implements PlaySource
{
    /**
     * Whether a list of plays was cut at $max, and then back to when it reaches: only from there on is it complete. Null: all of it
     * was read. Everyone who adds plays up asks here, so a part is never shown as the whole.
     */
    public static function reach(array $plays, int $max): ?int
    {
        return $plays === [] || count($plays) < $max ? null
            : min(array_map(fn ($play) => strtotime((string) ($play['started_at'] ?? '')) ?: PHP_INT_MAX, $plays));
    }

    /** @param array<int, PlaySource> $sources by the connection's number */
    public function __construct(private readonly array $sources) {}

    public function name(): string
    {
        return $this->first()->name();
    }

    public function servers(): array
    {
        return $this->each(fn (PlaySource $source) => $source->servers());
    }

    public function streams(): array
    {
        return $this->each(fn (PlaySource $source) => $source->streams());
    }

    public function customerStreams(): array
    {
        return $this->each(fn (PlaySource $source) => $source instanceof TracearrClient ? $source->customerStreams() : $source->streams());
    }

    public function customerHistory(int $since, int $max): array
    {
        return $this->newest(fn (PlaySource $source) => $source instanceof TracearrClient ? $source->customerHistory($since, $max) : $source->history($since, $max), 'started_at', $max);
    }

    public function scope(): string
    {
        return hash('sha256', serialize(array_map(fn (PlaySource $source) => $source instanceof TracearrClient ? $source->scope() : $source::class, $this->sources)));
    }

    /** Keep the order and instance numbers because they namespace provider IDs. */
    public function directoryScope(): string
    {
        return hash('sha256', serialize(array_map(fn (PlaySource $source) => $source instanceof TracearrClient ? $source->directoryScope() : $source::class, $this->sources)));
    }

    public function terminate(string $sessionId, string $reason): void
    {
        [$source, $id] = $this->from($sessionId);
        $source->terminate($id, $reason);
    }

    public function history(int $since, int $max = 3000): array
    {
        return $this->newest(fn (PlaySource $source) => $source->history($since, $max), 'started_at', $max);
    }

    public function violations(int $since, int $max = 500): array
    {
        return array_slice($this->each(fn (PlaySource $source) => $source->violations($since, $max)), 0, $max);
    }

    public function recentlyAdded(int $since, int $max = 300): array
    {
        return $this->newest(fn (PlaySource $source) => $source->recentlyAdded($since, $max), 'added_at', $max);
    }

    public function recentlyAddedEpisodes(int $since, int $max = 1000): array
    {
        return $this->newest(fn (PlaySource $source) => $source->recentlyAddedEpisodes($since, $max), 'added_at', $max);
    }

    public function libraries(): array
    {
        return $this->each(fn (PlaySource $source) => $source->libraries());
    }

    public function users(): array
    {
        return $this->each(fn (PlaySource $source) => $source->users());
    }

    public function userStats(string $id): array
    {
        [$source, $own] = $this->from($id);

        return $source->userStats($own);
    }

    public function userHistory(string $id, int $max = 200): array
    {
        [$source, $own, $n] = $this->from($id);

        return $this->marked($source->userHistory($own, $max), $n);
    }

    public function dailyPlays(string $id, int $days): ?array
    {
        [$source, $own] = $this->from($id);

        return $source->dailyPlays($own, $days);
    }

    public function watchedMedia(string $id, string $type): array
    {
        [$source, $own, $n] = $this->from($id);

        return $this->marked($source->watchedMedia($own, $type), $n);
    }

    public function poster(string $path): ?array
    {
        [$source, $own] = $this->from($path);

        return $source->poster($own);
    }

    public static function isPosterPath(string $path): bool
    {
        $own = preg_replace('/^\d+~/', '', $path);

        return TracearrClient::isPosterPath($own) || TautulliClient::isPosterPath($own);
    }

    /** @return array{0: PlaySource, 1: string, 2: int} */
    private function from(string $id): array
    {
        if (preg_match('/^(\d+)~(.*)$/s', $id, $m) && isset($this->sources[(int) $m[1]])) {
            return [$this->sources[(int) $m[1]], $m[2], (int) $m[1]];
        }

        return [$this->first(), $id, array_key_first($this->sources)];
    }

    private function first(): PlaySource
    {
        return $this->sources[array_key_first($this->sources)];
    }

    private function each(callable $read): array
    {
        return array_merge(...array_map(fn (int $n) => $this->marked($read($this->sources[$n]), $n), array_keys($this->sources)));
    }

    /** The rows of one source, with its number on what is asked for again. */
    private function marked(array $rows, int $n): array
    {
        if ($n === array_key_first($this->sources)) {
            return $rows;
        }
        array_walk_recursive($rows, function (&$value, $key) use ($n): void {
            if (in_array($key, ['id', 'server_id', 'poster_url'], true) && is_scalar($value) && (string) $value !== '') {
                $value = "$n~$value";
            }
        });

        return $rows;
    }

    private function newest(callable $read, string $time, int $max): array
    {
        $rows = $this->each($read);
        usort($rows, fn (array $a, array $b) => (string) ($b[$time] ?? '') <=> (string) ($a[$time] ?? ''));

        return array_slice($rows, 0, $max);
    }
}
