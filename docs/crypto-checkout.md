# Native crypto checkout — phase 1

Both live gateway payment entry points now return a Paywarr-owned, authenticated checkout status page after the existing provider attempt has been created or reused. The page uses a single Blade view with inherited theme colors and links back to the original invoice. It reads stored state; refreshing does not create an attempt, call the provider, or approve a payment.

## Safety and fallback

- Invoice ownership is checked before any attempt is read; BTCPay test attempts are excluded.
- Only a pending attempt for an unchanged pending invoice and enabled, unchanged gateway configuration can expose the validated hosted checkout link.
- The hosted gateway remains authoritative for the payment address, crypto amount, network, expiry and QR code in this phase. A stale local status is not a request to send funds.
- The existing scheduler, verification, credit claims, admin review and testnet isolation are unchanged. Live checkout remains disabled by default.
- No new storage or migrations. No cancellation or replacement attempt is performed by a customer GET.

## Next phases

Expose a verified immutable payment-method snapshot and authoritative expiry before adding native address, exact crypto amount, QR and countdown. Add read-only status polling, accurate chain confirmations (where available), resume, and explicit handling of partial, excess and late payments without weakening settlement safeguards. Never use a browser timer or untrusted provider callback as evidence of credit. Preserve hosted fallback for unsupported methods.

External testnet checkout remains available independently. Production activation requires the existing gateway safety gates plus real provider and browser testing of the native flow.
