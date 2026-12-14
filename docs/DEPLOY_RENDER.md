# Deploying on Render (Docker + Render PostgreSQL)

This project ships a `Dockerfile` (nginx + PHP-FPM) and `docker/start.sh`, so the Render web
service runs the same stack as production locally. This page covers the settings that matter on
Render and the one step that most first deployments miss: **creating the administrator account**.

> The demo accounts in `docs/SETUP_WINDOWS.md` (`admin@example.test`, password `password`) exist
> **only** in `local`/`testing`. `MarketplaceSeeder` deliberately skips them in `production`, so
> trying to log in with `admin@example.test` on Render always fails with
> "These credentials do not match our records." That is the expected behaviour, not a bug.

## 1. Web service settings

| Setting        | Value                                             |
| -------------- | ------------------------------------------------- |
| Environment    | Docker                                            |
| Dockerfile     | `./Dockerfile`                                    |
| Health check   | `/up`                                             |
| Start command  | leave empty (the image runs `docker/start.sh`)    |

`docker/start.sh` caches config/routes/views and runs `php artisan migrate --force` on every
boot. Do not add a separate migrate command.

## 2. Environment variables

Set these in **Environment → Environment Variables** (never commit them):

```dotenv
APP_NAME=KariGor
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...            # php artisan key:generate --show
APP_URL=https://<your-service>.onrender.com

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
LOG_CHANNEL=stderr            # so errors appear in Render → Logs
LOG_LEVEL=warning

# Render PostgreSQL → Connect → "Internal Database URL"
DB_CONNECTION=pgsql
DB_URL=postgresql://user:password@dpg-xxxx-a/database_name

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
SESSION_LIFETIME=120
SESSION_DOMAIN=null
SESSION_PATH=/

CACHE_STORE=database
QUEUE_CONNECTION=database

# Only for the first boot if you want the starter catalogue (areas, slots, services, coupons).
# It does NOT create an admin or any user in production.
RUN_SEEDER=true

# Optional demo bootstrap (free Render plans have no Shell). Unset ADMIN_PASSWORD once
# the account exists; every boot that sees it re-applies this password.
# ADMIN_EMAIL=you@yourdomain.com
# ADMIN_PASSWORD=at-least-12-characters
# ADMIN_NAME=Your Name

# Real mail for notifications (Log mailer loses them on Render).
MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@yourdomain.com
MAIL_FROM_NAME="${APP_NAME}"
```

Notes:

- Laravel reads `DB_URL`, not Render's `DATABASE_URL`. Either rename the value when pasting it or
  set `DB_URL` explicitly. Alternatively set `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
  `DB_USERNAME`, `DB_PASSWORD` from the same connection page.
- `php artisan migrate` runs automatically, so the `sessions`, `cache`, `jobs` and marketplace
  tables exist before the first request.
- `URL::forceScheme('https')` is already applied when `APP_ENV=production`, and
  `trustProxies(at: '*')` is configured, so Render's TLS terminator is handled.

## 3. Create the administrator (this is the step that is usually missing)

Public registration only ever creates **customers** (`users.role` defaults to `customer`), and
the seeder does not create demo users in production.

### Option A — one-off command (paid plans / from your PC)

Render **Shell** (paid instances), or your local machine pointed at Render's **External Database
URL**:

```bash
php artisan marketplace:create-admin you@yourdomain.com \
  --name="Your Name" \
  --password='a-long-unique-password'
```

The password must be at least 12 characters. `--password` makes the command non-interactive, so
it also works in a one-off Render job; omit it in an interactive shell to be prompted instead.

Already registered the account as a customer and want to keep its password? Promote it:

```bash
php artisan marketplace:create-admin you@yourdomain.com --promote
```

`--promote` sets `role=admin`, re-activates the account, marks the email verified and keeps the
current password unless you also pass `--password`.

### Option B — environment bootstrap (free Render plans, demos)

Free instances have no Shell, so `docker/start.sh` can create the admin on boot when both
`ADMIN_EMAIL` and `ADMIN_PASSWORD` are set. On every boot it runs
`marketplace:create-admin <email> --promote --password=...`:

- the first deploy creates the account;
- later deploys **re-apply `ADMIN_PASSWORD`** (a password changed in the app is reset);
- remove `ADMIN_PASSWORD` from Render once the account works if you do not want that.

A failed bootstrap only prints a warning; it does not stop the container.

### Then

Log in at `https://<your-service>.onrender.com/login`; `/dashboard` redirects admins to
`/admin`.

## 4. Queue worker (notifications and mail)

`QUEUE_CONNECTION=database` means queued jobs stay in the `jobs` table until a worker runs.
Create a **Background Worker** service from the same repository with the same environment
variables and this start command:

```bash
php artisan queue:work --sleep=3 --tries=3 --max-time=3600
```

Without a worker the site still works; queued emails and in-app notifications are simply not
delivered.

## 5. File uploads

- `php artisan storage:link` is required for admin catalogue images (public disk). Run it once in
  the Render shell, or add it to `docker/start.sh` if you rely on it.
- Render's container filesystem is **ephemeral**: uploads disappear on the next deploy/restart.
  Use S3 (or a Render persistent disk) for real catalogue/dispute files.

## 6. Troubleshooting

| Symptom                                                         | Cause / fix                                                                                                                  |
| --------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------- |
| "These credentials do not match our records."                   | No admin exists in the production DB. Use `marketplace:create-admin` (section 3) or set `ADMIN_EMAIL`/`ADMIN_PASSWORD`.        |
| Login works, then `403 You do not have access to this area.`     | The account's role is not `admin`. Use `marketplace:create-admin ... --promote`.                                             |
| `419 Page Expired` on login                                     | `APP_KEY` missing/changed after sessions were issued, or `APP_URL`/domain changed. Set a stable `APP_KEY`, then log in again. |
| Redirect loop / login never sticks                              | `SESSION_SECURE_COOKIE=true` with an `http://` URL, or a wrong `SESSION_DOMAIN`. Use `https://` and `SESSION_DOMAIN=null`.    |
| 500 on every request, `MissingAppKeyException`                  | `APP_KEY` is empty. Generate it with `php artisan key:generate --show` and set it.                                            |
| Container restarts while booting                                 | Check logs: usually the DB URL is wrong (`DB_CONNECTION` not `pgsql`, or `DATABASE_URL` pasted without renaming to `DB_URL`).  |
| Schema errors after deploy                                      | `docker/start.sh` runs migrations; check Render logs for the failing migration.                                              |

## 7. For a real production project (beyond the demo)

The `ADMIN_EMAIL`/`ADMIN_PASSWORD` bootstrap is a convenience for demos and free plans, not the
usual production practice:

- Provision the first admin deliberately and once (one-off job, CI step, or the command above),
  not from the boot script. Boot scripts run on every restart, including rollbacks.
- Do not keep `ADMIN_PASSWORD` in long-lived environment variables: it is re-applied on every
  boot and visible to anyone who can open the Render dashboard. Remove it after the account works.
- Prefer the built-in password-reset flow, 2FA and the admin activity log for day-to-day account
  management; keep secrets out of the image and the repository.
- Render's free PostgreSQL is fine to try the app, but a real deployment needs a paid instance
  with backups, a queue worker, and object storage (S3) for uploads.
