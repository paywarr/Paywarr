<?php

namespace Paymenter\Extensions\Servers\Paywarr;

/**
 * How far a request is, step by step, from what the request service said and nothing else: asked, approved, handled by
 * Sonarr or Radarr, downloaded, imported, ready. A step nobody reported is "unknown" and says so; it is never guessed
 * from the steps around it. Names of releases, files and paths are for staff and never come this far.
 */
final class RequestSteps
{
    public const CSS = '.pw-steps{display:flex;flex-wrap:wrap;gap:.4rem 1.1rem;margin:.55rem 0 0;padding:0;list-style:none;font-size:.82rem;line-height:1.35}'
        . '.pw-steps li{position:relative;padding-left:1.15rem}.pw-steps li::before{content:"";position:absolute;left:0;top:.28em;width:.6rem;height:.6rem;box-sizing:border-box;border-radius:50%;border:2px solid currentColor;opacity:.45}'
        . '.pw-steps [data-state=done]::before{background:currentColor;opacity:.75}.pw-steps [data-state=now]{font-weight:650}.pw-steps [data-state=now]::before{border-color:hsl(var(--color-primary));background:hsl(var(--color-primary));opacity:1}'
        . '.pw-steps [data-state=failed]::before{border-radius:1px;background:currentColor;opacity:1}.pw-steps [data-state=unknown]::before{border-style:dashed}.pw-steps small{font-size:inherit;font-weight:400;display:block}';

    /** The steps as a list, for a shared page. */
    public static function html(array $steps): string
    {
        $words = ['done' => 'done', 'now' => 'now', 'todo' => 'not yet', 'failed' => 'stopped here', 'unknown' => ''];

        return '<ol class="pw-steps">' . implode('', array_map(fn ($s) => '<li data-state="' . e($s['state']) . '"' . ($s['state'] === 'now' ? ' aria-current="step"' : '') . '>' . e($s['name'])
            . ($words[$s['state']] !== '' ? '<span class="sr-only">: ' . e(Paywarr::t($words[$s['state']])) . '</span>' : '') . ($s['text'] !== '' ? '<small>' . e($s['text']) . '</small>' : '') . '</li>', $steps)) . '</ol>';
    }

    /**
     * $request: a row of myRequests(). "downloads" (SeerrClient): null or [] when nothing is reported, which is not
     * "nothing happens": the shop's Seerr may not read the queue.
     *
     * @return array<int, array{key: string, name: string, state: string, text: string, percent: ?int}> state: done, now, failed, todo or unknown
     */
    public static function of(array $request): array
    {
        $status = (string) ($request['status'] ?? '');
        $step = fn (string $key, string $state, string $text = '', ?int $percent = null) => ['key' => $key, 'name' => Paywarr::t(match ($key) {
            'asked' => 'Asked for', 'approved' => $state === 'done' ? 'Approved' : 'Approval', 'handled' => 'Sent on to be found', 'download' => 'Download', 'import' => 'Added to the library', default => 'Ready to watch',
        }), 'state' => $state, 'text' => $text !== '' ? $text : ($state === 'unknown' ? Paywarr::t('Not reported') : ''), 'percent' => $percent];
        $asked = $step('asked', 'done');

        if ($status === 'available') {
            // How it got there is not known: the title can have been added by hand.
            return [$asked, $step('ready', 'done')];
        }
        if (in_array($status, ['declined', 'cancelled'], true)) {
            return [$asked, $step('approved', 'failed', Paywarr::t($status === 'declined' ? 'Declined' : 'Cancelled'))];
        }
        if ($status === 'failed') {
            return [$asked, $step('approved', 'done'), $step('handled', 'failed', Paywarr::t('Could not be added'))];
        }
        if (!in_array($status, ['approved', 'processing', 'partial'], true)) {
            $known = in_array($status, ['pending', 'requested'], true);

            return [$asked, $step('approved', $known ? 'now' : 'unknown', $known ? Paywarr::t('Waiting for approval') : ''), ...array_map(fn ($key) => $step($key, 'todo'), ['handled', 'download', 'import', 'ready'])];
        }

        $approved = $step('approved', 'done');
        $ready = $status === 'partial' ? $step('ready', 'now', Paywarr::t('Partly ready')) : $step('ready', 'todo');
        $downloads = array_values(array_filter((array) ($request['downloads'] ?? []), 'is_array'));
        if ($downloads === []) {
            return [$asked, $approved, $step('handled', $status === 'approved' ? 'unknown' : 'done'), $step('download', 'unknown'), $step('import', 'unknown'), $ready];
        }

        $handled = $step('handled', 'done');
        $states = array_map(fn ($d) => strtolower((string) ($d['status'] ?? '')), $downloads);
        $size = array_sum(array_map(fn ($d) => max(0, (float) ($d['size'] ?? 0)), $downloads));
        $left = array_sum(array_map(fn ($d) => max(0, (float) ($d['left'] ?? 0)), $downloads));
        // 100 only when nothing is left, never by rounding.
        $percent = $size > 0 ? ($left > 0 ? min(99, (int) floor(100 * max(0, $size - $left) / $size)) : 100) : null;
        $all = fn (string ...$which) => array_diff($states, $which) === [];

        return match (true) {
            $all('completed') => [$asked, $approved, $handled, $step('download', 'done'), $step('import', 'now', Paywarr::t('Being added now')), $ready],
            $all('failed') => [$asked, $approved, $handled, $step('download', 'failed', Paywarr::t('The download failed')), $step('import', 'todo'), $ready],
            $all('failed', 'warning', 'paused', 'delay', 'downloadclientunavailable') => [$asked, $approved, $handled, $step('download', 'now', Paywarr::t('On hold'), $percent), $step('import', 'todo'), $ready],
            $all('queued') => [$asked, $approved, $handled, $step('download', 'now', Paywarr::t('In the queue')), $step('import', 'todo'), $ready],
            default => [$asked, $approved, $handled, $step('download', 'now', $percent !== null ? Paywarr::t(':percent % downloaded', ['percent' => $percent]) : Paywarr::t('Downloading'), $percent), $step('import', 'todo'), $ready],
        };
    }
}
