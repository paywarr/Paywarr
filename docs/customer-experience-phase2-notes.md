# Paywarr Customer Experience – Phase 2 Implementation Notes

Approved design direction + technical blueprint with refinements.
Based on develop branch.

## Financial Accuracy Rules

### MRR
Only include services that contribute recurring revenue:
- Active status only (exclude cancelled, suspended, expired, pending where not billable).
- Exclude free services and one-time products.
- Normalize intervals: monthly = price, annual = price / 12, other intervals accordingly.
- Apply recurring discounts and adjustments that affect the billed amount.
- Handle multiple currencies by converting to base currency or displaying per-currency (follow Paymenter rules).

### Outstanding Revenue
Sum of actual remaining balances on unpaid invoices (invoice total minus payments already applied). Exclude fully paid and cancelled invoices.

### Expected Revenue
Forecast for a defined period (default: next 30 or 90 days) based on active recurring services' next due amounts. Clearly label as forecast, not historical.

### Lifetime Revenue
Sum of successfully captured payments minus refunds, following existing Paymenter refund and adjustment rules. Never equate invoice totals with collected revenue.

## Customer Command Center
Primary deliverable. All data must come from existing Paymenter models (User, Service, Invoice, InvoiceTransaction) and Paywarr access/invitation tables. No parallel data stores.

## Activity Timeline
Aggregate from:
- InvoiceTransaction (payments, failures)
- Service lifecycle events
- Paywarr invitation and access changes
- Discord events (where logged)
- Administrative actions (audit log)
Do not silently omit sources.

## Implementation Strategy
Controlled PRs targeting develop:
1. Foundation + Customer List
2. Customer Command Center
3. Financial Intelligence
4. Activity Timeline
5. Premium Customer Portal
6. Responsive design and polish

Each PR: focused scope, tests, authorization checks, no unrelated refactoring, green CI.

## Compatibility
- Preserve Paymenter functionality
- Classic Admin when Console is off
- Console on/off
- Existing portal workflows and media integrations
- Theme Engine tokens only

Branch: feature/customer-experience-foundation-dev
Base: develop
