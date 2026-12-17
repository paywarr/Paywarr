## Summary

<!-- Describe public-facing changes and motivation. -->

## Verification

<!-- Tests, evidence, limitations and any provider checks. Never include secrets or customer data. -->

## Release readiness (required for release promotion PRs)

<!-- Other PRs may leave this section unchecked. Complete every item or document why it is not applicable before releasing. -->

- [ ] Version and scope: compare with the previous applicable published release; confirm the exact candidate, channel and extension metadata.
- [ ] README: review features, supported integrations and limitations, setup instructions, links, screenshots, badges and channel status.
- [ ] Changelog: exact version section, public-facing changes, fixes, security updates, upgrade requirements and known limitations; omit abandoned internal experiments.
- [ ] Documentation: check Paymenter compatibility, settings and environment variables, API/extension contracts, gateway and provider configuration, backup/recovery and rollback.
- [ ] Plugins and themes: verify bundled versions, compatibility, customer/admin UI and external official extension documentation where affected.
- [ ] Billing and access: verify relevant checkout, payment confirmation, invoice credit, retries/idempotency, renewal, suspension and cancellation, and refund/dispute handling. Document sandbox evidence and unsupported behavior; never use production customer funds for tests.
- [ ] Deployment: check Docker/Compose and Unraid templates, registry/channel isolation, appdata and database compatibility, supported architectures and version metadata.
- [ ] Verification and approval: all existing candidate/security/upgrade gates pass on the exact candidate; document manual checks and limitations; obtain owner release approval.
- [ ] Publication: verify immutable tag, image digest, anonymous pull, channel aliases and published GitHub notes against the reviewed changelog; keep legacy recovery path intact.

See [release readiness](docs/release-readiness.md#checklist-for-every-release).
