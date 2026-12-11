# Decisions log

Business rules the product owner must confirm. Each row shows the **development default currently in the code**.
When a rule is decided, change the code/config, add tests, and move the row to "Decided" with the date and who decided it.
(Defaults are taken from section 15 of `docs/HOME_SERVICE_MARKETPLACE_PROJECT_SPEC.md`.)

## Open (default in use)

| #   | Topic                   | Default in code                                                                                       | Where                                                                | Notes                                                                   |
| --- | ----------------------- | ----------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------- | ----------------------------------------------------------------------- |
| 1   | Roles                   | Single `users.role`: customer, provider, admin. Public registration = customer.                       | `users.role`, `HasMarketplaceRole`                                   | A person who is both customer and provider needs two accounts for now.  |
| 2   | Provider onboarding     | Public "apply" page creates a `provider` user with status **pending**; role/status fixed server-side. | `Provider\ApplicationController`                                     | Pending providers can only edit their profile.                          |
| 3   | Provider acceptance     | Required: admin assigns, provider accepts or declines.                                                | `marketplace.provider_acceptance_required`                           | `false` = assignment auto-accepts.                                      |
| 4   | Commission rate / basis | 15.00%, snapshotted per order, on `(sum of qty × unit price) − discount`, **visiting fees excluded**. | `marketplace.commission_rate`, trigger `hs_recalculate_order_totals` | Commission is computed but not yet credited anywhere.                   |
| 5   | Visiting fee            | One fee per service line (not per unit).                                                              | `PricingService`, generated column `order_items.line_subtotal`       |                                                                         |
| 6   | Coupon base             | Services only; visiting fee not discounted.                                                           | `marketplace.coupon_applies_to_visiting_fee`                         |                                                                         |
| 7   | Coupon on cancellation  | Restored if work had not started; kept if the job was in progress.                                    | `OrderWorkflow::cancelOrder`                                         |                                                                         |
| 8   | Customer cancellation   | Allowed while pending, assigned or accepted. No fee, no refund logic yet.                             | `marketplace.cancellation.*`                                         | Fees/refunds arrive with payments.                                      |
| 9   | Provider cancellation   | Not allowed. A provider may **decline** before accepting; after accepting they must ask an admin.     | `OrderWorkflow::rejectAssignment`                                    |                                                                         |
| 10  | Provider capacity       | One live job per provider per date + time slot (database partial unique index).                       | `orders_provider_slot_active_unique`                                 | Replace with duration/overlap rules if slots get complex.               |
| 11  | Booking capacity        | Booking needs more free eligible providers than orders already waiting in the same area/date/slot.    | `ProviderEligibility::slotHasCapacity`                               | Approximation; ignores that waiting orders may need different services. |
| 12  | Booking window          | Today up to 30 days ahead; same-day slots that already started are rejected.                          | `marketplace.booking.*`                                              | Timezone: `Asia/Dhaka`.                                                 |
| 13  | Payments                | **Not collected.** Checkout says so.                                                                  | n/a                                                                  | Payment timing (prepay / on completion) undecided.                      |
| 14  | NID                     | 10, 13 or 17 digits; stored encrypted; only last 4 digits shown. Cannot change after approval.        | `Provider\ProfileController`                                         | No full-NID reveal yet (needs an audited, permissioned action).         |
| 15  | Email verification      | Not required (`false`).                                                                               | `marketplace.require_verified_email`                                 |                                                                         |
| 16  | Currency                | BDT, 2 decimals, integer minor units in PHP.                                                          | `marketplace.currency`, `Support\Money`                              |                                                                         |
| 17  | Service-area model      | Named areas (no map/geo). Customers pick an area on their address.                                    | `service_areas`                                                      |                                                                         |
| 18  | Start of work           | A provider can start any time after accepting (not blocked before the scheduled date).                | `OrderWorkflow::startWork`                                           |                                                                         |
| 19  | Reassignment            | Admin only; reason required; old assignment kept in `order_assignments`.                              | `OrderWorkflow::reassignProvider`                                    |                                                                         |

## Decided

_(none yet)_
