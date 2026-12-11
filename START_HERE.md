# Home Service Marketplace — starter overlay

A workable first slice of `docs/HOME_SERVICE_MARKETPLACE_PROJECT_SPEC.md`, built to be extended one increment at a time.
**Setup:** `docs/SETUP_WINDOWS.md`. **Rules for AI agents:** `AGENTS.md`. **Open business rules:** `DECISIONS.md`.

## What works in this slice

| Area             | Included                                                                                                                                                                               |
| ---------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Accounts & roles | customer / provider / admin, server-side role gate, public sign-up always = customer, `marketplace:create-admin` command, public "apply as provider" (pending until an admin approves) |
| Master data      | service areas, categories, services, time slots (seeded), admin screens for areas/categories/services                                                                                  |
| Customer         | browse & search services, saved addresses (default + soft delete), checkout with **live server-side price quote**, coupons, availability check, order list/detail/timeline, cancel     |
| Booking engine   | price & address snapshots, idempotent submit, per-area/date/slot advisory lock, coupon row locking, DB-calculated totals and commission                                                |
| Providers        | profile (encrypted NID, services, areas), verification status, job list, accept / decline / start / complete                                                                           |
| Admin            | overview, provider verification queue, order list, assign / reassign / cancel with eligibility-filtered provider list                                                                  |
| Database         | CHECK constraints, partial unique indexes (one default address, one live job per provider per slot), triggers for totals, append-only status log, frozen order items                   |
| Tests            | Money & state-graph unit tests; feature tests for roles, booking, coupons, workflow, reassignment, DB guards, provider verification                                                    |

## Not built yet (next increments)

Payments & refunds · provider wallet / commission ledger / withdrawals · reviews & ratings · disputes · notifications ·
time-slot and coupon admin screens · provider availability calendar · admin user management · maps/geo · reports ·
concurrency and browser tests.

## Honest status

Written without being able to run PHP/Composer/npm. Reviewed by hand; Vue/TS syntax-checked. **Never executed.**
Follow the setup guide, run `php artisan test` and `npm run build`, and fix what the first run reveals.
