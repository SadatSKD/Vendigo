# Vendigo project setup (Windows)

This guide takes a new developer from a copy of the repository to a working local Vendigo installation. The commands use **PowerShell** and XAMPP at `C:\xampp`. If you installed XAMPP elsewhere, replace that path. The application is Laravel 12 with a Vite frontend and a MySQL-compatible database. XAMPP supplies MariaDB, which works as the local database server.

## 1. Install the required software

| Software | What it is for | Where to get it |
| --- | --- | --- |
| Git | Clone the repository, if you do not already have the project folder | [Git for Windows](https://git-scm.com/download/win) |
| XAMPP with **PHP 8.2 or newer** | PHP CLI and the MariaDB database server | [Apache Friends](https://www.apachefriends.org/download.html) |
| Composer 2 | Install the locked PHP dependencies | [Composer Windows installer](https://getcomposer.org/doc/00-intro.md#installation-windows) |
| Node.js and npm | Install and build the frontend | [Node.js download](https://nodejs.org/en/download/) |
| MySQL Workbench (optional) | Browse or create the database through a graphical interface | [MySQL Workbench](https://dev.mysql.com/downloads/workbench/) |
| Cloudinary account | Upload product, machine, and profile images | [Cloudinary](https://cloudinary.com/) |

Use a current Node.js LTS release. This repository uses Vite 6, whose documented minimum is Node 18; using a supported LTS release is preferable. You do **not** need to install the Laravel installer, Docker, Redis, or XAMPP Apache for the local commands below.

When installing Composer, select `C:\xampp\php\php.exe` as its PHP executable. Open a **new** PowerShell window after the installers finish. Add XAMPP PHP to this PowerShell session's `PATH` so `php` and Composer use the same runtime:

```powershell
$env:Path = "C:\xampp\php;$env:Path"
php -v
php --ini
composer --version
node --version
npm --version
git --version
```

`php --ini` should report `C:\xampp\php\php.ini` as the loaded configuration file. PHP must have the extensions required by Laravel and this project's dependencies, including `curl`, `fileinfo`, `mbstring`, `openssl`, `pdo_mysql`, `xml`, and `zip`. Check with `php -m`. If an extension is missing, enable its `extension=...` line in the **loaded** `php.ini`, save, and open a new terminal. For example, XAMPP commonly uses `extension=zip` and `extension=pdo_mysql`. Do not add duplicate extension lines. Composer will report any remaining missing platform requirements during installation.

## 2. Get the project and install dependencies

If the project folder is already on your machine, skip the clone command. Otherwise, replace `<repository-url>` with the team's actual Git URL:

```powershell
New-Item -ItemType Directory -Force "C:\Web Projects"
git clone <repository-url> "C:\Web Projects\vendigo-vending-machine"
Set-Location "C:\Web Projects\vendigo-vending-machine"
```

Run every later project command from this directory. Both lockfiles are committed so every developer installs the same dependency versions:

```powershell
composer install
npm ci
composer check-platform-reqs
```

If `composer` is not recognized, restart PowerShell after installing Composer and check that its installer added Composer to `PATH`. If PHP's `zip` extension is missing, enable it in `php.ini` and rerun `composer install`. Use `install` and `npm ci` for onboarding; `composer update` and `npm install` can change the resolved dependency set.

## 3. Start and create the database

1. Open **XAMPP Control Panel** (`C:\xampp\xampp-control.exe`).
2. Start **MySQL**. XAMPP labels its MariaDB service “MySQL.” A green/running entry means the database server is up. Apache is not needed for `php artisan serve`.
3. Find the database server's actual port. XAMPP commonly uses `3306`; the existing Vendigo machine uses `3307`. In XAMPP, open **Config → my.ini** for MySQL and check the server `port` setting. Use that same port in Workbench and `.env`.
4. Create an empty database named `vendigo`. In MySQL Workbench, connect with **Hostname** `127.0.0.1`, **Port** `3307` (or your actual port), **Username** `root`, and the password configured for that server. Open an SQL tab and execute:

```sql
CREATE DATABASE IF NOT EXISTS vendigo
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

Workbench is a database client. Creating a Workbench connection does not start a database server or create the `vendigo` database; XAMPP MySQL must be running, and the SQL above must be executed once. You can use phpMyAdmin or another SQL client instead. If `root` has a password, record it for the next step. For a shared machine, use a separate database account with appropriate privileges instead of the root account.

## 4. Create and configure `.env`

Create the private environment file once:

```powershell
Copy-Item .env.example .env
```

Open `.env` in an editor and set these values. The example uses this project's current local convention, **port 3307**; change it to `3306` or your actual database port when necessary.

```dotenv
APP_NAME=Vendigo
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=vendigo
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
MAIL_MAILER=log

CLOUDINARY_CLOUD_NAME=
CLOUDINARY_API_KEY=
CLOUDINARY_API_SECRET=

GEMINI_API_KEY=
GEMINI_MODEL=gemini-flash-lite-latest
```

Set `DB_PASSWORD` to your local database user's password if it has one. Keep the other settings from `.env.example` unless you have a reason to change them. On a new installation, generate the application key **once** after creating `.env`:

```powershell
php artisan key:generate
```

For image uploads, obtain your own cloud name, API key, and API secret from the [Cloudinary Console](https://cloudinary.com/documentation/finding_your_credentials_tutorial) and fill in all three `CLOUDINARY_...` values in `.env`. Product, machine, and profile image uploads use these server-side credentials. You can leave them blank while setting up the rest of the app, but image uploads will fail until they are configured. Keep the API secret private; never put real credentials in this guide, `.env.example`, a commit, or a screenshot. `.env` is ignored by Git.

Vendigo Monu, the floating help chatbot, needs a [Google AI Studio API key](https://aistudio.google.com/apikey) in the private `GEMINI_API_KEY` value. The key stays on the Laravel server. `GEMINI_MODEL` selects a model available to your AI Studio project; the example currently uses `gemini-flash-lite-latest`. If the key or model is unavailable, the chatbot still gives limited built-in answers about requesting a machine and unpublished pricing. See [the chatbot specification](docs/floating-ai-chatbot.md). Do not commit the key or place it in a `VITE_` variable.

Public registration creates a site-host account that can request a Vendigo-operated machine. Existing `user` accounts can also apply without changing roles or losing their existing pages. Any signed-in applicant can save a draft and submit it after completing the required site details. Email verification remains available but is not required for submission while this academic build uses `MAIL_MAILER=log`; verification links are written to `storage/logs/laravel.log` instead of reaching an inbox. For real delivery, configure a mail transport. New site photos also use Cloudinary. See [the placement feature specification](docs/machine-placement-application.md).

The replenisher stop page can open Google Maps navigation without configuration. Its optional **Check travel time** button calls Google's Compute Routes API through Laravel. Machine create, edit, and detail pages also show a clickable map picker beside the location fields. For a classroom prototype, obtain a [Maps Demo Key](https://developers.google.com/maps/demo-key) and set `GOOGLE_MAPS_DEMO_KEY=` in `.env`. The Routes request keeps this key on the server; the interactive map loads the key in the browser, where users can see it. For a public deployment, set a separate website-restricted `GOOGLE_MAPS_BROWSER_KEY=` and use appropriately restricted server credentials. Demo keys have daily limits and are for testing only; if the limit is reached, written addresses and Google Maps **Navigate** still work. On phones, browser location permission may require HTTPS; the worker can type a starting address instead.

If you edit `.env` after Laravel has cached configuration, run `php artisan config:clear` and restart the Laravel server and queue worker.

## 5. Create the tables and optional demo data

With XAMPP MySQL running and `.env` pointing to the empty `vendigo` database, run:

```powershell
php artisan migrate
php artisan migrate:status
```

Migrations create the application tables, including the tables used by database-backed sessions, cache, and queues. For a **new, empty local database only**, add the demonstration accounts, products, stock, replenishment tasks, and 20 machines:

```powershell
php artisan db:seed
```

The main `DatabaseSeeder` creates an admin and products before calling the demo seeders. **Run `php artisan db:seed` only once on a fresh database**; it is not safe to repeat on a populated database because the admin account and products are inserted again. The sample credentials below apply only when the accounts are newly created by the seeders:

The product catalog includes 20 Bangladeshi demo products with Cloudinary package images and illustrative BDT prices. If an older local database still has the original generic demo products, run `php artisan migrate` and then `php artisan db:seed --class=BangladeshProductSeeder` to update only untouched demo rows. This individual seeder is safe to repeat; do not repeat the main `DatabaseSeeder`.

| Role | Email | Initial password |
| --- | --- | --- |
| Admin | `admin@gmail.com` | `12345678` |
| Operator | `operator@gmail.com` | `12345678` |
| Replenisher | `replenisher@gmail.com` | `12345678` |

Change these sample passwords before anyone else can access your instance. An existing database may already have different passwords. The proposal and build plans describe future features, so use the current app and routes as the source of truth for what is implemented.

If you are joining an **existing installation**, arrange access to its database and set the matching `.env` connection. Do not recreate that database, run the main seeder, regenerate its existing `APP_KEY`, or run destructive reset commands such as `migrate:fresh`. Apply pending schema changes with `php artisan migrate` after confirming you are connected to the intended database.

## 6. Run Vendigo

### Option A: live frontend changes (three PowerShell windows)

In **each** new PowerShell window, set the project directory and PHP path:

```powershell
Set-Location "C:\Web Projects\vendigo-vending-machine"
$env:Path = "C:\xampp\php;$env:Path"
```

Keep XAMPP MySQL running. Then run one of these in each window:

```powershell
# Window 1: Laravel web server
php artisan serve --host=127.0.0.1 --port=8000
```

```powershell
# Window 2: Vite asset server
npm run dev
```

```powershell
# Window 3: process queued work
php artisan queue:work --tries=1
```

```powershell
# Window 4: repair low-stock alerts and replenishment plans every five minutes
php artisan schedule:work
```

Open **http://127.0.0.1:8000** and sign in. The Laravel and Vite windows must stay open while you use the live development build. The queue worker should stay open when testing features that dispatch jobs. Stock and threshold writes reconcile alerts and create restock plans immediately; the scheduler repairs missed or imported changes. You can run `php artisan alerts:reconcile` and `php artisan replenishments:plan` once instead of keeping Window 4 open during a short classroom demo. Press `Ctrl+C` in each window to stop it.

### Option B: build assets once (two PowerShell windows)

Run `npm run build` in the project directory, then keep the Laravel server and queue worker running as above. Vite does not need to stay open for this option. Rebuild after frontend changes.

```powershell
npm run build
```

The repository also defines `composer run dev`, which starts Laravel, the queue listener, and Vite together. It does not start the alert scheduler. It assumes `php`, `npm`, and Composer are all available on `PATH`. The separate windows above make the individual services easier to diagnose.

## 7. Check that it works

- Visit `http://127.0.0.1:8000/login` and sign in with an account created by the local seeders.
- Visit `/dashboard` for the role's home screen and `/fleet-status` for machine status. The seeded fleet contains 20 machines with varied stock and reporting states.
- Run `php artisan migrate:status` to confirm the schema is current.
- Run `php artisan test` for the PHP test suite and `npm run build` to check the frontend build.
- As an admin or operator, open a machine and choose **Update stock** to record a counted balance; **Stock history** shows each accepted entry. An admin can issue a machine-only token from **Machine API**. The local PowerShell report simulator and API contract are in [`docs/stock-entry.md`](docs/stock-entry.md). Copy the token once and keep it outside the repository.
- If Cloudinary is configured, upload a small JPG, PNG, or WebP image through a product, machine, or profile form. These forms currently allow files up to 5 MB.

## 8. Starting the project on later days

You do not reinstall dependencies, regenerate `APP_KEY`, or reseed each day.

1. Start **MySQL** in XAMPP.
2. Open PowerShell windows, set the project directory and XAMPP PHP path as in section 6.
3. Start `php artisan serve`, `npm run dev` (unless you are using built assets), and `php artisan queue:work`.
4. Browse to `http://127.0.0.1:8000`.

After pulling code changes, run `composer install`, `npm ci`, and `php artisan migrate` if the lockfiles or migrations changed. Do not rerun the main seeder on a populated database.

## 9. Common problems

| Symptom | What to check |
| --- | --- |
| `php` or `composer` is not recognized | Open a new terminal. Add `C:\xampp\php` to this session's `PATH`; ensure Composer is installed and points to that PHP. |
| PowerShell blocks `npm.ps1` | Run `npm.cmd ci`, `npm.cmd run dev`, or `npm.cmd run build` in place of the matching `npm` command. |
| Composer reports a missing PHP extension | Check `php --ini` and `php -m`, enable the reported extension in the loaded `php.ini`, then rerun `composer install`. |
| `SQLSTATE[HY000] [2002]` or connection refused | Start XAMPP MySQL. Compare its `my.ini` port with `DB_PORT`; use `127.0.0.1` and the correct credentials. |
| Unknown database `vendigo` | Create the database in step 3, or update `DB_DATABASE` to the database you actually created. |
| Login says the session table is missing | Run `php artisan migrate` against the correct database. |
| `419 Page Expired` when signing in | Open a fresh `http://127.0.0.1:8000/login` tab and sign in again. Keep using the same host (`127.0.0.1` or `localhost`) throughout that session. If it repeats on a fresh page, check that browser cookies are allowed and that `SESSION_DOMAIN=null`, `SESSION_DRIVER=database`, the database connection, and `APP_KEY` remain stable; clear Laravel's config cache and restart the web server after `.env` changes. Vendigo redirects an expired sign-in submission to a fresh login form. |
| `APP_KEY` missing | Run `php artisan key:generate` for a new `.env`. Never replace the key for an existing installation with stored data. |
| Vite manifest missing or styles/scripts do not load | Start `npm run dev`, or run `npm run build`. Confirm `npm ci` completed. |
| Image upload fails | Check the three Cloudinary values, network access, and the image type/size; then `php artisan config:clear` and restart Laravel. |
| Port 8000 is already in use | Stop the other server or choose another `--port`, then set `APP_URL` to match and restart. |
| A queued task is not processing | Keep XAMPP MySQL and `php artisan queue:work` running; inspect `storage/logs/laravel.log`. |

## Official references

- [Laravel 12 installation](https://laravel.com/docs/12.x/installation) and [server requirements](https://laravel.com/docs/12.x/deployment#server-requirements)
- [Composer installation on Windows](https://getcomposer.org/doc/00-intro.md#installation-windows)
- [XAMPP Windows FAQ](https://www.apachefriends.org/faq_windows.html)
- [Vite 6 Node requirements](https://v6.vite.dev/guide/)
- [Cloudinary credential guide](https://cloudinary.com/documentation/finding_your_credentials_tutorial)
