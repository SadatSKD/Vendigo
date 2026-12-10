# Replenishment task generation

**Status:** Built on 10 December 2026 for the current product-per-machine stock model. This document records the implemented workflow, operational commands, and remaining expansion points.

## 1. Goal

Turn low-stock incidents into a clear restocking plan automatically. Each plan tells dispatch **which machine**, **which products**, and **how many units are suggested**. An operator checks and edits the plan, chooses a replenisher and service date, then the worker records actual quantities on the existing mobile checklist. A suggestion is a calculation from machine capacity, not a promise that warehouse stock is available.

This first release uses the current one-product-per-machine stock row. When physical slots are introduced under `BUILD_PLAN.md` P2-03, each suggested line must reference a stable slot ID so repeated products can be planned independently.

## 2. Current implementation audit

| Requirement | State | What the repository does today |
| --- | --- | --- |
| Find machines and items needing restock | [x] | `LowStockAlertService` maintains low/empty incidents. The current `ReplenishmentController::generate` reads active and acknowledged alerts on active machines. |
| Suggested quantity | [x] | The generator calculates `max(0, capacity - current quantity)` for each alerted item and groups items into one pending task per machine. The stop detail shows the suggested load. |
| Prevent duplicate generation | [x] | The nullable unique `open_machine_key`, machine-row lock, and alert-to-item link enforce one open task per machine and suppress repeat planning of an already handled incident. Explicit retry requires a manager and reason. |
| Automatic generation | [x] | Alert reconciliation plans immediately after stock or threshold changes; `replenishments:plan` repairs missed work every five minutes through `schedule:work`. The existing Generate button calls the same service. The first live scan created 11 unassigned tasks. |
| Operator edits the plan | [x] | The protected plan page edits products already in machine stock, planned units, and zero-unit reasons. It separates `suggested_quantity`, `planned_quantity`, and final actual `quantity_added`; it checks version and free capacity. |
| Assign to a replenisher | [x] | `replenishments.assign` accepts only a `replenisher` account and service date. Saved progress requires explicit reset confirmation on reassignment; workers receive a database notification. |
| Mobile completion and stock reconciliation | [x] | The replenisher records/checks actual units; completion rechecks capacity, updates stock and alert state in one transaction, and rejects repeated completion. |
| Board and history | [x] | Active plans have a separate search and stage filter, product/quantity preview and review flag. Task detail links to the edit form; history and CSV remain available. |

The new planning tests cover automatic creation, idempotence, adding alerts, assigned-plan review, protected edits, version checks, and suppression after a still-low completion. The existing replenishment and mobile tests remain in the suite.

## 3. Workflow and decision rules

1. A stock write or threshold change reconciles low-stock alerts. The planner picks up open low/empty incidents for **active** machines. A scheduled scan catches missed events, so opening a page is never the trigger. Keep the manual Generate action as a repair/control button.
2. For each machine with eligible incidents, create **one unassigned pending task** if none exists. Add one line per alerted stock item with current quantity, capacity, effective threshold, and suggested load `max(0, capacity - quantity)`. Zero-free-space lines are not actionable and need a visible data-quality warning rather than a zero-unit task.
3. Use the incident ID as the planning source. Repeated scans must not create another task for the same unresolved incident. A recovered item produces no new plan; if it later falls low, its new incident may produce a new plan. Completing or cancelling a task while an incident remains low must not create an endless replacement loop; an operator may explicitly request a retry with a reason.
4. While a task is **unassigned and untouched**, the planner adds newly low items. A changed stock quantity or capacity flags the existing plan for review. Once an operator changes a line or assigns a worker, the planner never overwrites it; newly low items flag **Needs dispatch review**. A dispatcher includes a new alert or records why its planned quantity is zero.
5. Operator edits are separate from field completion: choose planned quantities (including an explicit zero with a reason), add/remove eligible current-stock items, and save a note. Validate that every planned amount is an integer between zero and the machine's current free capacity. Show the auto suggestion beside the edited value. Plan edits never change machine stock.
6. Operators assign a plan without unresolved review flags to a replenisher and choose a Bangladesh service date. Until assignment, the task does not appear in any worker's My Stops page and cannot be completed. Only that assigned replenisher can save progress or complete the checklist; an operator/admin can review and assign but cannot claim to have loaded stock. Reassignment or an edit that would reset a worker's saved checklist requires explicit confirmation and records who made the change; the worker receives a database notification. The field worker may load a different actual amount and explain exceptions. Completion records actual units, not the suggestion.
7. Deactivating a machine cancels its pending task as the existing lifecycle code does. A later reactivation runs a fresh alert check and plans only eligible incidents. Cancelled and completed records remain in history.

The database status can remain `pending`, `completed`, or `cancelled` for compatibility with the existing mobile page. Derive board columns from `assigned_to`, checklist progress, and status: **Unassigned**, **Assigned**, **In progress**, **Completed/Cancelled**. Do not claim a new status value without changing every route and field view that reads it.

## 4. Roles and authorization

| Role | Allowed |
| --- | --- |
| Admin | See all plans, generate/retry, edit, assign, cancel, review history and CSV. |
| Operator | Same dispatch actions for operational tasks; no merchant settings or staff-role management. |
| Replenisher | See only assigned stops; save own checklist and actual quantities; complete own active stop. Cannot generate, edit planned quantities, assign or read other workers' tasks. |
| Site host / normal user | No replenishment management access. |

Enforce these rules on every HTTP action and direct URL, not only by hiding buttons. A future multi-merchant deployment must scope tasks, machines, alerts, workers and CSV exports to the signed-in merchant; the present academic installation is single-company.

## 5. Screens and search placement

- **Operator Today:** an unassigned/needs-review count and the next urgent machine; link to a filtered Replenishment Board. Show whether a low-stock alert has a plan or still needs dispatch review.
- **Replenishment Board:** search by task reference, machine code/name, product, or assignee **above** the active board. Adjacent status, machine/area, assigned worker, service-date, and priority filters with Reset. Cards or compact rows show machine, site, severity, items, total suggested/planned units, plan freshness, worker, date, and one obvious **Review plan** or **Assign** action. Separate completed/cancelled history below or behind a tab so it cannot bury active work.
- **Plan detail/edit:** machine address and last stock report first; table with product image/name, current units, capacity, threshold, auto suggestion, editable planned units, and reason for zero/removal. Show a **Stock changed since planning** banner if inputs are stale. Save plan, then Assign worker/date. On phones, use product cards and large controls. If a worker has progress, explain exactly what will be reset before confirming a change.
- **Replenisher stop:** preserve the existing mobile checklist. Show planned units as guidance and actual units as a distinct field. Mark a changed assignment/plan clearly so the worker can recheck the load before completing. **Today** shows due/undated pending assignments and today's completed receipts; **All** and **Completed** include older receipts. My Stops refreshes every 30 seconds while visible, without interrupting a focused search field. When work is unassigned, explain that dispatch must assign it first.
- **Machine and alert pages:** show the linked pending task or a **Needs task** state. A manual Generate action remains available for recovery; it should report created, updated, and skipped counts.

## 6. Data and service specification

- Add an additive migration, preserving existing tasks. Store `suggested_quantity` (calculated at generation), `planned_quantity` (operator decision), and final `quantity_added`/`quantity_after` (actual completion) separately. Backfill pending tasks from their current `quantity_added`; do not relabel completed actual amounts as suggestions.
- Link each planned item to its originating `low_stock_alert_id` and current stock-row ID. Record generated/edited source, planner/editor user, version, last planned time, and a dispatch-review flag. Keep an append-only plan event for generation, line edits, assignment, reassignment, suppression/retry, and cancellation. Preserve historical task items and exceptions.
- Enforce one pending task per machine with a nullable unique open-machine key. Lock the machine and task rows when generating/editing/assigning; use an optimistic form version when saving an edit. Give a clear refresh-and-review response on a stale form. Repeated worker and scheduled calls must be idempotent.
- Extract planning from the controller into `ReplenishmentPlanningService::planForMachine()` and `planAll()`. Run it after committed stock/threshold/alert changes, with a scheduled repair command (for example every five minutes). Use the existing manual Generate endpoint as a call into the same service. A queue outage or failed planning attempt must not make an accepted stock write appear unsuccessful; the scheduled pass retries it.
- Use current machine stock and capacity at generation and again at edit/assignment/completion. Offline readings are marked as stale and require operator review before assignment. Never use the catalog's `quantity_available` as machine capacity or claim warehouse availability until a warehouse module exists.
- Keep Google Maps travel preview in the field-stop feature; task generation itself needs no external API or paid service. Update `config/assistant.php` only when the new board/edit routes are live.

## 7. Build checklist

1. [x] Add additive task/line planning fields, incident linkage, open-task uniqueness, and audit events. Backfill existing pending records without changing completed receipts; migrate the populated MySQL database.
2. [x] Build one idempotent planning service with machine-row locking, incident suppression and explicit retry; use it from the existing Generate button.
3. [x] Connect planning to stock/threshold alert reconciliation and a scheduled repair scan. A failed plan attempt is reported and retried without rejecting the stock report.
4. [x] Build admin/operator plan editing, validation, version checks, reassignment confirmation, activity history, worker-progress protection, and database notifications.
5. [x] Add active-board search/stage filters, item previews, review flags, a responsive plan form, and planned versus actual labels while preserving field completion and history export.
6. [x] Update chatbot link facts, setup instructions, `BUILD_PLAN.md`, tests, and the populated local database.

### Commands and technical notes

- Apply the migration with `php artisan migrate`; start `php artisan schedule:work` alongside the Laravel server. Run `php artisan replenishments:plan` to repair missed plans immediately. The existing **Generate tasks** button runs alert reconciliation and the same planner.
- `ReplenishmentPlanningService` locks each machine before inspecting alerts and tasks. `open_machine_key` is unique while a task is pending and is cleared at completion/cancellation. Each planned item stores its source alert ID, stock-row ID, suggestion, planned units, and optional reason. `replenishment_plan_events` records generation, review, edits, assignment, cancellation, retry and completion.
- Plan edits use `plan_version` to reject stale forms. Assignment rechecks current stock and requires review if stock has changed. A worker's saved checklist is reset only after explicit confirmation. Completion rechecks free capacity, records actual units and stock entries in one transaction, and reconciles alerts.
- The current data model has one stock row per product per machine. Physical slot IDs, warehouse availability, priority/area board filters, and a real-phone accessibility pass remain future work. The suggestion is `capacity - current`, not guaranteed warehouse stock.

## 8. Acceptance checks

1. A low or empty item on an active machine creates one unassigned task automatically within the configured scan interval, with the correct products and `capacity - current` suggestions. Repeated scans or button clicks do not duplicate it.
2. A second low item joins an untouched, unassigned plan. A manually edited or assigned plan is never silently rewritten; a newly uncovered alert is visible to dispatch.
3. An operator can edit quantities and assign a replenisher/date. Invalid, over-capacity, stale-version, inactive-machine, and unauthorized changes leave the task and stock untouched. A replenisher cannot edit or assign by guessing a URL.
4. Reassignment or editing after worker progress gives an explicit reset warning, logs the decision, and makes the revised checklist visible to the affected worker.
5. Completing a stop updates stock and low-stock alerts once using actual units. If the item remains low, the same incident does not generate an endless new task. Recovery followed by a new low incident can generate a new task.
6. Deactivation cancels the pending task; cancelled/completed history and CSV remain correct. At phone width, dispatch and field users can finish their respective actions without horizontal scrolling.
