# Home Service Marketplace — Complete Project Specification

**Document type:** Product requirements + technical specification + implementation handoff  
**Version:** 1.0  
**Prepared:** 26 November 2026  
**Project status:** Requirements baseline; implementation decisions marked where confirmation is still needed  
**Primary audience:** Developers, AI coding agents (including OpenCode), testers, and project stakeholders

---

## 0. How to use this document

This document is the source of truth for building the Home Service Marketplace. A developer or coding agent should be able to understand the product, technical stack, database, workflows, security rules, edge cases, and acceptance criteria without needing the original chat history.

### Requirement labels

- **MUST** — required for the agreed scope; do not omit.
- **SHOULD** — strongly recommended for reliability, security, or maintainability.
- **MVP** — needed for the first usable release.
- **LATER** — valuable but may be implemented after the core marketplace works.
- **DECISION REQUIRED** — a business rule is not yet fully specified. Do not silently invent a final policy; use the proposed default only for development and make it configurable.

### Non-negotiable project rules

1. The database is **PostgreSQL**, not MySQL or MariaDB.
2. The backend is **Laravel**.
3. The frontend is **Vue 3 + TypeScript**, connected to Laravel through **Inertia.js**.
4. Use the official Laravel Vue starter kit as the starting point where possible. Do not replace its working authentication, Vite, Inertia, Vue, TypeScript, or Tailwind setup unnecessarily.
5. The development environment is Windows. The user prefers **manual XAMPP PHP + Composer + Node.js + PostgreSQL**, not Laravel Herd.
6. XAMPP's MariaDB is not the project's database. PostgreSQL runs as its own Windows service.
7. OpenCode is the AI coding agent. It must follow this document and the project's `AGENTS.md` instructions.
8. Do not expose secrets, passwords, real NID data, payment credentials, or real customer records to AI tools, Git, logs, screenshots, or public files.
9. Do not run destructive database commands without explicit approval.
10. Do not mark a feature complete until its backend rules, authorization, validation, database constraints, tests, and user-facing states are addressed.

---

# 1. Product overview

## 1.1 Product concept

Build an on-demand home service marketplace. Customers use the application to discover services, save addresses, select a date and time, optionally apply a coupon, and place an order. Service providers are verified, offer selected services in selected geographical zones, receive assigned orders, perform the work, and receive earnings according to the platform's commission rules. Admins operate the marketplace and manage users, providers, bookings, coupons, payments, reviews, and disputes.

Example services include:

- AC repair, servicing, installation, and gas refilling
- Home cleaning
- Plumbing
- Electrical work
- Other home services added by an admin

The product must support a complete booking lifecycle, not merely a catalogue page.

## 1.2 Main goals

- Let customers book one or more services in one order.
- Let customers save multiple addresses and connect each address to a service area.
- Make provider eligibility depend on verification, offered services, service area, and availability.
- Preserve the price agreed at booking time even if catalogue prices change later.
- Provide a coupon system with server-side validation and usage tracking.
- Keep an auditable order-status history automatically.
- Record payments and customer reviews.
- Track provider earnings and platform commission consistently.
- Give admins control over marketplace operations and disputes.
- Keep important financial and historical data correct under concurrent requests and failures.

## 1.3 User roles

There are exactly three core roles in the initial system:

| Role       | Description                                                                                                                                             |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `customer` | Books services, manages addresses, uses coupons, pays, reviews, and raises support requests if that feature is enabled.                                 |
| `provider` | Maintains a provider profile, submits verification details, lists services and service areas, receives and completes assigned work, and views earnings. |
| `admin`    | Manages the platform, verifies providers, manages catalogue and coupons, monitors orders/payments, and opens or resolves disputes.                      |

All three roles are records in **one `users` table**. A `role` column distinguishes them. Do not create separate customer, provider-user, and admin login tables.

A provider additionally has exactly one row in `service_providers`.

## 1.4 Initial market assumptions

These assumptions fit the references to bKash and Nagad, but must be confirmed before production:

- **Likely initial market:** Bangladesh.
- **Likely currency:** BDT.
- **Likely local timezone:** `Asia/Dhaka`.
- **Likely payment methods:** cash, bKash, Nagad, and card.
- **Default language:** English initially; Bengali localization can be added.

Store currency explicitly on financial transactions/orders. Store timestamps as timezone-aware values (prefer UTC in the database) and display dates/times in the service location's timezone. Do not hard-code timezone assumptions throughout business logic.

---

# 2. Technology stack and environment requirements

## 2.1 Required stack

| Layer                  | Required technology                             | Notes                                                                                         |
| ---------------------- | ----------------------------------------------- | --------------------------------------------------------------------------------------------- |
| Operating system       | Windows 10/11, 64-bit                           | Development machine                                                                           |
| PHP runtime            | XAMPP-bundled PHP                               | Use the same PHP executable for Composer and Artisan                                          |
| PHP version            | PHP 8.3 or newer for Laravel 13                 | PHP 8.5 is acceptable only if the chosen XAMPP build and all needed extensions are compatible |
| Backend framework      | Laravel 13.x recommended                        | If an existing project is another supported version, inspect it before upgrading              |
| Dependency manager     | Composer                                        | PHP packages                                                                                  |
| Frontend runtime       | Node.js LTS + npm                               | Vue/Vite toolchain                                                                            |
| Frontend               | Vue 3 Composition API                           | Prefer `<script setup>`                                                                       |
| Frontend language      | TypeScript                                      | Avoid `any` unless justified                                                                  |
| Bridge                 | Inertia.js 3                                    | Laravel routes/controllers render Vue pages                                                   |
| CSS                    | Tailwind CSS 4 through the official starter kit | Preserve the starter's configured version                                                     |
| UI components          | shadcn-vue where already included               | Reuse existing components rather than creating duplicates                                     |
| Build tool             | Vite                                            | Development server and production build                                                       |
| Database               | PostgreSQL                                      | No MySQL/MariaDB SQL                                                                          |
| Database GUI           | pgAdmin 4                                       | Optional but recommended on Windows                                                           |
| Web development helper | XAMPP                                           | Provides PHP/Apache; PostgreSQL is installed separately                                       |
| Code editor            | VS Code                                         | Recommended                                                                                   |
| Version control        | Git                                             | Required before AI-assisted code changes                                                      |
| AI coding agent        | OpenCode CLI                                    | Must use this document and `AGENTS.md`                                                        |

### Version policy

- Target Laravel 13.x and its official Vue starter kit for a new project.
- Laravel 13 requires PHP 8.3 or later. Confirm the actual PHP version and extensions in both CLI and Apache contexts.
- The current official Laravel Vue starter kit uses Vue 3, TypeScript, Inertia 3, Tailwind CSS, and shadcn-vue. Inspect the installed `composer.json` and `package.json`; do not guess exact package versions.
- Keep dependencies within supported versions and commit `composer.lock` and `package-lock.json`.
- Do not perform a major framework upgrade just to match this document without reviewing the impact.

## 2.2 Windows setup requirements

Install and configure:

1. XAMPP with a PHP version compatible with the selected Laravel version.
2. Composer configured to use `C:\xampp\php\php.exe` (or the actual XAMPP PHP path).
3. Node.js LTS and npm.
4. PostgreSQL Server installed separately from XAMPP.
5. pgAdmin 4 or `psql` command-line tools.
6. VS Code and Git for Windows.
7. OpenCode CLI if used for AI-assisted development.

### PHP extensions

At minimum, confirm Laravel's required PHP extensions are enabled, including the standard requirements such as `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `hash`, `mbstring`, `openssl`, `pcre`, `pdo`, `session`, `tokenizer`, and `xml` as applicable to the PHP distribution.

For PostgreSQL, enable and verify both:

- `pdo_pgsql`
- `pgsql`

The DLLs must match the exact PHP version, architecture (x64), Thread Safe / Non Thread Safe build, and runtime used by XAMPP. Never download arbitrary DLLs from third-party sites. Check `php --ini`, `php -m`, `php -i`, and the XAMPP PHP `ext` folder.

### XAMPP / PostgreSQL gotchas

- XAMPP does **not** bundle PostgreSQL. PostgreSQL runs as a separate Windows service, normally on port `5432`.
- XAMPP includes MariaDB, but this project must not use it.
- Apache PHP and command-line PHP can load different `php.ini` files. Laravel Artisan and Composer use CLI PHP. Verify `where.exe php`, `php --ini`, and `php -m`.
- Prefer `C:\xampp\php` early in the Windows PATH if XAMPP PHP is the intended CLI runtime. Restart terminals after PATH changes.
- Verify the PostgreSQL extensions using the actual CLI executable that will run Artisan, not only a browser `phpinfo()` page.
- Use `127.0.0.1` and the actual PostgreSQL port in local configuration. Confirm the PostgreSQL Windows service is running.
- Local development can use `php artisan serve` and `npm run dev`. XAMPP Apache is optional for this development workflow. Do not serve the Laravel project from its root; the web root must be Laravel's `public` directory.
- The `.env` file must not be committed. Use `.env.example` with placeholder values only.

### Suggested local project location

```text
C:\xampp\htdocs\home-service
```

This is an example, not a required path.

### Suggested local PostgreSQL connection

```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=home_service
DB_USERNAME=home_service_user
DB_PASSWORD=REPLACE_WITH_LOCAL_SECRET
```

Never copy actual credentials into this document, Git, issue trackers, screenshots, or AI prompts.

## 2.3 Local development commands

From the Laravel project root:

```powershell
php -v
composer -V
node -v
npm -v
php artisan --version
php -m | findstr /I "pdo_pgsql pgsql"
php artisan about
```

Start the app in separate terminals:

```powershell
php artisan serve
```

```powershell
npm run dev
```

Build frontend assets:

```powershell
npm run build
```

Run tests:

```powershell
php artisan test
```

Do not use `npm` if PowerShell blocks `npm.ps1`; use `npm.cmd` as a workaround (for example, `npm.cmd install` or `npm.cmd run dev`) rather than weakening the system execution policy unnecessarily.

---

# 3. Architecture

## 3.1 High-level request flow

1. Browser sends a request to a Laravel route.
2. Laravel middleware checks authentication, role, and permissions.
3. A controller validates the request and calls an application service/action for business logic.
4. Eloquent models and/or PostgreSQL queries read or update data.
5. Critical operations run inside database transactions with appropriate row locks and constraints.
6. Laravel returns an Inertia response and props to a Vue page.
7. Vue renders the page and handles client-side interactions.

**Do not build a separate SPA + REST API by default.** This project uses Laravel's web routes and Inertia. Add dedicated APIs only where a real integration or external client requires them.

## 3.2 Recommended code organization

Follow the actual Laravel starter kit structure. The following is a logical target, not permission to restructure the starter kit unnecessarily:

```text
app/
  Enums/
  Events/
  Exceptions/
  Http/
    Controllers/
    Middleware/
    Requests/
    Resources/
  Jobs/
  Models/
  Notifications/
  Policies/
  Services/
  Actions/                 # Optional: focused application actions
  Support/

database/
  migrations/
  seeders/
  factories/

resources/js/
  components/
  composables/
  layouts/
  lib/
  pages/
  types/

resources/views/           # Inertia Blade root, managed by starter kit
routes/
  web.php
  console.php

database/pgsql/            # Optional: versioned raw SQL for triggers/functions
  functions/
  procedures/
  triggers/
tests/
  Feature/
  Unit/
```

Use Laravel migrations for tables, indexes, constraints, and extensions. Use version-controlled SQL files or carefully authored migrations for PostgreSQL functions/triggers. Every database change must be reproducible in a fresh environment.

## 3.3 Architectural boundaries

- **Controllers:** HTTP orchestration; keep them small.
- **Form Requests:** Request validation and authorization checks where appropriate.
- **Policies / Gates:** Server-side access control.
- **Services / Actions:** Business workflows such as booking, coupon application, assignment, cancellation, and payment handling.
- **Models:** Relationships, casts, scopes, and small model-level behavior.
- **Database constraints:** Final protection for uniqueness, valid ranges, and referential integrity.
- **Triggers:** Automatic audit and derived-field maintenance, not a replacement for clear application workflows.
- **Vue pages:** UI and interaction; never the authority for prices, roles, commissions, payment success, or coupon validity.

---

# 4. Functional modules and requirements

## 4.1 Authentication and account management

### MVP requirements

- Customer registration, login, logout, password reset, and email verification.
- Sign in with email or unique phone number and password; Google OAuth is also available.
- A phone number is required for new email/password and Google registrations. Google sign-up requires a verified Google email.
- Profile management (name, email, phone, avatar if required).
- Authenticated session handling using Laravel's starter-kit approach.
- Rate-limit login, password reset, and sensitive endpoints.
- Do not reveal whether an email address exists unnecessarily in authentication responses.
- Never let public registration choose `provider` or `admin` role directly.
- New public registrations default to `customer`.
- Provider onboarding can request provider status through a controlled flow; it must not grant provider privileges merely because a request submits `role=provider`.
- Admin accounts are created through a controlled seed/command/invitation process and never through public registration.

### Security requirements

- Hash passwords using Laravel's hashing facilities.
- Enforce server-side role and permission checks on every protected action.
- Do not rely on hiding buttons or menus in Vue.
- Protect against mass assignment: do not put privileged fields such as `role`, `is_admin`, `verified_at`, wallet values, or commission fields into unsafe public `$fillable` input paths.
- Consider MFA for administrators before production.
- Invalidate sessions on logout and sensitive account changes.
- Verify email before allowing sensitive marketplace activity if required by the product policy.

## 4.2 User roles and profiles

### `users`

One row for every customer, provider, and admin.

Required fields (recommended baseline):

- `id`
- `name`
- `email` (unique)
- `email_verified_at` (nullable)
- `password`
- `role` (`customer`, `provider`, `admin`)
- `phone` (required for newly registered accounts; unique for phone sign-in; existing accounts may remain null)
- `google_id` (nullable, unique; links a user to a verified Google account)
- timestamps
- optional `deleted_at` if soft deletion is deliberately adopted

**PostgreSQL role implementation:** The initial concept calls this an enum. In PostgreSQL, either a native ENUM type or a `VARCHAR`/`TEXT` column with a CHECK constraint can work. Recommended for this application: a string column with a CHECK constraint, because it is simpler to evolve through migrations. If a native enum is chosen, add explicit migration handling for adding/renaming values and document downgrade limitations.

### `service_providers`

One-to-one profile for each provider user.

Recommended fields:

- `id`
- `user_id` unique FK to `users.id`
- `verification_status` (`pending`, `approved`, `rejected`, `suspended`)
- NID information (see privacy section)
- `avg_rating` numeric cache, default 0
- `wallet_balance` numeric cache, default 0
- optional profile bio, experience, profile photo, verification notes, approved/rejected timestamps
- timestamps

Rules:

- A provider profile must belong to a user whose role is `provider`.
- An unverified, suspended, or rejected provider must not receive new assignable jobs.
- Only authorized admins may approve/reject provider verification.
- NID data must never be exposed in general provider API props, logs, or customer-facing screens.
- `avg_rating` and `wallet_balance` are derived/cache fields, not authoritative sources of truth; see triggers and ledger sections.

## 4.3 Service areas and customer addresses

### `service_areas`

Defines the geographical zones where the marketplace operates.

Recommended fields:

- `id`
- `name`
- optional `code` or `slug` (unique)
- `city` / district metadata as needed
- `is_active`
- timestamps

### `customer_addresses`

Customers may save multiple addresses.

Recommended fields:

- `id`
- `customer_id` FK to `users.id`
- `service_area_id` FK to `service_areas.id`
- `label` (Home, Office, Other)
- `address_line` / detailed address
- optional landmark, floor/unit, delivery/service instructions
- optional latitude/longitude (validated geographic ranges)
- optional contact name and contact phone
- `is_default`
- timestamps

Rules:

- The address owner must be the authenticated customer.
- A customer must not read, update, or delete another customer's address.
- A customer's default address should be unique per customer. Enforce in PostgreSQL with an appropriate partial unique index or another reliable strategy.
- The selected service area must be active and serviceable.
- On booking, snapshot the address details needed for historical accuracy or ensure the order stores an address snapshot. Do not let later address edits silently rewrite the location of an old booking.
- Do not use customer-supplied coordinates as proof of serviceability without server-side zone validation.

## 4.4 Service catalogue

### `categories`

Examples: AC Repair, Home Cleaning, Plumbing, Electrical.

Recommended fields:

- `id`, `name`, unique `slug`, description, image, `is_active`, sort order, timestamps

### `services`

Each service belongs to one category.

Recommended fields:

- `id`
- `category_id` FK
- `name`, unique slug or unique within category as decided
- description, image
- `base_price` NUMERIC/DECIMAL
- `visiting_fee` NUMERIC/DECIMAL
- `estimated_duration_minutes` integer
- `is_active`
- timestamps

Rules:

- Prices must be non-negative.
- Duration must be positive.
- Inactive categories/services must not appear as bookable options.
- Catalogue price changes must never change historic order line prices.
- Decide whether the visiting fee is charged per service line, per order, or per visit. Proposed baseline: store a visiting-fee snapshot per order item and charge it once per selected service line, but confirm this rule before payment logic is finalized.
- Currency should be explicit or globally configured; never mix currencies in one order.

## 4.5 Provider-service and provider-area relationships

### `provider_services`

Many-to-many bridge between `service_providers` and `services`.

Recommended fields:

- `provider_id` FK
- `service_id` FK
- optional active flag and timestamps
- composite unique constraint / primary key on (`provider_id`, `service_id`)

### `provider_areas`

Many-to-many bridge between `service_providers` and `service_areas`.

Recommended fields:

- `provider_id` FK
- `service_area_id` FK
- optional active flag and timestamps
- composite unique constraint / primary key on (`provider_id`, `service_area_id`)

Rules:

- A provider can offer several services and cover several areas.
- A service can be offered by several providers.
- A service area can be covered by several providers.
- Provider eligibility requires approved verification, active service association, active area association, matching requested service(s), and availability.
- Provider-service and provider-area changes must be auditable if admins need to investigate provider eligibility at booking time.

## 4.6 Time slots and availability

### `time_slots`

A lookup table for bookable time windows.

Recommended fields:

- `id`
- label (for example, Morning / 09:00–11:00)
- `starts_at` local-time value or a well-defined time representation
- `ends_at`
- `is_active`
- sort order

Rules:

- End time must be after start time.
- Do not assume a single time-slot row alone represents actual availability for a specific date/provider.
- Availability needs a date-aware rule. Recommended additional table: `provider_availabilities` or `provider_slot_availabilities`, containing provider, date, time slot, capacity or availability status.
- If provider assignment happens after booking, the system still needs a booking-capacity rule for the requested service area/time slot.
- Prevent double booking using transactions, row locks, and database uniqueness/exclusion constraints as appropriate.
- Proposed MVP constraint: one provider cannot have two active jobs for the same date and time slot. If provider capacity or overlapping custom durations are introduced, this simple uniqueness rule must be replaced with a capacity/overlap model.
- Time zone display and storage must be consistent. Avoid comparing local browser strings as if they were UTC timestamps.

## 4.7 Orders and order items

### `orders`

The central transactional entity.

Required relationships:

- belongs to a customer (`users`)
- belongs to a customer address (`customer_addresses`)
- belongs to a time slot (`time_slots`)
- belongs to an optional provider (`service_providers`, nullable until assigned)
- optional coupon (`coupons`)
- has many order items
- has many status logs
- has one payment (initial design)
- has at most one review
- may have disputes

Recommended fields:

- `id`
- human-readable unique order number (do not expose sequential internal IDs as the only public reference)
- `customer_id`
- `customer_address_id`
- address snapshot fields or immutable address snapshot JSON/columns
- nullable `provider_id`
- `time_slot_id`
- `scheduled_date`
- `status`
- nullable `coupon_id`
- `currency` (for example BDT if confirmed)
- `subtotal` NUMERIC
- `discount_amount` NUMERIC
- `total_amount` NUMERIC
- `platform_commission` NUMERIC
- `commission_rate_snapshot` NUMERIC if applicable
- optional cancellation reason/actor/time
- assigned/completed timestamps as needed
- timestamps

### `order_items`

An order can contain multiple service lines.

Recommended fields:

- `id`
- `order_id` FK
- `service_id` FK
- service name/description snapshot if historic display must survive catalogue edits/deletions
- `quantity` positive integer
- `unit_price_snapshot` NUMERIC
- `visiting_fee_snapshot` NUMERIC
- `line_subtotal` NUMERIC (or calculate deterministically)
- timestamps

Rules:

- Snapshot the price at booking time.
- Snapshot the visiting fee and service name/description if these may change.
- Never calculate a historical order using today's catalogue price.
- Once order booking is confirmed, order items should be immutable to customers. Any authorized correction must be explicit and audited.
- A service must be active and offered by at least one eligible provider for the address/time; an order may include multiple services only if the chosen provider can complete all items or the product explicitly supports multiple providers per order. Initial model assumes one provider per order, so ensure the assigned provider supports every order item.

### Order monetary calculation — proposed baseline

The business rules need confirmation. Recommended starting formula:

```text
line_subtotal = quantity * unit_price_snapshot + visiting_fee_snapshot
subtotal = SUM(line_subtotal for all order items)
discount_amount = validated coupon discount, capped by eligible subtotal and max discount
additional_charges = 0 for MVP unless taxes/fees are defined
 total_amount = MAX(0, subtotal - discount_amount + additional_charges)
```

Use `NUMERIC(12,2)` or a suitable precision for BDT, never floating-point types. Use integer minor units only if the whole application has an explicit currency/minor-unit strategy.

**DECISION REQUIRED:** Is visiting fee charged once per order or once per service line? Is discount applied to visiting fees? Are taxes included? Define these before the production checkout flow.

## 4.8 Order statuses and status history

Recommended initial status lifecycle:

```text
pending
  -> assigned
  -> accepted (if provider acceptance is required)
  -> in_progress
  -> completed

pending / assigned / accepted / in_progress
  -> cancelled (subject to cancellation policy)

assigned / accepted
  -> reassignment_required
  -> assigned (new provider)
```

The exact state graph should be enforced by a single application service and authorization policy. Do not allow arbitrary status changes from a generic update endpoint.

### `order_status_logs`

Every order status change must be recorded automatically by a PostgreSQL trigger.

Recommended fields:

- `id`
- `order_id` FK
- `old_status` nullable for initial creation
- `new_status`
- `changed_by_user_id` nullable for system-triggered changes
- optional reason/note
- `created_at`

Requirements:

- Use an `AFTER UPDATE OF status` trigger with `OLD.status IS DISTINCT FROM NEW.status` so unchanged updates do not create duplicate logs.
- Consider an initial log on order creation (`old_status` NULL, new_status `pending`).
- Logs should be append-only for normal users and not editable through standard UI.
- Store actor/reason where possible. A database trigger does not automatically know Laravel's authenticated user; set a transaction-local PostgreSQL setting or pass actor information safely before the update, or explicitly document how actor attribution is performed.
- Do not claim this replaces all customer support. It provides an audit trail; disputes and support workflows may still be needed.

## 4.9 Coupon and discount system

### `coupons`

Recommended fields:

- `id`
- `code` (normalized uppercase, unique)
- `description`
- `discount_type` (`fixed`, `percentage`)
- `discount_value` NUMERIC
- `minimum_order_amount` NUMERIC
- `maximum_discount_amount` nullable NUMERIC (especially for percentage coupons)
- `starts_at`, `expires_at`
- `global_usage_limit` nullable integer
- `per_customer_usage_limit` nullable integer
- `is_active`
- optional allowed categories/services/areas or first-order-only restrictions later
- timestamps

### `coupon_usage`

Tracks customer coupon redemption.

Recommended fields:

- `id`
- `coupon_id`
- `customer_id`
- `order_id` unique FK (one coupon-usage record per order)
- `discount_amount` snapshot
- status such as `applied`, `reversed`, `refunded` if cancellation policy requires it
- `used_at`
- timestamps

### Coupon validation requirements

A coupon is valid only if all applicable conditions pass:

1. It exists and is active.
2. Current server time falls within its validity period.
3. The pre-discount eligible order value meets the minimum.
4. The global usage limit has not been exceeded.
5. The customer has not exceeded their personal usage limit.
6. Any category/service/area or customer eligibility rules pass.
7. The calculated discount does not exceed the eligible amount or maximum discount.

### Discount calculation

```text
fixed discount      = discount_value
percentage discount = eligible_amount * discount_value / 100
discount             = MIN(calculated_discount, maximum_discount if configured, eligible_amount)
```

Then round according to the selected currency's precision policy. Never trust a discount value or `total_amount` sent by the browser.

### Concurrency and coupon gotchas

- Validate and consume coupon usage inside the booking transaction.
- Lock the coupon row (`SELECT ... FOR UPDATE`) before checking global/per-customer limits, or use a robust atomic counter/constraint strategy.
- A simple “check count, then insert” without locking can oversubscribe a coupon during concurrent requests.
- Do not increment a coupon usage counter in the browser.
- Preserve the applied `coupon_id` and actual `discount_amount` on the order as historical snapshots.
- Do not delete usage rows when an order is cancelled; apply the cancellation/reversal policy explicitly.
- Define whether cancelled orders restore coupon eligibility. Proposed default: restore usage only when cancellation qualifies under policy; preserve an audit record of reversal.
- Define whether the same coupon can be applied more than once by one customer. Use the per-customer limit to express the rule; do not blindly add a unique (`coupon_id`, `customer_id`) constraint if repeat use is allowed.

## 4.10 Payments

### `payments`

Initial requirement: one payment record per completed order (1:1). Recommended fields:

- `id`
- `order_id` unique FK
- `method` (`cash`, `bkash`, `nagad`, `card`)
- `amount` NUMERIC
- `currency`
- `status` (`pending`, `paid`, `failed`, `refunded`, `partially_refunded` if needed)
- provider transaction/reference ID (unique when supplied)
- paid/failed/refunded timestamps
- safe gateway response metadata (never secrets or full card data)
- timestamps

Important payment rules:

- Never trust a frontend “payment successful” flag. Verify the gateway response or signed webhook server-side.
- Use idempotency keys/provider transaction IDs to prevent duplicate payment processing.
- A repeated webhook must not create a second payment or double-credit a provider wallet.
- Verify amount, currency, order, and payment state before marking paid.
- Keep payment status separate from order status. An order being completed does not automatically prove it is paid unless the business rule says so.
- For cash, record who collected/confirmed it and when; do not represent cash as a successful online gateway callback.
- For bKash, Nagad, and card, integrate official merchant/gateway APIs and use sandbox/test mode first.
- Never store full card PAN, CVV, PIN, wallet PIN, or OTP. Use hosted checkout/tokenization from the payment provider.
- Reconcile gateway payments with internal payment records.

**DECISION REQUIRED:** Is payment collected before service, after service, or either depending on method? Does a completed order always require a paid payment? Define cancellation/refund handling before release.

If multiple payment attempts are needed, keep `payments` as one final payment per order and add a separate `payment_attempts` table. Do not weaken the 1:1 rule just to store retry attempts.

## 4.11 Provider wallet, payouts and platform commission

These are separate balances and workflows. `service_providers.wallet_balance` is the commission balance the provider owes the platform (a refund reversal can make it a credit); it is not the provider's payout balance. Do not use that column to calculate provider earnings or payout eligibility.

### Commission ledger

`provider_wallet_transactions` is an append-only ledger for commission due, settlement and refund-reversal entries. Its database trigger maintains the cached `wallet_balance`. Each entry has a unique reference; PHP does not directly recalculate or write the cached balance.

### Provider payouts

The MVP payout workflow is manual: an administrator sends a bank transfer or mobile-money payment outside the app, then records its external receipt/reference. The app does not initiate transfers and does not store a provider's bank or mobile-money destination details.

- Only completed SSLCOMMERZ/online orders can contribute earnings; cash orders are excluded because the provider collects cash directly.
- Earnings become eligible 7 days after completion. Open or under-review disputes and pending gateway refunds make an order's earnings ineligible until cleared.
- Available earnings are calculated in integer minor units from confirmed online captures, less order commission and recorded refunds, plus commission reversals recorded for those refunds.
- Partial payouts are allowed, but active and paid payouts reserve the relevant available balance. A failed payout releases its reservation.
- A return is recorded only after it is confirmed, with a unique external reference and reason. Only the returned amount is restored to the available balance; return history is append-only.
- Payout initiation, paid/failed transitions and returns require an administrator and are recorded in an append-only audit-event table. A payout may be marked paid only while the provider remains active/approved and the earnings are still eligible.

The payout tables and audit triggers own payout history. Do not fold payout amounts into the commission wallet or allow generic model updates to rewrite financial history.

### Platform commission

`platform_commission` is an order-level database-maintained snapshot. The decided commission is 15.00% of service line prices after coupon discount, excluding visiting fees. Store the rate snapshot on each order; do not calculate it from a mutable current rate or in Vue.

## 4.12 Reviews and ratings

### `reviews`

Recommended fields:

- `id`
- `order_id` unique FK
- `customer_id`
- `provider_id`
- `rating` integer with CHECK constraint between 1 and 5
- optional comment
- moderation status if required
- timestamps

Rules:

- Only the customer who owns the order can review it.
- Only an eligible completed order can be reviewed.
- Each order can have at most one review (enforce unique `order_id`).
- Rating must be 1–5 in both Laravel validation and the database.
- Prevent review manipulation by providers/admins except through controlled moderation.
- Average rating must be recalculated when a review is inserted, updated, deleted, or moderated out.

## 4.13 Disputes

Admins can open disputes against any order for escalation. A customer can submit a dispute for their own completed order within 7 days after completion.

### `disputes`

Recommended fields:

- `id`
- `order_id`
- nullable `opened_by_admin_id` or `opened_by_customer_id` FK to users (exactly one opener)
- optional assigned admin
- category/reason
- description
- status (`open`, `under_review`, `resolved`, `rejected`)
- resolution notes
- timestamps

Rules:

- Only authorized admins can manage cases; admins may still open cases against any order.
- Customers may submit cases only for their own completed orders and only within 7 days after completion.
- Require a category and description. Accept up to 5 optional JPEG/PNG/WebP images, up to 5 MB each, and store them on a private disk.
- Only admins can view cases, evidence and event history; keep internal notes private.
- Record who opened, assigned, and resolved the dispute.
- Keep a history of important status changes.
- Disputes do not automatically change order or payment state.

## 4.14 Notifications and communications

Recommended MVP notifications:

- Customer: booking created, provider assigned, order status changed, payment confirmation, cancellation/refund update, review reminder.
- Provider: new assignment, reassignment/cancellation, job reminder, payment/wallet update, verification result.
- Admin: provider verification pending, payment exception, dispute opened, operational failure.

Use Laravel Notifications. Prefer queued email/database notifications. Do not send sensitive NID or payment information in email.

**DECISION REQUIRED:** Confirm whether email, in-app notifications, SMS, or push notifications are required in the first release. Do not assume SMS providers or costs.

---

# 5. Core transactional workflows

All critical workflows must validate the actor, check state transitions, use a transaction, and be safe when retried.

## 5.1 Place booking

1. Authenticate customer.
2. Validate that the selected address belongs to that customer and is in an active service area.
3. Validate that every selected service is active.
4. Validate date and time slot against the availability policy.
5. Determine eligible providers or confirm that the area/time can receive a booking.
6. Snapshot service name, unit price, visiting fee, and other relevant catalogue data into `order_items`.
7. Calculate subtotal on the server/database using the agreed pricing formula.
8. If a coupon is supplied, lock and validate it, calculate the discount, and create the `coupon_usage` record.
9. Create the order as `pending` (or the agreed initial state).
10. Create order items.
11. Store final amount and commission snapshot according to the agreed rules.
12. Commit the transaction.
13. Send booking notifications after commit (or dispatch an after-commit job).

Failure of any critical database step must roll back the booking and coupon usage together. Do not send a success notification before commit.

## 5.2 Assign provider

1. Confirm the actor is an admin or an authorized assignment process.
2. Lock the order row.
3. Confirm order is in a status that permits assignment.
4. Confirm provider exists, is approved, active, and not suspended.
5. Confirm provider offers every service in the order.
6. Confirm provider covers the order's service area.
7. Confirm provider is available for the scheduled date/time and capacity is not exceeded.
8. Assign provider and update status in a controlled operation.
9. Let the order-status trigger record the transition.
10. Commit and notify customer/provider after commit.

If provider assignment is automatic, define deterministic eligibility and tie-breaking. Otherwise, MVP assignment can be admin-driven. Do not silently mix manual and automatic assignment behavior.

## 5.3 Provider acceptance / start work

If provider acceptance is part of the product:

- Only the assigned provider can accept/reject.
- A rejected assignment must enter a controlled reassignable state.
- Only allowed transitions are accepted.
- Provider cannot update another provider's order.
- Start work only from an accepted/assigned state.

**DECISION REQUIRED:** Is provider acceptance required, or does admin assignment immediately confirm the job?

## 5.4 Complete order

1. Confirm actor is assigned provider or authorized admin.
2. Confirm order is in `in_progress` (or agreed completion-eligible status).
3. Lock order.
4. Record completion timestamp and status.
5. Calculate/finalize commission and provider earnings according to policy.
6. Create a unique wallet ledger event if earnings are credited at completion/payment settlement.
7. Prevent duplicate credit if completion is submitted twice.
8. Commit.
9. Notify customer and provider after commit.

Do not assume order completion and payment settlement are the same event unless the business rule explicitly says so.

## 5.5 Reassign provider

1. Lock order.
2. Confirm current status permits reassignment.
3. Record reason and old provider in audit/history.
4. Release old provider's availability reservation.
5. Validate new provider's verification, services, area, and availability.
6. Assign new provider.
7. Update status and create audit log.
8. Commit and notify affected parties.

Do not overwrite assignment history without retaining an audit record.

## 5.6 Handle cancellation

1. Validate who is requesting cancellation (customer, provider, or admin) and whether their role/status permits it.
2. Lock order.
3. Check cancellation window and fee policy.
4. Determine payment refund, provider compensation, coupon reversal, and availability release.
5. Change status through the allowed transition service.
6. Record cancellation actor, reason, timestamp, and audit log.
7. Create refund/payment adjustment and wallet ledger rows where required.
8. Commit.
9. Send notifications after commit.

**DECISION REQUIRED:** Define cancellation windows, fees, refund method, provider compensation, and whether coupon usage is restored. Never invent these rules in production code.

## 5.7 Process payment

1. Authenticate the customer or process a verified provider webhook.
2. Load and lock the order/payment state.
3. Confirm the order can be paid and amount/currency match the server-calculated amount.
4. Create a payment attempt or idempotency record.
5. Initiate gateway checkout server-side when online payment is chosen.
6. Verify callback/webhook signature and gateway transaction status server-side.
7. Update payment state exactly once.
8. Update order/payment state according to policy.
9. Create wallet/commission ledger rows only once and at the correct lifecycle event.
10. Commit and notify after commit.

Never accept a frontend redirect parameter as proof of payment. Treat webhook delivery as at-least-once; make processing idempotent.

---

# 6. Six required high-level operations / stored-procedure design

The requested six critical operations are:

1. `place_booking`
2. `assign_provider`
3. `complete_order`
4. `reassign_provider`
5. `handle_cancellation`
6. `process_payment`

They can be represented by Laravel action/service classes and, where needed, PostgreSQL stored procedures/functions. The business operation must have one clearly defined transaction owner.

## PostgreSQL transaction gotcha — critical

PostgreSQL allows transaction control (`COMMIT`/`ROLLBACK`) inside certain procedures called directly with `CALL`, but not when the `CALL` is executed inside an existing transaction block. Laravel's `DB::transaction()` creates such a transaction. Therefore, a procedure that commits internally cannot simply be called inside `DB::transaction()` and expected to work.

### Recommended approach

- Let Laravel own the transaction for application requests using `DB::transaction()`.
- Implement the six operations as Laravel action/service classes that call SQL functions/procedures as needed.
- PostgreSQL procedures/functions invoked inside a Laravel-managed transaction must **not** attempt their own `COMMIT` or `ROLLBACK`.
- Throw an exception on failure so Laravel rolls back the entire operation.
- If an academic requirement explicitly demands transaction-controlling procedures, they must be designed and invoked as top-level `CALL` operations without an enclosing Laravel transaction. Document this alternative and test it separately; do not combine the two transaction owners.

This distinction is mandatory to prevent transaction-control errors and partial financial updates.

---

# 7. PostgreSQL triggers and derived fields

The five requested trigger-maintained fields are:

| Field                 | Table               | Suggested source of truth                            |
| --------------------- | ------------------- | ---------------------------------------------------- |
| `avg_rating`          | `service_providers` | Eligible rows in `reviews`                           |
| `wallet_balance`      | `service_providers` | Sum of provider wallet ledger entries                |
| `subtotal`            | `orders`            | Snapshotted `order_items`                            |
| `total_amount`        | `orders`            | Subtotal, discount, and approved extra charges       |
| `platform_commission` | `orders`            | Commission rate snapshot and agreed commission basis |

## 7.1 Required trigger behaviors

### Provider average rating

- Recalculate from eligible reviews when a review is inserted, updated, deleted, or moderation status changes.
- Use a numeric type and define rounding/display precision.
- Handle the no-review case as 0 or NULL consistently (recommended stored value: 0).
- Do not update ratings from unverified or duplicate reviews.

### Provider wallet balance

- Use `provider_wallet_transactions` as the ledger.
- Recalculate or atomically update balance after a ledger entry.
- Enforce a unique idempotency/reference key for each earning, payout, refund, or adjustment.
- Never credit the wallet solely because the same order row was updated again.

### Order subtotal

- Recalculate when order items are inserted, updated, or deleted.
- Only permit line-item changes while the order is in an allowed draft/pending state, unless a controlled audited correction is performed.
- Use price snapshots, not current service catalogue prices.

### Order total amount

- Recalculate when subtotal, discount, or permitted charges change.
- Ensure discount cannot exceed its eligible base.
- Enforce non-negative financial values.
- Prevent accidental recursive trigger loops. Prefer a deliberate trigger function that calculates and updates dependent fields in a controlled way.

### Platform commission

- Calculate from a stored commission-rate snapshot and the approved commission basis.
- Define when commission becomes final (for example completion/payment settlement).
- Make the calculation deterministic and idempotent.
- Do not use a mutable global rate to rewrite old orders.

### Order status log

- On every real status transition, insert a log row automatically.
- Use `IS DISTINCT FROM` to detect actual changes.
- Record old and new status, timestamp, and actor when possible.
- Also record initial order creation if required by audit policy.

## 7.2 Trigger design gotchas

- Triggers must be created by versioned migrations or repeatable SQL scripts.
- Include `DROP TRIGGER IF EXISTS` / `CREATE OR REPLACE FUNCTION` patterns in migrations where appropriate; ensure rollback drops the relevant trigger and function safely.
- Test INSERT, UPDATE, DELETE, rollback, and concurrent modifications.
- Avoid recursive triggers and hidden multi-table side effects that developers cannot trace.
- Avoid performing network calls, sending email, or calling payment gateways from database triggers.
- Do not use triggers as a replacement for application authorization.
- Ensure trigger logic works on bulk updates and handles NULL values correctly.
- A trigger-maintained cache must have a documented authoritative source of truth.

---

# 8. Database model checklist

The following is the minimum logical schema. Exact columns can evolve, but the relationships and integrity rules must be retained.

| Table                                                 | Purpose                                   | Key constraints                                                           |
| ----------------------------------------------------- | ----------------------------------------- | ------------------------------------------------------------------------- |
| `users`                                               | All roles                                 | unique email; allowed role values                                         |
| `service_areas`                                       | Service zones                             | unique code/slug if used; active flag                                     |
| `customer_addresses`                                  | Customer saved addresses                  | FK customer + service area; owner authorization; one default per customer |
| `service_providers`                                   | One provider profile per provider user    | unique user_id; valid verification status                                 |
| `categories`                                          | Service grouping                          | unique slug; active flag                                                  |
| `services`                                            | Bookable catalogue                        | category FK; non-negative price/fee; positive duration                    |
| `provider_services`                                   | Provider-to-service pivot                 | composite unique/PK                                                       |
| `provider_areas`                                      | Provider-to-area pivot                    | composite unique/PK                                                       |
| `time_slots`                                          | Time-slot definitions                     | valid start/end; active flag                                              |
| `provider_availabilities` (recommended)               | Date-aware provider availability/capacity | provider/date/slot uniqueness or capacity rule                            |
| `orders`                                              | Booking aggregate                         | order number unique; FKs; status check; non-negative totals               |
| `order_items`                                         | Service lines and price snapshots         | order/service FKs; positive quantity; non-negative snapshots              |
| `order_status_logs`                                   | Audit history                             | append-oriented; order FK                                                 |
| `coupons`                                             | Coupon definitions                        | unique normalized code; validity and value checks                         |
| `coupon_usage`                                        | Redemption history                        | order unique; coupon/customer FKs; snapshots                              |
| `payments`                                            | Payment record per order                  | unique order_id for 1:1; amount/currency/status checks                    |
| `payment_attempts` (recommended)                      | Gateway attempts/retries                  | idempotency key unique; gateway reference unique when present             |
| `reviews`                                             | One review per order                      | unique order_id; rating CHECK 1–5                                         |
| `disputes`                                            | Admin escalation                          | order/admin FKs; valid status                                             |
| `provider_wallet_transactions` (strongly recommended) | Wallet ledger                             | unique idempotency reference; numeric amount                              |
| `notifications`                                       | Laravel database notifications if enabled | Laravel-compatible schema                                                 |

## 8.1 Foreign key and deletion rules

- Do not cascade-delete orders, payments, reviews, wallet transactions, coupon redemptions, or status logs when a user/service is deleted.
- Prefer deactivate/soft-delete for catalogue items and accounts with history.
- Use `RESTRICT`/`NO ACTION` for financial/history relationships unless a specific retention rule says otherwise.
- Use `SET NULL` only where historical display remains possible via snapshots and the relationship is genuinely optional.
- Decide how account deletion/anonymization works while preserving lawful financial/audit records.

## 8.2 Indexes

At minimum, consider indexes for:

- `users.email` (unique)
- `users.role`
- `customer_addresses.customer_id`
- `customer_addresses.service_area_id`
- provider profile `user_id` (unique)
- pivot foreign keys in both directions
- `services.category_id`, active catalogue filters
- `orders.order_number` (unique)
- `orders.customer_id`, `orders.provider_id`, `orders.status`, `orders.scheduled_date`, `orders.time_slot_id`
- `order_items.order_id`
- `order_status_logs.order_id, created_at`
- `coupons.code` (unique)
- `coupon_usage.coupon_id`, `coupon_usage.customer_id`, `coupon_usage.order_id` (unique)
- `payments.order_id` (unique), gateway reference (unique when non-null)
- `reviews.order_id` (unique), `reviews.provider_id`
- `disputes.order_id`, `disputes.status`
- wallet transactions `provider_id, created_at`, idempotency key (unique)

Measure actual query plans before adding excessive indexes. Indexes improve reads but add write/storage cost.

---

# 9. User interface and page requirements

Use the existing Vue starter kit layout conventions. The exact URL paths can be selected during implementation; keep route names consistent and role-protected.

## 9.1 Public pages

- Home / landing page
- Category listing
- Service listing and detail
- Search/filter services
- Login / registration / password reset / email verification
- Terms, privacy, cancellation policy, contact/help pages as product content becomes available

## 9.2 Customer dashboard

- Dashboard overview
- Profile and account settings
- Saved addresses (add/edit/delete/set default)
- Browse categories/services
- Service detail and service selection/cart
- Booking checkout: address, date, time slot, coupon, price breakdown
- Booking confirmation
- My orders: upcoming, in progress, completed, cancelled
- Order detail and status timeline
- Payment details/receipt
- Leave review for eligible completed order
- Notifications
- Submit a dispute for an owned completed order within the 7-day window

## 9.3 Provider dashboard

- Provider onboarding/profile
- NID/verification submission (secure/private upload if documents are required)
- Verification status and admin feedback
- Select offered services
- Select covered service areas
- Availability/calendar management
- Assigned jobs and job details
- Accept/reject assignment if this rule is chosen
- Start/complete job according to status rules
- Job history
- Ratings and reviews summary
- Wallet balance and transaction ledger
- Payout/withdrawal request if included
- Notifications

## 9.4 Admin dashboard

- Overview/metrics (users, pending providers, orders by status, revenue/commission, disputes)
- User management and role control
- Provider verification queue
- Suspend/activate provider/user
- Manage service areas
- Manage categories and services
- Manage provider-service and provider-area eligibility
- Orders list, filters, order detail, assignment/reassignment
- Coupon management and usage reports
- Payments/refunds/reconciliation views
- Reviews moderation if required
- Open/manage disputes
- View order status audit history
- Admin activity audit log for sensitive actions
- Configuration of commission policy and other approved settings

### UI/UX requirements

- Responsive desktop, tablet, and mobile layouts.
- Consistent navigation and role-specific menus.
- Clear loading, empty, validation-error, success, and failure states.
- Confirm destructive actions such as cancellation, deletion/deactivation, reassignment, and refund.
- Show price breakdown clearly: line items, visiting fees, subtotal, coupon discount, total, commission only where relevant.
- Never show internal NID or sensitive payment metadata in a normal page.
- Use accessible labels, keyboard focus, semantic controls, and sufficient contrast.
- Do not rely on color alone for status information.
- Use server-provided data for financial amounts and status; Vue state is not authoritative.

---

# 10. Validation and business-rule checklist

Validate in Laravel and enforce critical invariants again in PostgreSQL.

## User and role validation

- Email format and uniqueness.
- Password rules and secure hashing.
- Phone format and uniqueness policy.
- Public registration always creates customer role.
- Only authorized admin actions can promote/demote roles or approve providers.

## Address/service area validation

- Address belongs to current customer.
- Service area is active.
- Selected service area is serviceable.
- Coordinates, if stored, are valid and not blindly trusted.

## Catalogue validation

- Active category and service.
- Non-negative price and visiting fee.
- Positive estimated duration.
- Provider-service mappings are valid and unique.

## Booking validation

- Customer owns address.
- Schedule is not in the past (according to business timezone).
- Slot is active and available.
- Every service is bookable and serviceable.
- Assigned provider, if any, is eligible for every item and available.
- Quantity is positive and within configured limits.
- Price snapshots are taken server-side.
- Duplicate submissions do not create duplicate orders; use idempotency or safe request handling where appropriate.

## Coupon validation

- Normalized code, active flag, start/end time.
- Minimum spend.
- Discount type/value valid.
- Maximum discount cap.
- Global and customer usage limits.
- Coupon usage is consumed atomically with order creation.
- Coupon discount snapshot persists on order.

## Payment validation

- Amount and currency match order server-side.
- Gateway signature is valid.
- Provider transaction reference is not reused.
- Webhook processing is idempotent.
- Payment transitions are valid.
- Refund never exceeds refundable amount.

## Reviews and disputes

- Review only by the customer who owns the eligible completed order.
- One review per order; rating 1–5.
- Dispute access restricted to admins in initial scope.
- Internal resolution notes remain private.

---

# 11. Security, privacy, and data protection

## 11.1 Secrets

- `.env` and all real environment files must be ignored by Git.
- `.env.example` contains placeholders only.
- Never include provider API keys, PostgreSQL password, mail credentials, gateway secrets, or signing secrets in source code.
- Use separate development/test/production credentials.
- Rotate exposed keys immediately.
- Restrict production database privileges; application account should not be a PostgreSQL superuser.

## 11.2 NID and sensitive personal data

- Treat NID as highly sensitive personal data.
- Store only what is genuinely necessary.
- Encrypt sensitive values at rest using an application-managed key and/or an appropriate dedicated secret-management system.
- Restrict viewing to specifically authorized admins.
- Do not expose raw NID in Inertia shared props, logs, exception traces, exports, analytics, or OpenCode context.
- Consider storing a one-way searchable fingerprint only if a legitimate duplicate-detection requirement exists; never use a plain hash of predictable personal identifiers without a keyed HMAC design.
- Store verification documents on a private disk, not a public web directory. Use controlled, expiring access URLs.
- Define retention/deletion policy and obtain local legal advice before production.

## 11.3 Authorization

- Apply server-side middleware/policies to every route/action.
- Customer can only access their own addresses, orders, payments, and reviews.
- Provider can only access their own profile, availability, assigned orders, and wallet.
- Provider cannot approve themselves or edit admin-controlled verification status.
- Admin-only operations must be checked on the backend even if the UI hides them.
- Add tests for horizontal privilege escalation (changing another user's ID in a URL/request).

## 11.4 Application security

- CSRF protection for session-based web requests.
- Rate limits on login, coupon attempts, booking, OTP/email workflows, and sensitive actions.
- Validate uploaded file types, size, storage path, and authorization; consider malware scanning.
- Escape/sanitize user-generated content where rendered.
- Avoid mass assignment of protected fields.
- Use secure session cookies and HTTPS in production.
- Keep Laravel debug mode off in production.
- Restrict CORS only if API access is later introduced; do not open it broadly by default.

## 11.5 Payment security

- Never store card PAN/CVV or wallet PIN/OTP.
- Use official provider APIs and hosted checkout/tokenization.
- Verify signed webhooks and keep webhook secrets private.
- Use idempotency and reconciliation.
- Keep test and production gateway credentials separate.
- Confirm merchant onboarding, settlement, refund, and local regulatory requirements before enabling real payments.

---

# 12. Reliability, concurrency, and common gotchas

These are easy to miss and can produce serious production bugs.

1. **Double booking:** Two customers can book the same provider/slot at almost the same time. Use database locks and constraints, not only a Vue availability check.
2. **Concurrent coupon use:** Lock the coupon while validating/consuming limited usage.
3. **Duplicate payment webhooks:** Process each provider reference/idempotency key exactly once.
4. **Duplicate wallet credits:** Use unique ledger references and create wallet entries only at the chosen settlement event.
5. **Stale catalogue prices:** Snapshot price and fee into order items at booking.
6. **Mutable addresses:** Snapshot address details on the order or otherwise preserve historical booking location.
7. **One provider for many services:** Confirm the same assigned provider offers all line items. If the product later splits one order across providers, the schema and workflow must be redesigned.
8. **Provider availability:** `time_slots` by itself does not model date-specific availability or overlap capacity.
9. **Trigger recursion:** A trigger that updates a table that fires the same trigger again can loop. Design trigger functions and trigger scopes carefully.
10. **Multiple transaction owners:** Do not let Laravel and a PostgreSQL procedure both try to commit/rollback the same operation.
11. **Trigger actor identity:** PostgreSQL triggers do not automatically know the logged-in Laravel user; explicitly propagate actor identity safely.
12. **Money precision:** Do not use PHP float/JavaScript number for authoritative monetary calculations. Use decimal strings/decimal libraries or integer minor units consistently, and PostgreSQL NUMERIC.
13. **Rounding:** Define rounding point and currency precision once. Different rounding on frontend/backend/database can create mismatches.
14. **Coupon on visiting fee:** Explicitly decide whether discounts apply to service prices, visiting fees, or both.
15. **Commission basis:** Define before implementing provider earnings. Do not calculate commission from a mutable current rate for old orders.
16. **Cash vs online:** Cash collection and online gateway settlement have different evidence and lifecycle rules.
17. **Order completion vs payment:** They are separate state dimensions unless policy explicitly links them.
18. **Cancellation/refund:** Cancellation can affect payment, provider wallet, coupon usage, availability, and status logs. Handle all in one controlled workflow.
19. **Delete vs deactivate:** Do not delete historical financial or booking records via cascading foreign keys.
20. **Timezone and daylight changes:** Store timezone-aware timestamps and display in service location timezone.
21. **NID exposure:** Do not include sensitive provider fields in generic model serialization or shared Inertia props.
22. **Role escalation:** Never trust a submitted role field.
23. **Stale model data:** After trigger-driven updates, refresh/reload affected Eloquent models before returning values to the UI.
24. **Bulk updates:** Eloquent model events and PostgreSQL triggers may behave differently for mass updates. Test both paths.
25. **After-commit notifications:** Do not send emails or notifications before database commit; use after-commit jobs/events.
26. **Queue dependency:** If notifications/jobs use queues, configure worker and retry policies. Do not silently assume a worker is running.
27. **File upload security:** Private NID files must not be placed under a public asset folder.
28. **PostgreSQL search/ILIKE:** Use PostgreSQL-compatible query syntax, indexes, and migrations.
29. **Migration portability:** MySQL-specific `enum`, `unsigned`, `after()`, raw SQL, and trigger syntax may not work in PostgreSQL.
30. **Seeders:** Seed only fake development data. Never seed real NIDs, real credentials, or production-like secrets.
31. **Destructive Artisan commands:** `migrate:fresh`, `migrate:reset`, `db:wipe`, `DROP`, and `TRUNCATE` require explicit approval and a verified backup.
32. **AI coding tools:** Review all generated changes. Never give OpenCode unrestricted shell access or access to real `.env`/production data.
33. **XAMPP PHP mismatch:** Composer, Artisan, and Apache may use different PHP executables/configuration. Verify the actual CLI PHP.
34. **PostgreSQL driver mismatch:** `pdo_pgsql` DLL must match the exact XAMPP PHP build; a mismatched DLL can stop PHP/Apache from starting.
35. **Production hosting:** XAMPP is a development environment, not the production deployment architecture. Production should use a supported PHP runtime/web server, PostgreSQL hosting, TLS, backups, queues, and monitoring.

---

# 13. Testing and quality requirements

## 13.1 Test layers

### Unit tests

- Coupon discount calculations.
- Commission calculations.
- Order total calculations.
- State-transition rules.
- Provider eligibility calculations.
- Currency/rounding helpers.

### Feature tests

- Customer registration and role assignment.
- Provider profile onboarding and admin verification.
- Customer cannot read another customer's address/order/payment.
- Provider cannot modify another provider's profile/job/wallet.
- Admin-only actions reject non-admin users.
- Booking with valid/invalid coupon.
- Booking with one or multiple order items.
- Provider assignment and reassignment.
- Cancellation eligibility and refund rules.
- Payment callback/webhook validation.
- Review ownership and one-review-per-order constraint.
- Dispute access control.

### Database/integration tests

- PostgreSQL migrations run from an empty database.
- All foreign keys and unique constraints work.
- Triggers update all five derived fields correctly.
- Order status log records every real transition once.
- Rollback leaves no partial order/coupon/wallet/payment updates.
- Concurrency tests cover slot capacity, coupon limits, and duplicate webhooks.
- Trigger tests include insert/update/delete and transaction rollback.

### Frontend tests / checks

- `npm run build` succeeds.
- TypeScript checks succeed using the project's configured script.
- Forms show validation messages and loading states.
- Disabled/inactive services cannot be booked.
- Customer/provider/admin navigation is role-appropriate.
- Mobile and desktop layouts are usable.

## 13.2 Definition of done for each feature

A feature is not done until:

1. Backend route/controller/action exists.
2. Request validation exists.
3. Authorization is enforced server-side.
4. Database schema/constraints are correct.
5. Frontend page/component is connected through Inertia.
6. Loading, success, empty, and error states are handled.
7. Tests cover success and important failure/unauthorized cases.
8. `php artisan test` passes (or known failures are documented).
9. `npm run build` passes.
10. No secret/personal data is leaked.
11. Changed files and behavior are documented.

---

# 14. Development phases and delivery order

Build incrementally. Do not generate the entire system in one giant change.

## Phase 0 — Repository/environment inspection

- Inspect actual Laravel, PHP, Inertia, Vue, TypeScript, Vite, and PostgreSQL versions.
- Confirm CLI PHP is XAMPP PHP and PostgreSQL extensions work.
- Confirm `.env` is ignored and secrets are not exposed.
- Confirm the official Vue starter kit structure.
- Initialize Git and make a safe baseline commit.
- Create/verify `AGENTS.md` and OpenCode permission policy.

**Exit criteria:** Clean baseline build; database connection works; tests can run.

## Phase 1 — Authentication and roles

- Keep the starter kit's authentication and customize carefully.
- Add role field with PostgreSQL-compatible constraint.
- Default public registration to customer.
- Create controlled admin creation process.
- Add role middleware/policies and tests.

**Exit criteria:** Customer/provider/admin access is enforced on the server.

## Phase 2 — Core master data

- Service areas.
- Customer addresses.
- Provider profile and verification.
- Categories and services.
- Provider-service and provider-area pivots.
- Time slots and date-aware availability.
- Seed fake development data.

**Exit criteria:** Admin can manage catalogue/areas; customer and provider relationships work.

## Phase 3 — Customer catalogue and booking

- Public/customer catalogue pages.
- Service selection/cart.
- Address selection.
- Date/time selection and availability validation.
- Orders and order items with price snapshots.
- Order status state machine and automatic logs.

**Exit criteria:** Customer can create a valid booking; invalid/unavailable bookings are rejected atomically.

## Phase 4 — Provider workflows

- Provider dashboard.
- Provider verification and admin approval.
- Service/area management.
- Assignment, acceptance decision, start work, completion.
- Reassignment.
- Provider availability/capacity.

**Exit criteria:** Only eligible providers receive/complete the correct jobs; audit history is complete.

## Phase 5 — Coupon system

- Coupon admin CRUD.
- Customer checkout code entry.
- Fixed/percentage rules, minimum spend, maximum cap, expiry, global/per-customer usage limits.
- Atomic usage and discount snapshots.
- Cancellation reversal policy.

**Exit criteria:** Coupon concurrency tests pass; discount cannot be manipulated from frontend.

## Phase 6 — Payments, wallet, commission

- Payment record/attempts.
- Cash flow.
- bKash/Nagad/card sandbox integrations (official gateway documentation only).
- Signed webhooks, idempotency, payment reconciliation.
- Wallet ledger and balance trigger/cache.
- Commission basis/rate snapshots and provider earnings.
- Refund/cancellation financial adjustments.

**Exit criteria:** No duplicate payment/wallet credit; all monetary values reconcile.

## Phase 7 — Reviews and disputes

- Review eligibility and one-review rule.
- Rating trigger.
- Admin disputes and resolution history.
- Notifications.

**Exit criteria:** Reviews/disputes are correctly permissioned and auditable.

## Phase 8 — Admin dashboards and reporting

- Dashboard metrics.
- Filters/search/pagination.
- User/provider/order/coupon/payment/dispute management.
- Export permissions and audit logs.

**Exit criteria:** Admin actions are secured, logged, and data is accurate.

## Phase 9 — Hardening and production readiness

- Full automated test suite.
- Concurrency and security testing.
- Backups/restore test.
- Queue/scheduler deployment.
- HTTPS, secure cookies, secret rotation, production configuration.
- Monitoring/logging/alerts.
- Performance profiling and indexes.
- Accessibility and mobile QA.

**Exit criteria:** Production checklist signed off; no known critical defects.

---

# 15. Open decisions that must be confirmed

These are not implementation details to guess. They affect pricing, data model, payments, or customer/provider expectations.

| Decision                      | Proposed starting point                                                                               | Why it matters                                           |
| ----------------------------- | ----------------------------------------------------------------------------------------------------- | -------------------------------------------------------- |
| Country/currency              | Bangladesh / BDT (assumption)                                                                         | Formatting, payment, tax, legal and rounding rules       |
| Language                      | English is the default; Bengali is available, and the choice is remembered in the browser and account | UI, emails and validation are localized consistently     |
| Visiting fee                  | Snapshot per service line; charged once per line                                                      | Changes subtotal and discount base                       |
| Coupon eligibility            | Apply to service subtotal; decide visiting fee inclusion                                              | Affects checkout and accounting                          |
| Commission basis              | Configurable rate snapshot on eligible post-discount service revenue; decide visiting fee exclusion   | Determines provider earnings and platform revenue        |
| Payment timing                | Decide before service vs after completion vs method-dependent                                         | Order/payment state transitions                          |
| Provider assignment           | Admin-driven MVP or automatic matching                                                                | Admin pages, availability algorithm, response timeout    |
| Provider acceptance           | Required or not                                                                                       | Additional statuses and provider UX                      |
| Multi-service booking         | One provider must provide all services (current model)                                                | If not, order must support multiple providers/sub-orders |
| Provider capacity             | One job per provider per slot initially (proposal)                                                    | Scheduling constraints                                   |
| Cancellation policy           | Define allowed time window, fee, refund and provider compensation                                     | Financial correctness                                    |
| Coupon use after cancellation | Restore only under explicit qualifying policy                                                         | Abuse prevention and customer fairness                   |
| Taxes/extra charges           | Excluded from MVP until defined                                                                       | Total calculation and receipts                           |
| NID verification              | Define required fields/documents, authorized viewers, retention                                       | Privacy and local compliance                             |
| Review eligibility            | Completed order only; one review/order                                                                | Trust and rating integrity                               |
| Admin dispute scope           | Admin opens and manages disputes initially                                                            | Whether customers/providers can initiate cases           |
| Notifications                 | Email + in-app recommended MVP                                                                        | Requires mail provider/queue configuration               |
| Payments                      | Sandbox first; production merchant accounts later                                                     | Gateway credentials, webhooks, settlement/refunds        |

Record approved decisions in a `DECISIONS.md` file with date, owner, and reasoning. Update this specification when a decision changes.

---

# 16. OpenCode instructions and safe AI workflow

OpenCode is a coding assistant, not an autonomous production operator.

## 16.1 Required project files

- `AGENTS.md` — coding rules and project context.
- `opencode.jsonc` — project-level OpenCode configuration, if used.
- This file — complete product/technical source of truth.
- `DECISIONS.md` — decisions made for items marked DECISION REQUIRED.

## 16.2 How OpenCode should work

1. Start from the Laravel project root.
2. Read `AGENTS.md` and this specification.
3. Inspect the existing code and package versions before proposing changes.
4. In Plan mode, inspect and propose a small implementation plan before modifying files.
5. Work on one feature at a time.
6. Name exact files to create/change and explain the reason.
7. Do not assume an Artisan/npm command succeeded; inspect output.
8. Do not read, print, or edit actual `.env` files. Use `.env.example` only.
9. Do not access production systems or production data.
10. Do not run destructive migrations, database wipes, DROP, TRUNCATE, or data deletion without explicit approval and a verified backup.
11. Ask before shell commands that modify data, install packages, migrate databases, change credentials, or access paths outside the project.
12. Review `git diff` after each implementation batch.
13. Run targeted tests, then full tests/build when appropriate.
14. Report what changed, what passed, what failed, and what remains.

## 16.3 Good first OpenCode prompt

```text
Read AGENTS.md and HOME_SERVICE_MARKETPLACE_PROJECT_SPEC.md.
Inspect this Laravel project without modifying any files.
Report the installed PHP, Laravel, Inertia, Vue, TypeScript, Vite, and PostgreSQL setup.
Compare the current project with the specification and produce a gap analysis.
Do not read or reveal .env secrets. Do not run migrations or destructive commands.
Do not modify files until I approve the plan.
Explain the findings in beginner-friendly language.
```

---

# 17. Production and operations checklist

Before launch:

- [ ] Use a production-supported PHP runtime, not a local XAMPP bundle as the public production architecture.
- [ ] PostgreSQL production database is backed up and restore-tested.
- [ ] Production DB user is not a superuser and has only necessary privileges.
- [ ] HTTPS is enforced.
- [ ] `APP_DEBUG=false` and production secrets are managed safely.
- [ ] Production `.env` and keys are not in Git or public web roots.
- [ ] Session cookies are secure/HTTP-only and appropriate SameSite settings are configured.
- [ ] Queue workers and scheduler are configured if jobs/notifications require them.
- [ ] Notifications are dispatched after database commit.
- [ ] Storage files are private where required and backups include important files.
- [ ] Payment gateway production webhooks are signature-verified and idempotent.
- [ ] Payment and wallet reconciliation process exists.
- [ ] NID and other sensitive data access is restricted and audited.
- [ ] Admin accounts use strong authentication; MFA is strongly recommended.
- [ ] Rate limiting and abuse controls are configured.
- [ ] Error reporting does not leak secrets or personal data.
- [ ] Logs have retention/rotation and do not include passwords, tokens, NID, or full payment data.
- [ ] All database migrations have been tested from an empty database and against an upgrade path.
- [ ] Rollback and backup restoration procedures are documented.
- [ ] Search, pagination, indexes, and performance have been checked with realistic data.
- [ ] Accessibility and mobile behavior have been checked.
- [ ] Local legal, privacy, payment-provider, tax, and consumer-protection obligations have been reviewed by qualified people before launch.

---

# 18. Final acceptance criteria

The MVP is acceptable only when all of the following are true:

1. All users use the shared `users` table and the three roles are enforced server-side.
2. Public registration cannot create an admin or self-approve a provider.
3. Customers can manage multiple addresses linked to active service areas.
4. Providers have one profile and cannot receive jobs until approved.
5. Categories contain services with validated prices, visiting fees, and durations.
6. Provider-service and provider-area many-to-many relationships work.
7. Customers can create orders for one or more services, with valid address/date/time.
8. Orders support a nullable provider until assignment.
9. Order items preserve booking-time price snapshots.
10. Coupon validation and usage limits are enforced server-side and safely under concurrency.
11. Order subtotal and final total are consistent and non-negative.
12. Every real order status transition is recorded in `order_status_logs`.
13. Provider assignment/reassignment checks role, verification, service coverage, and availability.
14. Completed orders have the required payment record according to the payment policy.
15. Payment callbacks/webhooks are verified and idempotent.
16. Each eligible order can have at most one 1–5 rating review.
17. Admins can open and manage disputes against orders.
18. Provider wallet and platform commission values reconcile with an auditable ledger/rule.
19. The five requested cached fields (`avg_rating`, `wallet_balance`, `subtotal`, `total_amount`, `platform_commission`) are maintained correctly and tested.
20. Six critical workflows are implemented with one clear transaction owner and rollback on failure.
21. PostgreSQL migrations, triggers, and functions build a database from scratch reproducibly.
22. Feature, authorization, and concurrency tests pass.
23. Vue/TypeScript production build succeeds.
24. No secrets or sensitive personal/payment data are exposed.
25. The application has useful customer, provider, and admin experiences on desktop and mobile.

---

# 19. Official technical references

Use current official documentation when implementing version-sensitive details:

- Laravel 13 documentation: https://laravel.com/docs/13.x
- Laravel 13 release notes and PHP compatibility: https://laravel.com/docs/13.x/releases
- Laravel starter kits: https://laravel.com/starter-kits
- Laravel Vue starter kit: https://laravel.com/docs/13.x/starter-kits
- Inertia documentation: https://inertiajs.com/
- Vue 3 documentation: https://vuejs.org/guide/introduction.html
- TypeScript documentation: https://www.typescriptlang.org/docs/
- PostgreSQL documentation: https://www.postgresql.org/docs/current/
- PostgreSQL procedures: https://www.postgresql.org/docs/current/sql-createprocedure.html
- PostgreSQL transaction management in PL/pgSQL: https://www.postgresql.org/docs/current/plpgsql-transactions.html
- XAMPP: https://www.apachefriends.org/
- PHP for Windows: https://windows.php.net/download/
- Composer: https://getcomposer.org/
- Node.js: https://nodejs.org/
- OpenCode: https://opencode.ai/docs/

**End of specification.**
