# Official public version reset

Paywarr's earlier tags/releases were internal development history. The owner approved 1.0.0 as the first public stable release on 2026-12-17, without a public beta. The exact stable candidate still requires all existing automated publication gates. Additional prereleases need explicit policy support; an RC tag is not supported by the present beta/stable workflows. The reset changes release numbering, not database schema or functionality.

## Registry separation

| Purpose | Reference |
|---|---|
| Legacy rollback baseline | ghcr.io/lolles1911/paywarr:v2.28.0 |
| New development | ghcr.io/paywarr/paywarr:dev |
| Optional beta (not published) | ghcr.io/paywarr/paywarr:1.0.0-beta.1 and :beta |
| First planned stable | ghcr.io/paywarr/paywarr:1.0.0 and identical :stable / :latest |

The old Git release tag and the old registry image tag are different objects. Removing a Git tag must not remove the registry image. Preserve old images and test their restore before cleanup. Never use a version comparison to conclude that the older-numbered public version is a database downgrade.

New stable publishing requires an explicit matching stable tag on the current main commit, full Tests, stable Paymenter approval, AMD64 build, fresh install/auth, SQLite and MariaDB upgrade/restore and critical vulnerability checks. First publication into an empty new stable registry is restricted to 1.0.0. Future public patches additionally upgrade and restore the existing public stable on both databases. Existing aliases must match and may only advance; immutable version tags cannot be overwritten. Anonymous pull and identity must be verified before and after alias publication. No registry writes to the legacy namespace. The old scheduled stable rebuild is retired upon main rollout; security updates require a new tested patch release. If a partial alias publication occurs, stop and repair from the verified immutable digest rather than overwriting a version tag.

## Transition order

1. Preserve [legacy changelog](legacy-changelog.md), Git history, existing stable source and old Docker image. The legacy source is also preserved on branch `archive/legacy-v2.28.0` at `f9707a3dc9244142cb33eea1a6c4f72a8f7b84aa`. Keep the existing installation's database, key and uploads in a verified backup.
2. Merge reset and final fixes only after green CI. Complete isolated Unraid and provider/payment/recovery verification. Review main rollout of new compatibility and public-stable workflows without publishing production images.
3. For this initial release only, the owner reports completing practical testing and approves skipping public beta publication. Preserve the existing stable publication gates; this is not independent verification of each manual scenario.
4. Prepare and approve 1.0.0 stable metadata and tag on main. Verify public new-registry stable/latest and immutable digest. Update Unraid catalog template only after this verification; keep existing persistent paths and make migration manual.
5. Archive a full Git bundle, exact old ref list, GitHub release descriptions/metadata and any release assets in a private backup. Verify backup before removal. Preview a precise list of legacy refs whose commits belong to the pre-reset history; exclude all public-series tags and any ambiguous refs. Delete only the reviewed refs and associated GitHub release objects. Do not delete packages, container images, branches or Git history. Old release URLs will cease to work. Do not re-push archived version tags because their historical workflows could publish old images.
6. Confirm only the intended public releases remain and verify new registry pull, release links and Unraid catalog metadata. Official Community Applications submission is separate and requires portal validation and approval.

Until the new stable release is verified, keep the old release tags and GitHub release records: the legacy main workflow still depends on them. GitHub release/tag deletion is a separately authorized maintenance action after a verified archive.
