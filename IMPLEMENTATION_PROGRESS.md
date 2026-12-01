# Implementation Progress

| #   | Module                                            | Status          | Commit                                                       |
| --- | ------------------------------------------------- | --------------- | ------------------------------------------------------------ |
| 1   | Authentication & tenant foundation                | Completed       | `feat(auth): implement authentication and tenant foundation` |
| 2   | Users & role-based access control                 | Completed       | `feat(users): implement user management with roles`          |
| 3   | Sensors & sensor API key                          | Completed       | `implement sensor management and API key`                    |
| 4   | Reading ingestion & sensor status                 | Completed       | `feat(readings): add reading ingestion and sensor status`    |
| 5   | Alert rules, alert engine & alert history         | Completed       | `implement alert rules, evaluation engine, and history`      |
| 6   | Webhooks, delivery log, re-send & SSRF protection | Completed       | `add signed delivery, retries and SSRF protectio`            |
| 7   | Offline sensor detection                          | Completed       | `detect offline sensors and send sensor.offline`             |
| 8   | README, Postman collection & final verification   | Awaiting review | Not committed yet                                            |

## Module 1

**Done:** Sanctum cookie login for the web app, token login for API clients, `X-Tenant-ID`
resolution (404 for another tenant), tenant-scoping trait that fails without a tenant,
login and API rate limits, safe 404 responses, demo seeder.

**Demo accounts** (`php artisan db:seed`, password `12345678`):
`owner@pharmacy.test`, `staff@pharmacy.test`, `owner@foods.test`, `staff@foods.test`.

**Testing:** Pest suite passing, Pint, TypeScript, `vp check` and production build passing.
Login flow checked against MySQL over HTTP and in headless Chrome.

## Module 2

**Done:** owner-only user management (API and page) enforced by `UserPolicy`, tenant-scoped
`{user}` binding (404 for another tenant), generic message for an email already in use,
owners cannot delete themselves or change their own role, at least one owner always remains,
deleting a user or changing their password revokes their API tokens.

**Testing:** Pest suite passing, Pint, TypeScript, `vp check` and production build passing.
Owner row locking checked on MySQL with two concurrent processes; session behaviour over
HTTP; users page in headless Chrome, including a 375px screen.

## Module 3

**Done:** sensor list for every role and management for owners (API and page), sensor IDs
unique per tenant, soft delete that keeps the ID reserved, owner-only sensor API key that is
shown once and stored as a SHA-256 hash. The sensors page replaced the account page.

**Existing databases:** run `php artisan migrate`. Demo sensors are added only by a fresh seed.

**Fixed during review:** on a host other than `localhost` (such as a `.test` domain) the app
reloaded endlessly after login. The host serving the app is now trusted for cookie
authentication, and a rejected request no longer redirects in a loop.

**Testing:** Pest suite passing, Pint, PHPStan (outside `config/`), TypeScript, `vp check` and
production build passing. Sensors and users pages checked against MySQL in headless Chrome.

## Module 4

**Done:** `POST /api/readings` authenticated by the tenant's sensor API key (202, queued on the
`readings` queue), per-tenant rate limit and a separate limit on invalid keys, duplicate
readings ignored, out-of-order readings ordered by their timestamp, timestamps more than
5 minutes ahead rejected, latest reading and online/offline status in the sensor list, reading
history per sensor (API and popup).

**Existing databases:** run `php artisan migrate`, and keep a worker running:
`php artisan queue:work --queue=readings,default` (`php artisan dev` starts one).

**Decisions:** the latest reading is copied onto the sensor, so the status list never reads the
readings table. The reading history has no total count. A job that fails all 5 attempts is kept
in `failed_jobs` and can be retried with `php artisan queue:retry`.

**Testing:** Pest suite passing, Pint, PHPStan (outside `config/`), TypeScript, `vp check` and
production build passing. On MySQL: readings sent over HTTP, 200 concurrent readings processed
by 4 workers without duplicates or failures, and the first history page of a 200,000 reading
sensor served by the sensor and time index in about 10 ms. Pages checked in headless Chrome,
including a 375px screen.

## Module 5

**Done:** owner-only alert rules (`>` or `<`, threshold, duration, 0 = immediately), rule states
OK, ALERTING and RESOLVED, an alert engine that runs in the same transaction as the reading
under a sensor row lock, alert history with start, trigger and end time and trigger value, and a
paginated history filtered by date range, sensor and state (API and pages). Webhooks are added
in module 6.

**Existing databases:** run `php artisan migrate` and restart the queue worker. Demo rules are
added only by a fresh seed.

**How late readings behave:**

- Readings are placed by their timestamp. A late reading can move the start or end of an alert,
  or reveal an episode that is already over, which is recorded as resolved.
- A raised alert is never withdrawn. If a late reading shows that its episode was shorter than
  the duration, the alert stays, and its trigger time and value stay as first recorded.

**Decisions and trade-offs:**

- A gap without readings counts towards the duration; silence is covered by offline detection.
- Duration is checked when a reading arrives, not by a timer.
- A new rule is evaluated from the next reading, and then sees the sensor's earlier readings.
- Changing a rule's condition ends its open alert, and only later readings count for the new
  condition. Deleting a rule or its sensor ends its open alert and keeps the history.
- The date range filter applies to the time an alert started.

**Testing:** Pest suite passing, including late readings in random arrival order; a temporary run
of 1,500 random histories also passed. Pint, PHPStan (outside `config/`), TypeScript, `vp check`
and production build passing. On MySQL: 240 shuffled and duplicated readings processed by 4
workers gave exactly the expected alerts. With 200,000 readings per sensor, one query was found
to scan the whole table (about 0.9 s); naming its index brought it to about 1 ms. Pages checked
in headless Chrome, including a 375px screen.

## Module 6

**Done:** owner-only webhook endpoints (URL, events, secret shown once, active switch),
`alert.triggered` and `alert.resolved` recorded in the same transaction as the alert and sent from
the `webhooks` queue, HMAC-SHA256 signature with `X-Signature`, `X-Event-Id` and `X-Timestamp`,
5 second timeout, 5 retries with growing delays, a log of every attempt, manual re-send, SSRF
protection, and a delivery log filtered by endpoint and status (API and pages).

**Existing databases:** run `php artisan migrate`. Keep these running (`php artisan dev` starts
them all): a worker for `readings,default`, a worker for `webhooks`, and `php artisan schedule:work`,
which sends the retries.

**How delivery works:**

- The delivery row is the record of what must be sent. A queued job holds it through a lease; if
  the job is lost, the scheduler queues it again.
- One delivery per endpoint is queued or being sent at a time, so a slow endpoint holds one worker.
- Delivery is at least once. Receivers use `X-Event-Id` to ignore repeats. Order is not
  guaranteed; `data.occurred_at` says when the event happened.
- Retries wait 30, 60, 120, 240 and 480 seconds (`WEBHOOK_BACKOFF_SECONDS`). A re-send starts a new
  set of retries with the same event ID.
- A switched off endpoint keeps its pending deliveries and receives them when switched on again.
  Deleting an endpoint gives them up and keeps the log.

**Security:** the URL is checked when saved and before every request, all resolved addresses must be
public, the request is pinned to the checked addresses, and redirects and proxies are off. Private
URLs are allowed only with `APP_ENV=local` and `WEBHOOK_ALLOW_PRIVATE_URLS=true`. Secrets are stored
encrypted and returned only when an endpoint is created. Response bodies are not stored.

**Limits:** the signature covers the body, as the assignment asks, not `X-Timestamp`. Many slow
endpoints can still occupy many webhook workers; add workers as endpoints grow. Host names must be
ASCII (punycode for international names).

**Testing:** Pest suite passing, Pint, PHPStan (outside `config/`), TypeScript, `vp check` and
production build passing. On MySQL with real workers, the scheduler and local receivers: signatures
verified, retries and final failure as configured, redirects not followed, no event delivered twice,
and another tenant's webhooks arrived while a slow endpoint was timing out. With 200,000 deliveries,
the slowest log queries went from 360 ms to about 20 ms after naming indexes and dropping the total
count. Pages checked in headless Chrome, including a 375px screen.

## Module 7

**Done:** a command that runs every minute sends `sensor.offline` when a sensor's newest reading is
older than its `offline_after_minutes`, once per outage, through the same webhook delivery as
alerts.

**Existing databases:** run `php artisan migrate`, and keep `php artisan schedule:work` and the
`webhooks` worker running. The migration gives existing sensors a deadline, so those that are
already silent are reported on the first run.

**Decisions and trade-offs:**

- An outage ends only when a reading brings the sensor back online. A late reading from the silent
  period does not end it, and changing the limit does not report it again.
- A sensor that never reported is counted from the time it was added.
- Detection runs once a minute, so an event can be up to a minute late, and a silence that ends
  before the next run is not reported.
- The reading's timestamp decides, as in the sensor list. If the `readings` worker is stopped or
  far behind, sensors are reported offline although their readings are still queued.

**Testing:** Pest suite passing, Pint and PHPStan (outside `config/`) passing. In a temporary MySQL
database: 500 overdue sensors of 5 tenants, 4 detections and 2 reading workers at once gave exactly
one event for each silent sensor and none to the wrong tenant; detection over 100,500 sensors used
the deadline index (about 30 ms); the scheduler found a newly silent sensor and its signed webhook
was delivered. No frontend change was needed.

## Module 8

**Done:** `README.md`, `postman_collection.json` (39 requests), a test that checks every dashboard
route for guests, both roles, a foreign tenant header and foreign records, and `.env.example` set
up for MySQL with `APP_DEBUG=false`.

**Fixed during the final check:**

- `composer ci:check` failed on a PHPStan error in `config/sanctum.php`.
- `php artisan dev` required Bun, because of `bun.lock`, and failed on Windows when the project path
  contained a space. It now uses npm, as `composer setup` does.
- `php artisan dev` started one webhook worker, so a slow endpoint could delay other endpoints. It
  now starts two.
- The CI workflow now builds with SQLite, since `.env.example` points to MySQL.

**Testing:** `composer ci:check` passing (frontend checks, TypeScript, Pint, PHPStan on all paths,
Pest). On Windows, in a clean copy with a temporary MySQL database: `composer setup`, seeding,
`php artisan dev`, all Postman requests, the README's receiver and curl examples, retries with the
receiver stopped and then delivery, and one `sensor.offline` event. The changed CI workflow has not
run on GitHub.

## Settings and alert email (after the MVP)

| Module | Scope                                 | Status          |
| ------ | ------------------------------------- | --------------- |
| A      | Sidebar navigation and new login page | Completed       |
| B      | General settings (name, timezone)     | Completed       |
| C      | Mail settings and test email          | Awaiting review |
| D      | Alert emails to the company's users   | Awaiting review |

**Module A:** frontend only. The navigation moved to a sidebar, which becomes a drawer on small
screens. The login page has a new layout and can show the password. Tables use tighter spacing.
Checked in headless Chrome against a temporary MySQL database: both roles, phone and desktop
widths, no browser errors.

**Module B:** a `general_settings` table (one row per company, new migration), the Settings page
for owners with name, contact email and time zone (default `Asia/Dhaka`), the name in the
navigation, and times and alert history filters in that time zone. A logo upload was built and then
removed on request.

**Module C:** a `mail_settings` table, a Mail tab with each company's own SMTP server (public
addresses only, TLS required, password encrypted) and a test email. The Settings page got a list of
tabs: General, Contact, Mail, Alert emails.

**Module D:** alert emails when an alert starts, for further bad readings (with an optional minimum
time between them) and once when it ends, an `alerts.notified_at` column, the `mail` and
`mail-reminders` queues with two development workers, and HTML and text templates.

## Open issues

- None known.
