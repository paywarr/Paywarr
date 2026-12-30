<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin\Pages;

use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

/**
 * Paywarr updates: the installed versions, what's newer on GitHub, what
 * it brings, and the commands to update.
 */
class PaywarrUpdates extends Page
{
    use \Paymenter\Extensions\Servers\Paywarr\Admin\InPaywarrMenu;

    protected static string|\BackedEnum|null $navigationIcon = 'ri-download-cloud-2-line';

    protected static ?string $navigationLabel = 'Paywarr updates';

    protected static ?string $title = 'Updates';

    protected static ?string $slug = 'paywarr-updates';

    public static function canAccess(): bool
    {
        return (bool) Auth::user()?->hasPermission('admin.settings.update') || (bool) Auth::user()?->hasPermission('admin.servers.update');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Paywarr::updatesWaiting();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'success';
    }

    public function getSubheading(): ?string
    {
        return Paywarr::inDocker()
            ? __('Checked every 6 hours. Dev and Beta versions are read from the published Docker channel.')
            : 'Checked on GitHub every 6 hours. Updating is done on the server, with the commands below.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('check')->label('Check now')->icon('ri-refresh-line')->color('gray')->action(function () {
            Paywarr::updateStatus(true);
            Paywarr::paymenterStatus(true);
        })];
    }

    public function content(Schema $schema): Schema
    {
        $sections = [];
        $commands = [];
        foreach (Paywarr::updateStatus() as $row) {
            $newer = Paywarr::hasUpdate($row);
            $prerelease = in_array($row['channel'] ?? 'stable', ['dev', 'beta'], true);
            $latestHelp = $prerelease
                ? ($newer ? __('The published channel version differs from the installed version. Check your configured Docker tag before updating.') : __('The published channel version matches the installed version.'))
                : ($newer ? 'A newer source version is available.' : 'Up to date.');
            $changes = '';
            foreach ($row['newer'] as $version => $markdown) {
                $changes .= '<h3 style="font-weight:700;margin:1rem 0 .3rem">' . e($version) . '</h3><div class="paywarr-md" style="opacity:.9">' . Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]) . '</div>';
            }
            $sections[] = Section::make($row['name'])->columns(['default' => 1, 'lg' => 3])->schema([
                TextEntry::make('i' . $row['name'])->label('Installed')->state($row['installed'])->helperText(ucfirst($row['channel'] ?? 'stable') . ' channel'),
                TextEntry::make('l' . $row['name'])->label($prerelease ? __('Published channel') : 'Newest')->state($row['latest'] ?? '—')->badge()->color($newer ? 'success' : 'gray')
                    ->helperText($row['error'] !== '' ? $row['error'] : $latestHelp),
                TextEntry::make('r' . $row['name'])->label('On GitHub')->state('github.com/' . $row['repo'])->url('https://github.com/' . $row['repo'], true),
                Text::make(new HtmlString($changes !== '' ? '<style>.paywarr-md ul{list-style:disc;padding-left:1.3rem}.paywarr-md li{margin:.2rem 0}.paywarr-md code{font-size:.85em}</style>' . $changes : ''))->columnSpanFull(),
            ]);
            if ($newer) {
                $commands[] = 'cd ' . $row['folder'] . ' && git pull && bash install.sh /opt/paymenter';
            }
        }
        $sections[] = $this->paymenterSection();
        if ($commands && Paywarr::inDocker()) {
            $sections[] = Section::make('Update the Docker image')->schema([Text::make(new HtmlString(
                'Check that an image for your configured channel has been published. Back up, then apply it: in Unraid <strong>Docker → Check for Updates → apply update</strong>; '
                . 'with docker compose <code>docker compose pull &amp;&amp; docker compose up -d</code>.'))]);
        } elseif ($commands) {
            $commands[] = 'cd /opt/paymenter && sudo -u www-data XDG_CONFIG_HOME=/tmp php artisan optimize:clear';
            $commands[] = 'sudo systemctl restart php8.3-fpm paymenter';
            $sections[] = Section::make('Update on the server')->description('Adjust the folders if yours differ.')->schema([
                Text::make(new HtmlString('<pre style="white-space:pre-wrap;font-size:.85rem;padding:.8rem 1rem;border-radius:.6rem;background:rgba(127,127,127,.15)">' . e(implode("\n", $commands)) . '</pre>')),
            ]);
        }

        return $schema->components($sections ?: [Section::make()->schema([Text::make('Nothing to check.')])]);
    }

    /** Paymenter itself: installed, newest, and whether Paywarr was checked with the newest. */
    private function paymenterSection(): Section
    {
        $p = Paywarr::paymenterStatus();
        $newer = $p['latest'] !== null && $p['installed'] !== '' && version_compare($p['latest'], $p['installed'], '>');
        [$color, $text] = match (true) {
            $p['error'] !== '' => ['gray', $p['error']],
            $p['explicit_broken'] => ['danger', __('This version is explicitly blocked for release. Review compatibility before updating.')],
            $p['state'] === 'blocked' && !$newer && $p['latest'] === $p['installed'] => ['info', __('Already installed. A recorded candidate check failed or did not complete on its tested revision. This is not a runtime health check or stable approval.')],
            $p['state'] === 'blocked' => ['danger', __('The compatibility gate blocked this candidate. Stay on the verified image.')],
            !$newer => ['gray', 'No newer upstream version detected.'],
            $p['state'] === 'release_approved' => ['success', 'Listed for release review. Verify that an image for your channel has actually been published.'],
            $p['state'] === 'candidate_passed' => ['info', 'Candidate tests passed. Release approval is still required.'],
            default => ['warning', 'No verified compatibility result yet. Keep the existing version.'],
        };
        $how = Paywarr::inDocker()
            ? 'Never update Paymenter inside the Paywarr container. Keep a pre-update database and appdata backup, record the current image digest, and update only to a verified published image for your channel.'
            : 'Back up the database, encryption key and uploaded files. Follow the verified release instructions before updating Paymenter.';
        $evidenceHelp = $p['evidence_error'];
        if (!empty($p['evidence_revision']) && !empty($p['evidence_result'])) {
            $evidenceHelp = __('Result: :result · Tested revision: :revision. Not a check of the installed container.', ['result' => $p['evidence_result'], 'revision' => substr($p['evidence_revision'], 0, 12)]);
        }
        $evidence = TextEntry::make('paymenterEvidence')->label(__('Recorded candidate check (UTC)'))
            ->state($p['checked_at'] ?: 'Not recorded')->helperText($evidenceHelp);
        if ($p['run_id'] !== '') {
            $evidence->url('https://github.com/paywarr/Paywarr/actions/runs/' . $p['run_id'], true);
        }

        return Section::make('Paymenter Compatibility Center')->description('Candidate tests and channel release approvals are separate. A passed test does not publish an image.')
            ->columns(['default' => 1, 'lg' => 3])->schema([
                TextEntry::make('paymenterInstalled')->label('Installed')->state($p['installed'] !== '' ? $p['installed'] : '—'),
                TextEntry::make('paymenterLatest')->label('Latest upstream')->state($p['latest'] ?? '—')->badge()->color($color)->helperText($text),
                TextEntry::make('paymenterTested')->label(__('Approved versions for release review'))->state($p['tested'] !== [] ? implode(', ', array_slice(array_reverse($p['tested']), 0, 5)) : '—')
                    ->helperText(__('This public approval list can be older than the installed version.')),
                $evidence,
                TextEntry::make('paymenterPolicy')->label('Release protection')->state('Pinned version; separate approval'),
                TextEntry::make('paymenterRecovery')->label('Recovery guide')->state('Backup and restore')->url('https://github.com/paywarr/Paywarr/blob/develop/docs/paymenter-compatibility.md', true),
                Text::make($how)->columnSpanFull(),
            ]);
    }
}
