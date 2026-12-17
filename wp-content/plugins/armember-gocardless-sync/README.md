# ARMember GoCardless Sync

Independent plugin that reconciles **existing** GoCardless payments (BACS Direct Debit and Pay by Bank) with
**ARMember Pro 8.x** recurring memberships. It is not a payment gateway.

It never creates payments, mandates, subscriptions or any other GoCardless object (the client has a single `GET`
method), never edits ARMember or the official WooCommerce GoCardless plugin, and does not depend on the
`armember-subscription-audit` plugin.

Requires: ARMember Pro, WooCommerce with the official GoCardless gateway (its access token and sandbox switch are
reused), Action Scheduler (ships with WooCommerce).

## Safe defaults

| Setting | Default | Meaning |
|---|---|---|
| Write to ARMember | **off (review mode)** | GoCardless is read and this plugin's tables are filled; ARMember is not touched. Switch on after checking one run. |
| Hold ARMember failure cron | on | Monitored members are not failed/suspended by ARMember's 24-hour cron. |
| Allow release after confirmed failure | **off** | Even a confirmed GoCardless failure only *flags* the member. |
| Daily run | 20:00 site time | WP-Cron event, work done in Action Scheduler batches. |

## Files

```
armember-gocardless-sync.php          bootstrap
includes/core/                        pure logic (no WordPress calls, unit-tested)
  interfaces.php                      ports: Store, Arm, Gc_Source
  class-gc-status.php                 GoCardless status -> class -> ARMember status
  class-policy.php                    eligibility, cycle anchoring, failure-guard decision
  class-reconciler.php                per-member reconciliation state machine
includes/class-settings.php           options + sanitising
includes/class-installer.php          5 plugin tables (dbDelta)
includes/class-wp-store.php           Store implementation + dashboard queries, Logger (redaction)
includes/class-http.php               GET-only HTTP wrapper
includes/class-gc-client.php          read-only GoCardless client (retry, error classification, pagination)
includes/class-gc-directory.php       customer resolution, mandates/subscriptions/payments, scan fallback
includes/class-hints.php              WP/WooCommerce identifiers of a member (user meta, order meta)
includes/class-arm-adapter.php        the only code that touches ARMember
includes/class-eligibility.php        which members are in scope
includes/class-failure-guard.php      holds ARMember's failed-payment cron off monitored members
includes/class-scheduler.php          daily run, batches, locks, member jobs
includes/class-webhook.php            listens to the WooCommerce GoCardless webhook queue
includes/admin/class-admin.php        ARMember -> GoCardless Sync
tests/                                php tests/run-tests.php
```

Tables (`{prefix}armgcs_*`): `payments` (mapping; `UNIQUE(gc_payment_id)`), `history` (every GoCardless status change),
`audit` (every processing result with an error type), `runs` (execution history), `members` (state, guard, GoCardless links).

## GoCardless integration

* Token and sandbox flag come from `WC_GoCardless_API::get_settings()`; no second connection.
* Customer, in order: id verified earlier -> user meta `_gocardless_customer_id` -> WooCommerce order
  `_gocardless_mandate_id` / `_gocardless_payment_id` (orders placed by the member) -> orders found only by billing e-mail
  (accepted only if the GoCardless e-mail matches) -> exact e-mail in a cached scan of the customer list
  (the list API refused an e-mail filter). Several candidates, or a customer already linked to another member, go to manual review.
* Mandates, subscriptions and payments are listed with the documented filters; if GoCardless answers HTTP 400
  ("combination of filters") the resource is scanned once, cached, and filtered locally.
* A mandate alone is not a schedule. Schedule state: `subscription`, `payments_only`, `mandate_only`, `one_off_payments`,
  `none`. A mandate with no schedule and a cycle due within the look-ahead is flagged for investigation.
* Payment kind comes from the data: no mandate (or an instant-bank scheme) = **Pay by Bank**, otherwise **Direct Debit**
  with the mandate scheme. A Pay by Bank payment is never assumed to have a reusable mandate.
* Errors are typed: `auth`, `connection`, `rate_limit`, `api_server`, `api_error`, `invalid_filter`, `database`, `armember`,
  `matching`. Transient ones (timeout, 429, 5xx) are retried with back-off.

## Status mapping

| GoCardless | ARMember payment log | Effect |
|---|---|---|
| pending_customer_approval, pending_submission, submitted | pending | monitored daily, member held from the failure cron, no renewal |
| confirmed, paid_out | success | one counted renewal (or recovery, see below) |
| failed, customer_approval_denied, charged_back | failed | recorded with GoCardless reason, member flagged, **no** suspension |
| cancelled | canceled | recorded, member flagged |
| anything else | pending | flagged (unknown status), never success |

A payment that fails *after* it was confirmed (late failure / chargeback) updates the same log row and flags the member;
the membership is not changed automatically.

## ARMember updates

* Payment log row: `$arm_transaction->arm_add_transaction()` (invoice id, hooks, defaults). Gateway `gocardless`,
  `arm_transaction_id` = GoCardless payment id, status per the table, GoCardless ids in `arm_extra_vars`.
* Renewal: `$arm_subscription_plans->arm_update_user_subscription($uid, $plan, '', false, 'success')`. ARMember then
  advances the cycle count and next due date, updates expiry, resets grace/suspension, fires its hooks and e-mails.
  Nothing is written to `arm_user_plan_*` directly.
* Only direct SQL: an `UPDATE` of an existing payment-log row's status/ids (ARMember does the same for bank transfers).
  The previous values are kept inside the row (`arm_extra_vars.armgcs_history`) and in this plugin's history/audit tables.
* ARMember mirror tables (`arm_subscriptions*`) are never written; ARMember rebuilds them from usermeta.
* If the member was suspended for a reason other than a synthetic failure, the renewal is counted and the suspension is kept.
* If all cycles are already completed, ARMember would start a new term; the plugin refuses and flags it.

## Failures ARMember already recorded (recovery)

ARMember's cron fails a manual subscription 24 hours after its due date: it writes a `failed` row ("Paid By system"),
counts the cycle, moves the next due date and suspends the plan. If GoCardless later confirms that cycle:

1. The synthetic row is converted in place (status, GoCardless id, amount, date). No second row. Prior values are preserved.
2. The cycle is **not** counted again (ARMember already counted it); the next due date is left as ARMember set it.
3. The suspension is lifted through ARMember's own function only when: the member is suspended, the member is active
   otherwise, no other synthetic failure is unresolved, and the next due date is in the future. Otherwise the member is flagged.

## Daily run and concurrency

`armgcs_daily` (WP-Cron, 20:00 site time) -> `Scheduler::run_all()` takes an atomic lock (`add_option`, 2 h TTL,
a stale lock is superseded and the old run marked `interrupted`) -> Action Scheduler `armgcs_batch`: phase **priority**
(pending, flagged, errored, due within the look-ahead) then phase **sweep** (every other eligible member by user id,
keyset pagination, skipping members already checked in this run) -> `armgcs_finish`. A batch stops after ~40 s and
reschedules itself. A member is processed under its own lock, so a webhook job, a manual sync and the batch never
handle the same member together. One member's failure never stops the run.

## Webhook

The official plugin verifies the signature and queues `woocommerce_gocardless_process_webhook_payload_async`.
This plugin hooks the same action (priority 20) and only queues a reconcile of the affected member; the status in the
payload is never trusted - the payment is re-read from GoCardless. No second endpoint is registered.

## Holding ARMember's failure cron

ARMember has no veto filter for `manual_subscription`. While *that single cron callback* runs, reads of a held member's
`arm_user_plan_{id}` report a next due date that is not yet overdue; the cron writes back only inside its overdue branch,
so no stored value changes. `auto_debit_subscription` uses ARMember's `arm_auto_debit_skip_failed_payment` filter.
Members not held, other gateways, and every other ARMember cron are unaffected. Release after a confirmed failure is
opt-in (`allow_failure_release`) and waits for the grace period.

## Duplicate prevention

1. `UNIQUE(gc_payment_id)`; saves use update-or-insert with duplicate-key handling.
2. Existing ARMember rows are linked, not duplicated: by GoCardless id, by the WooCommerce order's own row (sign-up payment), or the synthetic failure row of that cycle.
3. A payment mapped to another member is never reassigned; a GoCardless customer linked to another member is not used.
4. Amounts differing from the plan, or payments that fit no billing cycle, are stored as *unmatched* and never applied.
5. The cycle is counted once per payment (`success_applied`); a retry after a partial ARMember failure detects an already-advanced count.
6. Per-run lock, per-member lock, idempotent reconciliation.

## Production validation checklist

* Run in review mode first; compare the *would apply* audit lines with the members.
* Confirm in the live account that the filtered list calls are accepted (otherwise the scan fallback is used; check the run time).
* Confirm which ARMember e-mails are sent on a renewal and on a recovery (ARMember labels the success hook gateway `woocommerce`).
* Decide whether to enable `allow_failure_release`.
