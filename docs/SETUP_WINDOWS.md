# Setup guide (Windows + XAMPP + PostgreSQL)

This starter is an **overlay**: it adds files on top of a fresh **Laravel Vue starter kit** project. It never replaces the
starter kit's login, registration, settings pages, Vite, Inertia, Vue, TypeScript or Tailwind setup.

> **Setup note:** the commands below describe a fresh local setup. Run the checks in section 8 after installing
> dependencies; do not assume generated assets or databases are already present.

## 1. Requirements

| Tool                   | Notes                                                                                                                                                  |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| PHP 8.3 or newer       | XAMPP's PHP is fine. Enable `extension=pdo_pgsql` and `extension=pgsql` in `php.ini`, then restart Apache. Check with `php -m` (look for `pdo_pgsql`). |
| Composer 2             |                                                                                                                                                        |
| Node.js (LTS) + npm    |                                                                                                                                                        |
| PostgreSQL 15 or newer | Required. The project uses triggers, partial indexes and jsonb. MySQL/MariaDB/SQLite will not work.                                                    |
| Git                    |                                                                                                                                                        |

## 2. Create two PostgreSQL databases

In `psql` (or pgAdmin):

```sql
CREATE USER hs_user WITH PASSWORD 'choose-a-password';
CREATE DATABASE home_service      OWNER hs_user;
CREATE DATABASE home_service_test OWNER hs_user;   -- tests wipe this database; the name MUST contain "test"
```

## 3. Create the Laravel Vue starter project

```powershell
composer global require laravel/installer
laravel new home-service
```

Choose the **Vue** starter kit and Laravel's built-in authentication. (Prompts change between Laravel versions; follow
<https://laravel.com/docs/starter-kits> if they differ.) Then:

```powershell
cd home-service
git init ; git add . ; git commit -m "Laravel Vue starter kit baseline"
```

## 4. Point `.env` at PostgreSQL

```ini
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=home_service
DB_USERNAME=hs_user
DB_PASSWORD=choose-a-password

# Optional marketplace settings (defaults shown). See DECISIONS.md before changing the business ones.
MARKETPLACE_CURRENCY=BDT
MARKETPLACE_TIMEZONE=Asia/Dhaka
MARKETPLACE_COMMISSION_RATE=15.00
MARKETPLACE_PROVIDER_ACCEPTANCE=true
MARKETPLACE_REQUIRE_VERIFIED_EMAIL=false

# SSLCOMMERZ hosted checkout (keep credentials out of source control).
SSLCOMMERZ_MODE=sandbox
SSLCOMMERZ_STORE_ID=
SSLCOMMERZ_STORE_PASSWORD=

# Optional Google sign-in/sign-up (set the matching callback URI in Google Cloud).
GOOGLE_CLIENT_ID=
GOOGLE_CLIENT_SECRET=
GOOGLE_REDIRECT_URI="${APP_URL}/auth/google/callback"
```

Confirm the baseline works **before** adding anything:

```powershell
php artisan migrate
npm install
npm run build
```

## 5. Copy the overlay in

Unzip this package, then copy **everything inside the `home-service-starter` folder** into the root of your project
(merge folders). All overlay files are new paths, so nothing from the starter kit is overwritten.

```powershell
robocopy C:\path\to\home-service-starter C:\path\to\home-service /E
```

## 6. Three small manual edits (files the starter kit owns)

**a) `app/Models/User.php`** — add the import and the trait next to the existing traits:

```php
use App\Models\Concerns\HasMarketplaceRole;

class User extends Authenticatable
{
    use HasFactory, Notifiable, TwoFactorAuthenticatable; // whatever your starter already lists
    use HasMarketplaceRole;                                 // <-- add
```

`role` must **not** be added to `$fillable`. That is what keeps public registration from creating admins.

**b) `routes/web.php`** — delete the starter's `/` (home/welcome) route and its `/dashboard` route (the marketplace
defines both), then add this as the **last line**:

```php
require __DIR__.'/marketplace.php';
```

Keep the existing `require __DIR__.'/settings.php';` line. Remove any `use` import that becomes unused.

**c) `phpunit.xml`** — run tests on PostgreSQL, not SQLite. Replace the SQLite lines with:

```xml
<env name="DB_CONNECTION" value="pgsql"/>
<env name="DB_DATABASE" value="home_service_test"/>
```

The test base class refuses to run unless the database name contains `test`, so a wrong edit cannot erase `home_service`.

## 7. Migrate, seed, run

```powershell
php artisan migrate
php artisan db:seed --class=MarketplaceSeeder
composer dev          # or: php artisan serve   (+ npm run dev in a second terminal)
```

Open the URL shown (usually <http://localhost:8000>).

**Notifications need a queue worker.** `composer dev` starts one. If you run `php artisan serve`
yourself, also run `php artisan queue:work` in a third terminal, otherwise the queued email/in-app
notifications stay in the `jobs` table (check with `php artisan queue:work --once`).

**Online payment holds need the scheduler.** Unpaid SSLCOMMERZ bookings hold their time slot for 15 minutes.
For local development, run `php artisan schedule:work` in another terminal so expired bookings are released.
Use sandbox credentials while testing; only configure live credentials in the deployment environment.

**Google sign-in needs OAuth credentials.** Create a Google OAuth client and add
`http://localhost:8000/auth/google/callback` as an authorized redirect URI for local development. Set
`GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in `.env`; keep the secret out of source control. New Google
accounts are asked for a unique phone number before registration completes.

Demo logins (local only, password `password`):

| Email                    | Role                                                          |
| ------------------------ | ------------------------------------------------------------- |
| `admin@example.test`     | admin                                                         |
| `customer@example.test`  | customer                                                      |
| `provider1@example.test` | approved provider: AC services, Gulshan + Banani              |
| `provider2@example.test` | approved provider: plumbing + electrical, Gulshan + Dhanmondi |
| `provider3@example.test` | approved provider: cleaning, all areas                        |
| `newpro@example.test`    | pending provider waiting in the admin verification queue      |

Coupons: `WELCOME10` (10%, min 1000, once per customer) and `FLAT200` (200 off orders of 2000+).

**Try the whole flow:** log in as the customer → add an address → book "AC servicing" in Gulshan for tomorrow →
log in as the admin → open the order → assign `Rahim AC Works` → log in as `provider1` → accept, start, complete →
check the status history on each side.

Create a real administrator (never via public registration):

```powershell
php artisan marketplace:create-admin you@yourdomain.com --name="Your Name"
```

Add `--password="..."` (12+ characters) to run without prompts, and `--promote` to grant admin to
an account that already exists. Deploying? See `docs/DEPLOY_RENDER.md` — the demo logins above do
not exist in production, so an admin must be created there explicitly.

## 8. Run the checks

```powershell
php artisan test
npm run build
```

Also run the type-check/lint scripts in `package.json` (names vary by starter version, e.g. `npm run types:check`, `npm run lint`).

## 9. If something fails

Copy the **first** error (file, line, message) and fix it in the smallest possible change. Common first-run causes:

| Symptom                                                                       | Cause / fix                                                                                      |
| ----------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------ |
| `could not find driver`                                                       | `pdo_pgsql` not enabled in `php.ini`.                                                            |
| Yellow banner "This account has no role yet"                                  | Migrations not run, or `HasMarketplaceRole` missing on `User`.                                   |
| `Call to undefined method ... isAdmin()`                                      | Step 6a not done.                                                                                |
| `Vite manifest not found` in a browser                                        | Run `npm run dev` or `npm run build`. (Tests don't need it.)                                     |
| Route `dashboard`/`home` defined twice, or `/` shows the starter Welcome page | Step 6b: remove the starter's two routes.                                                        |
| `Refusing to refresh database ...`                                            | Step 6c: phpunit.xml must point at `home_service_test` on pgsql.                                 |
| Test fails on `/register`                                                     | The starter's registration fields differ; adjust `RoleAccessTest::test_public_registration_...`. |

## 10. Layout conventions

- Business rules live in `app/Actions/Orders/*` and `app/Services/*`, never in controllers or Vue.
- PostgreSQL triggers own order totals and the status log (`database/migrations/..._create_order_triggers.php`).
- Pages are in `resources/js/pages/marketplace/**` and use `layouts/MarketplaceLayout.vue` (own top navigation).
  Moving them into the starter kit's sidebar layout is a cosmetic task for later.
