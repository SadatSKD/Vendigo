# Machine placement application

**Status:** Core workflow implemented 9 December 2026. Submitted requests appear in the staff queue and now on the admin overview; live email delivery, Cloudinary upload, and browser map behavior still need device checks.<br>
**Product decision:** A registered site host requests that Vendigo install and operate a machine at the host's location. The host does not register a machine they already own.

## 1. Purpose and boundaries

Give a prospective site host a clear way to propose a location and follow the decision. Give Vendigo staff one review queue from submission through installation. An application is a proposal, not a live machine: it must not appear in Fleet Status, stock, alerts, routes, sales, or analytics until a real machine is installed and activated.

The academic MVP supports one Vendigo operating company. If the product later supports multiple operators, add an operator/merchant ownership key and scope every application and machine query to it before opening that capability. The revised assignment proposal currently describes public *merchant administrator* registration, while this newer requirement introduces public *site-host* registration. Keep these flows separate rather than silently assigning an applicant an operations role.

### Integration points

- `RegisteredUserController` creates role `site_host`. Existing `user` rows retain their legacy pages and can now use the applicant flow without changing roles or database rows.
- `VendingMachineController::store` and `/machines/create` remain restricted to admins/operators. Applicants use separate application routes. Installation through an approved application is admin-only.
- `vending_machines` still represents real machines. Installation creates a linked inactive machine; an admin activates it after checking the site, initial stock, and reporting setup.
- The machine map preview and Cloudinary upload service are reused. A written address works if the map is unavailable; application photos use a separate Cloudinary folder.

## 2. People and permissions

| Role | Allowed | Denied |
| --- | --- | --- |
| Site host | Create, save, submit, view and withdraw own applications; view public status history | Other applicants' records, internal notes, fleet/stock/operations pages, approval actions |
| Operator | Search and review all applications; add internal notes; schedule/record site visit; recommend a decision | Final approval/rejection, machine activation, changing applicant ownership |
| Admin | All review actions; approve/reject with reason; schedule installation; link a newly installed machine and activate it | Skipping required review/audit records |
| Replenisher | No application access in the MVP | Applicant details and placement decisions |
| Legacy `user` | Existing account and fleet pages, plus create, submit, view, and withdraw own applications | Other applicants' records, internal notes, and staff review actions |

Use Laravel policies or equivalent server-side checks on every action and route-model lookup. Menu visibility is only a UI convenience. Site hosts must never receive all-fleet data through `/fleet-status` or an API endpoint.

## 3. Workflow and state rules

```text
draft -> submitted -> under_review -> site_visit_scheduled -> approved
                              \---------------------------> approved
                              \---------------------------> rejected
approved -> installation_scheduled -> installed
draft/submitted/under_review/site_visit_scheduled/approved -> withdrawn
```

- A site host may edit only a draft. They may withdraw before installation is scheduled. A submitted change requires staff to return it to draft or the host to create a new application; never mutate the reviewed submission without a trace.
- Operators move `submitted` to `under_review`, record visit details, and recommend approval or rejection in an internal note. An admin makes the final decision.
- A rejection requires a short public explanation. Scheduling requires a date/time. `installed` requires a linked real machine.
- Record each transition with actor, time, previous/new status, a safe public message, and optional staff-only note. Use a database transaction and lock the application row so two staff actions cannot approve/install it twice.
- After installation, create or link the machine as inactive. The manager confirms address/pin, image, initial products/slots, and first report before activation. Application status `installed` and machine operational status are separate.

## 4. Applicant experience

1. Public welcome page: **Request a vending machine** leads to registration/login, then the application form. Explain that submission is a request, not a promise of installation or price.
2. Site-host home: primary **Start application** button; cards for the user's requests, each with reference, site, current status, last update, and **View details**. No Fleet Status navigation.
3. Mobile-first application form: short sections for contact, site, expected demand, and photo. **Save draft** keeps an incomplete request private; **Submit request** validates the required fields and sends a new or edited request directly to the admin queue in one step. Put address first and an optional map preview/pin beside it on desktop and below it on mobile.
4. Application detail: status timeline, submitted information, public staff updates, and Withdraw where allowed. A draft has a prominent **Draft — not sent to Vendigo** message and **Submit application** action. The list also identifies drafts as unsent. Show an actionable empty state when there are no applications.

### Form fields

| Group | Fields | Rules |
| --- | --- | --- |
| Contact | Site contact name, phone, optional alternative contact | Required name and Bangladeshi phone format; do not assume profile phone is the on-site contact |
| Site | Venue name, type (office, university, hospital, residential, other), street address, area, city/district, optional floor/landmark, optional coordinates | Address and city required; latitude and longitude supplied together; map pin is provisional until staff verifies the entrance |
| Suitability | Estimated daily visitor band, power availability (yes/no/unknown), opening/access hours, placement-space notes | Required visitor band and power answer; no exact sales or revenue estimate is implied |
| Preferences | Snack/drink/product preferences, additional notes | Optional; these do not create catalog items or stock |
| Evidence | One optional site JPG/PNG/WebP photo | Up to 5 MB; upload to `vendigo/placement-applications` in Cloudinary; store URL and public ID; show a useful error if upload fails |

The [Canteen new-customer form](https://www.canteen.com/get-started/new-customer-step-3/) asks about facility, employees, and address. Vendigo's fields above adapt that information to a smaller Bangladesh-focused application rather than copying its full form.

## 5. Staff experience

- Admin navigation shows **Placement Requests** with a badge for all open stages (`submitted`, `under_review`, `site_visit_scheduled`, `approved`, `installation_scheduled`). The admin queue opens with all non-draft requests and highlights decisions and installation planning.
- Operator navigation shows **Site Assessments** with a badge only for assessment stages (`submitted`, `under_review`, `site_visit_scheduled`). Its default queue and counters show sites still needing assessment. **All stages** lets an operator inspect later outcomes without presenting them as unfinished field work. On those detail pages, approval and installation remain admin-only and the operator sees a read-only handoff message.
- Both queues search by reference, venue, applicant, or address; filter by status, city, and submitted-date range. Filters remain in the URL and have a reset action. The shared records and URL do not grant shared decision permissions; the policy and controller enforce them server-side.
- [x] The admin **Owner Overview** shows a **Pending machine requests** count and the five oldest submitted sites, each linked to its review page. The section links to the queue filtered to `submitted`. Drafts remain private to the applicant. After review starts, a request leaves this pending list but remains in the open-request count and staff queue. An empty state is shown when none await review.

- Queue rows show reference, venue/area, applicant, status, submission age, and next action. Default order: oldest actionable request first, with newly submitted requests prominent.
- Detail page: site and applicant information plus photo on the left; map, public timeline, staff-only notes, and role-appropriate actions on the right. On phones, stack these sections in reading order.
- Admin decision requires an explicit confirmation and reason for rejection. Installation action links to the existing machine creation flow and prevents a second machine from being linked to the same application.

The submission-to-dashboard feature test covers the draft, submitted, and review-started states. Direct-submit tests cover new and edited drafts, validation, and admin notification. The role-specific queue test verifies that an installation-stage request leaves the operator's default assessment queue but remains visible in their explicit All stages view and in the admin queue. The placement feature tests pass with 13 tests and 136 assertions on 9 December 2026. PHP 8.5 reports the existing PDO deprecation notices.

The direct-submit form now uses an explicit `intent` value (`draft` or `submit`). The controller validates complete site details before a submission, records the workflow event and submission time in the same database transaction as the saved form, and notifies admins after commit. The existing detail-page Submit action still works for older drafts. A draft is never silently sent on behalf of its owner.

## 6. Data model

### `machine_placement_applications`

| Column | Type / constraint | Purpose |
| --- | --- | --- |
| `id`, `reference` | bigint PK; unique string reference | Stable internal and human-readable identifiers; generate reference server-side |
| `applicant_id` | FK to `users`, indexed | Owner of the request; define account-deletion/anonymization handling before enabling deletion |
| `status` | indexed string | One of the workflow states; validate transitions in one service |
| `venue_name`, `venue_type` | strings | Proposed site |
| `address`, `area`, `city`, `floor_landmark` | strings, last nullable | Location and staff search |
| `latitude`, `longitude` | nullable decimal(10,7), paired | Applicant's provisional pin; staff verifies before machine activation |
| `site_contact_name`, `site_contact_phone` | strings | Installation contact |
| `daily_visitors_band`, `power_available`, `access_hours` | strings | Initial suitability review |
| `placement_notes`, `preferred_products` | nullable text, JSON | Applicant context and preferences |
| `image_url`, `image_public_id` | nullable strings | Optional Cloudinary photo |
| `submitted_at`, `reviewed_at`, `site_visit_at`, `installation_at` | nullable timestamps | Milestones; store UTC and display local time |
| `reviewed_by` | nullable FK to `users` | Final admin decision actor |
| `decision_reason` | nullable text | Public rejection/decision explanation |
| `vending_machine_id` | nullable unique FK | Set once on installation; never point two applications at one machine |
| `created_at`, `updated_at` | timestamps | Record lifecycle |

Index `(status, submitted_at)`, `(city, status)`, and `(applicant_id, created_at)`. Add the migration without resetting or reseeding the existing database. Do not cascade-delete a linked machine when an application or user is removed.

### `machine_placement_events`

Store `application_id`, nullable `actor_id`, `from_status`, `to_status`, `public_message`, nullable `internal_note`, and `created_at`. Applicants can read only `public_message`; staff can read both. Record transition and event in the same transaction. A separate table keeps the timeline reliable even when the application row changes.

## 7. Web routes and server contract

All routes use `auth`, CSRF protection, server-side validation, and policies/role checks. Applicant routes accept `site_host` and older `user` accounts. Submission requires complete site details and is throttled, but email verification is not a prerequisite while the academic installation writes email only to a local log. Verification remains available and should become a required step when real email delivery is configured. Staff decisions use role checks.

| Method and path | Name | Access / behavior |
| --- | --- | --- |
| `GET /applications` | `applications.index` | Site host or legacy user: own list |
| `GET /applications/create` | `applications.create` | Site host or legacy user: form |
| `POST /applications` | `applications.store` | Site host or legacy user: create draft |
| `GET /applications/{application}` | `applications.show` | Owner only |
| `GET /applications/{application}/edit` | `applications.edit` | Owner; draft only |
| `PATCH /applications/{application}` | `applications.update` | Owner; draft only |
| `POST /applications/{application}/submit` | `applications.submit` | Owner; validated draft to submitted |
| `POST /applications/{application}/withdraw` | `applications.withdraw` | Owner; allowed states only |
| `GET /placement-requests` | `placement.index` | Admin/operator filtered queue |
| `GET /placement-requests/{application}` | `placement.show` | Admin/operator detail |
| `POST /placement-requests/{application}/review` | `placement.review` | Operator/admin: start review or record visit |
| `POST /placement-requests/{application}/decision` | `placement.decision` | Admin: approve/reject with validated reason |
| `POST /placement-requests/{application}/schedule` | `placement.schedule` | Admin: schedule installation |
| `GET /machines/create?application={id}` | `machines.create` | Admin: prefilled installation form for a scheduled request |
| `POST /machines` with `placement_application_id` | `machines.store` | Admin: create/link inactive machine once in one transaction |
| `POST /machines/{machine}/activate` | `machines.activate` | Admin: confirm checks and activate a linked machine with initial stock |

The implementation uses `PlacementApplicationController`, `PlacementReviewController`, `MachinePlacementApplicationPolicy`, `PlacementApplicationRequest`, and `PlacementTransitionService`. Applicant views are separate from the manager machine form; installation reuses that form after approval. Controlled values use `Rule::in`, bounded text lengths, paired/ranged coordinates, MIME and file-size checks, and submission rate limiting. Applicant ID, status, reviewer, and machine ID are never accepted from applicant input.

## 8. Notifications and external services

- Laravel database notifications cover submission, visit scheduling, decisions, installation, and activation. Applicant links work for both `site_host` and legacy `user` accounts. New site hosts receive a registration verification email through the configured Laravel mailer. With `MAIL_MAILER=log` in local development, the signed link is written to `storage/logs/laravel.log` rather than delivered. General application-update emails are not yet sent; the in-app timeline and notification lists work without a mail provider.
- Reuse the existing map key and text-address fallback. The applicant pin is explicitly provisional; only staff-verified coordinates become the machine navigation destination.
- Use the existing Cloudinary service for the optional photo, adapting it to the application model/folder. On a failed upload, show an error and avoid a partially submitted application. Do not expose Cloudinary secrets or a server-only key in HTML.

## 9. Build order and acceptance checks

1. [x] Add the `site_host` role without changing existing `user` accounts. Public registration creates site hosts; older customer accounts retain their pages and can also apply. Staff accounts remain separate.
2. [x] Add the two application tables, models, relationships, policy, and transition service. The additive migration preserves existing users and machines. A Laravel notifications table is included.
3. [x] Build applicant draft, submit, list, detail, and withdraw screens, plus the searchable staff queue, visit review, admin decision, and installation linkage.
4. [x] Add optional map/photo handling and in-app notifications. [ ] Live-test Cloudinary and Maps on a browser/device. [ ] Add a dedicated demo application seeder if a presentation requires one.
5. [x] Run feature and full-suite tests; apply `php artisan migrate` to the intended local MySQL database. [ ] Complete manual phone/desktop checks and configure real email delivery before deployment. Never use `migrate:fresh` on the populated local database.

### Implementation and verification

- Models and transitions: `app/Models/MachinePlacementApplication.php`, `app/Models/MachinePlacementEvent.php`, and `app/Services/PlacementTransitionService.php`.
- Web actions and validation: `app/Http/Controllers/PlacementApplicationController.php`, `app/Http/Controllers/PlacementReviewController.php`, `app/Http/Requests/PlacementApplicationRequest.php`, policy, and `routes/web.php`.
- UI: `resources/views/applications/`, `resources/views/placement/`, registration, welcome, navigation, and machine creation/detail views.
- Automated verification: `tests/Feature/MachinePlacementApplicationTest.php` covers registration, legacy customer access, draft/submit, ownership, review permissions, decision validation, queue filters, installation, duplicate prevention, and activation. The complete suite passed with 105 tests and 507 assertions on 9 December 2026. PHP 8.5 emits a pre-existing PDO deprecation notice.

Acceptance tests must prove: registration creates `site_host`; an older unverified `user` can submit and track only their own request without gaining staff access; a guessed ID from another account is denied; replenisher cannot use applicant routes; operator cannot make the final decision; invalid transitions and duplicate installation are rejected; rejection requires a reason; unapproved applications never appear in the fleet; the linked machine remains inactive until activation checks pass; optional image and map failures leave a usable text-based form.
