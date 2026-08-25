# Medbook Service Centre Queue

## How it decides who's next

Every Waiting customer has an **original priority** (Normal, Priority, or
Emergency) that is set once on arrival and never changes. What actually
determines queue order is their **effective priority**, which is
recalculated from scratch every time the queue is viewed:

- The longer a Normal or Priority customer waits, the more their effective
  priority escalates (Normal → Priority at 60 min, → Emergency at 90 min;
  Priority → Emergency at 45 min). Emergency customers are always Emergency.
- Customers are then sorted: effective priority first (Emergency, Priority,
  Normal), then original arrival time (earliest first), then the order the
  record was created in, as a final tie-break.
- Nothing is ever hard-coded or manually re-ordered — one function
  (`QueueService`) computes effective priority and sort order for every
  customer, every time, from the original arrival timestamp and the point in
  time being assessed.

**A non-obvious result of this:** in the brief's own scenario (11:15 AM),
four of the five customers — not just Mary and John — turn out to be
effective-Emergency once you apply the thresholds literally: Peter has
waited exactly 90 minutes (Normal → Emergency, inclusive threshold) and
Susan has waited 50 minutes (Priority → Emergency, inclusive threshold).
Within that Emergency tier the arrival-time tie-break applies regardless of
*why* each customer became Emergency, so the correct order is **Peter,
Susan, Mary, John, Daniel** — Peter is served next, not Mary. This is
covered explicitly in `tests/Feature/QueueBusinessRulesTest.php`
(`test_brief_scenario_produces_the_expected_order_at_eleven_fifteen`).

## How to run it

**Backend (Laravel, PHP 8.1+, MySQL)**
```bash
cd backend
cp .env .env
composer install
php artisan key:generate
# create a MySQL database matching .env (DB_DATABASE=medbook_queue by default)
php artisan migrate
php artisan db:seed          # optional: seeds the exact brief scenario
php artisan serve            # http://localhost:8000
```

**Backend tests** (run against an in-memory SQLite database — no MySQL
server needed for the test suite; see `phpunit.xml`):
```bash
cd backend
composer install
php artisan test
```

**Frontend (Angular 19)**
```bash
cd frontend
npm install
npm start                    # http://localhost:4200
```
The frontend expects the API at `http://localhost:8000/api` in development
(`src/environments/environment.ts`).

**Try the brief's scenario against the API directly**, without the UI:
```bash
php artisan db:seed
curl "http://localhost:8000/api/queue?as_of=2026-08-19T11:15:00"
curl "http://localhost:8000/api/queue/next?as_of=2026-08-19T11:15:00"
```
The optional `as_of` query parameter lets the queue be evaluated at any
point in time, which is what makes the scenario and exact threshold
boundaries reproducible on demand rather than depending on the server
clock at the moment you happen to test it.

## Main technical decisions

- **All ordering logic lives in one place** (`app/Services/QueueService.php`).
  Effective priority and sort order are computed there and nowhere else, so
  the API, the tests, and any future caller all see the same answer.
- **Effective priority and waiting time are calculated, never stored.**
  Storing them would let them drift out of sync with the passage of time;
  computing them on read from the original arrival timestamp keeps a single
  source of truth.
- **The "who is being served" rule is enforced with a row lock, not just
  application logic.** `StatusTransitionService::transition()` runs inside a
  DB transaction and uses `lockForUpdate()` before checking whether anyone
  else is already Being Served, so two simultaneous requests can't both
  succeed (see "Concurrency" below).
- **`as_of` is an explicit, optional parameter throughout the service and
  API**, rather than the code calling `now()` internally. This is what makes
  the exact scenario and threshold boundaries in the brief testable
  deterministically, per Rule 7.
- **A plain Angular standalone component**, not a component tree, since the
  brief explicitly says a single functional page is enough and visual
  design isn't assessed. It polls the queue endpoint every 15 seconds so
  waiting-time escalation is visible without a manual refresh, but the
  server is always the source of truth for the calculation.

## Edge cases considered

1. **Identical arrival timestamps.** Two customers arriving at the same
   recorded minute are broken by record-creation order (the database id),
   covered by `test_tie_on_arrival_time_is_broken_by_creation_order`.
2. **Exact threshold boundaries.** "60 minutes" must already count as
   escalated, not "over 60 minutes" — the brief states thresholds are
   inclusive. Tested one second before and exactly at the boundary in
   `test_normal_customer_escalates_to_priority_at_exact_sixty_minute_threshold`.
3. **A customer sent back from Being Served to Waiting.** The waiting clock
   must not reset — since waiting time is always derived from the original
   `arrival_at`, this is automatically correct; there's no separate "time
   re-entered queue" field to accidentally reset it.
4. **Final statuses.** Completed and Cancelled must not transition anywhere,
   including back to Waiting — covered by
   `test_invalid_transition_from_completed_is_rejected`.
5. **A non-Waiting customer with a favourable priority.** A Cancelled
   Emergency customer must never appear in the queue, however urgent their
   original priority was — covered by
   `test_non_waiting_customer_is_excluded_from_the_queue`.

## How it was tested

Seven focused feature tests in `backend/tests/Feature/`, run with
`php artisan test` against an in-memory SQLite database:
`QueueBusinessRulesTest.php` covers the exact threshold boundary, the
arrival-time tie-break, an invalid transition, exclusion of a non-Waiting
customer, the one-being-served rule, and the full brief scenario end to
end; `CustomerApiTest.php` exercises the REST endpoints directly (adding a
customer, validation failure, the `as_of` query parameter, and a rejected
status update), so the HTTP layer is checked as well as the service layer.

## Incomplete work, assumptions, and known limitations

- **Not executed against a live PHP/MySQL environment.** The development
  environment this was written in has no PHP interpreter and no network
  access to Packagist, so `composer install` and `php artisan test` could
  not actually be run here — the backend was written and reasoned through
  carefully, including working the brief's own scenario numbers by hand,
  but it has not been executed end-to-end. **This should be the first thing
  checked** when you open the repository: run `composer install` and
  `php artisan test` before anything else.
- Assumed MySQL's default collation/engine are fine for this scale of data;
  nothing in the schema depends on MySQL specifically other than the
  `.env` default.
- No authentication, as instructed by the brief.
- The frontend's 15-second poll is a simple `interval()`, not a
  WebSocket/SSE push — fine for a single-staff-member queue display, but
  wouldn't scale to a busy multi-counter environment as-is.

## What I'd improve for production

- **Concurrency for the one-being-served rule**: the current approach
  (`SELECT ... FOR UPDATE` inside a transaction before the write) is correct
  for a single database instance, which is enough for one service centre.
  At larger scale, or across multiple app servers, I'd move to a unique
  partial index (e.g. a generated/virtual column that's non-null only when
  status is `being_served`, with a unique constraint on it) so the
  guarantee is enforced by the database itself, not just by code that
  remembers to lock correctly.
- Replace polling with a small WebSocket/SSE push so the queue updates
  instantly instead of up to 15 seconds late.
- Add request-level authentication/authorisation once there's more than one
  member of staff, plus an audit log of who changed a customer's status.
- Pagination on `/api/customers` once the "all customers" history grows.
- Idempotency keys on `POST /api/customers` to protect against accidental
  double-submission on a flaky connection.

## Mobile development experience

I don't have production mobile development experience. If it were needed
here, I'd start with Flutter or React Native specifically because this API
is already a clean, stateless REST interface — the same `/api/queue` and
`/api/customers/{id}/status` endpoints this Angular frontend calls would
work unchanged from a mobile client. I'd spend the first stretch of time on
the platform's navigation and state-management conventions rather than the
HTTP layer, since that part is already solved.

## AI assistants used

**Claude (Anthropic)** was used throughout: scaffolding the Laravel and
Angular project structure, writing the business-rule logic in
`QueueService` and `StatusTransitionService`, writing the automated tests,
and drafting this README. Every business rule, the scenario calculation,
and the test assertions were worked through and checked by hand against
the brief rather than taken on trust — in particular, the "four of five
customers are Emergency" result above was caught this way, not assumed.
