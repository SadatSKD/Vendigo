# Vendigo build plan

**Status:** Planning baseline, 4 December 2026

**Requirements source:** `Group_1_Assignment_01_Functional_Requirements_Revised.md` (project proposal)

**Product goal:** A mobile-friendly operations system for merchants managing roughly 5–50 vending machines. A complete demo must work without physical machines by using manual entry and authenticated API requests.

This is a working implementation plan, not a claim that every feature in the proposal already exists. Update the checkboxes and decision log as work lands. The proposal describes product requirements; this file translates them into build tasks and acceptance checks for the current repository.

## 1. Current baseline and important differences

| Area | What exists now | Work still needed |
| --- | --- | --- |
| Runtime | Laravel 12, PHP 8.4, Blade, Tailwind 3; local XAMPP MariaDB on port 3307 | Proposal names Laravel 11 and MySQL 8. Keep Laravel 12 unless a course or deployment rule requires 11. Test migrations and queries on MySQL 8 before Forge deployment. |
| Accounts | Public registration creates a `site_host` who can apply for Vendigo machine placement; staff retain `admin`, `operator`, `replenisher`, and legacy `user` roles | Employee management, consistent policies, legacy `user` migration, and separate merchant onboarding if multiple operating companies are supported. Site hosts must verify email before submitting. |
| Machines | List/create and full edit with address, model, contact, threshold, and stock; map picker; status filters; audited deactivation and reactivation | Manager browser check of map clicks and phone layout; MySQL 8 deployment check. See `docs/machine-management.md`. |
| Catalog and stock | Basic products; one `machine_product_stocks` row per machine/product; thresholds, low-stock alerts, manual count form, timestamped history, and machine stock-report API | Category/active status and actual physical slots. The current unique machine/product key cannot represent two slots with the same item. |
| Status | Full active-fleet dashboard derives Normal, Out of Stock, Offline and Needs Restocking; staff and legacy `user` accounts can filter it, while site hosts cannot access fleet data | Scheduled offline incidents/notifications, device-origin heartbeat input and status reuse in other screens/exports. |
| Machine placement | Site hosts can submit and track proposals; operators review sites; admins decide, install an inactive machine, and activate it after checks | Multi-operator tenancy, live email delivery, and field device checks. See `docs/machine-placement-application.md`. |
| Replenishment | Automatic alert-based plans, editable quantities, assignment, cancellation/retry, mobile checklist, route preview, completion and history CSV | Physical slot IDs, warehouse inventory and real-phone accessibility review. |
| Sales | Legacy user purchases and `transactions`, without a machine reference | Machine/item sales, manual entry, CSV import, analytics. Legacy transactions cannot be attributed to a machine automatically. |
| Faults, notifications, audit | No complete module for these requirements | Fault lifecycle, in-app and SendGrid delivery, searchable audit trail. |
| Settings and exports | Default low-stock threshold and offline-hours columns; threshold form; replenishment CSV | Merchant business settings, offline-hours UI, general CSV exports and Google Sheets export. |

**Verification baseline:** The direct application submission flow passed 120 tests (651 assertions) and the Vite build. PHPUnit uses in-memory SQLite; the additive migrations also ran against local MariaDB. Add MySQL 8 integration coverage before release. PHP 8.5 emits PDO deprecation notices. The local `.env`, demo credentials and API keys must stay out of Git.

### Completed slices in the current code

`[x]` means the capability described on that line is implemented and verified at its stated scope. A larger phase task stays `[ ]` until **all** of its acceptance work is complete; partial overlap with a checked slice does not complete the phase task.

- [x] The Laravel app runs locally with an applied database schema, and the frontend assets build.
- [x] Basic web registration, login/logout, password reset and self-service profile editing exist. Public registration now creates a site host who can save a machine placement draft and submit it after email verification.
- [x] Current routes have `admin`, `operator`, `replenisher`, `site_host`, and legacy `user` role checks. Placement applications also have a policy and tested state transitions. Full merchant isolation remains open.
- [x] Administrators can create, edit, list and delete basic products; legacy users can purchase products, producing user transactions without a machine reference.
- [x] The demo catalog contains 20 Bangladeshi products with Cloudinary pack images, BDT display prices, categories, search, and filtering. Supplier pricing, active status, and merchant scope remain open.
- [x] Managers can add and list machines with a text location and initial stock per product.
- [x] Default, machine and item low-stock thresholds, alert synchronization and acknowledgement exist.
- [x] The active-fleet dashboard shows all four stock/report-derived statuses to every signed-in role, with status counts, filters, last-report time and one-minute auto-refresh. Scheduled offline incidents and notifications remain open.
- [x] Managers can generate replenishment tasks from alerts and assign them; authorized staff can complete tasks, update stock, search/filter history and export replenishment history to CSV.
- [x] Sanctum-protected product and transaction API routes exist. Machine stock reporting and machine sales APIs remain open.
- [x] The automated PHP suite and Vite build pass locally. PHP 8.5 currently emits dependency deprecation notices during the suite.

## 2. Decisions to lock before schema work

The following are working design choices so implementation can proceed. Record any changed decision here before modifying its dependent phase.

1. **Merchant boundary:** The academic MVP has one Vendigo operating company. Public registration creates a site host, not an operator administrator. If multiple operating companies are supported later, create a `merchants` table and scope every operational row and application to its operator. Keep operator-administrator onboarding separate from public site-host registration.
2. **Roles:** Use administrator, operator, and replenisher for staff, and site host for external applicants. Decide whether stored `admin` becomes `administrator` later. Migrate the legacy `user` role deliberately; never give public registrants field or fleet permissions.
3. **Inventory source of truth:** Add `machine_slots` identified by machine plus slot code. Each slot has one product, capacity and current quantity. Write an append-only `stock_events` record for every manual, device, sale and replenishment adjustment. Keep existing product-wide `quantity_available` only as a documented warehouse balance or retire it after data migration; never present it as machine stock.
4. **Sales source of truth:** New sales contain machine, item/slot, quantity, sold time, source, unit-price snapshot and total. The existing `transactions` table is a legacy user-purchase flow; do not count it in machine analytics without an explicit machine mapping.
5. **Machine status:** For active machines use precedence **Offline → Out of Stock → Needs Restocking → Normal**. Before the first report, creation time starts a one-window grace period; the card says “Last report: never.” Offline uses the last **machine-origin report**, not an administrator’s manual edit. Scheduled offline incidents and notifications are separate Phase 3/5 work.
6. **Time and money:** Store timestamps in UTC, display in the merchant’s configured timezone, and store money as fixed-precision decimals with a sale-time price snapshot. Set default currency to BDT for the current demo; make it a merchant setting.
7. **External services:** Keep manual entry, CSV export and a readable location available when an external service is not configured. Put Maps, Directions, SendGrid and Sheets behind service interfaces and use test fakes; never place private keys in Blade or Git.

## 3. Delivery order

Each phase is a reviewable vertical slice: migration, backend, permission checks, responsive UI, feature tests and a short demo. Phase 0 and Phase 1 are foundations. Catalog/slots precede stock, sales and replenishment changes. Faults and sales can progress in parallel after machine identity and merchant scoping are settled.

### Phase 0 — Stabilize the baseline

- [ ] **P0-01:** Review the existing uncommitted setup/dependency changes and capture a clean baseline commit. Document local PHP/Composer, XAMPP port 3307, app startup, migration, seed, test and build commands without committing credentials.
- [ ] **P0-02:** Write an architecture decision record for merchant scope, role values, slot model, status precedence and treatment of legacy purchases. Confirm whether course evaluation strictly requires Laravel 11/MySQL 8; do not downgrade a working app on an assumption.
- [ ] **P0-03:** Make demo seeding repeatable and remove hard-coded `12345678` passwords from source. Keep sample users and data behind a local/demo-only seeder.
- [ ] **P0-04:** Establish quality commands: PHPUnit, Vite build, Laravel Pint, Composer audit, npm audit and one MySQL 8 migration smoke test. Preserve the 59 passing tests.

**Exit:** A new contributor can run the app and tests from documented steps, and the baseline diff is understood.

### Phase 1 — Merchant accounts, staff and permissions

- [ ] **P1-01:** Add merchants, merchant membership/ownership and scoped settings. Backfill existing demo users and operational rows into one demo merchant with an additive migration and a rollback plan.
- [ ] **P1-02:** Keep public site-host registration separate from staff creation; provide administrator employee create/edit/deactivate/reset-invite actions and a separate merchant-owner onboarding flow only if multi-operator tenancy is added.
- [ ] **P1-03:** Centralize authorization in policies/gates. Define a role matrix for every web action, API action and export; scope route model binding and queries by merchant. Keep profile editing available to every role.
- [ ] **P1-04:** Site hosts now verify email before application submission. Complete staff invitation and production mail-delivery behavior before this phase is done.
- [x] **P1-05:** Replace legacy purchase-centric navigation with operations navigation appropriate to each role, without removing old data before its migration is decided.

**Exit:** An administrator can register a merchant and manage employees; two merchants cannot read or mutate one another’s data; each role sees and can perform only its allowed actions.

### Phase 2 — Catalog, slots, machine management and stock input

- [ ] **P2-01:** Expand product catalog with category, active status, unit price and merchant scope. Add validation, search and safe deactivation. Define whether warehouse stock is in scope; separate it from machine quantities.
- [x] **P2-02:** Add machine edit, detail and deactivate/reactivate flows. Store address plus latitude/longitude. Integrate a Google Maps location picker with a manual address fallback and restricted browser key. Browser map field checks remain in `docs/machine-management.md`.
- [ ] **P2-03:** Introduce machine slots (`slot_code`, product, capacity, current quantity, optional item threshold). Migrate existing machine/product stock rows into one slot each, retaining quantities and thresholds. Support more than one slot for the same product and keep a stable slot identifier.
- [x] **P2-04:** Manager manual stock entry records timestamp, actor, reason, and before/after quantity on the current product-per-machine balance. It validates capacity and synchronizes alerts. Physical slot migration remains P2-03. See `docs/stock-entry.md`.
- [x] **P2-05:** Per-machine credentials and a versioned stock-report/heartbeat API validate full snapshots, rate-limit, use idempotency keys and separate device contact from manual edits. See `docs/stock-entry.md` for the PowerShell simulator and remaining browser field checks.

**Exit:** A manager can configure a machine with repeated products in different slots, correct stock and see history; a simulated machine can submit a report without a user login; another merchant or machine cannot write to it.

### Phase 3 — Status, low stock and offline detection

- [ ] **P3-01:** Move status calculation into one tested service/query, applying the decision in Section 2 consistently on cards, lists, filters and exports. Cover inactive and not-yet-reporting machines explicitly.
- [ ] **P3-02:** Extend the implemented item → machine → default alert workflow to physical slots after P2-03. Current stock writes, threshold edits and machine lifecycle actions reconcile immediately; a scheduled scan repairs missed changes. See `docs/low-stock-alerts.md`.
- [ ] **P3-03:** Add a scheduled offline scan using configurable `offline_after_hours`, with an offline event/incident record and recovery transition. Prevent duplicate alerts and notifications on repeated scans.
- [x] **P3-04:** Build a full fleet dashboard with status filters, counts, last-report time and a bounded automatic refresh interval. Preserve filters and show a clear empty state on phone and desktop.

**Exit:** Simulated reports and elapsed time drive the correct four statuses; a stale machine becomes Offline without a page visit, recovers on a new report, and produces one actionable notification per transition.

### Phase 4 — Replenishment planning and field workflow

- [x] **P4-01:** Generate tasks automatically from eligible low-stock product rows while retaining a manager-triggered option. Enforce one open task per machine and calculate suggested quantity from capacity minus current stock. Physical slot IDs remain dependent on P2-03.
- [x] **P4-02:** Let operators edit planned items/quantities, assign a replenisher, set a service date and cancel/retry a task under defined rules. Record changes and prevent stale or duplicate assignments.
- [x] **P4-03:** Build a touch-friendly Today/My Stops page with service dates, assigned-only search, saved item checklist, actual quantities and completion notes. Real phone accessibility review remains.
- [x] **P4-04:** Integrate Google Maps navigation links and on-demand Google Routes Compute Routes for distance/ETA, with typed-origin, missing-pin and API failure fallbacks. Verify actual destinations on phones before deployment.
- [ ] **P4-05:** Complete stock and history atomically. Extend existing history filters/CSV to slot and item details; distinguish suggested from actual quantities and capture completion time/person.

**Exit:** An operator can plan and assign; the assigned replenisher can complete a task on a phone; stock, alerts and history agree after completion; a second completion cannot apply stock twice.

### Phase 5 — Faults and notifications

- [ ] **P5-01:** Add fault type, severity, machine, reporter, assignee, status, timestamps and append-only comments/resolution notes. Implement Reported → Assigned → Resolved → Closed with allowed transitions and role checks; any staff role may report.
- [ ] **P5-02:** Build fault list/detail/report/assign/resolve/close pages and filters. Require resolution notes when resolving; record who moved each transition.
- [ ] **P5-03:** Add database notifications and an inbox with read/unread state. Send low-stock, offline and fault-assignment events to the right users without duplicates.
- [ ] **P5-04:** Add SendGrid email through a queue-backed adapter with retry/failure logging, merchant notification settings and local fake delivery. Keep the API key server-side and never block a stock report on email delivery.

**Exit:** A fault can complete the full workflow with an audit trail; recipients see in-app notifications, and configured email delivery is verified using a test account or provider sandbox.

### Phase 6 — Sales capture and analytics

- [ ] **P6-01:** Add machine-linked sales with quantity, item/slot, sale time, source, price snapshot and optional external reference. Define whether a sale decrements machine stock; if so, do both in one transaction and reject negative stock.
- [ ] **P6-02:** Add validated manager manual sales entry and CSV import with a preview, row-level errors, duplicate detection, clear date/time format and an import result summary. Preserve accepted rows if a file has rejected rows only under a documented partial-import rule.
- [ ] **P6-03:** Provide a simple authenticated sales API for simulator/device input, sharing validation and idempotency rules with CSV/manual entry. Keep legacy user purchases separate until they have a defensible machine mapping.
- [ ] **P6-04:** Build date-filtered top-10 machines by revenue and top-10 products by units sold, with totals, zero-data states and CSV export. Scope queries by merchant and index the report fields.

**Exit:** Manual, CSV and API examples produce the same sales totals; retries do not double-count; a chosen date range changes both top-10 lists correctly.

### Phase 7 — Settings, audit and general exports

- [ ] **P7-01:** Build administrator settings for business details, timezone/currency, default low-stock threshold, offline hours and notification preferences with validation and change history.
- [ ] **P7-02:** Add an append-only activity log for login, employee/role changes, machine/slot edits, stock and sales imports, replenishment completion, fault transitions, settings and exports. Capture actor, merchant, action, target, timestamp and safe before/after fields; never log passwords, tokens or full secrets.
- [ ] **P7-03:** Add an administrator audit screen filtered by user, action and date range. Protect log integrity and define retention/backup behavior.
- [ ] **P7-04:** Add consistent CSV exports for machines, stock, sales and faults, honoring filters, permission checks, UTF-8 and spreadsheet-formula escaping.
- [ ] **P7-05:** Add Google Sheets export through a backend adapter with scoped OAuth/service-account access, clear destination selection, retry/status reporting and a CSV fallback. Record the export in the audit log.

**Exit:** An administrator can configure the merchant, search a representative action in the audit log and export all four datasets to CSV and a permitted Google Sheet; other roles cannot access administrator exports.

### Phase 8 — Release quality and deployment

- [ ] **P8-01:** Review every dashboard, form, table, report and setting at phone, tablet and desktop widths. Check keyboard use, labels, focus, validation, loading, empty and error states, and avoid horizontal overflow.
- [ ] **P8-02:** Run security and data checks: authorization on every ID-based route/API request, input validation, CSRF, token rotation, rate limits, export injection, upload limits, secret handling, backup/restore and queued-job retries.
- [ ] **P8-03:** Exercise the full three-role demo with 5–50 machines and representative stock, fault and sales data. Check dashboard/report query counts and indexes; set a measured response-time target before tuning.
- [ ] **P8-04:** Verify MySQL 8 compatibility, queue worker, scheduler, mail, HTTPS, storage, environment variables and migrations on staging. Deploy via Forge only after a rollback/backup procedure and a staging smoke test.
- [ ] **P8-05:** Update README, API examples, admin guide, external-service setup guide and a short demo script matching every proposal requirement.

**Exit:** The staged app passes automated and role-based manual checks, has recoverable data and can demonstrate all proposal workflows end to end.

## 4. Requirement coverage map

| Proposal capability | Delivery phase | Current starting point |
| --- | --- | --- |
| Merchant registration/login; employee roles/profile | 1 | Auth/profile exist; merchant and employee flows incomplete |
| Machine add/edit/deactivate; Google Maps | 2 | Add/list with text location |
| Product catalog and slot configuration | 2 | Basic products and machine/product stock |
| Manual and machine-API stock entry with timestamps | 2 | Product-per-machine entry, history, and full-snapshot API implemented; physical slot support remains P2-03 |
| Status dashboard, filters, auto-refresh | 3 | Four-state full-fleet dashboard implemented; scheduled offline incidents and other-screen reuse remain |
| Low-stock thresholds and alerts | 2–3 | Partial, synchronized during page requests |
| Offline detection and notification | 3, 5 | Settings field exists; detection absent |
| Task generation, editing and assignment | 4 | Manual generation and assignment exist |
| Replenisher mobile page and Directions | 4 | Today/My Stops, saved checklist, Google Maps navigation, on-demand Routes estimate, and right-column machine map preview implemented; real phone QA and verified demo pins remain |
| Replenishment history | 4 | Filtered history and CSV exist |
| Fault report and four-state workflow | 5 | Absent |
| In-app and SendGrid email notifications | 5 | Absent |
| Manual/CSV sales and machine sales API | 6 | Legacy user purchase flow only |
| Top-10 analytics with date filter | 6 | Absent |
| Merchant settings and staff permissions | 1, 7 | Partial threshold settings |
| Searchable activity audit | 7 | Absent |
| Machine/stock/sales/fault CSV and Sheets export | 7 | Replenishment CSV only |
| Responsive layouts on **all** pages | Every phase, final pass in 8 | Some responsive components exist; full audit pending |

## 5. Cross-cutting acceptance rules

- **Data safety:** Use additive migrations and a backup before transforming current tables. Backfill existing rows into the demo merchant and slots; do not delete `transactions` or `machine_product_stocks` until a verified replacement and rollback exist. Never run `migrate:fresh` on the live local database.
- **Authorization:** Test each role for allowed and forbidden actions, plus cross-merchant access to direct URLs, API IDs and exports. A hidden button is not an authorization check.
- **Consistency:** Stock changes, sale deductions and restock completion must be transactional and idempotent. Alert/notification generation must tolerate scheduler retries.
- **API contract:** Publish request/response examples, validation errors, authentication, rate limits and retry behavior. Use fake machine clients for demos; no hardware is required.
- **Responsive and accessible UI:** Verify at roughly 360 px, tablet and desktop widths with keyboard-only operation and readable error states. Apply this to all pages, not just the replenisher page.
- **Tests per slice:** Add focused feature tests for business rules and permissions, integration tests for external adapters using fakes, and at least one real MySQL 8 migration/query smoke test. Keep `php artisan test`, `npm run build`, `composer audit` and `npm audit` green.
- **Release evidence:** Every completed checkbox should link to its implementation PR/commit, test result and a short demonstration note. Update this plan when scope or assumptions change.

## 6. External-service workstreams and prerequisites

The proposal assigns one integration to each of four members. The member numbers below follow that proposal; names or ownership can be changed without changing phase dependencies.

| Proposal member | Integration | Prepare before implementation | Delivered in |
| --- | --- | --- | --- |
| 1 | Google Maps | Browser key restricted to app origins; geocoding/map billing and test quota; manual location fallback | Phase 2 |
| 2 | Twilio SendGrid | Sender/domain verification, server-side API key, test recipient and fake mail mode | Phase 5 |
| 3 | Google Routes (Compute Routes) | Demo key in ignored `.env`, server-side Laravel call, location consent or typed origin, and no-key Google Maps navigation fallback; replace key before public/billed use | Phase 4 |
| 4 | Google Sheets | Decide OAuth vs service account, destination ownership/sharing, server-side credentials and test spreadsheet | Phase 7 |

No real credentials are required to start domain-model or UI work. Use configuration checks and fakes until each integration is available.

## 7. Suggested next build slice

Start with **P0-01 through P1-03**: preserve the working baseline, add merchant ownership, fix registration/roles, and enforce policies. These tasks prevent later machine, stock, sales and export work from introducing cross-merchant data leaks. Product-level stock entry can be built on the current machine/product balance as scoped in `docs/stock-entry.md`; complete **P2-03** before claiming physical slot accuracy or accepting slot-level hardware payloads. Build device reporting and analytics only after their stock identity and audit rules are explicit.

For each subsequent work session: pick the next unchecked task whose dependencies are complete, implement the vertical slice, run its focused tests and the baseline gates, update its checkbox and decision log, and record any remaining risk here.
