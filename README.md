# MotoCare API

Single-brand, multi-branch motorcycle service management backend. The Expo customer app lives in the sibling `motocare-mobile` folder. The Admin/Super Admin dashboard is included at `/admin` and `/super-admin` and uses the same versioned API.

## Stack

- Laravel **13.23** (the actual version in the uploaded source), PHP **8.4.1+**; PHP 8.5 recommended for the provided locked dependencies.
- Supabase hosted PostgreSQL, Eloquent ORM, Sanctum bearer tokens, Spatie roles and permissions.
- Versioned REST API at `/api/v1`, OpenAPI 3.0 JSON, local Swagger UI, Postman collection.
- All amounts use IDR decimal(12,2). Time zone defaults to Asia/Jakarta.

## Quick start on your Mac

**Do not replace or delete your existing project or database.** Extract this archive to a new folder. The original migrations are preserved by filename and content; four new migrations extend the schema. Back up the development Supabase database before running migrations. No cloud migration was performed when this package was produced.

1. Open Terminal in the extracted `motocare-api` folder.
2. Restore your existing local `.env` (do not commit/share it), or copy the provided template and enter the exact Supabase **Session pooler** connection parameters. Laravel—not Supabase Auth/Data API—is the only application backend. Ensure `APP_ENV=local` for local development.

```bash
php -v
php -m | grep -E 'pdo_pgsql|pdo_sqlite|mbstring|xml'
cp .env.example .env       # only if .env does NOT already exist
composer install
php artisan key:generate   # only if APP_KEY was not already set
php artisan config:clear
php artisan migrate:status
php artisan migrate
php artisan db:seed
php artisan motocare:create-super-admin
php artisan serve --host=0.0.0.0 --port=8000
```

Use the same existing APP_KEY if restoring the original environment. Never run `migrate:fresh`, `migrate:reset`, or `migrate:refresh` on the Supabase database: these commands can destroy data. If any migration fails, stop and inspect the error instead of forcing or resetting. Run migrations once from a trusted database connection. Keep `DB_SSLMODE=require` (for production, configure certificate verification when your deployment supports it).

For a local development-only database, optional example branches, service, mechanic and slots for the next seven days:

```bash
php artisan db:seed --class=DemoSeeder
```

This seeder is opt-in and does not create default credentials. The Super Admin command requests a password without echo; no shared default passwords are shipped. Create branch admins through the Super Admin API and customers through registration.

### Where to test

- Health: `http://127.0.0.1:8000/api/v1/health`
- Swagger UI: `http://127.0.0.1:8000/api/documentation`
- OpenAPI: `http://127.0.0.1:8000/api/openapi.json`
- Postman: import `docs/MotoCare.postman_collection.json`. Set collection email/password variables and run Login; token is stored in the correct role-specific variable. Replace example IDs and slot dates first.
- `php artisan route:list --path=api/v1`

Swagger reads the versioned OpenAPI JSON directly rather than depending on incomplete PHP annotations. L5 Swagger remains installed but its separate generator UI is not required.

## API and role model

| Role | Access |
| --- | --- |
| `customer` | Own profile, own vehicles, bookings, invoices, reviews, notifications; select any active branch |
| `branch-admin` | Operations for assigned `users.managed_branch_id`; only customer/vehicle data tied to activity in that branch |
| `super-admin` | Global operational data, branches, branch admins, services, parts, reports; no branch assignment required |

Registration never accepts role or managed_branch_id. The server obtains the role and assigned branch using authenticated identity. Spatie stores roles and permission catalog, while middleware and scoped Eloquent queries enforce actual role and object authorization. Cross-branch object access is intentionally returned as 404 (except explicit branch-management scope checks returning 403). Customer and vehicle identity are global. Direct database access must not be granted to app clients.

All protected routes accept `Authorization: Bearer <token>` and `Accept: application/json`. Tokens expire seven days after login. Logout revokes the current token; password changes and deactivation revoke all tokens. Password reset is supported via configured email delivery and frontend reset link `MOTOCARE_RESET_URL`. Default local mail driver logs email content; configure a real mail transport before enabling reset in production.

```json
{"success":true,"message":"Success","data":{}}
```

```json
{"success":false,"message":"Booking slot is full.","errors":{}}
```

### Endpoint families

| Area | Paths below /api/v1 |
| --- | --- |
| Auth | /auth/register, /auth/login, /auth/me, /auth/logout, /auth/change-password, /auth/forgot-password, /auth/reset-password |
| Catalog | /branches, /branches/{id}/services, /branches/{id}/availability?date=YYYY-MM-DD, /services, /service-categories |
| Customer | /vehicles, /vehicles/{id}/service-history, /bookings, /bookings/{id}/cancel, /bookings/{id}/status-history, /bookings/{id}/review, /invoices, /payments, /service-records, /notifications, /maintenance-reminders |
| Branch Admin | /admin/dashboard, /admin/customers, /admin/vehicles, /admin/mechanics, /admin/booking-slots, /admin/bookings, /admin/bookings/{id}/status, /admin/bookings/{id}/assign-mechanic, /admin/bookings/{id}/reschedule, /admin/bookings/{id}/finish-service, /admin/invoices/{id}/payments, /admin/inventories, /admin/inventory-transactions, /admin/activity-logs, /admin/reports |
| Super Admin | /super-admin/* includes the operation routes above with global access, plus /super-admin/branches, /super-admin/admins, /super-admin/service-categories, /super-admin/services, /super-admin/spareparts, /super-admin/customers/{id} |

Swagger documents all 126 method/path combinations with request formats. IDs in examples are illustrative.

## End-to-end flow

1. Super Admin creates branch, category, master service and sparepart. Use `PUT /super-admin/branches/{branch}/services/{service}` to set branch price, duration and availability.
2. Super Admin creates branch admin: `POST /super-admin/admins` (includes password confirmation and managed_branch_id).
3. Branch Admin creates mechanic and dated booking slots within branch operating hours.
4. Customer registers, adds a vehicle, requests availability and submits:

```json
{
  "vehicle_id": 1,
  "branch_id": 1,
  "booking_slot_id": 1,
  "services": [{"service_id": 1, "qty": 1}],
  "notes": "Service berkala"
}
```

5. Admin changes status to `confirmed`, assigns mechanic, then `waiting` and `in_progress`.
6. Admin submits `POST /admin/bookings/{id}/finish-service` with before_odometer, after_odometer, diagnosis, optional work_notes, optional sparepart usage and per-service discounts. Parts must already exist in branch inventory. Stock is deducted and prices snapshotted in the same transaction as invoice generation.
7. Invoice is issued unpaid, while booking stays `in_progress`. Admin records verified physical/transfer/QRIS payment: `POST /admin/invoices/{id}/payments`, body `{"payment_method":"cash","amount":75000,"reference_number":"CASH-unique-transaction-001"}`. Unique reference required for all payment methods; use the original reference for retries and inspect the invoice before trying again. Partial payments supported. After total is paid, booking becomes `completed` in the same transaction.
8. Customer sees timeline, notifications, invoice, service history and can submit one review.

The existing six booking states were deliberately retained for migration compatibility:
`pending -> confirmed -> waiting -> in_progress -> completed` or cancellation before work starts. `waiting` means checked in / queue. Service finished awaiting payment is represented by an issued unpaid invoice, not by changing the existing enum. Rejecting a booking is represented by cancellation plus reason. Capacity counts reservations (pending through completed) and is released once on cancellation or when rescheduled. Select services before confirming the slot; total duration must fit the chosen slot. Slots are non-overlapping within a branch, capacity is configured by staff and should reflect staff capacity. For MVP, only one open booking per vehicle is permitted.

## Architecture and data

- `app/Models`: Eloquent models and typed relationships.
- `app/Enums`: booking transition rules.
- `app/Repositories/BookingRepository.php`: centrally scoped booking queries.
- `app/Services`: transactional booking, stock, invoice, payment operations and currency helpers.
- `app/Http/Controllers/Api`: input validation, role-specific endpoints, response envelopes.
- `app/Http/Middleware`: active-account and role enforcement, branch assignment check.
- `database/migrations`: original migration history plus additive extensions.
- `database/seeders`: role/permission seeding and optional demo catalog.
- `docs`: OpenAPI contract, Postman collection, implementation/testing notes.

### Database safety and Supabase

Migration `2026_12_17_000003` enables row-level security and revokes direct table privileges from Supabase anon/authenticated PostgreSQL roles for the explicitly listed MotoCare tables. It does not modify auth/storage/vault schemas. The inventory migration applies the same protection to its tables. The backend database role must own the application tables or have appropriate privileges and be allowed to access them using Laravel. Test the change in staging first; if a separately authorized consumer used Supabase Data API for these tables, evaluate the impact before migration. This is intentional because the agreed architecture uses Laravel exclusively.

The uploaded source included a .env and Git metadata. Both were excluded from the deliverable, along with local SQLite contents, caches, logs, vendor dependencies, and Mac metadata. Rotate the previously shared database password and any other exposed secret if the original archive was sent outside your trusted environment; never publish .env. Use the Session pooler settings from Connect > Session pooler. Review production RLS, DB role isolation, backups, HTTPS, CORS for the real Next.js domain, rate limiting and email before release.

## Testing status

```bash
php artisan config:clear
php artisan test
```

The included automated suite uses SQLite in-memory (forced in phpunit.xml to protect Supabase). Never point test DB variables at your actual Supabase database. Use a separate test PostgreSQL instance for concurrent booking/lock validation and DB-specific migration testing. An actual PHP run was unavailable in the build workspace; the test cases are **provided, not reported as passing**. See `docs/TEST_REPORT.md`.

## MVP boundaries

Payment is a staff-verified payment record, not a live QRIS gateway or refund service. Email delivery, push/WhatsApp notifications, frontend reset page, provider integration, real concurrency/load testing, and live deployment are not completed. Current notifications are persisted in-app; maintenance reminder is a simple 6-month / 4,000-km estimate, not manufacturer-specific advice. Additional-work customer approval must be handled by staff before charging extra parts or applying adjustments; a separate digital approval workflow is a future extension. No real Supabase credentials or production deployment are included.


## Web dashboard

Open `/admin` or `/super-admin` on the Laravel server. Sign in using an existing staff account; the workspace selects the correct role automatically. The public HTML shell contains no operational data. Every data request uses Sanctum and the existing server-side branch authorization. Session tokens are kept in the current browser tab and revoked on logout.

Admin menus cover bookings, assignment/rescheduling, service completion, invoices/payments, customers, vehicles, mechanics, booking slots, branch service prices, inventory and reports. Superadmins additionally manage branches, global service categories/services, spareparts and branch admin accounts. Create branches under **Cabang**; **Layanan cabang** configures services for an existing active branch. Branch URL slugs are generated automatically when omitted. Configure a service **for a branch** and add future slots before customers can book it. For four clearly marked sample branches only, run `php artisan db:seed --class=SampleBranchSeeder` in local development; existing edits and archived branches are preserved.

The customer integration additionally supports `default_branch_id` and profile email updates, complete related data in bookings/invoices/service history, `POST /api/v1/notifications/read-all`, and browser CORS. The additive migration `2026_12_18_000001_add_default_branch_to_users` stores the default branch. Run normal `php artisan migrate` for new environments; existing records are preserved.

Password reset links default to `APP_URL/reset-password`, served by Laravel. Configure `MAIL_*` for real email delivery; the log mailer only writes messages to the Laravel log. `MOTOCARE_RESET_URL` can override the destination. Configure `CORS_ALLOWED_ORIGINS` for a separately hosted mobile web client; local environments accept origins with bearer authentication, without cookies.

See [the full project setup guide](docs/PROJECT_SETUP.md) for running both clients together.

## Local dashboard performance

For development against hosted PostgreSQL, use file cache and sessions in your local `.env`:

```dotenv
CACHE_STORE=file
SESSION_DRIVER=file
```

Then run `php artisan config:clear`. This keeps rate-limit counters and browser sessions on the local server instead of adding multiple cloud queries to every request. Rate limits and role checks remain enabled. Production with multiple application servers should use a shared cache/session store such as Redis.

The dashboard bootstrap uses `/api/v1/auth/me?include_branches=1` for staff branch labels. The overview requests `include_recent=1` on its role-specific dashboard endpoint, which returns the scoped aggregates and up to six recent bookings together. Leaving a section aborts its pending read request; canceled navigation is not shown as a backend connection error. Slow-server timeouts and unreachable-server errors are reported separately.

Visited dashboard views retain their DOM, applied filters, draft inputs, pagination, and scroll position in a bounded in-memory cache (24 views per tab). Returning within 60 seconds reuses the view without a request; older views display immediately and refresh in the background. Unchanged responses keep the same table nodes. Manual refresh bypasses freshness without clearing the table. Successful writes invalidate cached views, and logout/session expiry clears all account data from memory. A full browser reload starts a new cache.

Dashboard navigation and transport regression tests:

```sh
node --test tests/Dashboard/*.test.cjs
```

## Brand logo

Dashboard/login and reset-password screens use the supplied logo at `public/brand/motocare-logo.png`; a light backing keeps the dark gear visible. The favicon is in `public/brand/favicon.png` and `public/favicon.ico`. The same original logo is bundled in the mobile repository under `assets/brand/logo.png`.
