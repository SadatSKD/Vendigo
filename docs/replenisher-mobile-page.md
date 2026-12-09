# Replenisher mobile page — build plan

**Status:** Core workflow and in-app route preview implemented; field validation remains.

**Owner:** Vendigo field operations.
**Last reviewed:** 9 December 2026.

## Purpose and scope

Give an assigned replenisher one phone-friendly place to find today's stops, navigate to a machine, record the units actually loaded, and finish a stop. Admins and operators dispatch the work; they do not share the field worker's main interface. The server remains the source of truth for tasks and stock.

For a new Google integration, use **Routes API `computeRoutes`**, not the legacy Directions API. Google Maps URLs open turn-by-turn navigation without an API key. The Routes API is used only when an in-app travel estimate or route preview is requested. This avoids spending the academic demo quota on every page load.

## Users and screen flow

| User | Screen | Main actions |
| --- | --- | --- |
| Admin/operator | Dispatch board and machine detail | Create/assign a stop, set service date, verify the machine pin, review completed work and exceptions. |
| Replenisher | Today / My Stops | See today's progress and next stop; switch to Overdue, Upcoming, Completed, or All; search assigned machine code, name, or location. |
| Replenisher | Stop detail | Open navigation, request travel estimate, enter actual quantity for each product, mark each line reviewed, save draft, complete stop. |

### Phone layout

1. Header: local date, `completed / due today`, and an overdue alert.
2. Next stop card: machine code/name, address, checklist progress, **Open checklist** and **Navigate**. Do not automatically claim it is the fastest stop; use dispatch order until explicit sequencing exists.
3. Tab row: Today, Overdue, Upcoming, Completed, All. Put the search field directly above the stop cards. Keep search scoped to the signed-in worker.
4. Stop card: service date, address, checked items, suggested units, and two large actions. Show a clear empty state.
5. Stop detail: destination and contact first; travel estimate below; then one product card per line. Each product shows image, current quantity, free capacity, suggested load, actual load field, and a large checked control. Keep **Save progress** and **Complete stop** reachable near the bottom. Show validation beside the affected line.
6. Completion receipt: before, added, after, exception reason, worker, and Bangladesh-local completion time. Finished work is read-only.

The interface should work at 320–430 px, with at least 44 px touch targets, visible keyboard focus, labels that do not depend on color, and no sideways scrolling for checklist data. Do not force GPS permission: manual origin and the external Navigate link must remain available.

## Task and stock rules

- A stop belongs to one replenisher, one machine, and one service date. Define Today, Overdue, and Upcoming in `Asia/Dhaka`. Undated historical assignments remain visible but should be corrected by dispatch.
- Draft `actual_quantity_added`, `checked_at`, `checked_by`, and `exception_reason` belong to each replenishment item. Saving a draft never changes machine stock.
- A zero-unit line requires a reason. Every line must be explicitly reviewed before completion.
- On completion, authorize the assigned worker, lock the pending task and affected stock rows, recheck every item and available capacity, write actual stock and receipt values, then close the task in one database transaction. A repeated completion must not add stock twice.
- Reassignment currently resets the old worker's saved checklist. The next field-work pass should make that reset visible to dispatch and the new worker so they know to review every line.
- Treat a missing slot, changed capacity, unavailable product, or inaccessible machine as an exception with a clear next step for dispatch. Never silently mark such a stop complete.

## Navigation and route preview

1. Admin/operator stores a verified entrance pin (`latitude`, `longitude`) for each machine. Until verified, show a warning and use the written address as a fallback. Do not invent coordinates for demo machines.
2. **Navigate** opens a Google Maps directions URL with the destination pin or address and `dir_action=navigate`; omit the origin so Maps can use the device location. This is the primary navigation experience.
3. **Preview route** requests the device location only after a tap; offer a typed starting address if location is denied. The authenticated Laravel endpoint checks assignment and calls `computeRoutes` with the key on the server. Return distance and duration; handle timeout, no route, and quota exhaustion without blocking the checklist.
4. **In-app route preview:** the same Compute Routes request includes `routes.polyline.encodedPolyline`. The browser decodes the path with the Maps geometry library and draws it in a collapsible panel beneath the travel estimate. The map loads only after the worker taps Preview route. Navigate stays visible because a preview is not turn-by-turn navigation. A missing path or unavailable browser map leaves the distance/time and Navigate action usable.
5. Start with one destination per request. Dispatch controls stop sequence. Multi-stop optimization and live worker tracking are outside this feature.

The existing demo key is configured through `.env` as `GOOGLE_MAPS_DEMO_KEY`; keep it out of Git. The server-side API request does not return the key, but a browser map key must be visible to the Maps JavaScript API. For this academic prototype, `GOOGLE_MAPS_BROWSER_KEY` falls back to the demo key. Use separately restricted keys for any later public deployment. Google currently describes the Maps Demo Key as prototype-only, with 100 requests per day for each supported API and no charge; confirm the current quota before a demonstration. `computeRouteMatrix` is not supported by the demo key.

## Existing technical foundation

| Component | Existing implementation | Remaining decision/work |
| --- | --- | --- |
| Routes | `field.stops`, `replenishments.show`, `replenishments.progress`, `replenishments.complete`, `replenishments.travel-time` | Keep route authorization scoped. |
| UI | `resources/views/dashboard/replenisher.blade.php`, `resources/views/replenishments/show.blade.php`, `resources/js/app.js` | Device and accessibility checks; consider clearer exception controls and saved-state feedback. |
| Server | `DashboardController`, `ReplenishmentController`, `GoogleRoutesService` | Review reassignment behavior and exception flow. The endpoint now returns distance, duration, and optional encoded polyline. |
| Data | `replenishments.service_date`, item draft fields, machine coordinates | Verify actual machine entrances; consider priority/time window only when dispatch needs them. |
| Tests | `tests/Feature/ReplenisherMobileTest.php` | Add any new preview, reassignment, and exception cases. |

No new package is required for the core workflow. Laravel's HTTP client calls Google; the current Blade/CSS/JavaScript stack renders the page. A preview can use the Google Maps JavaScript API already used on machine detail, with a browser key configured separately for a public deployment.

## Delivery order and acceptance checks

- [x] Assigned Today, Overdue, Upcoming, Completed, and All views with scoped search and progress.
- [x] Phone-oriented stop cards, Google Maps navigation links, and missing-pin warning.
- [x] Saved per-item checklist; draft saves leave stock unchanged.
- [x] Atomic completion, role checks, duplicate-submit guard, capacity validation, and receipt.
- [x] On-demand Google Compute Routes distance/travel-time request with a graceful fallback.
- [ ] Verify and store real entrance pins for demonstration machines.
- [ ] Test at 320, 375, and 430 px on actual phones; test slow network, denied GPS, keyboard/screen reader, and opening Google Maps.
- [ ] Show the existing reassignment reset clearly to dispatch and the new worker; give dispatch a visible exception outcome.
- [x] Draw the returned route polyline **inside Vendigo** after the worker requests it; feature tests cover the response, missing polyline, browser-key condition, and API failure. A live demo-key request also returned a route polyline on 9 December 2026. External Navigate remains available.
- [ ] Test map rendering, denied GPS, browser-key failure, and navigation fallback on a real phone.
- [ ] Run the feature suite and a complete end-to-end demonstration: assign -> open Today -> navigate -> save partial checklist -> finish -> inspect stock and receipt.

## References

- [Google Maps URLs: directions and navigation](https://developers.google.com/maps/documentation/urls/get-started)
- [Directions API legacy status](https://developers.google.com/maps/documentation/directions/)
- [Routes API `computeRoutes`](https://developers.google.com/maps/documentation/routes/reference/rest/v2/TopLevel/computeRoutes)
- [Maps Demo Key capabilities and quota](https://developers.google.com/maps/demo-key)
- [Existing implementation notes](../REPLENISHER_MOBILE_PLAN.md)
