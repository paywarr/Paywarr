<?php

namespace Paymenter\Extensions\Servers\Paywarr\Concerns;

use Paymenter\Extensions\Servers\Paywarr\AccessControl\AdmissionStore;
use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Server;
use App\Events\Service\Created as ServiceCreated;
use App\Events\InvoiceItem\Creating as InvoiceItemCreating;
use App\Events\InvoiceTransaction\Updated as TransactionUpdated;
use App\Events\ServiceUpgrade\Updated as ServiceUpgradeUpdated;
use App\Jobs\Server\SuspendJob;
use App\Jobs\Server\UnsuspendJob;
use App\Exceptions\DisplayException;
use App\Helpers\ExtensionHelper;
use App\Helpers\NotificationHelper;
use App\Models\Property;
use App\Models\Service;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use App\Actions\Auth\Login as LoginAction;
use Filament\Notifications\Notification as AdminNotification;
use Laravel\Socialite\Facades\Socialite;
use SocialiteProviders\Discord\Provider as DiscordProvider;
use Throwable;
use Paymenter\Extensions\Servers\Paywarr\Connections;
use Paymenter\Extensions\Servers\Paywarr\DiscordClient;
use Paymenter\Extensions\Servers\Paywarr\DiscordException;
use Paymenter\Extensions\Servers\Paywarr\SeerrClient;
use Paymenter\Extensions\Servers\Paywarr\SeerrException;
use Paymenter\Extensions\Servers\Paywarr\ShopGate;
use Paymenter\Extensions\Servers\Paywarr\SiloClient;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Paymenter\Extensions\Servers\Paywarr\WizarrException;

/** The safety net for failed suspensions, and alerts. Part of Wizarr (Paywarr); uses its constants and helpers. */
trait Health
{
    /* ------------------------------------------------------------------
     | Safety net: finish suspensions and terminations that failed
     * ----------------------------------------------------------------- */

    /**
     * Runs every hour. Paymenter marks a service suspended or cancelled even
     * when the call to Wizarr failed, and never tries again - so the customer
     * would keep watching. suspendServer()/terminateServer() leave a marker
     * while they work; whatever still carries one is retried here.
     *
     * Only services with a marker are touched, so a healthy service never
     * gets repeated calls.
     *
     * @param  iterable<Service>|null  $services  for tests; defaults to the database
     * @param  callable|null  $run  for tests; defaults to Paymenter's ExtensionHelper
     * @return array{retried: int, failed: int}
     */
    public function retryPending(?iterable $services = null, ?callable $run = null): array
    {
        $started = time();
        $databaseScan = $services === null;
        $services ??= Service::whereHas('properties', fn ($query) => $query->where('key', self::PROP_PENDING))
            ->whereHas('product.server', fn ($query) => $query->where('extension', 'Paywarr'))->get();
        $run ??= fn (string $action, Service $service) => $action === 'suspend'
            ? ExtensionHelper::suspendServer($service)
            : ExtensionHelper::terminateServer($service);

        $retried = 0;
        $failed = 0;
        $errors = [];

        foreach ($services as $service) {
            // The scan may precede a renewal or cancellation by several seconds.
            // Re-read before deciding; this narrows the race, not a distributed lock.
            try {
                $service->refresh();
                if ($databaseScan && $service->product?->server?->extension !== 'Paywarr') {
                    continue;
                }
            } catch (Throwable $e) {
                $failed++;
                $errors[$service->id] = 'Could not verify the current subscription state.';
                Log::warning('Paywarr: retry skipped for service ' . $service->id . ' because its current state could not be read (' . get_class($e) . ').');
                continue;
            }
            $pending = $this->propertyValue($service, self::PROP_PENDING);

            // Must still match what Paymenter wants: paid again means leave it.
            $wanted = match ($service->status) {
                'suspended' => 'suspend',
                'cancelled' => 'terminate',
                default => null,
            };

            if ($wanted === null || $pending !== $wanted) {
                $this->setProperty($service, self::PROP_PENDING, '', null);

                continue;
            }

            try {
                $run($pending, $service);
                $retried++;
                Log::info('Paywarr: finished the ' . $pending . ' of service ' . $service->id . ' on retry.');
            } catch (Throwable $e) {
                $failed++;
                $errors[$service->id] = self::lifecycleFailure($e);
                Log::warning('Paywarr: ' . $pending . ' of service ' . $service->id . ' still fails, will retry: ' . self::lifecycleFailure($e));
            }
        }

        try {
            Cache::put('paywarr:retry-pending:summary', [
                'started_at' => $started, 'finished_at' => time(), 'retried' => $retried, 'failed' => $failed,
            ], 7 * 86400);
        } catch (Throwable) {
            // Diagnostics must not interrupt the remaining hourly tasks.
        }

        return ['retried' => $retried, 'failed' => $failed, 'errors' => $errors];
    }

    /* ------------------------------------------------------------------
     | Alerts
     * ----------------------------------------------------------------- */

    /** The same alert is repeated once a day while it lasts, not every hour. */
    private const ALERT_REPEAT_SECONDS = 86400;

    /** Provider messages may include credentials, reset links or customer data. */
    private static function lifecycleFailure(Throwable $error): string
    {
        if ($error instanceof WizarrException && $error->status >= 400 && $error->status <= 599) {
            return 'Provider returned HTTP ' . $error->status . '.';
        }

        return 'Access operation failed.';
    }

    /** Last completed retry stage, not a guarantee of current queue health. */
    public static function retryPendingSummary(): ?array
    {
        try {
            $value = Cache::get('paywarr:retry-pending:summary');

            return is_array($value) && isset($value['started_at'], $value['finished_at'], $value['retried'], $value['failed']) ? $value : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * What needs a person, from the hourly run. Empty when all is well.
     *
     * @param  array{failed?: int, errors?: array<int, string>}  $retry  retryPending()'s result
     * @param  iterable<Service>|null  $active  active services; defaults to all of them
     * @return string[]
     */
    public function healthProblems(array $retry, ?iterable $active = null, ?int $now = null): array
    {
        $now ??= time();
        $problems = [];

        $errors = $retry['errors'] ?? [];
        if ($errors) {
            $problems[] = count($errors) . ' suspension(s) or cancellation(s) keep failing (service ' . $this->serviceList(array_keys($errors))
                . '), so those customers still have access. Last error: ' . $this->shorten((string) end($errors));
        }

        try {
            $this->client()->status();
        } catch (Throwable $e) {
            $problems[] = 'The media server cannot be reached: ' . $this->shorten(self::lifecycleFailure($e));
        }

        $active ??= Service::where('status', Service::STATUS_ACTIVE)->with(['properties', 'product.server'])->get();
        $stuck = [];
        foreach ($active as $service) {
            if ($service->product?->server?->extension !== 'Paywarr') {
                continue;
            }
            $properties = ExtensionHelper::getServiceProperties($service);
            $since = $service->updated_at?->getTimestamp();
            if (!$this->hasGrants($properties) && $since !== null && $now - $since > self::PREPARING_FOR_SECONDS) {
                $stuck[] = $service->id;
            }
        }
        if ($stuck) {
            $problems[] = count($stuck) . ' paid subscription(s) have had no invitation for over 15 minutes (service ' . $this->serviceList($stuck)
                . '). Is Paymenter\'s queue worker running? The reason is usually in Admin -> Other -> Failed Jobs, or in the log.';
        }
        // Media servers down (Service status), with Tracearr's reason when it gives one.
        foreach (self::storeGet('status_servers', []) as $server) {
            if (empty($server['up'])) {
                $problems[] = ($server['name'] ?? 'A server') . ' is down' . (!empty($server['since']) ? ' since ' . date('M j, H:i', (int) $server['since']) : '')
                    . (($server['reason'] ?? '') !== '' ? ': ' . $this->shorten((string) $server['reason']) : '') . '.';
            } elseif (!empty($server['doubted'])) {
                $problems[] = $server['name'] . ' answers Paywarr, but the program with your statistics (Tracearr or Tautulli) says it is down. Check the server\'s address and sign-in there, or plays are not counted.';
            }
        }
        foreach (array_filter(self::challenges(), fn ($c) => self::challengeWaits($c, $now)) as $challenge) {
            $problems[] = 'The challenge "' . $challenge['title'] . '" has ended, but there were more plays than can be read at once. Look at it under Paywarr -> Challenges and give the prizes.';
        }
        array_push($problems, ...$this->unlinkedServers());

        return $problems;
    }

    /**
     * Posts problems to the Discord webhook (once a day while they last, at
     * once when they change, and once more when they are gone) and opens the
     * heartbeat URL. Never throws: alerts must not break the hourly run.
     *
     * @param  callable|null  $send  for tests: fn (string $method, string $url, array $body)
     * @return string|null  what was posted, if anything
     */
    public function reportHealth(array $retry, ?iterable $active = null, ?callable $send = null, ?int $now = null): ?string
    {
        $now ??= time();
        $send ??= $this->alertSender();
        $posted = null;

        try {
            $problems = $this->healthProblems($retry, $active, $now);
            $webhook = trim((string) $this->config('alert_webhook'));
            $last = Cache::get('wizarr:alert');
            $digest = $problems ? md5(implode("\n", array_map(fn ($p) => preg_replace('/\d+/', '#', $p), $problems))) : null;

            if ($problems && (!$last || $last['digest'] !== $digest || $now - $last['at'] >= self::ALERT_REPEAT_SECONDS)) {
                $posted = "**Paywarr needs a look**\n- " . implode("\n- ", $problems);
            } elseif (!$problems && $last) {
                $posted = '**Paywarr: all good again.** The problems reported earlier are gone.';
            }

            if ($posted !== null && $webhook !== '') {
                // No pings: a customer's name in a message must not mention anyone.
                $this->answeredAlert('alerts', fn () => $send('post', $webhook, ['content' => $posted, 'username' => 'Paywarr', 'allowed_mentions' => ['parse' => []]]), 'The last alert arrived.', 'The last alert could not be delivered. Check the webhook.');
                if ($problems) {
                    Cache::put('wizarr:alert', ['digest' => $digest, 'at' => $now], 2 * self::ALERT_REPEAT_SECONDS);
                } else {
                    Cache::forget('wizarr:alert');
                }
            }
        } catch (Throwable $e) {
            Log::warning('Paywarr: could not send the alert (' . get_class($e) . '), will retry.');
        }

        $heartbeat = trim((string) $this->config('heartbeat_url'));
        if ($heartbeat !== '') {
            try {
                $this->answeredAlert('heartbeat', fn () => $send('get', $heartbeat, []), 'It answers.', 'The monitor did not answer the last time it was opened. Check the address.');
            } catch (Throwable $e) {
                Log::warning('Paywarr: heartbeat URL did not answer (' . get_class($e) . ').');
            }
        }

        return $posted;
    }

    /**
     * Runs every minute. Pages answering 500 (Security\PageErrors): one
     * Discord alert when 5 or more failed within 10 minutes (again after 6
     * hours if it goes on), and one more when none has failed for 30 minutes.
     *
     * @param  callable|null  $send  for tests: fn (string $method, string $url, array $body)
     * @return string|null  what was posted, if anything
     */
    public function reportPageErrors(?callable $send = null, ?int $now = null): ?string
    {
        $now ??= time();
        $posted = null;
        try {
            $errors = \Paymenter\Extensions\Servers\Paywarr\Security\PageErrors::recent(600, $now);
            $alerted = Cache::get('wizarr:page-errors-alert');
            if (count($errors) >= 5 && (!is_array($alerted) || $now - (int) $alerted['at'] >= 6 * 3600)) {
                $last = end($errors);
                $posted = '**Paywarr: the shop is answering errors.** ' . count($errors) . ' pages answered 500 in the last 10 minutes. The last: '
                    . $last['method'] . ' ' . $last['path'] . ' (' . $last['error'] . '). The full error is in Paymenter\'s log; Paywarr -> Checks has a summary.';
            } elseif (is_array($alerted) && \Paymenter\Extensions\Servers\Paywarr\Security\PageErrors::recent(1800, $now) === []) {
                $posted = '**Paywarr: pages answer normally again.** No page has failed for 30 minutes.';
            }

            $webhook = trim((string) $this->config('alert_webhook'));
            if ($posted !== null && $webhook !== '') {
                ($send ?? $this->alertSender())('post', $webhook, ['content' => $posted, 'username' => 'Paywarr', 'allowed_mentions' => ['parse' => []]]);
                if (count($errors) >= 5) {
                    Cache::put('wizarr:page-errors-alert', ['at' => $now], 2 * 86400);
                } else {
                    Cache::forget('wizarr:page-errors-alert');
                }
            }
        } catch (Throwable $e) {
            Log::warning('Paywarr: could not send the page error alert (' . get_class($e) . '), will retry.');
        }

        return $posted;
    }

    /**
     * Runs every minute. New applications for shop access: one post for all since the last, at most every 10 minutes,
     * with how many wait and never who. Sent from here and not by the form, whose answer must not show what is known.
     *
     * @param  callable|null  $send  for tests: fn (string $method, string $url, array $body)
     */
    public function reportApplications(?callable $send = null, ?int $now = null): ?string
    {
        $now ??= time();
        $webhook = trim((string) $this->config('alert_webhook'));
        $store = new AdmissionStore;
        try {
            if ($webhook === '' || $store->mode() !== 'application') {
                return null;
            }
            $last = self::storeGet('applications_told', []);
            // Only whole seconds that are over, so none of the same second is missed.
            $newest = (int) ($store->recent(null, 1, 'pending')['items'][0]['created_at'] ?? 0);
            if ($newest <= (int) ($last['newest'] ?? 0) || $newest >= $now || $now - (int) ($last['at'] ?? 0) < 600) {
                return null;
            }
            $count = $store->pendingCount();
            $posted = '**Paywarr: new application for shop access.** ' . ($count === 1 ? '1 waits' : $count . ' wait') . ' for your answer: ' . rtrim((string) config('app.url'), '/') . '/admin/paywarr-shop-access';
            $this->answeredAlert('alerts', fn () => ($send ?? $this->alertSender())('post', $webhook, ['content' => $posted, 'username' => 'Paywarr', 'allowed_mentions' => ['parse' => []]]), 'The last alert arrived.', 'The last alert could not be delivered. Check the webhook.');
            self::storePut('applications_told', ['newest' => $newest, 'at' => $now]);

            return $posted;
        } catch (Throwable $e) {
            Log::warning('Paywarr: could not tell about new applications (' . get_class($e) . '), will retry.');

            return null;
        }
    }

    /** Sends, and keeps how it went for the list of how the shop is doing. What was wrong is still thrown. */
    private function answeredAlert(string $id, callable $send, string $good, string $bad): void
    {
        $ok = false;
        try {
            $send();
            $ok = true;
        } finally {
            try {
                Connections::remember($id, ['ok' => $ok, 'text' => $ok ? $good : $bad, 'with' => []]);
            } catch (Throwable $e) {
                report($e); // Not kept, but it was sent: it must not be sent again for that.
            }
        }
    }

    /** Posts to the alert webhook or opens the heartbeat URL. */
    private function alertSender(): callable
    {
        return function (string $method, string $url, array $body = []) {
            $request = \Illuminate\Support\Facades\Http::withHeaders(['User-Agent' => 'Paywarr'])->timeout(10)->withoutRedirecting();
            $response = $method === 'post' ? $request->post($url, $body) : $request->get($url);
            if ($response->status() < 200 || $response->status() >= 300) {
                throw new \RuntimeException('HTTP ' . $response->status());
            }
        };
    }

    /** "#3, #7, #9 and 2 more" */
    private function serviceList(array $ids): string
    {
        $shown = array_map(fn ($id) => '#' . $id, array_slice($ids, 0, 5));
        $more = count($ids) - count($shown);

        return implode(', ', $shown) . ($more > 0 ? ' and ' . $more . ' more' : '');
    }

    private function shorten(string $text): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));

        return mb_strlen($text) > 300 ? mb_substr($text, 0, 297) . '...' : $text;
    }
}
