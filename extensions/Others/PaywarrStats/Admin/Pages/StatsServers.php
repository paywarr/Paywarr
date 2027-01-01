<?php

namespace Paymenter\Extensions\Others\PaywarrStats\Admin\Pages;

use Filament\Pages\Page;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Schema;
use Livewire\Attributes\Url;
use Paymenter\Extensions\Others\PaywarrStats\Admin\StatsPage;
use Paymenter\Extensions\Others\PaywarrStats\PeopleStats;
use Paymenter\Extensions\Servers\Paywarr\Admin\Report;

/**
 * Servers: side by side, and for the chosen one its viewing over time, viewers, busiest hours, apps,
 * most watched titles, converted streams and most streams at once, over the
 * last 30 days.
 */
class StatsServers extends Page
{
    use StatsPage;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-server-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Paywarr Stats';

    protected static ?int $navigationSort = 402;

    protected static ?string $navigationLabel = 'Viewing per server';

    protected static ?string $title = 'Viewing per server';

    protected static ?string $slug = 'paywarr-stats-servers';

    protected function getHeaderActions(): array
    {
        return [$this->overviewAction(), $this->refreshAction()];
    }

    /** The media server shown; the busiest when the address names none. */
    #[Url]
    public string $server = '';

    #[Url]
    public string $days = '30';

    private ?array $servers = null;

    public function show(string $server): void
    {
        $this->server = $server;
    }

    public function period(int $days): void
    {
        $this->days = (string) $days;
    }

    /** Most watched first. */
    private function servers(): array
    {
        if ($this->servers === null) {
            $this->servers = $this->stats()->servers();
            uasort($this->servers, fn ($a, $b) => $b['ms'] <=> $a['ms']);
        }

        return $this->servers;
    }

    public function getHeading(): string
    {
        $servers = $this->servers();
        $all = array_sum(array_column($servers, 'ms'));
        if (count($servers) < 2 || $all === 0) {
            return $servers ? self::said($this->stats()->series(30, 1))[0] : __('Nothing watched in the last 30 days');
        }

        return __(':server has :share% of the watch time', ['server' => array_key_first($servers), 'share' => (int) round(100 * reset($servers)['ms'] / $all)]);
    }

    public function getSubheading(): ?string
    {
        return $this->servers() ? self::said($this->stats()->series(30, 1))[1] : __('Plays come from Tracearr (Jellyfin, Emby, Plex) and from Silo, as set up on the Paywarr Stats extension.');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([Html::make(fn () => Report::page(__DIR__ . '/../../resources/views/admin/servers.blade.php', $this->shown()))]);
    }

    private function shown(): array
    {
        $servers = $this->servers();
        if (!$servers) {
            return ['server' => null, 'from' => $this->readFrom()];
        }
        $name = isset($servers[$this->server]) ? $this->server : (string) array_key_first($servers);
        $weeks = $this->days === '56';
        $tabs = [];
        foreach ($servers as $key => $server) {
            $only = fn (array $play) => $play['server'] === (string) $key;
            $month = $this->stats()->series(30, 1, $only);
            $tabs[$key] = ['label' => $server['name'], 'value' => self::duration($server['ms']), 'change' => $month['before'] ? PeopleStats::trend($month['before']['ms'], $month['now']['ms']) : null];
            if ((string) $key === $name) {
                $series = $weeks ? $this->stats()->series(8, 7, $only) : $month;
            }
        }

        return ['server' => $servers[$name], 'servers' => $servers, 'all' => max(1, array_sum(array_column($servers, 'ms'))), 'tabs' => $tabs, 'chart' => self::seriesChart($series, 'ms'), 'days' => $weeks ? '56' : '30', 'periods' => self::periods(), 'from' => $this->readFrom()];
    }
}
