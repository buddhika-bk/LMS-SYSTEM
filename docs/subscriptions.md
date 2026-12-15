# Subscriptions and bank-transfer payments

## Plans

| Plan | Grades | Monthly | Annual |
|---|---|---|---|
| Junior | 6–8 | Rs. 799 | Rs. 7,998 |
| Senior | 9–11 | Rs. 999 | Rs. 9,998 |

- **Free trial:** every student gets 14 days free from sign-up.
- **Choosing the plan:** the plan follows the student's grade (the lowest-grade class they are in). A student who moves from Grade 8 to Grade 9 renews on the Senior plan.
- **Where prices live:** `apps/api/app/Domain/Subscriptions.php`. The home page pricing section (`apps/web/src/landing.tsx`) shows the same numbers, so change both together.

## How a family pays

1. **Open the Subscription tab.** Students and parents go to My profile → Subscription (`/profile?tab=subscription`). It shows:
   - the plan;
   - the status (Free trial, Active, Ending soon in the last 7 days, or Expired);
   - the expiry date and days left;
   - the payment history.

   A parent sees one card per linked child.
2. **Renew.** "Renew" (or "Subscribe now" / "Reactivate") opens the checkout (`/checkout?student=…&billing=monthly|annual`). There the family:
   - chooses monthly or yearly;
   - sees the bank account with copy buttons;
   - enters the transfer reference and the date paid;
   - uploads a photo or PDF of the slip (JPEG, PNG or PDF, up to 5 MB).

   The reference or the slip is required.
3. **Approve or reject.** The payment waits as *pending*. Teachers of the student's class and the institution's administrators are notified.
   - **Approve:** in Subscription payments (`/payments`), the approver opens the slip and approves. This adds one month or one year, counted from the later of today and the current expiry, so renewing early never loses days.
   - **Reject:** a rejection needs a reason, which the family sees. After a rejection the family can send a corrected payment.

## Who can do what

| | Student | Parent | Teacher | Admin |
|---|---|---|---|---|
| See subscription | own | linked children | – | – |
| Submit a payment | own | linked children | – | – |
| See / approve / reject payments | – | – | students in their classes | all students |

- **Limits:** only one payment per student can be pending at a time.
- **Audit log:** submitting, approving and rejecting are recorded (`subscription.payment_*`).
- **Who is notified:** the student, the linked parents and the person who paid.

## Settings (`apps/api/.env`)

```
BANK_NAME=
BANK_BRANCH=
BANK_ACCOUNT_NAME=
BANK_ACCOUNT_NUMBER=
```

Until `BANK_ACCOUNT_NUMBER` is set, the checkout asks families to message the teacher on WhatsApp for the bank details. Run `php artisan config:clear` after changing these.

## Lock on expiry

When a student's trial and paid time have both run out, learning is locked until a payment is approved.

- **API:** `app/Http/Middleware/EnsureActiveSubscription.php` answers `402` with `code: "subscription_expired"` for lessons, practice, tutes, assignments, the maths tutor and Game Mode.
- **Workspace:** it still loads so the app can show the lock screen, but its `topics` and `assignments` come back empty.
- **Still open to an expired student:**
  - sign-in and sign-out;
  - My profile and the Subscription tab;
  - checkout and payments;
  - messages to the teacher;
  - notifications, preferences and help.
- **App:** any other page shows a lock screen with "Renew now" and "Pay yearly" buttons. If a payment is already waiting, it says access opens as soon as it is approved.
- **Banners:**
  - a student sees a renewal banner in the last 7 days;
  - a parent sees a banner while a child's subscription is ending soon or has expired.
- **Who is affected:** teachers, parents and administrators are never locked.
- **Unlocking:** approval unlocks straight away.
- **Turning the lock off:** set `SUBSCRIPTION_LOCK=false` in `apps/api/.env` (then `php artisan config:clear`).

## API (`apps/api/routes/subscriptions.php`)

- `GET /api/v1/subscription`: plans, trial length, bank details and one summary per student (student/parent).
- `POST /api/v1/subscription/payments`: `studentId`, `billing`, `paidOn`, `reference` and/or `file`.
- `GET /api/v1/subscription/payments?status=pending|approved|rejected`: staff list with counts.
- `POST /api/v1/subscription/payments/{id}/approve` (optional `note`) and `/reject` (`note` required).
- `GET /api/v1/subscription/payments/{id}/slip`: available to the family and the approving staff.

Tests: `apps/api/tests/Feature/SubscriptionTest.php`.
