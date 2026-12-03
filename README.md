# cancellation-policy

A cancellation and refund policy engine for bookings and tickets, in PHP 8.4.

It answers one question: *can this booking be cancelled right now, and how much money goes back?* One rule set covers different kinds of bookings (event tickets, venue-hall bookings), each with a platform default that organizers can override.

```php
$policy = $resolver->for($ticket);                // organizer override, or the platform default
$result = $policy->evaluate($ticket, new DateTimeImmutable());

$result->canCancel;      // true
$result->refundPercent;  // 50
$result->refundAmount;   // 5000 (minor units)
$result->refundType();   // RefundType::PARTIAL
json_encode($result);    // {"can_cancel":true,"refund_type":"partial","refund_percent":50,"refund_amount":5000}
```

## Rules

| Rule | Meaning |
|---|---|
| `cancellationAllowed` | Can it be cancelled at all |
| `minHoursBefore` | Cancellation closes this many hours before the start |
| `cancelAfterStartAllowed` | Cancelling after the start is allowed (without a refund) |
| `refundAllowed` | Money is returned at all |
| `freeCancelHoursBefore` | Full refund at or above this many hours before; `null` means always full |
| `tiers` | Partial refunds below the free window, e.g. 5+ days → 50%, 3+ days → 30%, otherwise 0% |

The platform default for events is 10+ days → 100%, 5–9 days → 50%, 3–4 days → 30%, under 3 days → 0%. Venue halls can be cancelled up to 1 hour before the start, with a full refund.

## Design

```
Cancellable (interface)  ←  your Ticket / Booking models
      │
PolicyResolver ── PolicyRepository (interface): per-subject override, or null
      │              └─ falls back to platformDefault(SubjectType)
      ▼
CancellationPolicy(PolicyRules) ── evaluate() ──► Evaluation (readonly, JsonSerializable)
```

- **Composition over inheritance.** The calculation lives in one `final` class that takes immutable `PolicyRules`. A new kind of booking only implements `Cancellable`; it needs no subclass of the policy.
- **Money in minor units (`int`).** No floats for money. Refunds are rounded down, so the customer never gets back more than the stated percent. `paidAmount()` is the total actually paid, so split payments (prepayment + remainder) are refunded on the full sum.
- **Invalid rules can't be constructed.** `PolicyRules` and `RefundTier` validate in their constructors: percents are 0–100, tiers can't overlap the free window, and the refund can't grow closer to the start. `fromArray()` type-checks the raw API/DB payload and does not silently cast `"2"` or `1` to the expected type.
- **Value objects.** `PolicyRules`, `RefundTier` and `Evaluation` are `readonly`, and both enums are string-backed with DB-ready values.
- **No N+1 queries on lists.** `PolicyResolver` caches lookups per subject, including a missing override.
- **Time is a parameter.** `evaluate()` takes `$now`, so tests can fix the time without mocking the clock.

## Run

```bash
composer install
composer test   # PHPUnit
composer lint   # PHPStan, level max
```
