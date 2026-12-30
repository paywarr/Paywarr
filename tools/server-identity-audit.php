<?php

declare(strict_types=1);

/**
 * Read-only inventory for #150. Run against a disposable copy/read-only DB.
 * No application models, serialized object loading, payload or secret output.
 * Covers the default Paymenter database queue, not external/custom queues.
 */
function paywarrServerIdentityAudit(PDO $db): array
{
    $count = static function (string $sql) use ($db): int {
        return (int) $db->query($sql)->fetchColumn();
    };
    $scope = "type = 'server' AND extension IN ('Wizarr', 'Paywarr')";
    $ids = "SELECT id FROM extensions WHERE $scope";
    $result = [
        'legacy_servers' => $count("SELECT COUNT(*) FROM extensions WHERE type = 'server' AND extension = 'Wizarr' AND deleted_at IS NULL"),
        'canonical_servers' => $count("SELECT COUNT(*) FROM extensions WHERE type = 'server' AND extension = 'Paywarr' AND deleted_at IS NULL"),
        'deleted_server_records' => $count("SELECT COUNT(*) FROM extensions WHERE $scope AND deleted_at IS NOT NULL"),
        'linked_products' => $count("SELECT COUNT(*) FROM products WHERE server_id IN ($ids)"),
        'linked_services' => $count("SELECT COUNT(*) FROM services WHERE product_id IN (SELECT id FROM products WHERE server_id IN ($ids))"),
        'legacy_property_keys' => $count("SELECT COUNT(*) FROM properties WHERE SUBSTR(LOWER(" . ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`key`' : '"key"') . "), 1, 7) = 'wizarr_'"),
    ];
    // These are account/extension settings, not property values.
    $stmt = $db->prepare("SELECT COUNT(*) FROM settings WHERE settingable_id IN ($ids) AND settingable_type IN (?, ?)");
    $stmt->execute(['App\\Models\\Server', 'App\\Models\\Extension']);
    $result['linked_server_settings'] = (int) $stmt->fetchColumn();

    $oldNamespace = 'Paymenter\\Extensions\\Servers\\Wizarr\\';
    foreach (['jobs', 'failed_jobs'] as $table) {
        $summary = ['rows' => 0, 'legacy_class_reference' => 0, 'native_server_job' => 0, 'opaque_or_invalid' => 0];
        // Inspect only the payload text; do not unserialize data or expose it.
        $rows = $db->query("SELECT payload FROM $table");
        while (($raw = $rows->fetchColumn()) !== false) {
            $summary['rows']++;
            $payload = json_decode((string) $raw, true);
            $command = $payload['data']['command'] ?? null;
            $name = $payload['data']['commandName'] ?? null;
            if (!is_string($command) || !is_string($name) || !preg_match('/^O:\d+:"/', $command)) {
                $summary['opaque_or_invalid']++;
            }
            if ((is_string($name) && str_starts_with($name, $oldNamespace)) || (is_string($command) && str_contains($command, $oldNamespace))) {
                $summary['legacy_class_reference']++;
            }
            if (is_string($name) && str_starts_with($name, 'App\\Jobs\\Server\\')) {
                $summary['native_server_job']++;
            }
        }
        $rows->closeCursor();
        $result[$table] = $summary;
    }
    $result['scope'] = 'default database queue only; opaque/encrypted payloads and external queues require separate review';

    return $result;
}
