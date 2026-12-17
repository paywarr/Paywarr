# Security policy

## Supported versions

Use the most recent published stable release for ordinary installations. Development and beta builds are intended only for isolated testing; they may contain regressions. Do not expose a test installation to production customer data or payment credentials.

## Reporting a vulnerability

Use GitHub's [Security tab](https://github.com/paywarr/Paywarr/security) and the private vulnerability reporting option if available. If private reporting is not enabled, request a private contact method through the repository without publishing vulnerability details. Do not post exploit details, credentials, API tokens, payment data or customer records in public issues.

Include the affected version, channel, deployment/database type, impact and reproducible steps with sanitized evidence. Keep reports limited to systems you own or have permission to test. No response-time guarantee is implied.

## Deployment

Use HTTPS, restricted admin access, least-privilege provider keys and tested backups. Update within your intended channel; never point an older image at a migrated database. See [Docker deployment](docker/README.md) and [compatibility and recovery](docs/paymenter-compatibility.md).
