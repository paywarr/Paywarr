<?php

namespace Paymenter\Extensions\Servers\Paywarr;

/**
 * Several sources of watch data read as one: a Tautulli per Plex server. What the second and later ones call their
 * streams, servers and posters gets their number in front ("2~…"), so an answer goes back to the one it came from.
 * If one does not answer, neither does this: half the plays would look like customers who watch nothing.
 */
final class PlaySources implements PlaySource
{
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

    /** @return array{0: PlaySource, 1: string} */
    private function from(string $id): array
    {
        if (preg_match('/^(\d+)~(.*)$/s', $id, $m) && isset($this->sources[(int) $m[1]])) {
            return [$this->sources[(int) $m[1]], $m[2]];
        }

        return [$this->first(), $id];
    }

    private function first(): PlaySource
    {
        return $this->sources[array_key_first($this->sources)];
    }

    private function each(callable $read): array
    {
        $rows = [];
        $first = array_key_first($this->sources);
        foreach ($this->sources as $n => $source) {
            foreach ($read($source) as $row) {
                foreach ($n === $first ? [] : ['id', 'server_id', 'poster_url'] as $key) {
                    if (is_scalar($row[$key] ?? null) && (string) $row[$key] !== '') {
                        $row[$key] = $n . '~' . $row[$key];
                    }
                }
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function newest(callable $read, string $time, int $max): array
    {
        $rows = $this->each($read);
        usort($rows, fn (array $a, array $b) => (string) ($b[$time] ?? '') <=> (string) ($a[$time] ?? ''));

        return array_slice($rows, 0, $max);
    }
}
