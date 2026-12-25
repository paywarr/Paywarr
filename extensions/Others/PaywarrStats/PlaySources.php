<?php

namespace Paymenter\Extensions\Others\PaywarrStats;

/**
 * Several of Paywarr's connections read as one: a Tautulli per Plex server. The second and later ones get their number
 * in front of their IDs and posters ("2~…"), so a question about a person goes to the one that knows them.
 * If one does not answer, neither does this: half the plays would look like customers who watch nothing.
 */
final class PlaySources implements PlaySource
{
    /** @param non-empty-array<int, PlaySource> $sources by the connection's number */
    public function __construct(private readonly array $sources) {}

    public function name(): string
    {
        return $this->first()->name();
    }

    public function users(): array
    {
        return $this->each(fn (PlaySource $source) => $source->users());
    }

    public function servers(): array
    {
        return $this->each(fn (PlaySource $source) => $source->servers());
    }

    public function streams(): array
    {
        return $this->each(fn (PlaySource $source) => $source->streams());
    }

    public function history(int $since, int $max = 3000): array
    {
        $rows = $this->each(fn (PlaySource $source) => $source->history($since, $max));
        usort($rows, fn ($a, $b) => strcmp((string) ($b['started_at'] ?? ''), (string) ($a['started_at'] ?? '')));

        return array_slice($rows, 0, $max);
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
        $own = (string) preg_replace('/^\d+~/', '', $path);

        return TracearrClient::isPosterPath($own) || TautulliClient::isPosterPath($own);
    }

    private function first(): PlaySource
    {
        return $this->sources[array_key_first($this->sources)];
    }

    /** @return array{0: PlaySource, 1: string, 2: int} */
    private function from(string $id): array
    {
        if (preg_match('/^(\d+)~(.*)$/s', $id, $m) && isset($this->sources[(int) $m[1]])) {
            return [$this->sources[(int) $m[1]], $m[2], (int) $m[1]];
        }

        return [$this->first(), $id, array_key_first($this->sources)];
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
}
