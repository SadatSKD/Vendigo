# Machine management — build specification

**Status:** Core feature implemented on 9 December 2026. Automated checks pass; a manager-session browser map click and narrow-phone field check remain.

## Goal and current state

Admins and operators need to add and maintain real Vendigo machines. They must record a usable address, model, and site contact, select an entrance on a map when possible, and remove a machine from active operations without deleting its history.

| Requirement | Current repository | Completion work |
| --- | --- | --- |
| List, search, and add machines | Built: `/machines`, `/machines/create`, `POST /machines` | Keep and improve the form |
| Location, model, contact person | Editable on the new full edit page | Complete |
| Map-selected location | Shared picker on create, edit, and detail; manual fallback | Browser click field check remains |
| Edit machine | Full edit route and validated form | Complete |
| Deactivate machine | Admin action records reason and actor, cancels pending stops, resolves alerts | Complete |
| Reactivate machine | Separate checked admin action for previously deactivated machines | Complete |

Do not delete machine rows. Stock history, completed restock work, placement links, and application audit records must remain available.

## Users and permissions

| Role | Machines screen | Change details | Change lifecycle |
| --- | --- | --- | --- |
| Admin | List and detail | Create and edit | Deactivate and reactivate; activate a newly installed placement machine |
| Operator | List and detail | Create and edit | Cannot deactivate/reactivate in this first release |
| Replenisher | Detail and assigned work | None | None |
| Site host / legacy customer | Their application status only | None | None |

Enforce this in route middleware and server authorization, not just hidden buttons. A site host may see their own installed-machine status through the application, but cannot edit the fleet record.

## Screens and workflow

### Machines list

- Keep the search box at the top, searching code, name, and written location. Add a nearby **Status** filter: Active, Awaiting activation, Deactivated, All. Default to Active; show counts and preserve query parameters when paging.
- Show status as a distinct pill, plus model, location, site contact, item count, and last report. The manager can open **View** or **Edit**. Admin sees **Deactivate** only on active rows.
- Keep deactivated machines findable in the list and their detail pages, with their history intact. Do not mix them into live Fleet Status counts.

### Add and edit form

- Use one shared form component for create and edit. Desktop: fields on the left and a map panel on the right; mobile: stack fields above the map and keep Save visible near the bottom.
- Fields: immutable machine code after creation, display name, written address, model, contact person, machine threshold, optional image, and latitude/longitude. Preserve the existing initial-stock controls on create; stock edits remain in the stock workflow.
- Put the written address beside the map and **Clear pin** near the coordinate summary. A map click places or moves the pin and fills the coordinate fields. Moving the pin is local until Save. The form identifies the saved pin and says when a new selection is unsaved. Address autocomplete is outside this first release.
- Entering or changing the written address must not silently certify old coordinates. If an existing address is changed, flag the current pin for review; require a deliberate keep, move, or clear choice before saving. Do not infer a precise entrance from an approximate address.
- Keep coordinates optional so a site can be saved when Maps is unavailable or its prototype quota is exhausted. Written address stays required. The detail page should continue showing **Navigate** via pin when verified, otherwise via address.
- On an installation created from an approved site-host application, preserve its placement link and inactive setup state. Do not use a general edit to bypass the existing admin activation checks.

### Deactivate and reactivate

- Admin opens **Deactivate** on an active machine. Show its code/name, number of pending restock tasks, active alerts, and the effects. Require a short reason and explicit confirmation. Use POST, CSRF, and a database transaction with a row lock; repeat submissions must not create duplicate events.
- Set `is_active=false`, record actor/time/reason, resolve active and acknowledged stock alerts, and cancel pending restock tasks in the same operation. Preserve their item/progress and assignment records as history. A cancelled task must disappear from Today/My Stops and cannot be assigned, saved, or completed. Notify assigned workers through the existing in-app notification mechanism when practical.
- Keep past completed work unchanged. New low-stock alerts and replenishment generation must ignore inactive machines. Fleet Status already filters `is_active`; verify all other active queues do too.
- **Reactivate** is a separate admin action for a machine that was active and then deactivated. Require a current address/pin review, stock and reporting setup confirmation, and an audit event. Reopen alerts only through the normal stock sync; do not resurrect cancelled tasks automatically. Newly installed, never-active machines continue using the existing placement activation action.
- Add a clear lifecycle label: Active, Awaiting activation for a linked installation, Deactivated, or Inactive—needs review for an older unclassified row. `is_active=false` alone cannot distinguish these cases. Store `deactivated_at`, `deactivated_by`, and a reason, with an append-only machine lifecycle event for each deactivate/reactivate action. Keep the existing `is_active` flag as the operational filter. Audit any older inactive rows before assigning their state; do not label them as deactivated without an actual event.

## Map and API design

Reuse the existing `@googlemaps/js-api-loader` setup and the Maps JavaScript API map-click/advanced-marker code from `resources/js/app.js`, but extract a small reusable machine location picker module so create, edit, and detail use the same behavior. Pass the browser key through `config('services.google_maps.browser_key')`, never a server-only credential. Load the map when the panel becomes visible or after the user opens it, and do not call a geocoding service on every keystroke.

The first release needs only the Maps JavaScript API for map rendering, clicks, and marker placement. Keep the written-address field as the accessible manual fallback. A later address autocomplete is optional and must be planned separately because Places API setup, usage, and quota differ. The existing demo key supports map rendering and click events for a prototype, subject to its limits; a deployed site needs a browser-restricted key and appropriate Maps configuration. [Google's Maps Demo Key guide](https://developers.google.com/maps/demo-key), [map click events](https://developers.google.com/maps/documentation/javascript/events), [advanced markers](https://developers.google.com/maps/documentation/javascript/advanced-markers/start), [Places autocomplete prerequisites](https://developers.google.com/maps/documentation/javascript/place-autocomplete-new).

Map errors, missing key, blocked browser requests, or exhausted quota must leave the address and coordinate inputs usable. Never overwrite an existing saved pin because the map failed to load. Server validation remains authoritative for paired latitude/longitude and their ranges.

## Server and data contract

| Route | Purpose | Authorization |
| --- | --- | --- |
| `GET /machines/{machine}/edit` | Full edit form | Admin/operator |
| `PATCH /machines/{machine}` | Update allowed details only | Admin/operator |
| `POST /machines/{machine}/deactivate` | Confirmed shutdown with reason | Admin |
| `POST /machines/{machine}/reactivate` | Checked return to service | Admin |

Use a dedicated Form Request for create/edit or shared validation rules. Validate code uniqueness only on create; keep code immutable on edit because it is used in field work and external references. Bound all text fields, validate numeric coordinate ranges and paired presence, and accept only whitelisted fields. Do not allow the form to set `is_active`, placement application ID, reporting timestamp, stock quantity, or actor IDs. If contact phone is later needed, introduce a separate optional field and validate Bangladeshi phone format instead of packing it into `contact_person`.

Add an additive migration for lifecycle metadata and an event table, and expand replenishment status to include `cancelled` with cancellation metadata. Do not reset the populated database. Implement lifecycle transitions in a service that locks the machine and pending tasks, writes audit records, updates status, and performs any notification after commit. Update replenishment queries and completion/progress guards for the new status. Call the existing low-stock synchronization after lifecycle changes and verify it resolves alerts for inactive machines.

| Data change | Purpose |
| --- | --- |
| `vending_machines.deactivated_at`, `deactivated_by`, `deactivation_reason` | Distinguish deactivation from an installation awaiting activation; clear current deactivation fields on reactivation while keeping history below |
| `machine_lifecycle_events` with machine ID, actor ID, action, previous/new active state, reason, timestamp | Append-only record of each lifecycle transition; index machine ID and time |
| Replenishment `cancelled` status, `cancelled_at`, `cancelled_by`, `cancellation_reason` | Preserve assigned stops and partial progress as cancelled history instead of deleting them |

Use an additive database migration compatible with the project's MariaDB deployment and SQLite test setup when changing the existing replenishment status enum. Run the alert sync after setting `is_active` inside the lifecycle operation so its alert changes commit with the shutdown; send worker notifications after commit. For an older inactive row with no placement link or deactivation record, show **Inactive—needs review** and require an admin setup review before enabling it.

## Build order

1. [x] Add machine lifecycle and cancelled-task schema without changing existing active status. Existing inactive placement machines remain Awaiting activation.
2. [x] Add authorization, shared validation, and a lifecycle service. Cover duplicate requests and pending-task cancellation in tests.
3. [x] Build shared create/edit fields and the full edit route. Preserve image and stock behavior already in use.
4. [x] Extract and reuse the map picker on create/edit/detail, with manual fallback and unsaved-pin messaging.
5. [x] Add list filters, detail status, admin deactivate/reactivate confirmation screens, worker notification, and cancelled-task history treatment.
6. [x] Update `config/assistant.php` and chatbot facts, `BUILD_PLAN.md`, this document, and setup notes.
7. [x] Run focused feature tests and the full suite; apply the additive migration to the local MariaDB database. The suite passed 111 tests (567 assertions), the Vite build passed, and Blade templates compiled. [ ] Check a real clicked pin and narrow-phone layout in a manager browser session. The current browser session is a non-manager and receives the expected 403 on the create route.

### Implementation notes

`MachineLifecycleService` locks the machine and pending tasks before deactivation. `machine_lifecycle_events` preserves the reason and actor even after reactivation clears the machine's current deactivation fields. A new database notification tells assigned replenisher accounts their stop was cancelled. Existing completed work remains untouched. The picker lives in `resources/js/machine-location-picker.js`, shared by create, edit, and detail. Both the full edit and older detail destination forms require an explicit pin decision when an address with a saved pin changes. Placement activation rejects formerly active machines, which use the audited reactivation path. The migration ran against the local `vendigo` MariaDB database on port 3307; no data reset was used.

## Acceptance checks

- Admin/operator can add and edit name, address, model, and contact; code and placement ownership cannot be changed through edit. Replenisher and public accounts receive 403 for write routes.
- A manager can select a pin on create and edit; the saved detail map and Navigate link use exactly those coordinates. A changed address prompts a pin decision. Manual address entry works with no map key.
- Admin deactivation requires a reason, leaves the machine and completed history intact, removes it from live fleet and restock queues, resolves its open alerts, and cancels pending tasks without allowing later completion.
- Operator cannot deactivate. Repeated deactivation/reactivation requests are rejected or idempotent without duplicate audit events. Only a formerly active machine is eligible for reactivation; a never-active placement machine still requires its existing activation checks.
- Search/filter and mobile form layout make active and inactive records easy to find. The map, form, and controls remain keyboard accessible and usable at phone width.
