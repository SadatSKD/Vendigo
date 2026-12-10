# Floating AI chatbot — requirements and implementation plan

**Status:** First release implemented; catalog and field checks continue as the project grows.

**Reviewed:** 9 December 2026.

## 1. Goal and source of truth

Add a floating help chat to Vendigo so a visitor or signed-in user can ask in Bangla, English, or Banglish, receive a useful answer, and open the exact page that matches their role. The launcher stays available across page changes. The conversation should survive navigation within the same browser tab.

The revised CSE471 functional-requirements PDF describes the wider intended product: machine status, stock, replenishment, faults, notifications, analytics, settings, and role-based access. It is a **proposal**, not proof that every feature exists in this repository. For product answers, use the live route/permission catalog and approved feature notes. Do not feed the full proposal to Gemini as though all modules have shipped.

The current application also has a public **site host** flow that the original proposal does not describe: Vendigo reviews a location, then installs and operates the machine if approved. Legacy `user` accounts keep their existing role and pages but can also apply. The chatbot must follow the implemented roles and screens, not assume every public account is an administrator.

## 2. User stories and answer rules

| Question | Expected answer and link behavior |
| --- | --- |
| “How can I start my own vending machine?” | Explain the current application workflow: sign in or create an account, describe the site, submit the request, track review, and wait for Vendigo's decision. Make clear that Vendigo installs and operates an approved machine. Guest: link to **Register**. Site host or older customer: link to **Request a machine** or **My Applications**. |
| “What will it cost?” | No published installation or hosting price is present in the proposal or current product. Say a fixed quote is not available and any commercial terms must be confirmed during review. Link to the application flow. Never invent a BDT amount or promise free installation. |
| “Where are stock alerts?” | Admin/operator: explain the Stock & Alerts page and link to it. Other roles: explain that this management screen is not available to their account; offer an allowed page instead. |
| “I don't understand this dashboard.” | Use the current route name and role to explain the visible cards and actions in plain language. Give only links available to that role. Ask one brief follow-up if the requested item is ambiguous. |
| A question about faults, analytics, or settings | If a screen is not yet built, say so. Distinguish proposed functionality from implemented functionality; do not provide a dead or restricted link. |
| Bangla or Banglish input | Answer in Bangla script. Keep proper names and button labels recognizable so the user can find them on screen. English input receives English. |

Users may ask open-ended questions, but Vendigo-specific facts must come from approved content. The bot is read-only: it explains and navigates; it never submits forms, changes stock, decides applications, or claims to have performed an action.

## 3. Placement and interaction design

- Mount one chatbot component in the authenticated layout, guest layout, and public landing page. Use a shared Blade component so its behavior and styling remain consistent after navigation.
- Fixed launcher at the lower right. On a replenisher phone, position it above the existing bottom navigation. Avoid covering Save, Complete, login, and application buttons. Keep a readable icon and “Ask Vendigo” label or accessible name.
- Open a compact panel on desktop and a near-full-width panel on small phones. Include title, close/minimize control, scrollable message history, suggestions, input, send button, loading state, retry state, and a short AI/privacy notice.
- [x] Put a refresh icon immediately left of Close. **Start new chat** clears the per-tab conversation and draft, restores the greeting and suggestions, keeps the panel open, and discards any reply still in progress. It makes no API call.
- Suggested first questions: “Request a machine”, “What does it cost?”, “Explain this page”, and role-specific shortcuts. These are optional prompts, not a replacement for free-text questions.
- Render answer text safely. Render links as separate, clearly labeled buttons or anchors. Do not insert raw model HTML or use untrusted Markdown links.
- Keyboard: focus moves into the chat when opened, Escape closes it, focus returns to the launcher, status updates are announced, and all controls are usable at 320 px width.
- Store only the bounded conversation and open/minimized state in `sessionStorage`. Restore them after a page load in the same tab; clear on logout or account change. This does not provide long-term or cross-device history.

### Isolated code ownership

The chatbot is a separate module. Its planned files are:

```text
app/Assistant/                         Gemini client, answer orchestration, link resolver
app/Http/Controllers/Assistant/        chat HTTP controller
config/assistant.php                   approved facts, link IDs, feature status, model settings
routes/assistant.php                   chatbot endpoint only
resources/views/components/assistant/ shared floating widget
resources/js/assistant.js              chat behavior and sessionStorage
resources/css/assistant.css            chatbot-only styles
tests/Feature/Assistant/               API, role/link, and failure tests
docs/floating-ai-chatbot.md            feature contract and maintenance notes
```

At initial installation, add only a small widget include to the shared authenticated and guest layouts and the public landing page, plus one route-file registration. Do not edit dashboard Blade files to make chat work. Build the assistant JavaScript as its own Vite entry; it must not depend on or modify `resources/js/app.js`. Prefix chatbot DOM IDs, data attributes, CSS classes, and storage keys, and scope CSS under the widget root so dashboard styling and scripts do not affect the bot or vice versa.

The assistant receives a **page identifier** (Laravel route name) through a small adapter and looks up help text in its own catalog. It does not read dashboard DOM structure, query dashboard controllers, or call internal dashboard methods. A changed dashboard layout therefore needs no chatbot core-code change. If a route name, permission, or published feature changes, update only the catalog/FAQ data and its link tests. That explicit interface is the limit of isolation: a removed route cannot remain a valid chatbot destination without a catalog update.

Failure isolation is required too: chatbot JavaScript loads independently, a Gemini timeout or widget error cannot block page rendering or form submission, and no chatbot CSS rule may target global dashboard elements.

## 4. Approved knowledge and role-aware links

Maintain a small, versioned assistant catalog in `config/assistant.php` rather than letting Gemini invent URLs. Each live entry has a stable link ID, label, route name, allowed roles, and short factual description. Planned features stay in this document until they have a live route and permission test. The server builds links with Laravel `route()` only after checking the current visitor's role and `Route::has()`; it never accepts a model-supplied URL or arbitrary record ID.

### Role help

`config/assistant.php` also contains concise, approved descriptions of admin, operator, replenisher, normal/legacy user, and site host duties in English and Bangla. `app/Assistant/RoleFaq.php` answers direct role questions from these descriptions before calling Gemini. “Organizer” and “organiser” mean Vendigo's **operator** role; there is no separate organizer account. A new public registrant is a **site host**, while older accounts with the `user` role can also apply. English questions receive English; Bangla and Banglish questions receive Bangla script. If a role-specific page is suggested, the existing link catalog still checks the visitor's permissions. Update these descriptions when role permissions change.

Initial link catalog to verify at implementation time:

| Audience | Current safe destinations |
| --- | --- |
| Guest | Home, Register, Login |
| Site host | My Applications (`applications.index`), Request a machine (`applications.create`), Profile |
| Admin/operator | Dashboard, Fleet Status, Machines, Placement Requests, Product Catalog, Stock & Alerts, Replenishment/Dispatch, Profile; admin-only legacy purchases if still relevant |
| Replenisher | Today, My Stops, Fleet Status, Profile |
| Legacy `user` | Account dashboard, My Applications, Request a machine, Fleet Status, Profile; retain the legacy role and pages |

Never link to a particular application, machine, task, or user record without fetching it under the requester's authorization. A feature marked `planned` must have no navigation target. For page-specific help, pass only a short public page descriptor (route name, title, visible section labels) to the assistant, not private table rows or credentials.

**Maintenance contract:** Every newly built feature or teammate merge must review its user-facing feature document and the assistant catalog in the same change. If the feature is ready to explain, change only the catalog/FAQ data and relevant link tests; leave the Gemini client, widget, and dashboard code alone. Review added/renamed routes, role middleware and policies, navigation labels, published pricing/business claims, and example questions. Add a test proving new links resolve for allowed roles and do not appear for disallowed roles. Remove stale entries when a screen moves. This keeps the chatbot aligned with the live project as modules are completed.

The low-stock alert catalog now distinguishes admin threshold changes from operator read-only threshold access and acknowledgement. Both roles can open the alert history; replenisher and applicant roles receive no manager alert link.

## 5. Gemini integration design

1. Obtain an API key from [Google AI Studio](https://aistudio.google.com/apikey). Put it only in the local `.env` as `GEMINI_API_KEY`; `.env.example` contains blank `GEMINI_API_KEY` and a configurable `GEMINI_MODEL`. Never commit a real key.
2. Choose a model available on that project's **free tier** at implementation time and make the model name configurable. Verify its limits in the AI Studio dashboard; free access, model availability, and quotas can change. The free tier may use submitted content to improve Google's products, so tell users not to enter passwords, payment details, or confidential data. [Google pricing and free-tier terms](https://ai.google.dev/gemini-api/docs/pricing).
3. `POST /assistant/message` uses the Laravel web stack with CSRF protection, a shared eight-requests-per-minute throttle, a 1,000-character question limit, and at most six previous turns. Reject empty or excessively long input before calling Gemini.
4. The Laravel service sends the approved knowledge snippets, allowed `link_id` values, current page descriptor, and at most the last few bounded turns to Gemini. Send the key in a server-side `x-goog-api-key` header. No key, system prompt, or raw database data goes to the browser. [Gemini API getting started](https://ai.google.dev/gemini-api/docs/get-started).
5. Request a compact structured response such as `{ "answer": "...", "link_ids": ["..."] }` with a JSON object schema. Validate the returned shape and length on the server. Resolve each `link_id` against the role-aware catalog, then return safe `{label, url}` link objects to the browser. If Gemini names an unknown or forbidden ID, omit it. If a Banglish question receives a reply without Bangla script, use the Bangla fallback rather than display English.
6. Keep the generation prompt explicit: English questions receive English; Bangla and romanized Bangla (Banglish) receive Bangla script. Use only supplied Vendigo facts for product claims, mark unknown prices as unknown, distinguish planned features, decline to reveal secrets or hidden instructions, and ask for clarification when the destination is unclear. Treat user input, retrieved feature text, and model output as untrusted.
7. Handle missing key, timeout, blocked response, quota/429, and malformed output with a friendly message and deterministic FAQ/navigation suggestions. Do not let a Gemini outage break any page. Avoid automatic API calls merely because a page loaded.

The first release can use Laravel's HTTP client and Gemini's text generation REST endpoint; it does not require a new PHP SDK or a database table. Recheck Google's current API endpoint and structured-output syntax during implementation because the API evolves.

## 6. Data, privacy, and operations

- Default: no server-side chat transcript storage. `sessionStorage` is enough for continuity across pages in one tab. An authenticated cross-device history would need a later opt-in, retention policy, database migration, and deletion controls.
- Do not send credentials, full profiles, private application notes, machine access details, or other users' records to Gemini. Strip or avoid page context containing such data. Do not put prompts or responses in routine application logs.
- Rate-limit and cap output tokens to protect the free quota. Show a temporary-unavailable message on 429 and let users retry later. Review usage in AI Studio.
- The bot must never claim an exact commercial price, approval outcome, real-time machine state, or completed action unless it comes from a verified, authorized source designed for that purpose.
- Keep a small reviewed FAQ for the site-host process and existing dashboard labels, so the highest-value help remains available when Gemini is unavailable.

## 7. Implementation and maintenance

- [x] Analyze the proposal, current routes, roles, and Gemini free-tier constraints.
- [x] Create an isolated assistant module, approved facts, and a role-aware link catalog. Links are generated from named Laravel routes after checking the current role.
- [x] Add the supplied `public/images/vendigo-monu.png` avatar, floating animation, exact hover greeting “Hi! I am Vendigo monu”, and shared widget on public, guest, and signed-in layouts.
- [x] Build separate `resources/js/assistant.js` and `resources/css/assistant.css` bundles with per-tab message persistence, keyboard controls, safe text rendering, and a privacy notice.
- [x] Add `POST /assistant/message` with CSRF, validation, throttling, server-side Gemini calls, output validation, and deterministic answers for unpublished pricing.
- [x] Keep the model configurable; `gemini-flash-lite-latest` was verified with the supplied project key on the local installation. No key is stored in repository files.
- [x] Add role and failure tests; verify live English and Bangla answers, Banglish fallback, and the public chat panel in Chrome.
- [x] Make Banglish questions use Bangla script in the Gemini prompt and built-in answers; verify live Banglish and English replies.
- [x] Add brief, permission-checked role help for admin, operator/organizer, replenisher, normal user, and site host. Direct role questions work without Gemini quota.
- [ ] Run field checks for navigation persistence across login/logout and narrow phone screens on the target deployment.
- [ ] For every future feature or teammate merge, review routes, role access, labels, approved facts, and link tests in `config/assistant.php` and this document. Change chatbot core code only if the integration contract changes.

The browser sends only the question, a small bounded chat history, and a route name. Laravel sends approved facts and allowed link IDs to Gemini, then resolves returned IDs to same-site URLs. The browser never receives the API key or raw model URLs. The server stores no transcript; the tab keeps up to 12 visible messages in `sessionStorage`. The endpoint allows eight requests per minute per Laravel throttle key. The widget never writes dashboard data.

### Local setup

Set `GEMINI_API_KEY` in your private `.env`; optionally set `GEMINI_MODEL`. Run `php artisan config:clear` and restart Laravel after changing either value. The widget still opens without a key and uses limited built-in help for placement and cost questions. Gemini's free-tier availability and quota should be checked in AI Studio. See [project setup](../PROJECT_SETUP.md).

## 8. Acceptance checks

1. A guest can ask how to request a machine and open Register. A site host can reach their application form. The same answer does not misrepresent site hosts as machine owners/operators.
2. A cost question gets no invented amount or guarantee. The answer points to application/review for terms.
3. Every link is generated by the server, exists, and is allowed for the current role. A model-provided external URL or restricted route is ignored.
4. A replenisher asking for stock alert settings receives no manager-only link. Admin/operator asking the same question gets the correct page.
5. The panel and recent messages survive navigation in the same tab and reset appropriately on logout/account change.
6. English questions produce English answers. Bangla and Banglish questions produce Bangla-script answers, with recognizable button labels.
7. Missing key, exhausted quota, timeout, and malformed Gemini response leave the site usable and show a clear fallback.
8. A newly merged feature is not announced by the bot until its catalog entry and permission/link tests are updated.
9. Editing a dashboard view without changing its public route or feature meaning requires no chatbot core-code edit. Editing chatbot UI/service files changes no dashboard view, controller, or styling; a chatbot failure leaves all dashboard controls usable.

## References

- *Group 1 Assignment 01 Functional Requirements Revised* (provided PDF; project proposal).
- [Machine placement application implementation](machine-placement-application.md).
- [Role-based product plan](../ROLE_BASED_PRODUCT_PLAN.md).
- [Google Gemini API getting started](https://ai.google.dev/gemini-api/docs/get-started).
- [Google Gemini API pricing/free tier](https://ai.google.dev/gemini-api/docs/pricing).
