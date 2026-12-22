<?php

declare(strict_types=1);

// Real upstream Silo only; Paymenter model/HTTP shims are the existing scenario
// harness. No production credentials, media, accounts or external services.
require __DIR__.'/../bootstrap.php';
require __DIR__.'/../support.php';

use Paymenter\Extensions\Servers\Paywarr\Paywarr;
use Paymenter\Extensions\Servers\Paywarr\SiloClient;
use Paymenter\Extensions\Servers\Paywarr\WizarrException;

$url = (string) getenv('SILO_FIXTURE_URL');
if (!preg_match('#\Ahttp://127\.0\.0\.1:[0-9]{1,5}\z#D', $url)) {
    throw new RuntimeException('An isolated loopback fixture URL is required.');
}

function siloFixtureApi(string $method, string $path, ?array $body = null, ?string $key = null, int $attempt = 1): array
{
    global $url;
    $curl = curl_init($url.'/api/v2'.$path);
    $headers = ['Accept: application/json'];
    if ($key !== null) {
        $headers[] = 'Authorization: Bearer '.$key;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_THROW_ON_ERROR));
    }
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 30, CURLOPT_PROXY => '',
    ]);
    $retryAfter = '';
    curl_setopt($curl, CURLOPT_HEADERFUNCTION, static function ($curl, string $line) use (&$retryAfter): int {
        if (stripos($line, 'Retry-After:') === 0) {
            $retryAfter = trim(substr($line, strlen('Retry-After:')));
        }
        return strlen($line);
    });
    $raw = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    // Independent readback must also respect the real provider's burst budget.
    // Preserve all assertions and never replay setup, claim or creation.
    if ($method === 'GET' && $status === 429 && $attempt < 3 && ctype_digit($retryAfter) && (int) $retryAfter <= 5) {
        sleep(max(1, (int) $retryAfter));
        return siloFixtureApi($method, $path, $body, $key, $attempt + 1);
    }
    if (!is_string($raw) || $status < 200 || $status >= 300) {
        // Do not dump provider bodies, credentials or one-time invitation tokens.
        throw new RuntimeException("Silo fixture $method $path failed ($status)");
    }
    return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
}

$step = 'fresh instance';
try {
    ok(siloFixtureApi('GET', '/system/setup')['needs_setup'] === true, 'refuse any non-empty Silo');
    $step = 'bootstrap';
    $owner = siloFixtureApi('POST', '/auth/setup', [
        'username' => 'paywarr-fixture-admin', 'email' => 'admin@example.test',
        'password' => bin2hex(random_bytes(24)), 'create_default_profile' => true,
    ]);
    $key = siloFixtureApi('POST', '/admin/api-keys', [
        'label' => 'Paywarr disposable CI', 'scopes' => [],
    ], $owner['access_token'])['key'];
    ok(is_string($key) && str_starts_with($key, 'sa_'), 'native admin API key');
    unset($owner);
    $step = 'create group';
    $group = siloFixtureApi('POST', '/admin/access-groups', [
        'name' => 'Paywarr acceptance group', 'max_streams' => 5, 'requests_allowed' => false,
    ], $key);
    $groupId = (string) $group['id'];
    $client = new SiloClient($url, $key, $url);
    $config = ['backend' => 'silo', 'host' => $url, 'api_key' => $key, 'public_url' => $url, 'streams_over_limit' => 'stop'];
    $ext = silo($config);
    $settings = siloSettings(['silo_access_group_id' => $groupId, 'library_ids' => [], 'max_streams' => '3']);
    $step = 'product selector';
    $fields = array_column($ext->getProductConfig(), null, 'name');
    ok(in_array(['value' => $groupId, 'label' => 'Paywarr acceptance group'],
        $fields['silo_access_group_id']['options'], true), 'real group discovered in product selector');
    echo "SILO-PRODUCT-GROUP-OK\n";

    $step = 'invitation and account';
    $service = service(3201, 'subscriber@example.test');
    $service->configs = [Paywarr::REQUESTS_OPTION => '20/30'];
    $service->status = 'active';
    $service->product = (object) ['server' => (object) ['id' => 32, 'extension' => 'Paywarr', 'settings' => $config], 'settings' => $settings];
    $issued = $ext->createServer($service, $settings, props($service));
    $token = parse_url($issued['invite_url'], PHP_URL_FRAGMENT);
    ok(is_string($token) && $token !== '', 'real invitation fragment present');
    $claim = siloFixtureApi('POST', '/invitations/accept', [
        'token' => $token, 'email' => 'subscriber@example.test', 'password' => bin2hex(random_bytes(24)),
    ]);
    same('accepted', $claim['status'], 'real account accepted');
    unset($token, $claim, $issued);
    $accounts = $client->users();
    $matches = array_values(array_filter($accounts, fn ($account) => $account['email'] === 'subscriber@example.test'));
    ok(count($matches) === 1, 'exactly one ordinary account');
    $id = (int) $matches[0]['id'];
    $account = fn () => siloFixtureApi('GET', '/admin/users/'.$id, null, $key);
    $limit = fn () => siloFixtureApi('GET', '/admin/request-users/'.$id.'/limit', null, $key);
    same($groupId, (string) $account()['access_group_id'], 'real accepted account in selected group');
    echo "SILO-INVITATION-GROUP-OK\n";

    $step = 'hourly reconciliation without customer visit';
    $ext->reconcileSeerr([$service]);
    $row = $account();
    same(true, $row['requests_allowed'], 'native requests account override');
    same(true, $row['effective_policy']['requests_allowed'], 'effective requests permitted');
    $quota = $limit();
    same(['custom', 20, 30], [$quota['limit_mode'], $quota['max_requests'], $quota['window_days']], 'native request quota');
    same(3, $row['max_streams'], 'native account stream override');
    same(3, $row['effective_policy']['max_streams'], 'effective Silo stream limit without monitors');
    echo "SILO-QUOTA-AND-STREAM-POLICY-OK\n";

    $step = 'change quota and stream cap';
    $service->configs = [Paywarr::REQUESTS_OPTION => 'unlimited'];
    $settings['max_streams'] = '1';
    $service->product->settings = $settings;
    $ext->syncSeerr($service, $settings, props($service), 'active');
    $step = 'read back unlimited quota';
    same('unlimited', $limit()['limit_mode'], 'native unlimited quota');
    echo "SILO-QUOTA-CHANGE-OK\n";
    $step = 'read back changed stream cap';
    same(1, $account()['effective_policy']['max_streams'], 'downgraded effective cap');

    $step = 'remove cap';
    unset($settings['max_streams']);
    $service->product->settings = $settings;
    $ext->syncSeerr($service, $settings, props($service), 'active');
    $step = 'read back restored stream cap';
    $row = $account();
    same(null, $row['max_streams'], 'restore original inherited account policy');
    same(5, $row['effective_policy']['max_streams'], 'restore group effective cap');
    echo "SILO-REAL-ACCOUNT-CONTRACT-OK\n";
} catch (Throwable $e) {
    // All values are synthetic, but avoid echoing exception bodies, tokens or passwords.
    // Report only a bounded status/method/path and never the provider body or exception text.
    $context = '';
    if ($e instanceof WizarrException) {
        $context = ' status='.$e->status;
        if (preg_match('#\\b(GET|PUT) (/api/v2/admin/(?:users/[0-9]+|request-users/[0-9]+/limit))\\b#', $e->getMessage(), $match)) {
            $context .= ' '.$match[1].' '.$match[2];
        }
    }
    fwrite(STDERR, "Real Silo fixture failed at: $step (".get_class($e).")$context\n");
    exit(1);
}
