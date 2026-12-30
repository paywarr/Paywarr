<?php

namespace Paymenter\Extensions\Servers\Paywarr;

/**
 * Several Silo servers read as one, for what they watched. Every Silo numbers its accounts and titles from 1, so what the
 * second and later ones call theirs gets the server's number in front ("4~7"), as in PlaySources; an answer goes back to
 * the Silo it came from. Accounts and invitations are never changed through this.
 */
final class SiloSources extends SiloClient
{
    private const IDS = ['id', 'user_id', 'media_item_id', 'series_id', 'content_id'];

    /**
     * @param  array<int, SiloClient>  $silos  by the server's number
     * @param  int  $plain  the one whose IDs stay as they are, so what was kept from before a second Silo still fits
     */
    public function __construct(private readonly array $silos, private readonly int $plain)
    {
        parent::__construct('', '');
    }

    /** One of them, still with its number on what it answers. */
    public function only(int $n): self
    {
        return new self([$n => $this->silos[$n]], $this->plain);
    }

    public function idOn(int $n, string $id): string
    {
        return $n === $this->plain ? $id : "$n~$id";
    }

    public function watchSummary(string $accountId, int $days): array
    {
        [$n, $id] = $this->from($accountId);

        return $this->silos[$n]->watchSummary($id, $days);
    }

    public function history(string $accountId, int $max = 200, ?int $since = null): array
    {
        [$n, $id] = $this->from($accountId);

        return $this->marked($this->silos[$n]->history($id, $max, $since), $n);
    }

    public function poster(string $contentId): ?array
    {
        [$n, $id] = $this->from($contentId);

        return $this->silos[$n]->poster($id);
    }

    public function item(string $contentId): ?array
    {
        [$n, $id] = $this->from($contentId);
        $item = $this->silos[$n]->item($id);

        return $item === null ? null : $this->marked([$item], $n)[0];
    }

    public function accounts(): array
    {
        return $this->each(fn (SiloClient $silo) => $silo->accounts());
    }

    public function sessions(): array
    {
        return $this->each(fn (SiloClient $silo) => $silo->sessions());
    }

    public function topActivity(int $days, int $limit = 25): array
    {
        $top = ['titles' => [], 'profiles' => []];
        foreach ($this->silos as $n => $silo) {
            $answer = $silo->topActivity($days, $limit);
            foreach (array_keys($top) as $part) {
                array_push($top[$part], ...$this->marked($answer[$part] ?? [], $n));
            }
        }

        return $top;
    }

    public function playsPerHour(int $hours): array
    {
        return $this->each(fn (SiloClient $silo) => $silo->playsPerHour($hours));
    }

    /** @return array{0: int, 1: string} */
    private function from(string $id): array
    {
        [$n, $own] = preg_match('/^(\d+)~(.+)$/s', $id, $m) ? [(int) $m[1], $m[2]] : [$this->plain, $id];

        // Never another Silo's account of the same number.
        return isset($this->silos[$n]) ? [$n, $own] : throw new WizarrException('This Silo server is not connected any more.');
    }

    private function each(callable $read): array
    {
        return array_merge(...array_map(fn (int $n) => $this->marked($read($this->silos[$n]), $n), array_keys($this->silos)));
    }

    private function marked(array $rows, int $n): array
    {
        return $n === $this->plain ? $rows : array_map(function (array $row) use ($n): array {
            foreach (self::IDS as $key) {
                if (is_scalar($row[$key] ?? null) && (string) $row[$key] !== '') {
                    $row[$key] = "$n~$row[$key]";
                }
            }

            return $row;
        }, $rows);
    }
}
