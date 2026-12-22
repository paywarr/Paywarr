# CI/CD performance and verification

Tracking: [#221](https://github.com/paywarr/Paywarr/issues/221).

## Exact-revision checks, not duplicate runner work

On each pull request, the standalone `Tests` workflow executes the full
nine-job suite, including both database variants where applicable. A
targeted `Develop candidate` PR independently builds and verifies the local
candidate; it no longer calls the same nine jobs a second time. A manual
candidate dispatch on develop still calls Tests and requires success before
building. Both workflows must be green along with all other applicable
checks before merge. A green candidate alone is **not** permission to merge.

The candidate verifies the exact checked-out revision with the pinned
Paymenter base, version/revision labels, daily security refresh, fresh
install, native authentication, populated upgrade and restore on SQLite and
MariaDB, and critical vulnerability scan. It may read reusable BuildKit
layers from the channel cache when accessible, but writes to its separate
candidate cache. A cache hit is not verification; all image gates run again.
PR runs never publish to the registry. Only superseded candidate PR runs
are cancelled; manual runs and publication concurrency remain unchanged.

Routine pushes to develop run the standalone Tests suite only. Batch related
PRs, merge each after its applicable green exact-revision CI, and publish one
Dev image at the end of the approved batch, not after every merge.

To publish, first confirm the current develop tip and its green Tests run.
Use an explicit `dev-<first 12 lowercase hex characters of develop SHA>` tag
on that exact tip. After explicit owner approval, from a clean repository:

```bash
git fetch origin develop
sha=$(git rev-parse origin/develop)
tag=dev-${sha:0:12}
git tag "$tag" "$sha"
git push origin "refs/tags/$tag"
```

Never move an existing tag. The channel workflow also supports manual dispatch on
develop once `workflow_dispatch` is present on the default branch; until
then, use the explicit tag. Do not publish from main or create a release for
these tags. The publisher reruns the full suite on the exact tip, builds the
actual post-merge revision, checks the exact image and publishes an immutable
Dev tag only after verification, anonymous pull and identity checks. Beta and stable publication authorization,
real-provider tests, compatibility checks and approval requirements remain
unchanged. Never reuse results for another revision or promote a failed,
cancelled, pending or stale check.

## Measurement

For comparable PRs, record the exact revision and workflow URLs, queue time,
job durations, total runner minutes, critical path to merge readiness and
cache hit/miss. The expected saving on a targeted PR is nine fewer duplicate
runner jobs and an independent candidate start. Wall-clock time still
depends on runner capacity, Docker cache availability and required test
duration; do not promise a fixed time until measured on representative runs.

If more improvement is required, review duplicated pinned-version smoke/auth
work across the compatibility/reproduction workflows and safe parallel
database lanes. Retain both Paymenter versions where required and keep
version changes, security and provider/payment gates fail-closed. Add
regression checks before changing triggers and verify exact candidate CI.
