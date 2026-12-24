# CI/CD: which checks run when

Tracking: [#221](https://github.com/paywarr/Paywarr/issues/221).

Every pull request starts one workflow, `.github/workflows/ci.yml`. Its first job
reads the changed files and picks the checks. **`CI gate`** is the one result to
look at, and the one check to require: it is green only when every chosen job
succeeded.

| Tier | For | Runs | Target |
| --- | --- | --- | --- |
| Fast | Texts, screenshots, styles, fonts, a pack's own views | The `tests` job (unit suites, contracts, install, access box in a browser), and each changed design's full browser suite in both supported Paymenter versions | 2–5 min |
| Integration | PHP in extensions and themes, shared views, tests | All of Tests (PHPStan, Seasons, Stats, admission and crypto on their databases), changed designs, every admin page in a real Paymenter, and Paywarr Console on both supported versions and databases | 5–10 min |
| Full | See below | All of Tests, the built image's gates (fresh install, sign-in, upgrade and restore on SQLite and MariaDB, every design, vulnerability scan), and the older supported Paymenter | About 25 min |

The real BTCPay Server and real Silo tests join any tier when their code changes.

## What gets full CI

- Gateways, crypto checkout scripts, migrations, `Security`, `AccessControl`,
  `ServiceEngine`, `Jobs`, refunds, backup and updates.
- `docker/`, `tools/`, `install.sh`, `.github/`, `admin-theme/`, Paymenter version
  and approval files.
- **Any path no rule names**, an unreadable file list, a link or executable where a
  text or style is expected, and every pull request that does not target develop.
- A pull request with the label `full-ci` or `release-candidate`. Use
  `release-candidate` on the pull request that completes a set of changes.

The strictest file decides. A move counts for both its old and its new place.

## Changing the rules

The rules are in `tools/ci-classify.sh`, the gate in `tools/ci-gate.sh`, and
`tests/ci-strategy-test.sh` tests both. To let a path have fewer checks, name what
still catches a mistake in it. New critical code belongs in the critical list; a
new folder needs no rule to be safe.

CI reads the rules from the base branch, so a pull request cannot loosen its own.
It could still edit `ci.yml` itself: review changes to `.github/` with that in mind.

No other workflow may start on pull requests, or it would escape the gate; a test
checks this. Skipped jobs are fine only when the classification left them out.

**Owner setting:** develop and main have no branch protection today, so GitHub does
not enforce any check. Require the check `CI gate` on both to make it binding.
Do not require single jobs: a job that is rightly skipped counts as passed.

## Images are built on request

- A pull request builds an image only in full CI, for testing. It is never published.
- A merge to develop runs all of Tests on the merged commit and publishes nothing.
- To publish a Dev image from the current tip of develop:

  ```bash
  git fetch origin
  sha="$(git rev-parse origin/develop)"
  git tag "dev-${sha:0:12}" "$sha" && git push origin "dev-${sha:0:12}"
  ```

  The tag runs Tests and every image gate, then publishes the version and moves
  `:dev`. Beta and stable keep their own tags and approvals
  ([channels](development-channels.md)).

Fast and integration CI open pages in a published image with the checkout's files
over it (`tests/overlay/run.sh`). For the pinned Paymenter that is `:dev`, for
v1.5.9 the 2.29.0 image. After a new Paymenter version is pinned, publish a Dev image;
until then these jobs stop with that message instead of testing the wrong version.
The design jobs also open each changed design in WebKit at 320, 375, 390 and 430 px
(`docker/mobile-test.cjs`). That is Safari's engine, not an iPhone: its toolbars and safe area
are checked by hand.
The overlay is not proof of an image: publish a Dev image before relying on a set of
merged changes, and before any beta or stable step.

## Runs that are replaced

A newer push to a pull request cancels its older run, and a newer merge cancels the
tests of an older one. A run that publishes is never cancelled; publishers wait for
each other.

## Measurements

Before (pull request #241, a design, 2026-12-23): 24.5 minutes. The same 15–20 minute
image test ran four times: in the candidate, in the Paymenter check, and twice in the
reproduction job. About 14 of its 19 minutes were the five designs one after another.

After, same day, on GitHub's runners:

| Tier | Measured on | Time |
| --- | --- | --- |
| Fast | Paywarr theme, Meridian and Cinema, each in v1.5.9 and v1.6.1 | 4 min 45 s |
| Integration | All of Tests and the admin pages | 3 min 52 s |
| Full | The pull request that introduced this | see its CI run |

Texts only take about 2.5 minutes: the `tests` job and the gate.

Times depend on GitHub's runners. Record new ones here when the tiers change.
