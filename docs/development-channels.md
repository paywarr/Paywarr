# Isolated dev and beta channels (staging)
 
The legacy stable pipeline and existing package remain unchanged. The new
workflow accepts only owner-created tags on the exact current develop commit:
 
- `dev-<12-character commit SHA>`: builds a versioned dev image and updates :dev.
- `beta-v3.0.0-beta.1`: requires matching extension version metadata; builds a
  versioned beta image and updates :beta. The prefix deliberately avoids the
  legacy release workflow's v* trigger.
 
Do not create a tag until the owner has approved the relevant publication and
the required test and integration evidence is complete. Beta also requires the
MariaDB upgrade/rollback implementation and an approved beta version metadata
change. The workflow re-runs all CI, fresh/auth checks, both DB upgrade and
rollback checks and security scan before any push. It verifies anonymous pulls
before updating the alias. First package visibility/organization permission
may require owner action; a failed check leaves the versioned candidate
potentially present but must not advance the alias. Do not delete or overwrite
a versioned tag to retry; inspect the digest and use a new version/tag if needed.
 
AMD64 only until ARM64 base and runtime support are separately verified.
GitHub prerelease notes are created separately after the exact digest is
verified. Do not use the stable release workflow for beta or dev.
