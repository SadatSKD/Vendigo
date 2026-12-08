# Vendigo role-based product and interface plan

**Prepared:** 4 December 2026<br>
**Status:** In progress. The first role-based interface slice is live; the later modules below remain the build roadmap.<br>
**Scope:** Three staff experiences for a small vending operator with roughly 5–50 machines. A separate public site-host application flow is specified in `docs/machine-placement-application.md`. This plan complements `BUILD_PLAN.md` and the revised functional-requirements proposal.

## 1. Industry benchmark and what Vendigo should learn

**Reference company: Cantaloupe.** Its [Seed Cashless+](https://www.cantaloupe.com/products/software/seed-cashless-plus/) product targets smaller vending operators and emphasizes machine depletion alerts, machine-level restocking, sales-informed product decisions and daily service stops. [Seed Live](https://www.cantaloupe.com/products/software/seed-live/) describes telemetry-based device status and sales reporting. Its separate [Seed Driver](https://www.cantaloupe.com/products/software/seed-driver/) app emphasizes a driver's service schedule, inventory updates at a stop, and the distinction between remaining and completed locations. [Seed Pro](https://www.cantaloupe.com/products/software/seed-pro/) includes deeper route scheduling, maintenance tickets and back-office controls; [Seed Analytics](https://www.cantaloupe.com/products/software/seed-pro/seed-analytics/) emphasizes immediate dashboard metrics and report drill-down.

**Design inference for Vendigo:** The owner, dispatcher and field worker should not all land on a copy of the same dashboard. The owner needs business oversight and controls, the operator needs an exception queue and dispatch tools, and the replenisher needs a short list of assigned stops and a fast on-site checklist. The public Cantaloupe pages describe capabilities, not its internal permission model or exact screen layouts; the role model and layout below are a Vendigo design proposal, not a claim about Cantaloupe's UI. Vendigo should borrow the workflow ideas without copying branding or adding enterprise-only features that a 20-machine demo cannot justify.

### Scope decisions

- **Keep the four-state Fleet Status feature for all three roles.** Admin and operator get it as a primary operations page; replenisher gets a read-only Fleet Status entry, while their home screen emphasizes assigned machines. This preserves the existing all-role access.
- **Separate overview from work.** A role's first page answers “What needs my attention now?” and offers the next action. It should not put the full product catalog, every alert and every machine on every home screen.
- **One business system, three views.** Share data, status rules, visual components and accessibility. Change navigation, default cards, calls to action and edit permissions by role.
- **Use the current 20-machine demo as a review fixture.** The design must remain usable with zero machines and with 50 machines. Counts must show their update time and data source.
- **Keep advanced optimization out of the first release.** Cantaloupe's larger products support sophisticated route/warehouse planning; Vendigo first needs dependable stock, assignments, faults and sales records.

### Implementation progress (4 December 2026)

- [x] Separate administrator Overview, operator Today, replenisher Today/My Stops, and a safe legacy-account page.
- [x] Role-specific sidebar and mobile field navigation show working screens only.
- [x] Dedicated Fleet Status page remains available to all staff roles and legacy `user` accounts, with read-only status, machine, location and report-age filters and one-minute refresh.
- [x] Machine directory and detail drill-down, including slot search and read-only field access.
- [x] Operator catalog access and product search; admin/operator top-bar machine search.
- [x] Replenisher Today shows only assigned pending stops and stops completed today; task detail and CSV/history routes enforce field permissions.
- [x] Replenishment board surfaces pending assignments first; three repeatable demo assignments support field testing.
- [ ] Merchant ownership and cross-merchant isolation, admin team management and separate operator onboarding. Public site-host registration is implemented.
- [ ] Fault workflow, machine-linked sales/analytics, notification inbox, integration settings, audit log and general exports.
- [x] Replenisher service dates, saved checklist, Google Maps navigation and on-demand travel estimate; phone QA remains.
- [ ] Machine stock correction history and full route planning.

The checked items describe this first implementation slice. The screen specifications below still describe the intended finished product.

## 2. Starting product audit

This table records the state before the first role-based interface slice. The progress checklist above tracks what has since been built.

| Current behavior in this repository | Why it feels the same or causes confusion | Planned correction |
| --- | --- | --- |
| `layouts/app.blade.php` builds nearly one sidebar for everyone; admin only gets the legacy Product and Sales links. | Operator and replenisher still see the same Dashboard, Machines, Alerts and Replenishment labels. | Build role-specific navigation definitions and active states; leave shared account/profile controls. |
| `/dashboard` calls one controller and renders the same machine cards, low-stock table and global product inventory for all roles. | The first screen does not reflect each person's job. | Dispatch to three role home views; keep the full Fleet Status view separately accessible to all. |
| `products.index` is labeled “Stock Entry,” but edits a global product quantity. | Catalog, warehouse quantity and stock inside a specific machine are different concepts. | Rename the existing flow during migration; add real machine slot stock entry and history. |
| `transactions.index` is labeled “Sales,” but transactions are legacy user purchases without a machine ID. | It cannot support top-machine revenue or operational sales analytics. | Build machine-linked sales entry/import and analytics; preserve legacy transactions separately. |
| The replenishment page mixes pending assignments with completed history. | A field worker must scan administrative history to find today's work. | Separate operator task board, replenisher Today/Route and history views. |
| The four-state machine dashboard is implemented for every signed-in user, with filters and a one-minute reload. | It is valuable shared information, but currently occupies the same home page for all roles. | Preserve its status service and filters in a dedicated Fleet Status page; show compact role-specific summaries on home pages. |
| Public registration now creates a `site_host`; old `user` accounts remain legacy. There is still no merchant/team model or universal policy layer. | Site hosts must not see the staff fleet or manage machines. | Keep the placement policy and role checks; add merchant ownership and staff invitations before supporting multiple operators. |

## 3. Experience principles and visual direction

1. **Task-first hierarchy:** one page title, one primary action, then the highest-priority cards or queue. Put secondary settings and exports away from the daily work path.
2. **Status with context:** every status pill has text, color and a timestamp. Never rely on color alone. A machine card answers what happened, how long ago and what action is available.
3. **Search close to the data:** a page-level search box sits above a list/table. Filters sit beside or immediately below it. Do not add decorative search to short settings or form pages.
4. **Progressive detail:** summary card → filtered list → record detail → edit/complete action. Browser Back and query parameters preserve the user's place and filters.
5. **Mobile field speed:** large tap targets, sticky primary action, minimal typing, usable at 360 px, and a task can be completed with one hand. Admin and operator tables become readable cards on phones.
6. **Honest data:** label simulated/demo data, stale reports, unknown values and failed integrations. A page must not imply real telemetry or sales when only seeded or manual data exists.
7. **Consistent design system:** retain Vendigo's dark theme and status colors, but reduce competing accent colors in one screen. Use one primary accent for the action, red for urgent/out, amber for restock, blue for offline/information and green for healthy/completed.

### Shared application shell

**Desktop:** narrow sidebar at left; top bar with page title/breadcrumb, global search for admin/operator, notification button and account menu. Main content uses a responsive 12-column grid: priority cards first, then lists and charts. Keep action buttons in the page heading rather than scattered across cards.

**Mobile:** role-specific header, search within the current page, filters in a compact drawer or scrollable chips, cards instead of wide tables. Replenisher gets bottom navigation: **Today · Route · Fleet · Inbox · Profile**. Admin/operator can retain a drawer because their menus are larger. No horizontal page scroll for routine tasks.

**Shared components to build:** page heading/action, KPI card with trend and timestamp, searchable/filterable list, status chip, empty state with next action, alert banner, confirmation dialog, activity timeline, responsive table/card pair, loading skeleton, inline form error and notification toast. Use accessible labels, visible keyboard focus and confirmation only for consequential changes.

## 4. Role homes and navigation

### Administrator — owner view

**Question answered:** “Is the business healthy, and what requires my decision?”

**Home `/dashboard` (admin view):**

1. Top strip: active machines, offline machines, open severe faults, tasks overdue, today's recorded revenue. Each card opens a filtered operational page; revenue is hidden or marked “no sales data” until machine-linked sales exist.
2. Attention panel: items requiring owner action, such as unassigned urgent faults, aging offline incidents, failed imports/exports or pending staff invitations. Sort by severity and age.
3. Fleet health snapshot: counts by the four status categories, five most urgent machines and a link to full Fleet Status.
4. Business snapshot: date picker, top products and top machines once sales data exists. Until then, show a purposeful empty state.
5. Team/operations snapshot: open tasks by assignee, overdue work and recent audit activity. No full product catalog on the home page.

**Sidebar:** Overview; Fleet Status; Machines; Inventory & Catalog; Replenishment; Faults; Sales & Analytics; Notifications; Team & Roles; Exports; Audit Log; Merchant Settings. **Account menu:** My Profile, Password, Sign Out.

**Primary actions:** Add machine, Invite employee, Export report. Only one is primary per page. Admin can enter operator tools, but the owner home remains oversight-focused.

### Operator — control room view

**Question answered:** “What must be dispatched or corrected today?”

**Home `/dashboard` (operator view):**

1. Queue counts: offline, out of stock, needs restocking, unassigned faults and tasks due today. Each opens the matching filtered queue.
2. “Needs action” list: machine, reason, age/last report, location, suggested action and assignee. Default sort: urgent offline/fault, then empty slots, then low stock. Allow the operator to change sort.
3. Dispatch panel: unassigned replenishment tasks with suggested items and quantities, assign action and a compact staff availability list.
4. Recent changes: newly reported machine data, completed restocks, resolved faults and import errors. Avoid owner-only finance and staff administration here.

**Sidebar:** Today; Fleet Status; Machines; Stock & Alerts; Replenishment Board; Faults; Sales Entry; Analytics (read-only); Inbox; My Profile. No merchant settings, team permissions, audit administration or general export center.

**Primary actions:** Generate/assign restock, record stock, report/assign fault, import sales. Give operators the catalog edit rights the proposal actually requires, while reserving merchant/team policy changes for admin.

### Replenisher — field view

**Question answered:** “Where do I go next, and what do I load?”

**Home `/dashboard` (replenisher view):**

1. Header: greeting, local date and progress **completed / assigned stops**. If no tasks, show “No stops assigned today” and the next scheduled date, not business-wide analytics.
2. Next-stop card: machine code/name, address, status, due time, travel/directions button, contact and number of items to fill. “Start stop” is the primary action.
3. Today's stops: ordered list with **To do · In progress · Completed** sections. Each card shows product count, units to add, distance only when geolocation is available, and an offline/fault warning if relevant.
4. Quick action: Report a fault at the current machine. Inbox summary only for assignments or changes affecting this person.

**Bottom navigation:** Today; Route; Fleet Status (read-only); Inbox; Profile. Do not show Catalog, Sales, Team, Audit or Merchant Settings. A field worker may see all merchant machine statuses in the shared Fleet Status page as requested, but cannot change fleet configuration or view private owner data.

**Primary actions:** Start stop, record actual quantities, complete stop, report fault. The field flow must work if Maps/Directions is unavailable.

### Legacy `user` role

The current `user` value is used by an older product-purchase flow and is not one of the three proposal roles. Before redirecting `/dashboard` by role, inventory existing accounts and decide whether to migrate each to replenisher or remove access to operations. Do not quietly give every legacy `user` field permissions. Provide a safe transitional page or explicit 403 for unresolved accounts. Preserve old transactions until a data migration is approved.

## 5. Navigation and permission matrix

**Legend:** V = view, C = create, E = edit/act, A = administer/assign/export, — = no access. A visible menu item never replaces server-side authorization.

| Area | Admin | Operator | Replenisher |
| --- | --- | --- | --- |
| Role home | Owner overview | Operations Today | My Today/Route |
| Fleet Status | V | V | V, read-only |
| Machines and location | V/C/E/deactivate | V/C/E within policy | V and directions |
| Catalog and slot layout | V/C/E | V/C/E | View assigned stop items only |
| Stock corrections | V/C/E with reason | V/C/E with reason | Record actual stock for assigned stop |
| Low-stock alerts | V/A | V/E acknowledge | View relevant alerts |
| Replenishment tasks | V/A | V/C/E/assign | View/complete assigned only |
| Faults | V/A | V/C/E/assign/close | V/C; resolve only if assigned and policy permits |
| Machine-linked sales | V/A | V/C/import | — |
| Analytics | V | V | — |
| Notifications | Personal inbox + settings | Personal inbox | Personal inbox |
| Team and roles | V/C/E/A | — | — |
| Merchant settings, integrations | V/E/A | — | — |
| General exports and audit log | V/A | Approved operational CSV only | — |
| Own profile | V/E | V/E | V/E |

**Policy requirements:** enforce abilities in routes/controllers and scoped queries; direct URL access, API calls and exports must match the matrix. Replenisher task completion requires assignment to that user. All role-specific counters must be computed within the signed-in merchant. Record sensitive actions in the audit log. Admin/operator views should not assume that hiding controls prevents access.

## 6. Screen-by-screen specification and search placement

| Screen | First visible content and actions | Search and filters | Empty/error/permission behavior |
| --- | --- | --- | --- |
| **Admin Overview** | Owner KPIs, attention queue, fleet summary, sales and team cards | No generic search inside KPI area; global search in top bar | Missing sales show “No machine sales recorded”; integration failures do not erase fleet metrics |
| **Operator Today** | Urgent queue and dispatch actions | Queue search by machine code/name/location above list; status/severity/age/assignee chips below | Zero urgent items shows “All clear” plus links to fleet and tasks |
| **Replenisher Today** | Next stop and today's progress | Search icon expands “Find today's stop” above task list; tabs for To do/In progress/Completed | No assignments, overdue assignment and changed assignment each have distinct messages |
| **Fleet Status** | Four counts, last refresh, machine list/map toggle, status legend | Search box directly above list: code, name, location. Adjacent status, location, last-report-age filters and sort | All roles can read. Filter URL persists on refresh. Empty result offers Clear filters; stale data labeled |
| **Machine Detail** | Identity, status, last report, location/contact, next task/fault | Tabs: Overview, Slots & Stock, Sales, Faults, Activity. Search slots by code/product within Slots tab | Deactivated machine has a banner; edit controls only for admin/operator |
| **Machine Create/Edit** | Identification, map/manual location, contact, device/reporting settings | No page search; product selector within slot configuration is searchable | Validation stays beside field; map failure allows typed address |
| **Catalog** | Product table and Add product | Search name/SKU/category above table; filters category/active; sort price/name | Empty catalog has Add product; inactive items clearly marked |
| **Stock & Alerts** | Urgent low/out list and threshold summary | Search machine/product at top; severity, status, location, age filters | Acknowledged is not resolved; show who acknowledged and when |
| **Stock Entry/History** | Chosen machine and slot quantities, reason and save | Machine picker search first; history search product/actor with date/source filters | Prevent quantity beyond capacity and show before/after audit |
| **Replenishment Board** | Kanban or compact table: Unassigned, Assigned, In progress, Completed | Search task ID/machine/assignee above board; date, status, area filters | Operators can edit/assign; field staff see only their task page |
| **Field Stop Detail** | Address/contact, directions, item checklist with suggested and actual quantities, fault button | Search product/slot above checklist only when list is long | Offline directions fall back to address; save progress, confirm completion once |
| **Replenishment History** | Completed records and totals | Search task ID/machine/person; date, machine, person filters already partly exist | Export only allowed filtered records; pending tasks separated from history |
| **Faults** | New/assigned/resolved queues; Report fault button | Search fault ID/machine/type/description; severity, status, assignee, date filters | Reporter can see own fault; resolution notes required before resolve |
| **Sales Entry/Import** | Manual sale form and CSV upload/preview | Machine and product pickers searchable; import history search filename/date/result | Show row-level CSV errors and duplicate handling before commit |
| **Analytics** | Date range, top 10 machines by revenue, top 10 products by units, trend cards | Date range and machine/location filters above charts; product search in detailed report table | No data state; no invented revenue from legacy user purchases |
| **Inbox** | Unread first, grouped by today/earlier | Unread/type filters; add text search only when volume warrants it | Each message links to an authorized target; unread badge is personal |
| **Team & Roles** | Employees, role, active status, invitations | Search name/email at top; role/active filters | Only admin; never expose passwords; deactivated users cannot sign in |
| **Merchant Settings** | Business details, thresholds, offline window, mail/integration status | No search; use short tab/section navigation | Changes require validation and audit entry; failed integration test is explicit |
| **Exports** | Dataset choices and recent export jobs | Date/type/status filters for job list; no global free-text search initially | Only admin; export jobs show file/sheet destination and errors |
| **Audit Log** | Recent actor/action/target timeline | Search actor/target; action and date filters at top | Only admin; immutable records, redacted secrets |
| **My Profile** | Own name/email/password and session controls | No search | Every role can edit own profile, never own role |

### Search interaction rules

- Pressing Enter submits; clear button resets the query but preserves an explicitly chosen status filter. Use URLs such as `?q=VM-014&status=offline` so the view can be shared and refreshed.
- Search must be scoped to the current merchant and permitted records. For replenisher Today, search only assigned stops; Fleet Status remains read-only and may search all merchant machines.
- Debounce optional live suggestions; do not require JavaScript for basic search. Use server pagination and show “12 of 47 results,” not a bare table.
- Highlight the matched machine code/name lightly, but never hide important status text. On mobile, keep the search field above filter chips, not in an off-screen sidebar.
- Global admin/operator search is a shortcut to authorized records, not a substitute for page-level filters. Start with machine code/name/location; add task, fault and product groups as those modules exist.

## 7. Priority workflows and page sketches

### Operator: notice → decide → assign

`Today attention row → machine detail → inspect slots/last report → generate or edit restock task → assign replenisher → track completion → verify stock/status`.

Desktop sketch:

```text
┌ Sidebar ──────────┬ Today / Operations                           Search machines…  Inbox ┐
│ Today             │ [Offline 5] [Empty 5] [Low 5] [Unassigned 3]                │
│ Fleet Status      │ Needs action  Search ______  Status ▾  Age ▾  Assignee ▾    │
│ Machines          │ Machine     Reason       Last report   Owner     Next action  │
│ Stock & Alerts    │ VM-014      Offline      4h ago       —         Inspect      │
│ Replenishment     │ VM-006      2 empty      15m ago      —         Create task  │
│ Faults            │ Dispatch board: Unassigned → Assigned → Completed           │
└───────────────────┴───────────────────────────────────────────────────────────────┘
```

### Replenisher: open stop → record actuals → complete

`Today → next assigned stop → Directions or address → slot checklist → enter actual units → optional fault/note → Complete stop → next stop`. A completed stop updates stock once and creates an auditable history record. Return to Today with a clear success state.

Mobile sketch:

```text
┌ Today, 4 Dec                       Inbox ● ┐
│ 2 of 5 stops completed                     │
│ NEXT: VM-014 · Gulshan 1                    │
│ Offline warning · 6 items · Due 2:00 PM    │
│ [Start stop]     [Directions]               │
│ Find today's stop…                          │
│ To do (3)  |  Completed (2)                 │
│ VM-008  Banani          4 items   Open  →   │
├ Today ─ Route ─ Fleet ─ Inbox ─ Profile ───┤
```

### Administrator: review → drill down → decide

`Overview → choose an exception or KPI → filtered list → record detail → approve/configure/export`. Owner actions that can change access, export records or change thresholds need clear confirmation and an audit entry.

## 8. Data and feature work needed to support the interface

1. **Identity and ownership first:** merchant record, employee invitations/deactivation, explicit role values, policies and merchant-scoped queries. Route `/dashboard` to a role home while retaining one shared Fleet Status route. Migrate the legacy `user` accounts deliberately.
2. **Real machine stock:** machine slots, per-slot capacity and quantities, timestamped stock events, manager stock correction and authenticated machine heartbeat/report API. The current product-wide quantity cannot stand in for machine stock.
3. **Operational queues:** due dates and assignee state on restock tasks; scheduled offline incidents/recovery; fault records and lifecycle. Use consistent severity and ordering rules across lists and cards.
4. **Field completion:** assigned-task restriction, actual quantity capture, atomic stock update, completion idempotency, and a mobile Directions fallback. Add partial save only if field testing shows a need; do not claim offline-first operation without local persistence/sync design.
5. **Sales and owner reporting:** machine-linked sales, manual and CSV entry, date-filtered analytics and clear provenance. Keep legacy purchases in a separate view until migrated.
6. **Notification and governance:** personal inbox, SendGrid adapter, team/settings pages, audit log and safe exports. Failed delivery must not block stock or task changes.
7. **Integration boundaries:** Google Maps for machine location, Google Directions for a selected stop, SendGrid for email, Google Sheets for admin export. Show a useful manual/CSV fallback for each unavailable service.

## 9. Remaining implementation sequence

Continue in reviewable slices. Update `BUILD_PLAN.md` checkboxes only when the complete stated capability works, and keep the automated suite green. The first role-based interface slice is described in the progress checklist above; the table below still includes its unfinished foundation and later work.

| Slice | Build | Exit evidence |
| --- | --- | --- |
| **A. Role and data foundation** | Resolve merchant/legacy-user migration; policies; role-aware dashboard redirect and navigation configuration | Direct URL/API permission tests for all roles; existing data still accessible to its merchant |
| **B. Role home shells** | Three distinct dashboard layouts with honest placeholders for unavailable sales/fault data; shared design components | Screens at 360 px, tablet and desktop; admin/operator/field see different priorities and no dead links |
| **C. Operator queues** | Searchable Fleet Status, alert/stock queue, replenishment board and machine detail drill-down | Search/filter URL persistence; task assignment and status changes verified |
| **D. Field workflow** | Today/Route/Stop pages, checklist, actual quantities, fault entry, Directions fallback | Assigned worker completes a stop on phone; unrelated worker is blocked; stock changes once |
| **E. Owner controls** | Team/settings, sales analytics, exports and audit surfaces as their data modules become real | Owner can perform and review each action; operator/field cannot access restricted pages |
| **F. Release review** | Responsive/accessibility pass, MySQL 8 migration smoke, queue/scheduler/mail checks, demo walkthrough | End-to-end scenarios and test/build/audit gates pass |

### Acceptance scenarios

- **Admin:** signs in to the owner overview, finds an offline machine via fleet search, views its last report, invites an operator, changes a threshold, and finds both actions in Audit Log.
- **Operator:** signs in to an action queue, filters “Out of Stock,” creates/edits and assigns a restock task, then sees the task move to completed when the field worker finishes.
- **Replenisher:** signs in to Today, sees only assigned stops in the primary workflow, opens directions, records actual quantities, reports a fault and completes one stop; can also open the read-only all-machine Fleet Status page.
- **Security:** opening an admin URL as a replenisher returns 403; an unassigned task cannot be completed; a guessed record ID from another merchant is not disclosed.
- **Data:** manual/API stock changes and elapsed time produce the same four statuses on every role's authorized views; a status timestamp explains freshness; a sales chart never includes unmapped legacy purchases.
- **Usability:** each role can finish its primary task at phone width without horizontal scrolling; every list has visible search/filter placement, clear reset and useful empty/error states.

## 10. Decisions for later phases

These are decisions, not blockers to reviewing the plan:

1. Should the first deployment host **one merchant only** or allow multiple merchant organizations on one installation? The existing build plan assumes merchant isolation; keep that unless the product scope is intentionally single-tenant.
2. Should an operator be able to close faults, or only assign them and let the administrator close? The proposal says operator closes; this plan follows that.
3. Should the replenisher see all machine statuses (read-only) as previously requested, or only assigned machines outside the Today view? This plan preserves all-machine read access in Fleet Status.
4. Is the legacy product-purchase flow part of the intended product? The proposal describes machine sales, not customer purchases. This plan keeps the old data but removes that flow from staff navigation after migration.
5. Which external API credentials and domain will be available for integration tests? The interface remains functional with manual/CSV fallbacks until then.

## Sources

- [Cantaloupe Seed Cashless+: small-operator machine, inventory, alert and route workflows](https://www.cantaloupe.com/products/software/seed-cashless-plus/)
- [Cantaloupe Seed Driver: field inventory, remaining/completed stops and planogram workflow](https://www.cantaloupe.com/products/software/seed-driver/)
- [Cantaloupe Seed Live: telemetry status and sales reporting](https://www.cantaloupe.com/products/software/seed-live/)
- [Cantaloupe Seed Pro: maintenance tickets and deeper route/back-office capabilities](https://www.cantaloupe.com/products/software/seed-pro/)
- [Cantaloupe Seed Analytics: dashboard metrics and drill-down patterns](https://www.cantaloupe.com/products/software/seed-pro/seed-analytics/)
