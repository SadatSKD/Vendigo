# Stock entry — implementation plan

**Status:** Product-per-machine release implemented on 9 December 2026. Automated tests and the Vite build pass; a manager-session phone and browser field check remains. Physical slots are separate P2-03 work.

## Requirement and starting audit

Record the current quantity of each product in each Vendigo machine through an authorized staff form or a report sent by that machine. Keep a timestamped, attributable record of every accepted change. Current stock must drive the machine detail, fleet status, low-stock alerts, and replenishment planning consistently.

| Capability | Before this release | Gap found at audit |
| --- | --- | --- |
| Current quantity per product and machine | `machine_product_stocks` stores `quantity`, `capacity`, and an optional threshold; the machine detail displays it | A product can occur only once per machine; no physical slot identifier |
| Initial manual entry | Staff can enter quantities while creating a machine | No general correction or stock-taking form after creation |
| Replenishment entry | Completing a task changes stock and saves before/added/after values on its items, with a completion time | This records only completed replenishments, not every stock change |
| Machine report | `vending_machines.last_reported_at` exists | No machine-authenticated stock or heartbeat API writes it |
| History | Stock rows have ordinary `created_at` and `updated_at` timestamps | `updated_at` is overwritten; there is no append-only per-entry history, actor, source, or reason |
| Existing product API | Product CRUD and purchase routes use human Sanctum tokens | `products.quantity_available` is a separate product-wide balance, not stock inside a machine |
| Alerts and status | `LowStockAlertService` reads machine stock; `MachineStatusService` uses stock plus `last_reported_at` | New entry paths must synchronize alerts and keep manual edits separate from machine contact |

**Audit conclusion before this release:** The requirement was partially built. This release adds the general staff entry, history, and machine API described below. The current balance still represents one product per machine rather than a separate physical slot.

### Implemented in this release

- `machine_stock_entries` records baseline, initial, manual, device, and replenishment observations with source, attribution, before/after counts, and timestamps. Existing balances received an honestly labeled baseline during the additive migration.
- Admin/operator **Update stock** and all-staff **Stock history** are linked from the machine detail. History has product, source, staff, and Bangladesh-calendar date filters. The manual form rejects stale and over-capacity counts.
- Admin **Machine API** issues one-time visible, hashed machine tokens and can revoke them. `POST /api/v1/machine/stock-reports` accepts full product snapshots; `POST /api/v1/machine/heartbeat` updates contact time. A human API token cannot use these routes.
- Creation and replenishment completion now append stock entries in the same transaction as their balance changes. Alert synchronization runs with accepted writes; manual counts do not change `last_reported_at`.

## Product decisions

1. **Meaning of an entry:** A manual entry sets the *count currently observed* for an item. It does not add units. Replenishment completion remains an additive operation. A machine API report is a snapshot of observed counts. The UI and API must label these meanings clearly.
2. **First delivery scope:** Use the existing one-row-per-machine-and-product balance. This meets the stated per-item requirement without replacing the working replenishment flow. The broader `BUILD_PLAN.md` slot model remains a separate prerequisite for supporting two physical slots of the same product or slot-level device reports. Do not claim slot-level accuracy until that migration is built.
3. **One write path:** Staff edits, device reports, initial stock, and completed replenishments call a shared stock-recording service or use its event-writing method inside their existing transaction. No controller writes a balance without a corresponding history record. A valid device snapshot records an observation for every submitted item, including a `delta = 0` row when its count is unchanged.
4. **Two clocks:** Store the observation time and the server receipt time. Manual entry uses server time for both. Device `reported_at` is informational event time, while server receipt controls contact freshness. A manual entry never changes `last_reported_at`.
5. **No hardware dependency:** A documented curl/Postman simulator can send a machine report. The feature works locally without a physical vending machine or paid service.

## Roles and permissions

| Role | View stock and history | Manual entry | Device token management | Device report |
| --- | --- | --- | --- | --- |
| Admin | All fleet machines | Yes | Issue, rotate, revoke | No human token accepted |
| Operator | All fleet machines | Yes | No for first release | No human token accepted |
| Replenisher | Assigned machine details and tasks | Only through their assigned task checklist/completion | No | No |
| Site host / legacy customer | Their application status, not fleet inventory | No | No | No |
| Machine credential | Its own report result only | No web session | No | Its own machine only |

Apply authorization in middleware/controller/service, not only by hiding buttons. Inactive and awaiting-activation machines may be configured by managers, but a device credential cannot submit live stock until its machine is active. Deactivation revokes or suspends reporting access according to the credential policy; reactivation requires an explicit credential check.

## Staff screens and workflow

### Machine detail

- Keep the existing **Slots & stock** table. Add **Update stock** beside its heading for admin/operator. The button opens a dedicated form for that machine; do not put editable quantity inputs into a table visible to replenisher accounts.
- Show each item's current quantity/capacity, effective threshold, last accepted entry time, and a **History** link. Make the distinction between current stock and product catalog quantity explicit.
- Add a **Stock history** section below the table or as a linked page. Put the search box at the top left (product name or SKU), with source, actor, and date filters beside it on desktop and stacked on mobile. Paginate newest first. Show time in Asia/Dhaka with a visible timezone; store UTC in the database.

### Manual stock form

- Header: machine code, name, location, active state, and last device report. Each row shows product image/name, current count, capacity, and a new **Count now** numeric input. Include a clear **No change** state so an untouched row is not submitted as zero.
- Require a short reason for a correction or stock count, such as “Physical count” or “Damaged items removed,” plus optional notes. Show the before/after difference and require review before saving if multiple products change.
- Submit all selected rows as one batch. On stale data, show which rows changed since the form loaded and ask the manager to refresh rather than overwriting a replenisher or device update silently. Return focus to the first error and preserve entered values.
- On a narrow phone, render each item as a card with a large numeric input and a sticky or bottom **Review changes** action. Keep the form keyboard usable and never rely on a map or external API.

## Data design

Keep `machine_product_stocks` as the current balance for this release. Add an append-only `machine_stock_entries` table:

| Field | Purpose |
| --- | --- |
| `id`, `batch_id` | Unique event; groups rows from one form/report/task |
| `vending_machine_id`, `product_id`, `machine_product_stock_id` | The exact machine and item balance changed; retain machine/product snapshots if a row is later retired |
| `source` | `initial`, `manual`, `device`, `replenishment`, or `baseline_import` |
| `quantity_before` nullable, `quantity_after`, `delta`, `capacity_at_entry` | Reconstruct an accepted change; a baseline has no invented before value |
| `actor_user_id` nullable, `machine_credential_id` nullable | Who submitted the change; one applies according to source |
| `reason`, `notes` nullable, `replenishment_id` nullable, `report_id` nullable | Human explanation and source linkage |
| `observed_at`, `received_at`, `created_at` | Device observation, server receipt, and immutable audit time |

Indexes: machine plus newest `received_at`, product plus newest time, `batch_id`, replenishment ID, and report ID. Avoid deleting history when a product, account, or credential is removed; use nullable foreign keys or retained snapshots as appropriate. Do not let ordinary CRUD edit or delete entries.

Add a `last_stock_reported_at` (device observation time) only if needed for sorting/staleness; keep existing `last_reported_at` as the server-accepted machine contact time used by fleet status. Add `stock_reports` for whole-report idempotency and validation result metadata: machine ID, externally supplied report ID, payload hash, device observed time, server received time, accepted item count. Unique `(machine_id, report_id)`.

**Migration:** Add schema without resetting data. Create one `baseline_import` entry for each existing balance, with its current quantity and `quantity_before = null`, stamped at migration/import time and described as a starting snapshot. Do not manufacture historical counts from old `updated_at`. Existing completed replenishment records stay intact; future completions also write stock entries.

## Shared write rules

- Accept only configured machine/product rows. An item absent from a device snapshot is **not** automatically zero. For the first API release, require all configured items in a full snapshot, or explicitly support a named partial mode later. A snapshot writes one timestamped entry per item even when its count did not change.
- Validate integer `0 <= quantity_after <= capacity`. A zero is a valid count. Reject duplicate products in one submission, negative values, excessive payloads, and unknown or inactive products as defined by the catalog policy.
- Lock the machine and affected stock rows in a database transaction. Check the submitted `expected_quantity` or row version for manual edits. Write balances and immutable entries together. On any invalid row, roll back the entire batch.
- Preserve the existing replenishment capacity rule. Completion must write one entry per changed item inside the same transaction that marks the task completed. Retries must not add stock twice.
- Reconcile low-stock alerts for affected machine/items inside the same transaction so a failed sync cannot leave a changed balance with stale alerts. Send optional notifications after commit; notification failure must not make an accepted stock write look unsuccessful. The fleet status should reflect the new balance immediately.
- Existing `products.quantity_available` remains separate and must never be silently changed by a machine stock entry.

## Machine API

**Endpoints:** `POST /api/v1/machine/stock-reports` accepts a full product snapshot. `POST /api/v1/machine/heartbeat` updates contact time without changing stock. The credential identifies the machine; the request body cannot choose another machine.

**Authentication:** Issue a random per-machine credential from an admin-only screen. Show the plain token once, store only a hash with a lookup prefix, and support rotation/revocation. A dedicated machine-token middleware rejects human login/Sanctum tokens and inactive machines. Never place the token in a URL, frontend JavaScript, repository, or logs. Rate-limit by credential and record failures without logging the token or full request body.

Example request shape (illustrative IDs; no real credential):

```http
POST /api/v1/machine/stock-reports
Authorization: Bearer <machine-token>
Content-Type: application/json

{
  "report_id": "7e3b70c5-4f9d-45a6-96f5-9b124954571b",
  "reported_at": "2026-12-09T10:30:00Z",
  "items": [
    { "product_id": 12, "quantity": 8 },
    { "product_id": 17, "quantity": 0 }
  ]
}
```

- Limit report size and validate UUID, RFC 3339 timestamp, exact configured item set, integer counts, and capacity. Reject an observation far in the future and a report older than the last accepted stock snapshot, with a documented clock-skew allowance. Do not let a stale report rewind newer manual/replenishment counts without an explicit conflict policy.
- Make `(machine_id, report_id)` idempotent. Exact retry returns the original success response without duplicate entries. Reuse of an ID with different content returns `409`. Return structured JSON with `report_id`, accepted item count, and server `received_at`; use `401/403` for invalid/disabled credentials, `422` for malformed content, `409` for conflicts, and `429` for rate limits.
- Update `last_reported_at` only after a valid, accepted machine report or heartbeat. A failed report and a manager correction must not make an offline machine Normal. Store UTC times and document the simulator command without any real token.

## Build order

1. [x] Add event/report/credential schema and the baseline import as an additive migration; run on SQLite tests and local MariaDB. Preserve existing counts and application records.
2. [x] Implement a shared stock write service with row locking, capacity and stale-write checks, event insertion, and alert sync. Wire initial stock and replenishment completion through it.
3. [x] Build the admin/operator manual form and history page, with role protection, mobile layout, search, filters, and pagination.
4. [x] Build admin credential issue/revoke screens and machine-only middleware. Add the versioned report endpoint, idempotency, full-snapshot validation, and heartbeat. Rotation is issue-new then revoke-old.
5. [x] Add the PowerShell simulator below. Update machine detail, replenishment, setup, chatbot route catalog, and `BUILD_PLAN.md`.
6. [x] Run focused and full tests, Vite build, and migration on local MariaDB. [ ] Check the manager form and narrow-phone layout in a manager browser session and inspect rendered pages for accidental token exposure. The current browser account is a legacy `user`; the local demo admin sign-in did not match this database's credentials.

**Verification on 9 December 2026:** The suite passed 117 tests (615 assertions), Blade templates compiled, and `npm run build` passed. The additive migration completed on local MariaDB. It found 120 existing machine/product balances and created 120 `baseline_import` entries without changing their counts. PHP 8.5 still emits the existing PDO deprecation notices.

## Local machine simulator

1. Sign in as **admin**, open a machine, choose **Machine API**, and issue a token named `Local simulator`. Copy it once. Do not paste it into Git, docs, screenshots, or chat.
2. In PowerShell, enter the token privately and replace the sample `product_id` values with **every** product configured in that machine. The request is a full snapshot; an omitted item is rejected. Use a fresh UUID for each new report. An identical retry may reuse the same UUID.

```powershell
$machineToken = Read-Host 'Machine token'
$report = @{
    report_id = [guid]::NewGuid().ToString()
    reported_at = (Get-Date).ToUniversalTime().ToString('yyyy-MM-ddTHH:mm:ssZ')
    items = @(
        @{ product_id = 12; quantity = 8 }
        @{ product_id = 17; quantity = 0 }
    )
} | ConvertTo-Json -Depth 5
Invoke-RestMethod -Uri 'http://127.0.0.1:8000/api/v1/machine/stock-reports' `
    -Method Post -ContentType 'application/json' `
    -Headers @{ Authorization = "Bearer $machineToken"; Accept = 'application/json' } -Body $report
```

`POST /api/v1/machine/heartbeat` with the same bearer token sends contact without changing stock. The simulator uses no Google or Cloudinary API. Device credentials are not human login tokens.

## Acceptance checks

- Admin/operator can set a count after machine creation and see the new balance, alert state, and timestamped before/after history. Replenisher and customer accounts cannot use the form.
- Two staff users editing the same item cannot silently overwrite one another. A failed multi-item batch changes neither balances nor history.
- Completing a replenishment adds stock once and produces linked entries; retrying it does not duplicate stock or events.
- A machine credential writes only to its own active machine. A valid report updates all configured counts and contact time; invalid, stale, oversized, duplicate-item, and unauthorized reports make no partial changes.
- Repeating a report ID with identical content is safe; reusing it with different content is rejected. A manual count does not refresh the machine's offline timer.
- Existing seeded and real balances remain intact after migration. History starts with an honestly labeled baseline; old actions are not presented as reconstructed events.
- The form and history are readable on a narrow phone, and every change is attributable to a staff member, machine credential, replenishment, or baseline import.

## Follow-on: physical slots

If a machine can hold the same product in two slots, the current unique `(vending_machine_id, product_id)` constraint cannot represent that. Build `machine_slots` with a stable per-machine `slot_code`, migrate each existing product balance to one initial slot, and change entry/report item identity from product to slot. Keep product-level totals as a sum of slots. This is tracked separately as **P2-03** in `BUILD_PLAN.md`; it should be completed before claiming physical slot accuracy or accepting slot-specific hardware payloads.
