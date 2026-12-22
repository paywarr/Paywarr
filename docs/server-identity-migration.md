# Server identity migration (#150)

## Phase 1 — inventory and preservation fixture

Current develop at `1853c675ff138f89d68ad91d598e54d1ccc6011d` uses the pinned
Paymenter v1.6.1 development candidate (see `paymenter-candidate.json`).
This is a preparation phase: it does not rename a class, database row, route,
property, cache key, or queue payload. Production activation and stable approval
are not implied.

| Contract | Existing source | Migration rule |
| --- | --- | --- |
| Extension discovery and instantiation | [Paymenter v1.6.1 ExtensionHelper](https://github.com/Paymenter/Paymenter/blob/v1.6.1/app/Helpers/ExtensionHelper.php) (`getAvailableExtensions`, `getExtension`); Composer PSR-4 maps `Paymenter\\Extensions\\` to `extensions/` | Filesystem and classmap discovery must expose one server extension; a discoverable legacy class and canonical class together would duplicate it. |
| Persisted server ID | [Server](https://github.com/Paymenter/Paymenter/blob/v1.6.1/app/Models/Server.php) uses the extensions table (type server); [Extension](https://github.com/Paymenter/Paymenter/blob/v1.6.1/app/Models/Extension.php) uses the stored extension name in path/namespace and owns polymorphic settings | Update only the extension discriminator after staging compatible classes; never recreate server rows or renumber IDs, products, or settings. Inspect soft-deleted and conflicting rows explicitly. |
| Boot and native jobs | [AppServiceProvider](https://github.com/Paymenter/Paymenter/blob/v1.6.1/app/Providers/AppServiceProvider.php) deduplicates boot by stored extension name; [CreateJob](https://github.com/Paymenter/Paymenter/blob/v1.6.1/app/Jobs/Server/CreateJob.php) uses a native Service model and ExtensionHelper | Mixed names can boot twice. Stop all writers/workers during cutover; verify queued native jobs follow the current server identity. |
| Paywarr queued classes | `extensions/Servers/Paywarr/Jobs/QueueHeartbeat.php` has the legacy namespace | Preserve deserialization compatibility for old serialized class names, or explicitly drain/reconcile before migration. Never automatically retry or delete failed jobs. Historical paths and errors are immutable. |
| Install/runtime | `docker/Dockerfile`, `docker/entrypoint.sh`, `install.sh`, `tools/phpstan.sh`, `tools/paymenter-server-label.sh` | All entry points and tests must agree on canonical runtime path and migration order; account for extensions_default restoration and Composer caches. |
| Persisted properties, routes and theme hooks | `Paywarr.php` contains grant keys such as `wizarr_invitation_id` and `wizarr_users`; `routes.php`, theme bindings and signed links use legacy internal contracts | Keep existing keys/readers and signed/deep links until an explicitly verified compatibility strategy exists. Do not global search-and-replace persisted values or change user-facing behavior. |

### Read-only inventory

`tools/server-identity-audit.php` exposes `paywarrServerIdentityAudit(PDO $db)`.
Use on a disposable DB copy or a separately configured read-only connection.
For a disposable Paywarr container, copy the file to /tmp and run:

```sh
docker cp tools/server-identity-audit.php Paywarr-test:/tmp/server-identity-audit.php
docker exec -w /app Paywarr-test sh -c '. /usr/local/bin/paywarr-env; php artisan tinker --execute="require \"/tmp/server-identity-audit.php\"; echo json_encode(paywarrServerIdentityAudit(\\Illuminate\\Support\\Facades\\DB::connection()->getPdo()), JSON_PRETTY_PRINT);"'
```

The function executes only SELECTs. It reports counts (not settings values,
customer details, queue contents, or exception text), including soft-deleted
server records, linked products/services, legacy keys, and default database
queue payload references. It never unserializes queue data. The surrounding
application bootstrap is not guaranteed read-only; prefer a copy. Custom or
external queues, opaque/encrypted payloads, and other serialized class references
need separate inventory. A zero legacy count does not establish migration safety.

### Regression gate

`docker/upgrade-test.sh` now extends the existing real SQLite/MariaDB business
upgrade fixture: server and product IDs, encrypted server setting bytes,
single native discoverability, real delayed QueueHeartbeat payload and its
synthetic failed-job history are compared before upgrade, after upgrade,
restart and backup rollback. Only the deliberately synthetic job is
deserialized (allowlisted), never run; it uses a private fixture queue with a
future availability time. The fixture proves unchanged legacy compatibility,
not a canonical migration. Current candidate CI must pass before any merge.

### Phase 2 preparation — one-time discriminator cutover rehearsal

The owner currently operates the only Paywarr installation. Prefer a single
maintenance window with a verified backup and a transactional in-place change,
rather than a permanent dual-discovery or broad data-rewrite layer.

`tools/server-identity-migrate.php` implements the narrow discriminator
operation against the real Paymenter extensions table. It must run inside a
caller-owned transaction, after stopping writers/workers and staging a
compatible canonical runtime. It includes soft-deleted servers, refuses
mixed identities or unexpected case spellings before writes, and changes only
the discriminator. Re-running on canonical records is a no-op.

The SQLite/MariaDB upgrade gate rehearses it on the restored disposable
installation only, never commits it, asserts that server IDs and other server
columns, linked products/services, encrypted settings, grant keys and queued
and failed job bytes are unchanged, checks conflict rejection and idempotence,
then verifies the original snapshots after rollback. It is not a production
entrypoint or an activated upgrade; the canonical runtime and end-to-end
cutover still require verification.

### Phase 2B — isolated canonical runtime and old-job rehearsal

After baseline verification and before the longer upgrade/restart/restore
cycle, the upgrade gate exports only its synthetic delayed heartbeat payload
and starts a fresh networkless container from the exact candidate, without a
database or persistent application volumes. The test-only
`tools/server-identity-runtime-stage.php` stages the actual server source
under `extensions/Servers/Paywarr/Paywarr.php` by copying the isolated tree
and removing the legacy fixture path (avoiding cross-device directory renames
on Docker overlay filesystems), rewrites only the namespace
and root class references, and installs two explicit class aliases (old
root and old heartbeat) in that test process. Native Paymenter discovery
must expose one canonical server; native lookup by either name must resolve
to the same canonical root. The fixture's original serialized heartbeat must
rehydrate to the canonical class and execute against an in-memory cache.
New heartbeat serialization must name the canonical class. The preserved
legacy jobs and failed-job history on the restored installation remain
untouched.

This deliberately does not boot DB-dependent providers or change the
installed extension, entrypoint, persistent discriminator, live queue,
legacy grant keys or signed routes. It is an isolated source rehearsal, not
a production source rewrite tool or a substitute for the final committed
cutover and real worker/boot verification.

### Next phases (not implemented)

1. Convert the actual repository runtime, Docker/installer/PHPStan paths and
   dependent extensions to the rehearsed canonical identity; wire explicit
   legacy compatibility outside discovery, and verify real application boot
   exactly once. Preserve internal grant keys and route contracts.
2. Wire the rehearsed discriminator operation into the actual maintenance-mode
   cutover after runtime staging; verify committed migration and rollback.
   Retain internal legacy property/route compatibility until separately tested.
3. Extend the real upgrade gate to expect the intended canonical identity
   while verifying unchanged IDs, secrets, job payloads, user/provider flows,
   deep links, restart and backup rollback. Cover actual worker rehydration
   and safe execution of controlled synthetic jobs. Review logs separately.
4. Require owner approval of the tested develop candidate. No main/stable/latest
   changes or production migration before verification.
