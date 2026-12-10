# Low stock alerts

**Status:** Low-stock alert completion built 10 December 2026 for the current one-product-per-machine stock model. Independent thresholds for repeated physical slots remain dependent on `BUILD_PLAN.md` P2-03.

## 1. Purpose and expected behavior

Vendigo staff set a minimum stock quantity for a product in a machine. When its current quantity is **less than or equal to** the effective threshold, the system records one actionable alert. Zero stock is marked **Out of stock**. Staff see affected machines and products on the dashboard and in a searchable alert list. An alert resolves when stock recovers or the machine is taken out of service.

Threshold precedence is **item in machine → machine → Vendigo default**. A blank override inherits the next level; zero is an explicit threshold and means only an empty item alerts. Thresholds count units, not percentages. A machine may be Offline and have low stock at the same time; the fleet's primary status remains Offline, while its stock alert stays visible with a stale-reading warning.

## 2. Audit of the current repository

| Requirement | Current state | Evidence / limitation |
| --- | --- | --- |
| Merchant default, machine, and item thresholds | [x] Built | `vendigo_settings.default_low_stock_threshold`, `vending_machines.threshold`, `machine_product_stocks.item_threshold`; `MachineProductStock::effectiveThreshold()` applies the priority. |
| Threshold settings page | [x] Built | `/low-stock-alerts/thresholds` displays all three levels. Admins can save; operators see read-only values. Item overrides are checked against capacity and the batch rolls back on validation failure. |
| Low/empty alert records | [x] Built | `LowStockAlertService::sync()` opens, refreshes, reactivates on worsening, and resolves records. Original trigger values are preserved; current readings and transition events are separate. A nullable unique open stock key prevents duplicate unresolved incidents. |
| Stock changes refresh alerts | [x] Built for current model | Manual entry, machine API snapshots, replenishment completion, machine creation, threshold edits, activation, reactivation, and deactivation reconcile within the write transaction. Product catalog deletion is blocked when it would erase machine stock or alert history. |
| Dashboard visibility | [x] Admin and operator | Both dashboards list product-level active and acknowledged alerts with remaining units, threshold, severity, age, and a filtered link. The top-bar badge counts `active` only; acknowledged incidents remain listed and eligible for restock planning. |
| Alert list and acknowledgement | [x] Built | Search and status/severity/machine filters, actor/time of acknowledgement, resolved history, and an incident activity page exist. Acknowledgement is not resolution; restock task generation still includes acknowledged alerts. |
| Automatic reconciliation | [x] Built | Dashboard, fleet, and alert GET actions no longer mutate alerts. `alerts:reconcile` is scheduled every five minutes as a repair scan; start `schedule:work` in local development. |
| Physical slots | [ ] Planned dependency | Current stock has one row per machine/product. Two slots containing the same product cannot have separate quantities or thresholds; see `BUILD_PLAN.md` P2-03. |

`tests/Feature/LowStockAlertTest.php` covers threshold precedence, boundary equality, empty stock, recovery, incident history, permissions, batch rollback, dashboard visibility, and read-only GET behavior. A separate database unique key and machine-row lock protect concurrent reconciliation. The physical-slot migration is not complete.

The additive migration was applied to the populated local MySQL database on 10 December 2026. It retained 20 existing alerts and linked all 15 unresolved alerts to stock rows; 20 historical incidents received imported baseline events. The full test suite passed with 130 tests and 737 assertions (129 tests reported existing PHP 8.5 deprecation notices), and Blade templates compiled. A real phone layout check and a two-client concurrency exercise remain manual verification items.

## 3. Roles and screens

| Role | View | Change thresholds | Alert action |
| --- | --- | --- | --- |
| Admin | Dashboard summary, full alert list/history, threshold settings | Default, machine, and item | Acknowledge, open machine, initiate restock planning |
| Operator | Today action queue and full alert list/history; read-only effective thresholds | No | Acknowledge and dispatch restock work |
| Replenisher | Assigned stop and its item quantities | No | Record actual stock while completing an assigned stop; the resulting alert is reconciled automatically |
| Site host / normal user | No management alert list | No | No management alert action |

Keep the alert list's search above the table, followed by Status, Severity, and Machine filters with a Reset link. On the admin dashboard show the affected machine, product, remaining units, threshold, age, and link to that filtered machine's alerts. On Operator Today show the most urgent item alerts or a compact item summary under the machine action queue. Label acknowledged items separately from active items so the badge and dashboard counts have a clear meaning. Do not expose management links through the chatbot to other roles.

## 4. Data and lifecycle contract

- One unresolved alert per physical stock item. `active` means staff action is needed; `acknowledged` means staff saw it but it is still low; `resolved` means stock rose above the threshold, the item was removed, or its machine was deactivated.
- The initial trigger time and quantity remain historical facts. Later syncs update a **current** quantity, effective threshold, severity, and last-checked time without overwriting the original trigger snapshot. Record resolution time and cause. If the same item falls low again after resolution, create a new incident.
- Acknowledgement stores the actor and time. It does not change stock or complete a replenishment. If an acknowledged low item becomes empty, reactivate the same incident and clear or retain acknowledgement history according to an explicit audit event.
- Reconcile changes in the same transaction as stock or threshold writes. Lock the affected stock row; add a database uniqueness mechanism for the unresolved item key so concurrent reports cannot create duplicate open incidents. A periodic reconciliation job repairs imported or missed changes but is not the primary trigger.
- Keep the fleet status calculation consistent with alert thresholds. Offline takes precedence as a primary status, but low/empty counts and alert records remain visible with the last stock report time.
- When P2-03 introduces physical slots, attach alerts to a stable stock/slot ID rather than only machine and product. Migrate existing alerts and preserve their history before allowing repeated products in one machine.

## 5. Implementation plan — wait for build signal

1. [x] **Permissions and threshold save.** Threshold writes are admin-only while operators retain read access and acknowledgement. Posted machine and stock IDs, nullable inheritance, nonnegative values, and item capacity are validated before a transactional save and reconciliation.
2. [x] **Reliable alert transitions.** Original trigger values, current values, acknowledgement actor/time, resolution cause, and activity events are stored separately. A nullable unique open stock key plus machine-row locking prevents duplicate unresolved incidents; resolved history is retained.
3. [x] **Immediate triggers.** Current stock write paths, machine setup, threshold edits, activation, reactivation, and deactivation reconcile at write time. Read pages no longer create alerts. A five-minute scheduled scan repairs missed/imported changes. Physical slot addition/removal awaits P2-03.
4. [x] **Dashboard and alert UI.** Admin and operator dashboards show item alerts with filtered links. The list shows current versus trigger values, status, acknowledgement, stale device-report hint, and a detail timeline. Phone layout still needs manual device review.
5. [ ] **Slot migration compatibility.** Coordinate with `BUILD_PLAN.md` P2-03 before promising independent thresholds for repeated products. Preserve current product-level behavior until the slot migration is ready; then migrate alert linkage and add per-slot tests.
6. [x] **Update chatbot and documentation.** The link description, chatbot feature note, and local scheduler setup now match the new permissions and alert lifecycle.

## 6. Technical touchpoints

- Existing models/tables: `VendigoSetting`, `VendingMachine`, `MachineProductStock`, `LowStockAlert`; `vendigo_settings`, `vending_machines`, `machine_product_stocks`, `low_stock_alerts`.
- Existing service: `app/Services/LowStockAlertService.php`; stock write paths in `MachineStockService`, `ReplenishmentController`, `VendingMachineController`, and `MachineLifecycleService`.
- Existing routes: `low-stock.index`, `low-stock.acknowledge`, `low-stock.thresholds`, `low-stock.thresholds.update`. Reuse named routes; do not add public alert APIs.
- UI: `resources/views/low-stock/`, admin/operator dashboard views, machine detail, and role-aware navigation. Keep server-side authorization in routes/controllers, not only hidden buttons.
- New migration, if needed: additive alert audit/current-value columns and unresolved-item uniqueness. Do not reset the populated local MySQL database.
- No Google Maps, Cloudinary, Gemini, or paid service is required for alert calculation.

## 7. Acceptance checks

1. With default 5, quantity 5 opens one Low alert, 6 opens none, and 0 opens Out of stock. An item override of 3 supersedes a machine threshold of 10 and default 5; blank values inherit, while zero remains explicit.
2. A machine threshold edit immediately opens or resolves its affected alerts without visiting a dashboard. A manual count, machine report, and completed restock each update the dashboard and alert list immediately.
3. Two simultaneous or retried stock reports produce one unresolved alert for the same item. A resolved incident remains in history; a later low reading creates a new one.
4. An operator can see and acknowledge alerts but receives 403 on threshold writes, including a direct URL/HTTP request. A replenisher and public user cannot read the manager alert list.
5. Admin and operator dashboards show actionable low/empty items with valid filtered links. An acknowledged alert is visibly distinct and remains eligible for restock planning. Offline machines do not lose their low-stock records.
6. Deactivation resolves open alerts; reactivation rechecks current stock. A failed threshold batch or stock write leaves both stock and alert records unchanged.
7. Phone and desktop checks confirm readable filters, severity, timestamps, and empty states. All affected feature tests pass on the local MySQL configuration as well as the test database.
