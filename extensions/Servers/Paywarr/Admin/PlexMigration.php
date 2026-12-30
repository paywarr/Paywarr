<?php

namespace Paymenter\Extensions\Servers\Paywarr\Admin;

use App\Exceptions\DisplayException;
use App\Helpers\ExtensionHelper;
use App\Models\Product;
use App\Models\Server;
use App\Models\Service;
use Illuminate\Support\Facades\DB;
use Paymenter\Extensions\Servers\Paywarr\PlexReplacementPlan;
use Paymenter\Extensions\Servers\Paywarr\Paywarr;

/** One logical server, one confirmed migration. No remote revocations. */
final class PlexMigration
{
    public static function options(): array
    {
        $out = [];
        foreach (Server::query()->where('extension', 'Paywarr')->with('settings')->get() as $server) {
            $plan = PlexReplacementPlan::staged((int) $server->id);
            $config = Paywarr::serverSettings($server);
            if (($config['connection_type'] ?? $config['media_type'] ?? '') === 'plex'
                && ($plan['host'] ?? null) === strtolower(rtrim(trim((string) ($config['host'] ?? '')), '/'))
                && !empty($plan['id'])) {
                $out[$server->id . ':' . $plan['id']] = (string) $server->name;
            }
        }

        return $out;
    }

    /** Saved Plex connections, including those changed manually before a plan existed. */
    public static function unpreparedOptions(): array
    {
        $prepared = self::options();
        $out = [];
        foreach (Server::query()->where('extension', 'Paywarr')->with('settings')->get() as $server) {
            $config = Paywarr::serverSettings($server);
            if (($config['connection_type'] ?? $config['media_type'] ?? '') !== 'plex') {
                continue;
            }
            $id = (int) $server->id;
            $plan = PlexReplacementPlan::staged($id);
            if (!isset($prepared[$id . ':' . ($plan['id'] ?? '')])) {
                $out[$id] = (string) $server->name;
            }
        }

        return $out;
    }

    public static function prepare(int $serverId, string $oldHost): void
    {
        if (!isset(self::unpreparedOptions()[$serverId])) {
            throw new DisplayException('Choose an unprepared saved Plex connection.');
        }
        $server = Server::query()->with('settings')->findOrFail($serverId);
        (new Paywarr(Paywarr::serverSettings($server)))->adminPreparePlexReplacement($serverId, $oldHost);
    }

    private static function ids(mixed $raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : preg_split('/[\s,;]+/', $raw);
        }

        $raw = is_int($raw) ? [$raw] : $raw;
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $value) {
            if ((!is_string($value) && !is_int($value)) || !ctype_digit((string) $value) || (int) $value <= 0) {
                return [];
            }
            $ids[] = (int) $value;
        }
        return array_values(array_unique($ids));
    }

    /** Preview uses the staged inventory; execution verifies it against Plex. */
    public static function preview(string $target): array
    {
        if (!isset(self::options()[$target])) {
            throw new DisplayException('Save the replacement Plex connection first.');
        }
        [$id, $planId] = explode(':', $target, 2);
        $serverId = (int) $id;
        $plan = PlexReplacementPlan::staged($serverId);
        if (($plan['id'] ?? null) !== $planId) {
            throw new DisplayException('The replacement changed. Reopen this action.');
        }
        $rows = [];
        $products = Product::query()->whereHas('server', fn ($query) => $query->where('extension', 'Paywarr'))
            ->with(['settings'])->orderBy('id')->limit(501)->get();
        if ($products->count() > 500) {
            throw new DisplayException('Too many products for an interactive migration; use individual review.');
        }
        foreach ($products as $product) {
            $settings = ExtensionHelper::settingsToArray($product->settings);
            $primary = (int) $product->server_id === $serverId;
            $additional = !$primary && in_array($serverId, self::ids($settings['additional_server_ids'] ?? null), true);
            foreach ([0 => $primary, $serverId => $additional] as $scope => $included) {
                if (!$included) {
                    continue;
                }
                $current = $scope === 0 ? self::ids($settings['library_ids'] ?? null)
                    : PlexReplacementPlan::additionalSelection($settings['additional_library_ids'] ?? [], $serverId);
                $review = PlexReplacementPlan::productReview((int) $product->id, $scope);
                $rows[] = ['product' => (int) $product->id, 'name' => (string) $product->name, 'scope' => $scope,
                    'before' => $current, 'after' => PlexReplacementPlan::migrationSelection($current, $plan, $review),
                    'review' => $review];
            }
        }
        if (count($rows) > 30) {
            throw new DisplayException('More than 30 product mappings; use individual review to keep the preview complete.');
        }
        $productIds = array_values(array_unique(array_column($rows, 'product')));
        $active = Service::query()->where('status', 'active')->whereIn('product_id', $productIds)->count();
        $hash = hash('sha256', json_encode([$target, $plan, $rows], JSON_THROW_ON_ERROR));

        return ['server' => $serverId, 'plan' => $plan, 'rows' => $rows, 'active' => $active, 'hash' => $hash];
    }

    private static function inventory(array $libraries): array
    {
        $out = [];
        foreach ($libraries as $library) {
            $out[(int) $library['id']] = (string) $library['name'];
        }
        ksort($out);

        return $out;
    }

    /** Compare staged and fresh inventory, including names, before any write. */
    private static function livePlan(int $serverId, array $expected): array
    {
        $server = Server::query()->with('settings')->findOrFail($serverId);
        $plan = (new Paywarr(Paywarr::serverSettings($server)))->adminPlexReplacement($serverId);
        if (!$plan || ($plan['id'] ?? null) !== $expected['id']
            || self::inventory($plan['new']) !== self::inventory($expected['new'])) {
            throw new DisplayException('Plex identity or libraries changed. Review the replacement again before migrating.');
        }

        return $plan;
    }

    /** Each product/service has its own transaction so a retry never undoes unrelated work. */
    public static function apply(string $target, string $hash, bool $products, bool $customers, bool $overrides, string $actor): array
    {
        $preview = self::preview($target);
        if (!hash_equals($preview['hash'], $hash)) {
            throw new DisplayException('Product selections changed. Reopen the migration preview.');
        }
        $serverId = $preview['server'];
        $plan = self::livePlan($serverId, $preview['plan']);
        $result = ['products' => 0, 'customers' => 0, 'review' => [], 'remaining' => 0];
        $ready = [];
        foreach ($preview['rows'] as $row) {
            $scope = $row['scope'];
            $productId = $row['product'];
            try {
                $approved = DB::transaction(function () use ($row, $scope, $productId, $serverId, $plan, $products) {
                    $product = Product::query()->with(['server', 'settings'])->lockForUpdate()->findOrFail($productId);
                    if ($product->server?->extension !== 'Paywarr') {
                        return false;
                    }
                    $settings = ExtensionHelper::settingsToArray($product->settings);
                    if ($scope === 0 ? (int) $product->server_id !== $serverId
                        : !in_array($serverId, self::ids($settings['additional_server_ids'] ?? null), true)) {
                        return false;
                    }
                    $current = $scope === 0 ? self::ids($settings['library_ids'] ?? null)
                        : PlexReplacementPlan::additionalSelection($settings['additional_library_ids'] ?? [], $serverId);
                    $review = PlexReplacementPlan::productReview($productId, $scope);
                    if ($current !== $row['before'] || $review !== $row['review']) {
                        return false;
                    }
                    if (PlexReplacementPlan::approvedProduct($productId, $plan, $current, $scope)) {
                        return true;
                    }
                    if (!$products || !$row['after'] || PlexReplacementPlan::migrationSelection($current, $plan, $review) !== $row['after']) {
                        return false;
                    }
                    // Verify the exact plan is still current before modifying product settings.
                    self::livePlan($serverId, $plan);
                    $ids = $row['after'];
                    if ($scope === 0) {
                        $product->settings()->updateOrCreate(['key' => 'library_ids'], ['type' => 'string', 'value' => json_encode(array_map('strval', $ids))]);
                    } else {
                        $product->settings()->updateOrCreate(['key' => 'additional_library_ids'], ['type' => 'array',
                            'value' => json_encode(PlexReplacementPlan::replaceAdditionalSelection($settings['additional_library_ids'] ?? [], $serverId, $ids))]);
                    }
                    PlexReplacementPlan::rememberProduct($productId, $plan['id'], $current, $ids, $scope);
                    return true;
                });
                if ($approved) {
                    $ready[$productId][$scope] = true;
                    $result['products']++;
                } else {
                    $result['review'][] = 'Product #' . $productId . ($scope ? ' (additional)' : '') . ': review libraries.';
                }
            } catch (\Throwable) {
                $result['review'][] = 'Product #' . $productId . ': could not verify or save libraries.';
            }
        }
        if (!$customers || !$ready) {
            return $result;
        }
        // Keep interactive requests bounded. Remaining subscriptions can be
        // handled with the existing selected-customer recovery action.
        $eligible = Service::query()->where('status', 'active')->whereIn('product_id', array_keys($ready));
        $result['remaining'] = max(0, (clone $eligible)->count() - 50);
        $services = $eligible->orderBy('id')->limit(50)->get(['id', 'product_id', 'user_id']);
        foreach ($services->take(50) as $service) {
            try {
                $messages = DB::transaction(function () use ($service, $ready, $serverId, $plan, $overrides) {
                    $locked = Service::query()->with(['product.server.settings', 'product.settings', 'properties', 'user'])
                        ->lockForUpdate()->findOrFail($service->id);
                    self::livePlan($serverId, $plan);
                    $ext = (new Paywarr([]))->forService($locked);
                    $scopes = $ready[(int) $locked->product->id] ?? [];
                    $messages = [];
                    if (isset($scopes[0]) && (int) $locked->product->server_id === $serverId) {
                        $messages[] = $ext->adminRecoverPlexDefault($locked, $plan['id'], $overrides);
                    }
                    if (isset($scopes[$serverId])) {
                        $grant = (string) (1000000000 + $serverId);
                        // Only the exact existing additional grant, never invent a seat.
                        $matching = array_values(array_filter($ext->grantKeys(ExtensionHelper::getServiceProperties($locked)), fn ($key) => (int) $key === (int) $grant));
                        if ($matching !== [$grant]) {
                            throw new DisplayException('Additional grant is missing or has multiple seats; review individually.');
                        }
                        $messages[] = $ext->adminRecoverPlexAccess($locked, $plan['id'], [], $grant);
                    }
                    return $messages;
                });
                if ($messages) {
                    Paywarr::logAdmin($service->user, $service->id, 'Plex replacement: ' . implode(' ', $messages), $actor);
                    $result['customers']++;
                }
            } catch (DisplayException | \InvalidArgumentException $e) {
                $result['review'][] = 'Subscription #' . $service->id . ': ' . $e->getMessage();
            } catch (\Throwable) {
                $result['review'][] = 'Subscription #' . $service->id . ': verify connection and retry.';
            }
        }

        return $result;
    }
}
