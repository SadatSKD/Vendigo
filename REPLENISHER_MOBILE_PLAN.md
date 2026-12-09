# Replenisher mobile workflow and routing plan

**Prepared:** 5 December 2026<br>
**Status:** Core workflow and machine map preview implemented 6 December 2026; device checks and verified demo pins remain.<br>
**Scope:** Assigned field staff on a phone, with admin/operator dispatch support.

## Academic-project recommendation: free and simple first

Build the **mobile Today page, saved checklist, and Google Maps directions buttons** as the assessed working feature. Reuse the Laravel/MySQL stack already in the project. The directions button opens Google Maps for navigation to each machine; it needs **no API key, Cloud project, billing account, or payment method**. The current project already has most of the Today page, so this is a small, demonstrable improvement. Google explicitly says a Maps URL **does not make an API call or return route data**. Therefore, describe it in the report as a *Google Maps navigation integration*, not a Google Directions/Routes API integration. [Google Maps URL terms](https://developers.google.com/maps/documentation/urls/get-started).

If the assignment rubric specifically requires **a real external routing API request**, choose one of these additions after the core page works:

| Choice | Cost/setup | What the demonstration can show |
| --- | --- | --- |
| **Openrouteservice public API** | Free account and API key, subject to provider limits; no Google billing setup. Call it from Laravel and keep the key in `.env`. | Actual route response with distance/duration, while the `Navigate` button still opens Google Maps. Check current quotas in the account dashboard. [Provider overview](https://heigit.org/smart-mobility/), [provider FAQ](https://giscience.github.io/openrouteservice/frequently-asked-questions.html). |
| **Google Routes API with a Maps Demo Key — chosen for this prototype** | No billing account; limited daily use and intended for testing/prototyping. The supplied demo key returned a route in a one-request test on 6 December 2026. | Laravel calls `computeRoutes` to show distance and travel time. The `Navigate` button still opens Google Maps. [Demo key coverage and limits](https://developers.google.com/maps/demo-key), [Routes API quick reference](https://developers.google.com/maps/documentation/routes/quick-reference). |

The Google demo key is stored only in the project's ignored `.env` file; no key value belongs in this plan or source control. Stages A–E are implemented, subject to the remaining checks listed below.

## 1. Starting audit (before this build)

| Area | Current state | Decision |
| --- | --- | --- |
| Today / My Stops | Assigned pending stops and stops completed today, counts, search, status filter, and a next-stop card exist. | Keep this foundation; make the next action and stop progress clearer on small screens. |
| Stop detail | Shows suggested quantities and accepts actual quantities in one final form. | Add a saved per-item checklist and an explicit final confirmation. |
| Stock posting | Completion updates all machine slots in one database transaction and locks the task. | Keep one atomic posting step, but reject incomplete/invalid lines and capacity conflicts instead of silently substituting suggested quantities or clipping quantities. |
| Directions | Current buttons open a Google Maps **search** for a text location. | Launch actual Google Maps **directions** and offer an on-demand travel estimate in Vendigo. |
| Location data | Machines have a text `location` only. | Store an optional verified destination pin and review demo machines before relying on precise directions. |
| “Today” | All pending assignments appear regardless of planned service date. | Add a due date / service date and separate today's, overdue, and upcoming stops. |

**Google product choice:** Google's Directions API is now a legacy product and cannot be enabled on new Cloud projects as of October 2026. For this academic prototype, use the current **Routes API `computeRoutes` web service** through Laravel to obtain distance and duration. The Maps Demo Key supports `computeRoutes`, but not `computeRouteMatrix`. Use **Google Maps URLs** for the `Navigate` button that opens turn-by-turn directions in Google Maps. [Directions API status](https://developers.google.com/maps/documentation/directions/support), [Routes API quick reference](https://developers.google.com/maps/documentation/routes/quick-reference), [Maps URL guide](https://developers.google.com/maps/documentation/urls/get-started).

## 2. Field workflow and screen design

1. **Dispatcher prepares work.** Admin/operator assigns a replenisher and service date, sets priority if needed, and checks the machine destination pin. A new assignment or reassignment appears promptly in that person's list.
2. **Replenisher opens Today.** Top area shows date, `X of Y stops done`, and a prominent next-stop card. Below it: `Today`, `Overdue`, `Upcoming`, and `Completed` tabs. Search sits immediately above the list and finds only that person's assigned machine code, name, or location. Each card shows machine, address, priority/time window if set, checked-item progress, and `Open stop` / `Navigate` actions.
3. **Replenisher travels.** `Navigate` opens `https://www.google.com/maps/dir/?api=1&destination=<encoded pin or address>&travelmode=driving&dir_action=navigate`. Omit the origin so Google Maps can use the device's current location. If Google Maps cannot start navigation, it shows a route preview. Route data is requested only when the worker taps `Preview route`; denied GPS permission offers a manual origin or the external Navigate button. Do not continuously track or save the worker's location. [Maps URL parameters](https://developers.google.com/maps/documentation/urls/get-started).
4. **Replenisher services the machine.** The stop page opens with destination/contact and a compact checklist. Each item card has product image/name, current stock, capacity, suggested load, editable **actual** load, and a large `Restocked` checkbox. Save the draft after each line or via `Save progress`; show saved/error state. A zero-unit line requires an explicit reason such as unavailable stock or blocked slot.
5. **Replenisher finishes.** `Complete stop` is enabled after every line is confirmed or explicitly marked unavailable. Show a short review of actual units and exceptions. The server then validates assignment, task state, item ownership, current capacity, and all submitted lines; it posts stock and closes the task **once** in one transaction. Show a read-only receipt with before/added/after quantities and completion time.
6. **Exceptions.** Missing machine pin shows `Location needs verification` and an address-based directions fallback. A removed slot or changed capacity blocks that line with a clear message and lets the worker report an exception. Loss of connection keeps the current draft visible and permits retry; the page must not claim stock was posted until the server confirms it.

Mobile layout: one column at phone width, thumb-sized controls, persistent bottom `Save progress` / `Complete stop` action, no horizontal stock table, clear loading and empty states, sufficient contrast, and status text in addition to color. The admin/operator task board remains a separate dispatch view.

## 3. Data and server changes

- Add `service_date` (and optionally `priority` / `time_window`) to replenishments. Define “today” in `Asia/Dhaka` for this project, and label overdue work separately. Preserve old records with a deliberate migration/default rule.
- Add `latitude`, `longitude`, and optional `google_place_id` to vending machines. Validate coordinate ranges and let an operator review/edit the destination on a machine form. A Place ID may be preferable for a known building entrance; a verified pin remains the fallback. Never invent exact coordinates from a vague text address. [Google route location guidance](https://developers.google.com/maps/documentation/javascript/routes/get-a-route).
- Add draft `actual_quantity_added`, `checked_at`, `checked_by`, and an exception reason/status to replenishment items (or an equivalent progress record). Keep the existing `quantity_added` as the finalized amount for history. A checked draft does **not** change machine stock.
- Add a scoped draft-save endpoint. Allow only the assigned replenisher and authorized managers; validate CSRF, item IDs, nonnegative integer amounts, reasons, and task state. Record who saved progress and when. Consider how reassignment handles an existing draft.
- Tighten completion under the existing transaction/row lock: require an explicit decision for every current item; reject stale quantities above available capacity; reject removed slots instead of skipping them; handle duplicate submits idempotently; update machine stock and final item history exactly once; sync low-stock alerts afterward.
- Keep queries scoped to the signed-in worker. Route names, views, and permissions should be covered by role tests, including direct URL access.

## 4. Routing implementation

### First usable release: Google Maps navigation link

Replace each search URL with a directions URL. Prefer the verified Place ID or coordinates; use the address only as a labeled fallback. This immediately gives workers a real route on mobile and requires no key, Cloud project, or billing. Verify destinations on several actual devices before treating the demo addresses as reliable.

### Academic external API feature: Google Compute Routes

When the worker taps `Check travel time`, ask for browser location permission or allow a manual origin. Send that origin to an authenticated Laravel endpoint scoped to the assigned stop. Laravel calls `POST https://routes.googleapis.com/directions/v2:computeRoutes` using `GOOGLE_MAPS_DEMO_KEY` from `.env`, requests only `routes.distanceMeters,routes.duration`, and returns distance/ETA to the page. The travel-time endpoint does not send the key back; the separate interactive machine map needs a browser-visible key. Keep `Navigate` as the main action for turn-by-turn guidance. A route lookup or quota failure must leave task data and the external directions link usable. Do not call the API automatically on page load or polling; preserve demo quota. [Compute Routes reference](https://developers.google.com/maps/documentation/routes/reference/rest/v2/TopLevel/computeRoutes), [field mask guidance](https://developers.google.com/maps/documentation/routes/quick-reference).

An embedded Google map and route line can be a later enhancement. The academic requirement can be shown with the actual API response and a separate Google Maps navigation link, without paying for or building a complex map interface.

Start with **one destination at a time**. Do not silently reorder assigned stops: dispatch priority, access hours, and stock loaded into the vehicle may matter more than shortest drive time. A later dispatch-planning feature can evaluate multi-stop ordering after those business rules are modeled.

## 5. Demo key setup and how to provide access

The provided **Maps Demo Key** is already saved in the local, Git-ignored `.env` file as `GOOGLE_MAPS_DEMO_KEY`. A single `computeRoutes` test returned a route on 6 December 2026. No Cloud project or billing setup is needed for the academic prototype. Google limits daily demo use, pauses requests after the limit, and says the key is for testing/prototyping only. [Google Maps Demo Key guide](https://developers.google.com/maps/demo-key).

The key was pasted in chat, so treat it as exposed for any later public or billed use. For a larger deployment, generate a new key in [Google Cloud Console](https://console.cloud.google.com/), restrict it to the required API and server environment, and replace the `.env` value. Never commit `.env` or include a real key in screenshots, reports, or Markdown. [Google key security guidance](https://developers.google.com/maps/api-security-best-practices).

No additional key is needed from the project owner for the local build. If the demo key stops working, check its quota/status in the key dashboard; the external Google Maps directions URL remains the fallback.

## 6. Build sequence and acceptance checks

- [x] **A. Define service date and destination fields.** Migrations and operator input exist; old undated assignments remain under Today with a clear label.
- [x] **B. Deliver mobile navigation in code.** Today/stop cards, directions URLs, and missing-pin messages are implemented. Device verification remains below.
- [x] **C. Save the checklist.** Draft progress and zero-unit reasons persist; stock remains unchanged until final completion.
- [x] **D. Complete safely.** All lines post atomically and once; unauthorized access, duplicate submits, and capacity changes are covered by feature tests.
- [x] **E. Real external API request.** Laravel calls Google Compute Routes on demand with the local demo key and returns distance/ETA. Failure keeps the Navigate action available.
- [x] **Machine detail map preview.** The right column shows a Google map when configured, a marker for a verified pin, and a map-click pin selector for managers. Unpinned machines show an area overview without claiming an exact location.
- [x] **Replenisher route preview.** One on-demand Compute Routes request supplies distance, duration, and an encoded path. The stop page draws the path on a collapsible Google map when a browser key is configured; Navigate remains available if the map cannot load.
- [ ] **F. Test on phones.** Check 320–430 px layouts, tap targets, keyboard/VoiceOver or TalkBack basics, slow network, reassignment, overdue dates, and real navigation to a verified location.
- [ ] **G. Verify demo destinations.** Existing demo addresses are approximate. Confirm the actual machine entrances and save pins before treating navigation as exact.

**Verification so far:** the feature suite exercises checklist persistence, stock rollback, assignment isolation, machine pins, route success, and route failure. The local Google demo key returned a driving route with a polyline on 9 December 2026. Real phone navigation and accessibility checks remain.
