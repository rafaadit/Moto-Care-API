# MotoCare

A shared Laravel backend with an Expo customer app and a web workspace for branch admins and superadmins.

| Project | Purpose |
| --- | --- |
| `motocare-api` | Laravel API, Supabase PostgreSQL, web dashboards |
| `motocare-mobile` | Expo / React Native customer application |

## Start locally

Clone both repositories into sibling folders if setting up from GitHub:

```sh
git clone https://github.com/rafaadit/Moto-Care-API.git motocare-api
git clone https://github.com/ghita-bot/motocare-mobile.git motocare-mobile
```

Keep the existing `motocare-api/.env`; it contains the configured database connection. For a new checkout only, copy `.env.example`, fill the database values, install Composer dependencies, and generate an application key. Do not overwrite an existing key.

Terminal 1:

```sh
cd motocare-api
php artisan migrate
php artisan serve --host=0.0.0.0 --port=8000
```

Terminal 2 (Node 22.13+ or 24.3+):

```sh
cd motocare-mobile
npm ci
npm start
```

Open the mobile app in Expo Go or press `w` for web. For a physical phone, keep the Mac and phone on the same network. `EXPO_PUBLIC_API_BASE_URL` in `motocare-mobile/.env.local` can override the detected host; it must include `/api/v1`, for example `http://192.168.1.10:8000/api/v1`. A deployed API uses HTTPS.

## Dashboard

- Branch admin: <http://localhost:8000/admin>
- Superadmin: <http://localhost:8000/super-admin>
- API health: <http://localhost:8000/api/v1/health>
- API docs (local): <http://localhost:8000/api/documentation>

Use the existing superadmin account. If setting up a brand-new database, run `php artisan db:seed` and `php artisan motocare:create-super-admin` in the API folder. That command asks for a password; no shared credentials are shipped. Create branch admin accounts from **Admin cabang** in the superadmin dashboard. Register customer accounts in the mobile app.

Use **Cabang** to create/activate a branch. The URL slug is generated automatically; optional contact and location fields may be left empty. Then create a service category and service and configure that service under **Layanan cabang** (selecting a branch immediately loads its services), create a mechanic, and add future **Slot booking**. These values become available in the customer app. Optional `DemoSeeder` is for a separate development database and does not create login credentials.

For four sample branches (Depok, Jakarta Selatan, Bogor, Bekasi) in the configured local development database, run:

```sh
php artisan db:seed --class=SampleBranchSeeder
```

To also add three sample services and link them to these branches, run `php artisan db:seed --class=SampleBranchServicesSeeder`. This uses clearly marked example prices and preserves existing price edits.

These branch records are marked **(Contoh)** and contain placeholder addresses to replace with real workshop details. The seeder does not create accounts, services or booking slots, overwrite edited branches, or restore archived branches. It can be run again without duplicating records. Reload an already-open dashboard after seeding to refresh its branch choices.

## Connected workflow

1. Customer registers, adds a motorcycle, selects a branch/service/slot, and creates a booking.
2. Admin opens the booking, confirms, assigns a mechanic, marks arrival and starts work.
3. Admin finishes service with diagnosis, odometer, optional parts and discounts. Laravel issues the invoice and updates inventory.
4. Staff records received payment with its reference. Partial payments preserve the unpaid balance; full payment completes the booking.
5. Customer refreshes or reopens the screen to see progress, invoice/payment status, history, reminders and notifications, then submits a review.

Branch authorization is enforced by the backend. Admins can only access their assigned active branch; superadmins manage global data. Payment gateway charges are not implemented: mobile displays the real staff-recorded payment state. Actual password-reset email delivery requires SMTP/mail configuration.

## Local performance configuration

When developing against the hosted database, keep these values in `motocare-api/.env`:

```dotenv
CACHE_STORE=file
SESSION_DRIVER=file
```

Run `php artisan config:clear` after changing them. The local server keeps rate-limit and session housekeeping in files; application records remain in PostgreSQL. Use a shared store such as Redis for a deployment with multiple application servers.

## Checks

```sh
cd motocare-api
php artisan test
node --test tests/Dashboard/*.test.cjs
```

```sh
cd motocare-mobile
npm run typecheck
npm run lint
npm test
npx expo export --platform web
```

API tests use in-memory SQLite; they do not reset Supabase. See each project's README for configuration and implementation details.
