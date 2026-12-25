# CI/CD: which checks run when

Tracking: [#221](https://github.com/paywarr/Paywarr/issues/221).

Every pull request starts one workflow, `.github/workflows/ci.yml`. Its first job
reads the changed files and picks the checks. **`CI gate`** is the one result to
look at, and the one check to require: it is green only when every chosen job
succeeded.

| Tier | For | Runs | Target |
| --- | --- | --- | --- |
| Fast | Texts, screenshots, styles, fonts, a pack's own views | The `tests` job (unit suites, contracts, install, access box in a browser), and each changed design's full browser suite | 2–5 min |
| Integration | PHP in extensions and themes, shared views, tests, **and every draft** | All of Tests (PHPStan, Seasons, Stats, admission and crypto on their databases), changed designs, every admin page in a real Paymenter, and Paywarr Console on both databases | 3–5 min |
| Full | See below | All of Tests, the built image's gates (fresh install, sign-in, upgrade and restore on SQLite and MariaDB, designs, vulnerability scan) | About 10 min |

The real BTCPay Server and real Silo tests join any tier when their code changes.

## Work in a draft, finish with a review

1. Open the pull request as a **draft**. Every push gets at most integration checks: no image is
   built. Its gate is called `CI gate (draft)`, and GitHub does not merge a draft.
2. Mark it **ready for review** when the set of changes is complete. That starts the checks its files
   ask for, with the built image where they need one, and only that run can turn `CI gate` green.

So one round of work builds one image, at its end. The label `full-ci` asks for the image in a draft.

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

Full CI opens every design in the built image when a change can reach them all: the Paywarr theme,
`theme-packs/common/`, the Dockerfile, the design tests, an unknown path, or one of the labels. Otherwise it
opens the changed designs, the Paywarr theme and one pack, because sign-in, orders and payments are
seen in a design too. **An image that is published always has every design opened.**

## The image and its gates

`.github/workflows/image.yml` is the one place where CI builds an image for a pull request, a Dev or a
beta image. It builds once and saves the image; then every gate runs on a runner of its own:

- `tools/image-gates.sh` lists the gates, `tools/image-gate.sh` runs one, for example
  `bash tools/image-gate.sh paywarr:candidate auth mariadb`.
- Every gate loads the saved file and refuses an image with another ID than the build recorded.
  The publisher does the same, needs every gate and all of Tests, and is the only job that may
  write packages. It runs none of the tests.
- A gate has 15 minutes. Its log is readable while it runs, and `docker/smoke-test.sh` says after each
  part how long it took. Nothing is retried except downloads.
- A new design becomes a gate of its own by itself.

The stable release (`docker.yml`) and the daily check of a new Paymenter run the same scripts one after
another on one runner.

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
over it (`tests/overlay/run.sh`). That image is `:dev`. After a new Paymenter version is
pinned, publish a Dev image; until then these jobs stop with that message instead of testing
the wrong version.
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

After, same day: fast 4 min 45 s, integration 3 min 52 s, texts only 2.5 minutes.

Two days later full CI took **34 minutes** again, and the older Paymenter's job was stopped at its limit of
30 (pull request #250). The build took 56 seconds. The rest was one step, "Exercise the publication
verifier", which opened the designs one after another on one runner:

| Part of that step | Time | Why |
| --- | --- | --- |
| Each of the seven packs | 160 s, together 19 min | 58 s pages, 75 s payment choices (eight sizes and colour schemes one at a time), 25 s layouts and the closed shop |
| Theme Studio | 180–220 s | Opened the preview of every design, once more in each image |
| Setup, admin, console, sign-in | 5 min | |

Every new design added almost three minutes, twice: once for each Paymenter version. There were no
retries and no long waits; the log was held back until the end, so it looked like a standstill.

Changed on 2026-12-25 (no check was removed):

- One runner for each gate and each design, from one saved image.
- The payment choices at four widths at the same time: 76 s became 27 s for a design.
- Theme Studio's preview of a design is checked beside that design.
- A Dev image is built and checked beside Tests instead of after them.
- Drafts build no image, and full CI opens only the designs a change can reach.

| Full CI, both Paymenter versions, all designs | Before | After |
| --- | --- | --- |
| From the push to the last job | 34 min and more | 9 min 41 s |
| The Dev candidate alone | 34 min | 6 min |
| The older Paymenter alone | stopped at 30 min | 6 min |

The rest is GitHub's queue: about 20 jobs run at a time, and full CI has 49. An ordinary change starts far fewer
and is done in the 3–5 minutes of the fast tier.

The new order showed one fault in the smoke test itself. While Theme Studio saves its drafts a test process writes to
SQLite without a pause; the real queue was in the middle of a job at that moment and could not delete it ("database is
locked"). The queue and the scheduler now pause for those 15 seconds. The check of the error log is as strict as before.

**No busy SQLite in the log (2026-12-25).** The same message stopped a full CI once more, between two ordinary jobs. A
transaction on SQLite now [takes its turn to write when it begins](sqlite.md), so the log check no longer lets the
message through for the queue.

**One Paymenter version (2026-12-25).** The owner dropped Paymenter 1.5.9: nothing is built for it or opened in it
any more, and `paymenter-compat.json` lists only versions a job covers. Shops that still run it are updated by the
image, so the upgrade gate stays: it installs the released 2.28.0 image, which has the older Paymenter, fills it, and
upgrades and restores it on SQLite and MariaDB.

Times depend on GitHub's runners. Record new ones here when the tiers change.
