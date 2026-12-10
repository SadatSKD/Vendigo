# Feature documentation

Create one Markdown file in this folder for every new feature, named after the feature in lowercase kebab case (for example, `machine-placement-application.md`). Add the file when planning starts and keep it current as the feature is built.

Each feature file should cover its purpose, users, workflow, screens, data model, routes or API, authorization, validation, integrations, implementation steps, and acceptance tests. Mark what is planned and what is implemented. Do not put passwords, API keys, or other credentials in these files.

## Features

- [Replenishment task generation](replenishment-task-generation.md) — automatic alert-based plans, operator editing, assignment, retry and completion rules
- [Low stock alerts](low-stock-alerts.md) — thresholds, immediate reconciliation, incident history, and role-specific dashboards implemented for the current stock model
- [Stock entry](stock-entry.md) — manual counts, timestamped history, machine token and snapshot API implemented at product-per-machine scope; physical slots remain separate
- [Machine management](machine-management.md) — core edit, map picker, and lifecycle workflow implemented; browser field checks remain
- [Machine placement application](machine-placement-application.md) — implemented core workflow
- [Replenisher mobile page](replenisher-mobile-page.md) — core workflow and in-app route preview implemented; field checks remain
- [Floating AI chatbot](floating-ai-chatbot.md) — Vendigo Monu first release implemented; update its route and knowledge catalog as features are added
