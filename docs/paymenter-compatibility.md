# Paymenter compatibility protection

The Dockerfile pins the current Paymenter base, the only version Paywarr is tested in. Paymenter 1.5.9 was dropped on 2026-12-25; a shop that runs it is upgraded by the image. A newer upstream release is a **test candidate**, not an approved upgrade.

## Daily discovery

The Paymenter check is scheduled at 06:17 UTC once the workflow is on the default branch. Scheduled and manual runs check the exact develop revision and stable upstream tags. Prereleases and downgrades are rejected. A new candidate is resolved to a registry digest, built locally and tested: fresh install, browser/authentication, extension regression scenarios, PHPStan against the exact upstream image, Seasons (SQLite and MariaDB), Stats, upgrade and restoration from the pinned base on both databases, and critical fixable vulnerabilities. An upgrade PR changing the pin repeats these candidate-specific gates.

A separate reporting job updates a GitHub compatibility review issue and writes version-specific evidence to `compatibility-status/paymenter-status.json`. This branch is informational and is never a release source. Failed or cancelled checks do not approve anything. The discovery job has no registry write permissions and cannot change the approved base.

The upgrade is tested in two parts: the same Paywarr from the pinned Paymenter to the new one (`docker/upgrade-next.sh`), and the whole way
from the published 2.28.0 with rollback (`docker/upgrade-test.sh`). Both on SQLite and MariaDB.

## Automated candidate PR

After candidate gates pass and the exact tested develop revision is still current, a separate credentialed job can create one PR from `compat/paymenter-<version>-<source>` to develop. It changes only the Dockerfile pin and immutable evidence in `paymenter-candidate.json`; it does not execute the tested source, force-push, merge, or edit the stable approval list.

Repository setup: add the secret `PAYWARR_COMPAT_PR_TOKEN`, using a repository-scoped GitHub App installation token mechanism or a fine-grained PAT restricted to Paywarr with Contents and Pull requests write permissions. A PAT must not be used by test jobs. The built-in GITHUB_TOKEN does not reliably trigger new PR workflows; use an authorized credential and confirm the resulting PR starts CI. Without the secret the job records the setup requirement and stops without changing releases. Keep review and required CI enabled on develop. Verify scheduled execution on main before relying on automation.

## Channel gates

1. Review the candidate evidence and merge its develop PR only after fresh CI succeeds. Dev's publisher uses the candidate's immutable upstream reference. Test Dev on a separate installation.
2. Beta remains explicitly tagged and must pass the release gates; no automatic beta promotion.
3. Stable uses the exact Paymenter pin and candidate record in the selected Paywarr release tag, **not** the highest version in a global compatibility list. Its separate approval list on main (`paymenter-compat.json`, tested/broken) must explicitly allow the pin. No version is allowed without immutable evidence. A failed gate blocks publication. Stable release approval remains a human decision.
4. Review the actual published digest; passing compatibility is not proof that a channel has published an image. The official public 1.0 stable publisher uses the new registry only, after explicit stable tag approval. Legacy stable images remain untouched and available for migration/rollback. See [the public version reset](public-version-reset.md).

The Compatibility Center under Admin → Updates reads the installed version, latest upstream version, stable review list and separate candidate evidence. A blocked candidate takes precedence over a previously listed version. It links the exact CI run and does not advertise an untested upgrade as safe.

## Backup and rollback

Use a separate test installation for Dev and Beta. Before updating a production Docker installation, stop Paywarr and all application writers; record configuration and mounts separately. Keep the known-good image locally and its immutable registry digest. The checkpoint includes the actual Docker image as image.tar (allow sufficient disk space). For MariaDB/MySQL, obtain a complete offline-consistent database dump while writers remain stopped.

The local checkpoint helper requires Bash, Docker, jq, tar and sha256sum. Run on a trusted host; archives contain the encryption key and potentially sensitive customer data. It refuses a running container, missing data, extra custom mounts and existing destinations. Back up additional mounts/configuration separately if you use them; the helper deliberately refuses incomplete coverage. It does not stop or start a container or automatically import a database.

```bash
# SQLite (container already stopped)
bash docker/recovery-checkpoint.sh capture paywarr /mnt/backup/paywarr-before-upgrade

# MariaDB: pass an existing complete dump
bash docker/recovery-checkpoint.sh capture paywarr /mnt/backup/paywarr-before-upgrade /mnt/backup/paymenter.sql

# Verify integrity and prepare fresh recovery directories
bash docker/recovery-checkpoint.sh verify /mnt/backup/paywarr-before-upgrade
bash docker/recovery-checkpoint.sh extract /mnt/backup/paywarr-before-upgrade /mnt/backup/paywarr-restore
```

A successful checksum is not proof of database consistency. Test restore before rollout. In Unraid, use the digest from the extracted image.json as Repository, point appdata and uploads to fresh restored directories, and restore an external dump into a **separate** database before starting. If the digest is no longer available from the registry, load the trusted checkpoint with `docker image load -i /mnt/backup/paywarr-before-upgrade/image.tar`, verify the loaded image ID against image.json and use a unique local recovery tag. Never point an older image at a migrated database. Verify login, encrypted keys, paid subscriptions, invoices, uploads and integrations before reopening traffic. Never automatically downgrade or delete data after a failed health check.

## Verified Dev checkpoint — 2026-12-21

The develop image `ghcr.io/paywarr/paywarr:2.29.0-dev.f649a65dac92` used the pinned Paymenter v1.6.1 and was published and pulled back by [Dev image job 156733164320](https://github.com/paywarr/Paywarr/actions/runs/50785314740/job/156733164320), manifest `sha256:57fcae989d3fb961aa129d30f29b1cb2d1005a639b4fb4228b664b9070edae26`. The mutable `dev` alias resolved to that manifest at the time. The job reports smoke, upgrade, restart and restore checks; the complete run includes SQLite/MariaDB crypto and admission integration. The candidate upstream reference is recorded in [`paymenter-candidate.json`](../paymenter-candidate.json). This verifies that specific **Dev** checkpoint, not a later commit or the stable channel.

`paymenter-compat.json` is the separate stable approval list, not the Dev evidence record. A version is added only with separate owner authorization and the exact stable candidate gates. The owner approved v1.6.1 for stable on 2026-12-22, on the candidate in `paymenter-candidate.json`. v1.6.2 (29 December 2026, with a security fix) was approved for stable by the owner on 2026-12-30, on the exact digest in `paymenter-candidate.json`. Keep main, stable and latest unchanged during develop verification. Remaining live crypto verification is tracked in #191 and #193.

## Verification limits

The test suite reduces risk, not every possible real external integration failure. Live payment-provider and Plex sandbox checks, repository-secret configuration, the scheduled main rollout and the new recovery helper against real stopped containers must be verified before claiming full operational readiness.
