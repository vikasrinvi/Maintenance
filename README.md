# PlantCare – Plant Maintenance & Operations Management System

A complete, self-contained Laravel 10 application for managing factory machinery,
maintenance requests, approvals, work orders, preventive maintenance, safety permits,
spare parts, daily plant logs, AMC contracts, statutory compliance and calibration.

* **Stack:** Laravel 10, PHP 8.1 or newer, MySQL / MariaDB, Blade + Bootstrap 5 (CDN), Chart.js, dompdf
* **No build step:** plain CSS/JS in `public/`, Bootstrap and Chart.js come from CDN. Vite / Tailwind are not used.
* **One database.** Tables of this app start with `pm_`. Tables of the ERP keep their ERP names (section 22). The ERP's own `users` table is never loaded, because this app has one too.

---

## Table of contents

1. [Quick start](#1-quick-start)
2. [Demo accounts](#2-demo-accounts)
2a. [All commands – reference](#2a-all-commands--reference)
3. [Project structure – where things are](#3-project-structure)
4. [Design decisions and why](#4-design-decisions-and-why)
5. [Database schema](#5-database-schema)
6. [RBAC – roles & permissions](#6-rbac--roles--permissions)
7. [Module guide](#7-module-guide)
8. [Business rules enforced in code](#8-business-rules-enforced-in-code)
9. [Automation / scheduler](#9-automation--scheduler)
10. [Reports & exports](#10-reports--exports)
11. [File uploads](#11-file-uploads)
12. [Testing](#12-testing)
13. [How to extend](#13-how-to-extend)
14. [Version 1.1](#14-version-11--tracking-efficiency-and-roles)
15. [Version 1.2](#15-version-12--two-companies-processes-and-own-reports)
16. [Version 1.3](#16-version-13--dashboard-demo-data-and-easier-screens)
17. [Version 2.0](#17-version-20--easy-to-use-tools-purchase-and-registers)
18. [Version 2.1](#18-version-21--charts-on-home-planning-processes-units-no-shifts)
19. [Change log](#19-change-log)

---

## 1. Quick start

```bash
composer install
copy .env.example .env            # Windows   (cp on Linux/Mac)
php artisan key:generate
```

Edit `.env` – database section (XAMPP defaults shown):

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=plant_maintenance
DB_USERNAME=root
DB_PASSWORD=
FILESYSTEM_DISK=public
SEED_DEMO_DATA=true               # false on a real installation
```

```bash
php artisan migrate:fresh --seed  # creates all pm_* tables + roles + masters + demo factory data
php artisan storage:link          # makes uploaded files reachable at /storage/...
php artisan serve                 # http://localhost:8000
```

Scheduler (needed for automatic PM work orders and reminders):

```bash
php artisan schedule:work         # development – keeps running
# production cron:  * * * * * cd /path/to/project && php artisan schedule:run
```

You can also run every automated check by hand: `php artisan pm:run-schedulers`
(or the **Run Due Check** button on the PM Plans page).

## 2. Demo accounts

Created by `database/seeders/UserSeeder.php`. **Every account has the password `password`.**
The login page shows one-click buttons for them when `APP_ENV=local`.

| # | Email | Password | Name | Role | What they can do |
|---|---|---|---|---|---|
| 1 | admin@plant.com | password | System Admin | Super Admin | Everything |
| 2 | employee@plant.com | password | Ravi Operator | Employee / Requester | Raise and view own requests |
| 3 | inspector@plant.com | password | Imran Inspector | Maintenance Inspector | Step 2 – inspection |
| 4 | expert@plant.com | password | Tarun Expert | Technical Expert | Step 3 – technical assessment |
| 5 | supervisor@plant.com | password | Sunil Supervisor | Maintenance Supervisor | Assign, verify and close work orders, PM plans, permits |
| 6 | technician@plant.com | password | Tej Technician | Technician | Execute work orders, fill PM checklists, LOTO |
| 7 | approver@plant.com | password | Bhavna Approver | Budget / Admin Approver | Step 4 – approve / reject / send back, emergency authorisation |
| 8 | safety@plant.com | password | Sameer Safety | Safety Officer | Approve / close permits (PTW), LOTO |
| 9 | store@plant.com | password | Sheetal Store | Store Manager | Spares, stock ledger, issue / return, adjustments, purchase requisitions, vendors |
| 10 | operator@plant.com | password | Prakash Plant | Plant Operator | Daily plant logs, running hours |
| 11 | compliance@plant.com | password | Chitra Compliance | Compliance Officer | Statutory compliance & calibration |
| 12 | manager@plant.com | password | Mahesh Manager | Maintenance Manager | All maintenance modules (no admin module) |
| 13 | management@plant.com | password | Meera Management | Management | Dashboard & reports, read-only |
| 15 | depthead@plant.com | password | Harish Head | Department Head | Requests, running log and efficiency of Production only |
| 14 | electrician@plant.com | password | Elan Electrician | Technician | Same as technician, member of the Electrical Team |

To change a password: log in → top-right menu → **My Profile**, or Admin → **Users** → edit.
On a real installation delete or deactivate these accounts after creating your own users.

## 2a. All commands – reference

Run every command from the project folder (`plant+project`, the folder that contains `artisan`).

### Installation (first time)

```bash
composer install                  # install PHP packages (Laravel, dompdf)
copy .env.example .env            # Windows;  cp .env.example .env  on Linux/Mac
php artisan key:generate          # sets APP_KEY in .env
```

Create the database in MySQL (phpMyAdmin or the command line), then put its name and credentials in `.env`:

```sql
CREATE DATABASE plant_maintenance CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### Database – migrations & seeding

```bash
php artisan migrate                      # create all tables (keeps existing data)
php artisan migrate:status               # show which migrations have run
php artisan migrate:fresh                # DROP everything and recreate all tables (empty)
php artisan migrate:fresh --seed         # drop, recreate AND seed (roles, masters, demo users, demo data)
php artisan migrate:rollback             # undo the last batch
php artisan db:seed                      # run all seeders on an existing database
```

Run a single seeder (safe to repeat – they use updateOrCreate / firstOrCreate):

```bash
php artisan db:seed --class=RolePermissionSeeder   # permissions + the 14 roles (run after adding a permission)
php artisan db:seed --class=MasterDataSeeder       # plant, departments, categories, vendors, teams, log types, checklists, settings
php artisan db:seed --class=UserSeeder             # the 14 demo accounts above
php artisan db:seed --class=DemoDataSeeder         # assets, spares + opening stock, BOM, PM plans, requests, work orders, AMC, compliance, calibration
```

`DemoDataSeeder` only runs when `SEED_DEMO_DATA=true` in `.env` (default) and only if there are no assets yet.
For a production installation set `SEED_DEMO_DATA=false`, run `php artisan migrate --seed`, log in as
`admin@plant.com`, create your real users, then deactivate the demo accounts.

### Running the application

```bash
php artisan serve                        # http://localhost:8000
php artisan serve --port=8080            # different port
php artisan storage:link                 # one time: makes uploads reachable at /storage/... (required for photos/documents)
```

### Scheduler / automation

```bash
php artisan pm:run-schedulers            # run every automated check once (PM due, overdue WOs, low stock, AMC, compliance)
php artisan pm:run-schedulers --only=pm  # only the preventive-maintenance due check
                                         #   other values: workorders | stock | amc | compliance
php artisan schedule:work                # development: runs the schedule in the foreground
php artisan schedule:list                # shows what is scheduled and when
```

Production cron (Linux) – one line, runs every minute and Laravel decides what is due:

```
* * * * * cd /path/to/plant+project && php artisan schedule:run >> /dev/null 2>&1
```

Windows Task Scheduler: create a task that runs `php artisan schedule:run` in the project folder every minute.

### Tests

```sql
CREATE DATABASE plant_maintenance_test;   -- one time; tests never touch plant_maintenance
```

```bash
php artisan test                                   # all tests
php artisan test --filter=SmokeRoutesTest          # every page + every report + exports
php artisan test --filter=MaintenanceWorkflowTest  # end-to-end business rules
```

### Maintenance / troubleshooting

```bash
php artisan route:list                   # all URLs with their permission middleware
php artisan optimize:clear               # clear config, route, view and cache files (after editing .env)
php artisan view:clear                   # if a Blade change does not show
php artisan config:cache                 # production only – cache config (run optimize:clear after .env edits)
php artisan tinker                       # interactive shell, e.g.  App\Models\Asset::count()
```

### Reset to a clean demo

```bash
php artisan migrate:fresh --seed
php artisan optimize:clear
```

Uploaded files live in `storage/app/private/pm/`; delete that folder too if you want a fully clean start.

## 3. Project structure

```
app/
  Console/Commands/RunSchedulers.php      pm:run-schedulers – all automated checks
  Helpers/helpers.php                     small global helpers (status_badge, money, flash_toast …)
  Http/Controllers/                       one controller per module, thin – they validate and call services
  Http/Controllers/Admin/                 users, roles, masters, settings, audit
  Http/Middleware/CheckPermission.php     permission:<name> route middleware (server-side RBAC)
  Http/Requests/                          Form Request validation for the bigger forms
  Models/                                 one Eloquent model per pm_* table
  Models/Concerns/HasAttachments.php      trait: uploads for any model
  Models/Concerns/HasHistory.php          trait: audit trail for any model
  Services/                               business logic (see below)
database/migrations/                      13 migrations, grouped by module, each documented
database/seeders/                         RolePermissionSeeder, MasterDataSeeder, UserSeeder, DemoDataSeeder
resources/views/
  layouts/app.blade.php                   top menu + footer + toast
  partials/                               navbar, header, footer, toast, attachments, history, upload-field
  <module>/index|form|show.blade.php      one folder per module
public/css/app.css  public/js/app.js      the only custom front-end files
routes/web.php                            all routes, grouped by module, permission on every route
app/Console/Kernel.php                    schedule definition
tests/Feature/                            route smoke test + end-to-end workflow test
```

### Services (business logic lives here, not in controllers)

| Service | Purpose |
|---|---|
| `DocumentNumberService` | Generates `MR-2026-0001`, `WO-…`, `PTW-…` etc. with a row lock so numbers are never duplicated |
| `AttachmentService` | One place for all uploads: validation rule, storage path, metadata row |
| `NotificationService` | In-app notifications to a user or to everyone holding a permission; `dedupe_key` prevents duplicates |
| `MaintenanceRequestService` | Create / edit / re-submit / cancel requests |
| `ApprovalWorkflowService` | Inspection → assessment → budget approval → work order; emergency path |
| `WorkOrderService` | Assign → start → hold → complete → verify → close; cost calculation; asset status |
| `PreventiveMaintenanceService` | Next-due calculation, due detection, schedule + work order generation, PM completion |
| `StockLedgerService` | Every stock movement; row locking; negative-stock guard; purchase requisition |
| `PlantLogService` | Daily logs with configurable readings, consumption, abnormal flag, audit of edits |
| `ComplianceService` | Compliance / calibration inspections, due-date roll-forward, status refresh |
| `ReportExportService` | CSV (Excel) and PDF export of any report |

## 4. Design decisions and why

| Decision | Why |
|---|---|
| **Own simple RBAC (4 tables) instead of a package** | Easy to read and change; nothing hidden. `User::hasPermission()` + one middleware + `Gate::before` so `@can('pm.assets.view')` works in Blade. |
| **Permissions on every route** (`->middleware('permission:…')`) | The specification requires server-side checks, not just hidden buttons. The menu hides links as a convenience only. |
| **One polymorphic `pm_attachments` table** instead of a documents table per module | Every module needs uploads (asset manuals, complaint photos, before/after repair photos, certificates…). One table + one trait + one partial view keeps it consistent. The `category` column says what kind of document it is. |
| **One polymorphic `pm_history` table** for the audit trail | Same reason. `$model->logHistory('approved', 'remarks', 'from', 'to')` is one line and every "show" page includes the same timeline partial. |
| **Workflow records are inserted, never updated** (inspections, assessments, approvals, stock transactions, PM logs) | The spec says history must never disappear and approvers must not overwrite earlier decisions. Re-submission just adds another row. |
| **Stock balance = sum of the ledger** | `pm_spares.current_stock` is a cache written only by `StockLedgerService` inside the same transaction, after a `SELECT … FOR UPDATE` on the spare row, so two users cannot over-issue. `pm:run-schedulers` re-syncs it from the ledger. |
| **Configurable daily log types** (`pm_log_types.fields` JSON) | Coal, energy, AHU and ETP registers all need different readings. Admin defines the fields; the entry form renders them dynamically. Common meter fields (opening / closing / consumption) are real columns so they can be reported on. |
| **Capacity log is its own table** (`pm_capacity_logs`) | The capacity report ("200 kg / 8 h rated, ran 5 h, produced 100 kg → 80 %") needs hours run + output per run. Rated capacity lives on the asset. |
| **`Route::pattern()` numeric constraint on every model parameter** | So `/requests/create` is never swallowed by `/requests/{maintenanceRequest}` regardless of route order. |
| **Models use `$guarded = ['id']`** | Shorter models. Safe because controllers only pass `$request->validated()` / explicitly validated arrays. |
| **QR code rendered in the browser** (qrcodejs CDN) | No PHP imaging dependency. The QR links to `/assets/scan/{code}` which opens the asset page. |
| **CSV instead of a heavy Excel package** | CSV opens directly in Excel, has a UTF-8 BOM so ₹ renders, and needs no extra dependency. PDF uses dompdf. |
| **Bootstrap 5 via CDN, no Vite** | Requested: plain Blade + Bootstrap that anyone can edit without a build pipeline. |
| **Soft deletes only on masters** (assets, requests, work orders, plans, spares) | Transactional rows (approvals, stock, PM logs) are never deleted. Users are deactivated, never deleted. |

## 5. Database schema

Migrations are in `database/migrations/2026_01_01_0000NN_*.php`; each file has a header comment explaining its tables.

| Group | Tables |
|---|---|
| Users | `users` (+ employee_code, department_id, designation, phone, avatar, is_active) |
| RBAC | `pm_roles`, `pm_permissions`, `pm_permission_role`, `pm_role_user` |
| Masters | `pm_plants`, `pm_departments`, `pm_categories` (type: asset/maintenance/spare/problem/compliance), `pm_vendors`, `pm_teams`, `pm_team_user`, `pm_settings`, `pm_sequences` |
| Assets | `pm_assets` (parent_id = hierarchy, rated_capacity / capacity_unit / capacity_hours), `pm_asset_readings`, `pm_capacity_logs` |
| Cross-cutting | `pm_attachments` (polymorphic), `pm_history` (polymorphic audit), `pm_notifications` |
| Requests | `pm_requests`, `pm_request_inspections`, `pm_technical_assessments`, `pm_technical_assessment_spares`, `pm_approvals` |
| Work orders | `pm_work_orders`, `pm_work_order_tasks`, `pm_work_order_labour`, `pm_work_order_verifications` |
| Preventive | `pm_checklists`, `pm_checklist_items`, `pm_plans`, `pm_schedules`, `pm_logs`, `pm_log_items` |
| Safety | `pm_safety_permits`, `pm_loto_records` |
| Inventory | `pm_spares`, `pm_stock_transactions`, `pm_asset_bom` |
| Tools | `pm_tools`, `pm_tool_moves` |
| Purchase | `pm_purchases`, `pm_purchase_items`, `pm_purchase_quotes` |
| Registers and meetings | `pm_registers`, `pm_register_points`, `pm_register_entries`, `pm_meetings`, `pm_meeting_actions` |
| Operations | `pm_log_types`, `pm_daily_logs` |
| AMC | `pm_amc_contracts`, `pm_amc_assets`, `pm_amc_visits`, `pm_vendor_services` |
| Compliance | `pm_compliances`, `pm_compliance_records`, `pm_calibrations`, `pm_calibration_records` |

Differences from the suggested schema in the specification, and why:

* `pm_asset_documents` → folded into `pm_attachments` (category = manual / drawing / warranty …).
* `pm_stock` → named `pm_stock_transactions` to make clear it is a ledger. Includes `balance_after` and `issue_transaction_id` (returns point to their issue).
* `pm_pm_plans` / `pm_pm_checklists` … → shortened to `pm_plans`, `pm_checklists`, `pm_schedules`, `pm_logs`.
* `pm_amc` → `pm_amc_contracts` + `pm_amc_assets` (a contract covers many assets) + `pm_amc_visits` (scheduled visits, missed-visit alerts).
* `pm_compliance_records` / `pm_calibration_records` added so old certificates are retained.
* `pm_capacity_logs` added for the machine capacity report.

Indexes exist on every status, date, asset, department and document-number column.

## 6. RBAC – roles & permissions

* Permissions are strings like `pm.requests.approve`, grouped by module. The full list is in
  `database/seeders/RolePermissionSeeder.php::permissions()` – add one there and re-run the seeder.
* A user can hold several roles; permissions are the union.
* `super-admin` always passes. `maintenance-manager` has everything except the admin module.
* **Server side:** every route carries `->middleware('permission:…')`. Multiple allowed: `permission:a|b`.
  Controllers add ownership checks where needed (e.g. an employee can open only their own requests, a technician can act only on work orders assigned to them or their team).
* **Blade:** `@can('pm.stock.issue')` works because `Gate::before` in `AppServiceProvider` delegates `pm.*` abilities to `User::hasPermission()`.
* Admin → *Roles & Permissions* lets the administrator edit any role's permission set with checkboxes; changes apply on the next request.

## 7. Module guide

### Dashboard
15 summary cards (each links to the filtered list), 6 charts (monthly breakdowns & cost, work-order status, department requests, asset downtime, PM vs corrective, spare consumption) and 4 "needs attention" tables. Filters: date range, plant, department.

### Assets
Registry with filters, hierarchy tree (parent → child, any depth), QR label, running-hour readings, production/capacity log, spare parts BOM with live stock and shortage flag, documents by type, full maintenance history, PM plans, compliance and AMC links, audit tab. Status changes automatically (breakdown when a "machine stopped" request is raised, under maintenance when a work order is created, back to the status chosen at verification).

### Maintenance requests (complaints)
`submitted → inspection → technical assessment → budget approval → work order created → in progress → verification pending → closed`

Each step is a panel on the request page that only appears for the right role and status. Rejection and send-back require remarks. Sent-back requests are re-submitted by the requester or the expert, keeping all previous decisions. Approved cost is stored separately from estimated cost.
**Emergency:** a user with `pm.requests.emergency` can bypass the sequence; a work order is created immediately, the request is flagged, and a retrospective review must be recorded.

### Work orders
Generated automatically on approval (or by the PM scheduler, or manually for small jobs). Assignment → start (blocked if a permit is required but not active) → on hold → complete (actual problem, work done, before/after photos, downtime, vendor cost) → supervisor verification (operation, safety, quality must all be ticked; can send back) → closed. Tabs for parts (from the stock ledger), labour, tasks, photos, permits, verifications, vendor service, history. Actual cost = parts + labour + other, recalculated on completion. Printable work order sheet.

### Preventive maintenance
Plans per asset/component with trigger **calendar**, **running hours** or **both (whichever first)**. Frequencies daily → yearly or custom days. Checklist templates. The scheduler creates one `pm_schedules` row + work order per due cycle; a plan with an open schedule is skipped, so combined triggers never duplicate. Completing the checklist stores results permanently, updates the asset running hours and recalculates next due date (completed + interval days) and next due hours (hours at completion + interval hours).

### Safety – PTW & LOTO
Permit types electrical / hot work / height / confined space / heavy equipment / hazardous area. `draft → issued → active (safety officer approval) → closed`. LOTO rows per energy source with lock/tag numbers, isolated-by, verified-by, de-isolated-by. A permit cannot be closed while any isolation is in place; a permit-required work order cannot start without an active permit. Printable permit.

### Spares & inventory
Spare master with min/reorder levels, BOM per asset, ledger with opening / receipt / issue / return / adjustment in / out. Issue and return are always against a work order; over-issue and over-return are blocked. Low-stock notifications. Purchase requisitions (pending → approved → ordered → received, receipt posts a stock receipt automatically).

### Daily plant logs
Five seeded log types (equipment, fuel, energy, AHU, water/ETP) – add more under Admin → Masters → Log Types. Consumption is computed, abnormal entries are flagged, edits to meter readings are written to the audit trail, operators can edit only their own entries for 2 days. Handover pre-fills open work orders, breakdown machines and spare shortages; the receiving person must acknowledge.

### AMC & vendors
Contracts with covered assets, SLA hours, auto-scheduled visits by frequency, missed-visit and expiry alerts, service history with SLA inputs. Vendor rating (0–100) = response 20 + resolution 20 + quality 30 + attendance 15 + no-repeat-failure 15.

### Compliance & calibration
Current dates on the parent row, every inspection / calibration as a child record with its certificate. Status valid / due soon / overdue / failed refreshed daily. "Send for calibration" marks the instrument under calibration.

### Reports
35 reports in six groups with date / department / asset filters, CSV (Excel), PDF and print. See §10.

### Administration
Users (roles, teams, activate/deactivate – never deleted), roles & permissions matrix, masters (plants, departments, categories, teams, log types), settings (company name, currency, alert windows, labour rate), audit trail viewer.

## 8. Business rules enforced in code

| Rule | Where |
|---|---|
| Unique asset code / request no / WO no / permit no / contract no | DB unique indexes + `DocumentNumberService` row lock |
| Approval steps must happen in order | `ApprovalWorkflowService::assertStatus()` |
| Rejection / send-back need remarks | Form validation (`remarks required`) |
| Every decision recorded, never overwritten | `pm_approvals` insert-only; `pm_history` |
| Work order cannot close without verification; all three checks required | `WorkOrderController::verify()` |
| Stock cannot go negative; return ≤ issued | `StockLedgerService::record()` with `lockForUpdate()` |
| PM combined trigger generates one job per cycle | `PreventiveMaintenanceService::generateDueSchedules()` checks `openSchedule` |
| PM completion updates next due | `PreventiveMaintenanceService::recordCompletion()` |
| Permit required before work starts; permit cannot close with isolation in place | `WorkOrderService::start()`, `SafetyPermitController::close()` |
| Permit requirement cannot be switched off at assignment | `WorkOrderController::assign()` |
| Compliance / calibration history retained | child `*_records` tables |
| Audit of important edits | `HasHistory` trait, `changes` JSON on edits |
| Reports respect permissions | `pm.reports.view` middleware; employee request list is scoped to own |

## 9. Automation / scheduler

`php artisan pm:run-schedulers` (daily 06:00, PM section every 4 hours – see `app/Console/Kernel.php`):

1. PM due check by date (look-ahead `pm.pm_lookahead_days`) and by running hours → schedule + work order + notification.
2. PM overdue reminders.
3. Overdue work-order alerts to the technician and supervisors.
4. Stock re-sync from ledger + low-stock alerts.
5. AMC: expire contracts past end date, expiry reminders (`pm.amc_expiry_alert_days`), missed vendor visits.
6. Compliance & calibration status refresh + due / overdue reminders (`pm.due_soon_days`).

Every alert has a `dedupe_key` (per record per day/week) so repeated runs never create duplicates.

## 10. Reports & exports

`ReportController::REPORTS` lists every report; each is one `build…()` method returning `columns + rows (+ totals)`.
The same array feeds the HTML table, `?export=csv` and `?export=pdf`.

**Machine capacity report** (`/reports/machine-capacity`):

```
rated per hour  = rated_capacity / capacity_hours      200 kg / 8 h  = 25 kg/h
expected output = rated per hour × hours run           25 × 5        = 125 kg
actual per hour = actual output / hours run            100 / 5       = 20 kg/h
efficiency      = actual / expected                    100 / 125     = 80 %
```

Rated capacity is set on the asset; runs are recorded on the asset page → *Capacity Log* tab. The totals block gives the period output capacity per machine.

## 11. File uploads

* Allowed: jpg, jpeg, png, gif, webp, pdf, doc, docx, xls, xlsx, csv, txt – max 10 MB (`AttachmentService::rule()`).
* Stored under `storage/app/private/pm/<model>/<id>/` and opened through a permission check. Machine images and avatars stay public (`php artisan storage:link`).
* Upload is available on: assets (documents by type, photo), requests (complaint photos), inspections, assessments, work orders (before / after / documents), PM completion (evidence), permits (JSA), daily logs, AMC (contract), compliance & calibration records (certificates), user avatar, spare image.
* Deleting a file is allowed for the uploader or the module's manage permission (`AttachmentController`).

## 12. Testing

Tests run against a separate MySQL database `plant_maintenance_test` (see `phpunit.xml`). Create it once:

```sql
CREATE DATABASE plant_maintenance_test;
```

```bash
php artisan test
```

* `SmokeRoutesTest` – logs in as super admin and opens every screen and every report (+ CSV and PDF export).
* `MaintenanceWorkflowTest` – full request → closure flow including send-back and re-submission, stock over-issue / over-return guards, cost calculation, verification gate, permit-blocked start with LOTO close rule, PM next-due calculation and scheduler idempotence, emergency bypass, employee permission scoping.

## 13. How to extend

* **New permission:** add to `RolePermissionSeeder::permissions()`, run `php artisan db:seed --class=RolePermissionSeeder`, use it in `routes/web.php` and `@can`.
* **New report:** add a key to `ReportController::REPORTS` and a `build<Key>()` method. Export works automatically.
* **New log type:** Admin → Masters → Log Types (no code).
* **New document category for assets:** edit the select in `resources/views/assets/show.blade.php` (Documents tab).
* **Email notifications:** `NotificationService::notifyUser()` is the single place to add a mail / SMS send.
* **ERP integration:** stock movements all pass through `StockLedgerService::record()`; purchases are in `pm_purchases`; users are Laravel's `users` table.

## 14. Version 1.1 – tracking, efficiency and roles

**Upgrading an existing database** (take a backup first):

```bash
php artisan migrate
php artisan db:seed --class=RolePermissionSeeder   # adds the new permissions, keeps your own role changes
php artisan db:seed --class=MasterDataSeeder       # adds the new settings (also re-adds missing default masters)
php artisan pm:secure-files                        # moves old uploads out of the public folder
```

`MasterDataSeeder` also creates any default department, vendor, team or category that is missing. On a live
database with your own masters, skip it: the new settings fall back to their default values, but they only show on the
Settings page after it has run.

* **Request tracker** – every step with person, time taken, remarks and files; the list shows who has each request and for how long.
* **Files at every step** – photo, bill, quotation, report or document with each action, and at any time (also after closing) with *Add a remark or file*.
  Files are private (`storage/app/private/pm`) and open only through `AttachmentController`, which checks the permission.
* **Machine running log** (`/production`) – start / stop time or hours, output, operator. The rated capacity is stored with each run.
* **Efficiency** = output ÷ rated output per hour ÷ hours run. Departments are added up in standard hours, so different units can be combined (`EfficiencyService`).
* **New reports** – machine efficiency, department efficiency, running time register, MTBF & MTTR, request turnaround.
* **Roles** – approval limit per role, nobody approves their own request (setting), Department Head role limited to its own department,
  analytics dashboard only with `pm.dashboard.analytics`; others see *My Work*.
* **Alerts** – email copy of alerts (Settings → `pm.email_alerts` = 1 after filling in `MAIL_*` in `.env`), escalation of requests nobody has attended.
  Both need the cron line in section 1; the scheduler also sends the queued emails.
* **Also** – forgot password, login limit (5 tries a minute), PM calendar, Excel import (Admin → Excel Import).
* **Real installation** – set `SEED_DEMO_DATA=false`, `APP_ENV=production`, `APP_DEBUG=false`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`. Only one admin account is then created.
* **Time zone** – `APP_TIMEZONE`, default `Asia/Kolkata` (was UTC).

## 15. Version 1.2 – two companies, processes and own reports

**Upgrading from 1.1** (take a backup first; needs PHP 8.1 or newer, the app now runs on Laravel 10):

```bash
composer install --no-dev
php artisan optimize:clear
php artisan migrate
php artisan db:seed --class=RolePermissionSeeder   # adds pm.reports.build and pm.process.manage
```

**New installation with the ERP masters:** create an empty database for this app, see section 22.

Run it again at any time (or press *Admin → Companies & ERP Data → Copy now*; `ERP_SYNC=true` does it every night).
Code, name, company and department follow the ERP. Capacity and category are copied only while they are empty here.
A read-only MySQL user is enough for the ERP database.

* **Companies** – picker in the top bar. Users can be limited to one company (Admin → Users); they then see only its machines, requests, work orders and reports (`BelongsToEntity`). Spare parts are shared.
* **Requests without a machine** – building, electrical, plumbing, computer, vehicle, furniture, safety, other. Same steps, files and work orders.
* **Department processes** – press *Start* and *Stop* on the running log, or enter a finished run with times or hours. Runs may last several days; reports share them out over the days.
* **Standard time** – set per process (Production → Department Processes) or on the machine. *Efficiency* needs it. *Capacity used* (output ÷ machine capacity) does not.
* **Comparison** – each machine against the period before it, plus company-wise and process-wise reports.
* **Build a report** – choose data, columns, summary and filters; view, export to Excel / PDF, save and share. To offer another field, add one line to `ReportBuilder::datasets()`.

## 16. Version 1.3 – dashboard, demo data and easier screens

* **Theme** – same as the main ERP: green bar with the company name, white menu row, Tabler colours (`public/css/app.css`, `:root`).
* **Dashboard** – three pages: Overview, Machine efficiency and Maintenance. Each number is compared with the period before.
  "What needs your attention" says in plain words what changed (`DashboardController::insights()`).
* **Easier** – shortcuts on the home page, daily work directly in the menu, short forms with *More details*, a search box
  in every long list and one for machines, request and work order numbers in the top bar.
* **Demo data** – sample work on the machines that are already in the app, to show the software:

```bash
php artisan migrate --seed      # with SEED_DEMO_DATA=false
php artisan erp:sync            # your machines
php artisan demo:showcase       # seven months of sample runs, requests, services and stock
php artisan demo:clear          # remove it before real work starts
```

  Also under *Settings → Companies and ERP data* for a Super Admin. The app shows a "Demo data" note while it is loaded, and
  never adds or removes anything once real work has been entered without it. The standard times it uses are samples too.
  With `APP_ENV=production` the demo logins get random passwords.

## 17. Version 2.0 – easy to use, tools, purchase and registers

**Upgrading** (take a backup first):

```bash
php artisan migrate                                # old purchase requests are copied to the new purchases
php artisan db:seed --class=RolePermissionSeeder   # new permissions, keeps your own role changes
php artisan optimize:clear
```

* **Home** (`/`) – "Your work today" and big buttons. Every page is reached from there: `App\Support\Menu` is the only menu list,
  `TodoService` finds the work of the person. The dashboard with charts is under Reports (`/analytics`).
* **Company** – the name on top comes from the companies in the data, *Change company* switches it.
* **Hindi / English** – button on top, remembered for each user. The pages are written in simple English and `TranslatePage`
  replaces the texts found in `lang/hi_screens.php`; add a line there to translate one more. Reports, PDF and some admin pages are in English.
* **Tools** (`/tools`) – count, give, take back, lost or broken with the reason. *Missing tools* shows what is short, why, and who has not returned.
  Start with *Count the tools*.
* **Purchase** (`/purchases`) – ask → quotations → approve → order → received. Quotations are shown side by side with the lowest price.
  A reason is needed when the lowest is not chosen; the approval limit of the role applies and nobody approves their own.
  Received tools and spare parts are added to the store.
* **Daily registers** (`/registers`) – AC / AHU / ECU and other machines and CCTV, one line a day, and a month view (see section 18).
* **Meeting notes (MOM)** (`/meetings`) – for a new machine, an AMC or anything else, with who will do what by when.
* **AMC** – supplier, visits done and missed, repairs and meeting notes on one page.
* **What machines need** (`/machine-needs`) – stopped, low efficiency, repeated breakdowns, late service and short spare parts for each machine.
* **Reports** – missing tools, tool book, daily register, purchase status.

## 18. Version 2.1 – charts on Home, planning, processes, units, no shifts

**Upgrading** (take a backup first):

```bash
php artisan migrate
php artisan db:seed --class=RolePermissionSeeder
php artisan erp:sync                 # companies, departments, machines and now also process_mast
php artisan optimize:clear
```

**Demo** – `php artisan demo:showcase` fills both companies with work at every stage. Run it with `--fresh` on the day of the
presentation, so that "today" is really today. `php artisan demo:clear` removes it all.
A company without machines in the ERP gets sample machines (`pm_assets.is_demo`); they go away with the demo.

* **Home** – figures, charts and the plan of the next 30 days, for roles with `pm.dashboard.analytics`. Others see their work and big buttons.
* **Future planning** (`/planning`) – services, visits, contracts, inspections, orders and meeting points by week, spare parts that will
  run out, machines likely to stop, expected cost. Excel export. All figures come from `PlanningService`; the rules are written there.
* **Processes** – `erp:sync` reads `process_mast`: `EQPT_MASTER_ID` says which machines can do a process (`pm_asset_process`).
  Standard times are not in the ERP, set them under *Process times*. Times and capacities set in this app are never overwritten.
* **Start or stop a machine** (`/production`) – all machines on one page; start, pause, go on, stop. Pauses do not count as running time.
* **Capacity in different terms** – every machine has its own unit and "in one batch / every hour / every minute / every day", and can
  have another capacity for each process (machine page → *Processes and runs*). Output can be typed in any unit of the same kind (`App\Support\Units`).
* **Daily registers** – the list is made once and comes up every day: tick = working, remark without a tick = problem, *Off today*.
  *Report of the day* has registers, machine runs, problems, repairs and meters, for print, Excel (CSV) and PDF.
* **Shifts** are gone from every screen, form, report and import. Registers have one line a day. The old tables `pm_shifts` and
  `pm_shift_handovers` are left in the database, unused, so nothing is lost.

### Version 2.2 – periods, stops and the monthly sheet

Upgrade: `php artisan migrate`, then `php artisan optimize:clear`.

* **Periods** – *Stop* closes a period with its own output and a reason (power cut, breakdown, no material ...). *Start again* goes on
  with the same job. So a day reads 9:00 – 11:00 50 kg, stopped, 11:30 – 3:00 100 kg. Without an amount the batch only waits.
* **Own hours** – when stopping or correcting, other hours than the clock can be written. They count for efficiency; the clock time is kept
  in `clock_hours`. More than 24 hours a day are refused.
* **Stops** (`pm_machine_stops`) – every stop with from, to and reason, also written afterwards. Report *Machine Stops*.
  *Work time over* is shown but does not count as lost time.
* **Monthly machine sheet** (`/production/sheet`) – by department, process and machine; for one machine every day with its periods. Excel export.

## 19. Change log

* **v2.2 (Dec 2026)** – periods, stops with reasons, own hours, monthly machine sheet; see section 18.

* **v2.1 (Dec 2026)** – see section 18.

* **v2.0 (Dec 2026)** – see section 17.

* **v1.3 (Dec 2026)** – see section 16.

* **v1.2 (Dec 2026)** – see section 15.

* **v1.1 (Dec 2026)** – see section 14.

* **v1.0 (Nov 2026)** – Initial complete system: all 18 modules of the specification, RBAC, 13 migrations, seeders with demo factory data, scheduler command, 35 reports with CSV/PDF/print, feature tests.

## 20. Version 2.3: files, meetings, departments, stock and analysis

After `git pull` run `php artisan migrate`. It also adds the new rights and settings.

| What | Where |
|---|---|
| Several files at every step and on every record, each with its own name and kind. Names can be changed later. Big photos are made smaller on the phone first | `partials/step-files` (in forms), `partials/files` (card on a page), list of records in `Attachment::OWNERS` |
| Meeting notes from one menu, or from a repair, contract, supplier, purchase or machine. Linked to one or more machines | **Meetings**, `MeetingController`, `Meeting::FROM` |
| Tools belong to a department or to the common store | **Tools**, `pm_tools.department_id` |
| What to buy, how many to keep, usual problems, what repairs waited for | **Tools and store > What to buy and keep**, `StockAdviceService` (formulas on top of the file) |
| Every machine page starts with the machine in short | `MachineStoryService` |
| Analysis report: conclusions, then the figures behind them. Print, PDF, Excel | **Reports > Analysis report**, `AnalysisService` |
| Other departments: a department head sees and manages only the own tools, meetings, purchases and registers. New role *Department User* for the staff | `RolePermissionSeeder::DEPARTMENT_WORK`, rights `pm.purchase.ask`, `pm.stock.advice` |
| Small repairs can start without an approval, up to an amount. **Off** until an amount is written | **General settings**, `pm.small_repair_limit` |

**Upload size:** PHP often allows only 2 MB a file. With Valet, Herd or another PHP-FPM server `public/.user.ini` raises it. With `php artisan serve` set `upload_max_filesize = 12M` and `post_max_size = 100M` in `php.ini` (`php --ini` shows where it is).

## 21. Version 2.4: production from the ERP

`php artisan erp:sync` (or **Settings > ERP**) now also copies the work of the factory. Every table is optional, the ERP is only read.

| ERP table | Used for |
|---|---|
| `prod_mast` | Product names, offered when a machine is started |
| `prod_process_tran` | What went in and came out of every process (`pm_batches`) |
| `pack_process_eqpt` | Steps of every job, done or open, and the machines that can do them (`pm_job_steps`) |
| `process_eqpt_mapping` | Planned time of a process, only offered in **Process times**, never used by itself |

Where it shows: **Machines > Work of the factory**, every machine page, and every open repair request (who can take over, how many jobs wait).

**Times:** most entries in the ERP are started and finished in the same minute. They are the moment of writing, not the running time. They are never used for efficiency; that needs start and stop in this app.

Run it every night with `ERP_SYNC=true` in `.env` and the Laravel scheduler.

## 22. New database, everything in one

1. Create an empty database and put its name in `DB_DATABASE` in `.env`. Leave `ERP_DB_DATABASE` empty.
2. Put the SQL files of the ERP (phpMyAdmin, *Structure and data*) in `database/erp`. They are never committed.
3. Run:

```bash
php artisan migrate --seed        # first time
php artisan migrate:fresh --seed  # start again: deletes EVERYTHING in this database first
```

This makes all tables, roles and logins, loads the ERP files, copies machines, processes and production into the app and adds
sample work (`SEED_DEMO_DATA=false` leaves the sample work out).

| ERP table (same name here) | Used in the app as |
|---|---|
| `entity_mast` | Companies (`pm_entities`) |
| `dept_mast`, `desig_mast` | Departments, designations |
| `equipment_masters` | Machines (`pm_assets`) |
| `process_mast` | Processes (`pm_processes`) |
| `prod_mast`, `prod_process_tran`, `pack_process_eqpt`, `process_eqpt_mapping` | Work of the factory (section 21) |
| `purchase_order_head`, `purchase_order_body`, `um_mast` | Material orders and their suppliers |
| `plant_mast` | Plants |

New export later: replace the file in `database/erp` and run `php artisan erp:import`. Work typed into the app stays.

On a server next to the live ERP no files are needed: set `ERP_DB_DATABASE` to the ERP database. It is then only read, and
`erp:import` refuses to write to it.

## 23. Version 2.5: dates, Excel and PDF everywhere, labour, departments

* **One bar on every list and report** (`partials/page-tools`, filled by `Services\Export\PageTools`): from / to date, Excel (.xlsx), PDF, *Choose format*.
  A new list gets it with one line in `Support\Lists` and `app(PageTools::class)->list($query, 'name')` in the controller.
* **Own Excel sheet as format** (*More > Excel and PDF look*, or *Choose format* while downloading). Upload a report of the company: the top
  (names, logo, colours) and the column names stay, the data is thrown away at once. Columns with known names are filled by themselves
  (`ExportService::SAME`), the others can be chosen per list. `{title} {from} {to} {date} {company} {user}` may stand in the top.
  Also there: paper, line numbers, names for signing, and the columns of every list. Needs no extra PHP extension.
* **Labour**: how many worked on a run, usual number per process, helpers on repair jobs, report *Labour Used in Production*.
* **By department** (*Machines > By department*): machines, tools and labour side by side.
* **Material orders**: real orders and suppliers of the ERP, read only.
* **Demo runs** of machines from the ERP use the real day, product and amount. Hours, labour and the choice of the machine are samples.

Upgrade: `git pull`, `php artisan migrate`, then `php artisan erp:import` for the new tables. For a fresh demo: `php artisan migrate:fresh --seed`.
* **Logo**: *More > Companies and ERP*, per company. Or put `logo-JH.png` (company code) in `database/erp` before `erp:import`.
  It stands in the top bar, on the login page, in Excel, PDF and prints. Logos are kept in `storage`, not in the repository.
