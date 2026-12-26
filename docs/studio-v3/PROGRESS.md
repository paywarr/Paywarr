# Studio V3 checkpoints

Branch `docs/studio-v3-s0` from develop `1e1e6d11a98fc9cbbcf5be15ab6dac61b8728956`. Current immutable tip and checks are on the draft PR. Verify with git rev-parse HEAD and gh pr checks before resuming.

- S0 inventory complete in docs/paywarr-studio-v3.md. Reviewed #177 and #245 targeting develop, #270 remains open. Static review found possible null revision overwrite. No runtime reproduction.
- From repository root, `sh tools/build-theme-packs.sh theme-packs themes/paywarr ../scratch/packs` succeeded for six designs in a fresh staging directory. Use a new empty directory on rerun.
- Pending contract proposal, approval list, roadmap, instructions and Claude brief. No production changes.
