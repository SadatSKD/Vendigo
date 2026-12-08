# Vendigo – Vending Machine Management System

**Vendigo** is a lightweight, web-based vending machine operations management system designed for small-scale vending machine operators managing approximately 5–50 machines.

Feature specifications are kept in [docs/](docs/README.md). Add a Markdown specification there whenever a new feature is planned or built.

The system simplifies daily vending operations by providing centralized machine monitoring, inventory management, low-stock alerts, replenishment tracking, fault reporting, notifications, and sales analytics.

Vendigo aims to replace manual spreadsheets, paper records, and disconnected workflows with a centralized platform that helps operators monitor machines, manage staff responsibilities, and make informed operational decisions.

## Key Features

### 1. Machine Management
- Add, edit, and deactivate vending machines.
- Store machine information, including location, model, and contact person.
- Select and manage machine locations using Google Maps API.
- Configure product slots and machine capacities.

### 2. Machine Status Dashboard
- Monitor machine conditions through a centralized dashboard.
- Display machine statuses:
  - Normal
  - Out of Stock
  - Offline
  - Needs Restocking
- Filter machines by status.
- Automatically refresh machine status based on stock and reporting data.

### 3. Inventory and Stock Management
- Record stock quantities for individual machines.
- Support manual stock entry and API-based stock updates.
- Maintain timestamped stock records.
- Configure low-stock thresholds per machine or item.
- Automatically identify machines requiring replenishment.

### 4. Low Stock Alerts
- Automatically detect low-stock and out-of-stock conditions.
- Display alerts on the dashboard.
- Configure stock thresholds.
- Notify relevant staff when replenishment is required.

### 5. Offline Machine Detection
- Detect machines that stop reporting data.
- Configure the maximum allowed reporting interval.
- Automatically mark machines as offline when they exceed the configured time limit.
- Trigger notifications for offline machines.

### 6. Replenishment Management
- Generate replenishment tasks based on machine stock levels.
- Identify machines requiring restocking.
- Suggest required items and replenishment quantities.
- Allow operators to edit and assign replenishment tasks.
- Track task completion.

### 7. Replenisher Mobile Page
- Provide a mobile-friendly interface for field staff.
- Display daily assigned replenishment tasks.
- Allow replenishers to mark completed items.
- Integrate Google Directions API to display routes to assigned machines.

### 8. Replenishment History
- Maintain records of completed replenishment activities.
- Track replenishment time, assigned staff, and item quantities.
- Search and filter records by machine, replenisher, and date.

### 9. Machine Fault Reporting and Management
- Allow users to report machine faults.
- Record fault type, description, machine, and severity.
- Support fault handling through the following workflow:

  **Reported → Assigned → Resolved → Closed**

- Allow operators to assign fault handlers.
- Maintain resolution notes and fault history.

### 10. Sales Management and Analytics
- Import sales records through CSV uploads.
- Support manual sales data entry.
- Validate imported sales records and report errors.
- Display the top 10 machines by revenue.
- Display the top 10 products by sales volume.
- Provide date-range filtering for analytics.

### 11. Notification System
- Provide in-app and email notifications.
- Notify users about:
  - Low-stock conditions.
  - Offline machines.
  - Fault assignments.
- Maintain a notification inbox with read/unread status.

### 12. Activity Audit Log
- Automatically record important system activities.
- Track user actions, timestamps, and affected records.
- Maintain logs for:
  - Login activities.
  - Machine information updates.
  - Stock and sales imports.
  - Replenishment task completion.
  - Fault status changes.
  - Permission and settings changes.
- Allow administrators to search and filter audit records.

### 13. Administrator Settings and Data Export
- Manage merchant and business information.
- Configure default low-stock thresholds.
- Configure offline detection time limits.
- Manage employee accounts and permissions.
- Export machine, stock, sales, and fault data to CSV or Google Sheets.

## User Roles

Vendigo has three staff roles and a separate site-host applicant role:

| Role | Responsibilities |
|---|---|
| Administrator | Manages merchant settings, employees, permissions, and data exports. Has full system access. |
| Operator | Monitors machine status, stock, and sales; manages machines; assigns and closes faults; views analytics. |
| Replenisher | Views daily restocking tasks, completes replenishment activities, and reports machine faults. |
| Site host | Registers publicly, proposes a location for a Vendigo-operated machine, and tracks the application. |

## Technology Stack

| Component | Technology |
|---|---|
| Backend | PHP 8.2+ |
| Framework | Laravel |
| Frontend | Blade |
| Styling | Tailwind CSS 3.x |
| Database | MySQL 8.0 |
| ORM | Eloquent ORM |
| Deployment | Laravel Forge |
| Version Control | Git and GitHub |

## External API Integrations

Vendigo integrates external services to support its operational features.

| API | Purpose |
|---|---|
| Cloudinary API | Store and deliver product, machine, and profile images. |
| Google Maps API | Select and store vending machine locations on an interactive map. |
| Twilio SendGrid Email API | Send email notifications for low stock, offline machines, and fault assignments. |
| Google Directions API | Display routes from replenishers' locations to assigned machines. |
| Google Sheets API | Export machine, inventory, sales, and fault data to Google Sheets. |

## System Modules

The project is organized into three major development modules.

### Module 1 – Machine and Inventory Management
- Machine Management
- Stock Entry
- Machine Status Dashboard
- Low Stock Alerts

### Module 2 – Offline Monitoring and Replenishment
- Offline Detection
- Replenishment Task Generation
- Replenisher Mobile Page
- Replenishment History

### Module 3 – Fault Management, Analytics and Administration
- Machine Fault Reporting
- Fault Handling Workflow
- Simple Analytics
- Notification System
- Sales Data Entry
- Product Catalog and Slot Configuration
- Activity Audit Log
- Administrator Settings and Data Export

## Common System Workflows

- **Registration and Authentication:** Public site-host registration for machine placement requests, plus login/logout for staff accounts. Staff creation and multi-merchant onboarding remain future work.
- **Role and Profile Management:** Administrators create employee accounts, assign roles, and manage permissions. Users can update their own profiles.
- **Stock Monitoring:** Machine stock information is recorded and monitored to identify low-stock conditions.
- **Replenishment Workflow:** Low-stock alerts generate tasks that operators assign to replenishers for completion.
- **Fault Resolution:** Machine faults are reported, assigned to handlers, resolved, and closed by operators.

## Installation and Setup

### Prerequisites
- PHP 8.2 or higher
- Composer
- MySQL 8.0
- Node.js and npm
- Laravel-compatible local development environment

### Setup Instructions

1. Clone the repository:

```bash
git clone https://github.com/Brighthulk91/vendigo-vending-machine.git
cd vendigo-vending-machine
```

2. Install PHP dependencies:

```bash
composer install
```

3. Create the environment configuration:

```bash
cp .env.example .env
```

4. Configure the MySQL database in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=vendigo
DB_USERNAME=root
DB_PASSWORD=
```

For product, machine and profile images, also set these values in `.env` using the Cloudinary Console's API Keys page. Keep the secret server-side and out of Git. Images are uploaded to the `vendigo/products`, `vendigo/machines` and `vendigo/profiles` folders; new image types can use `CloudinaryImageService` with another folder.

```env
CLOUDINARY_CLOUD_NAME=your_cloud_name
CLOUDINARY_API_KEY=your_api_key
CLOUDINARY_API_SECRET=your_api_secret
```

5. Generate the application key:

```bash
php artisan key:generate
```

6. Run database migrations:

```bash
php artisan migrate
```

7. Install frontend dependencies:

```bash
npm install
```

8. Build frontend assets:

```bash
npm run build
```

9. Start the Laravel development server:

```bash
php artisan serve
```

10. Open the application:

```text
http://127.0.0.1:8000
```

## Demo Fleet for Dashboard Testing

On a fresh development database, `php artisan db:seed` creates the original three machines and 17 additional demo machines. The 20-machine fleet has varied locations, models, stock quantities, and report times so the dashboard can show Normal, Out of Stock, Offline, and Needs Restocking.

If the original three machines already exist, add only the extra fleet with:

```bash
php artisan db:seed --class=DemoFleetSeeder
```

The fleet seeder does not overwrite existing machines or stock when run again. Statuses can change as report times become older; that is the expected dashboard behavior.

## Project Objectives

Vendigo focuses on making vending machine operations more manageable and efficient for small-scale operators by:

- Reducing manual inventory tracking.
- Identifying machines that require restocking or maintenance.
- Improving replenishment planning and staff coordination.
- Tracking machine faults from reporting to resolution.
- Providing better visibility into sales performance.
- Centralizing operational data and administrative activities.

---

**Vendigo – Vending Machine Management System**

*A smarter and simpler way to manage vending machine operations.*
