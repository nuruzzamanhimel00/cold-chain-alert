# Implementation Progress

| #   | Module                                            | Status          | Commit                                                       |
| --- | ------------------------------------------------- | --------------- | ------------------------------------------------------------ |
| 1   | Authentication & tenant foundation                | Completed       | `feat(auth): implement authentication and tenant foundation` |
| 2   | Users & role-based access control                 | Completed       | `feat(users): implement user management with roles`          |
| 3   | Sensors & sensor API key                          | Completed       | `implement sensor management and API key`                    |
| 4   | Reading ingestion & sensor status                 | Completed       | `feat(readings): add reading ingestion and sensor status`    |
| 5   | Alert rules, alert engine & alert history         | Awaiting review | Not committed yet                                            |
| 6   | Webhooks, delivery log, re-send & SSRF protection | Pending         |                                                              |
| 7   | Offline sensor detection                          | Pending         |                                                              |
| 8   | README, Postman collection & final verification   | Pending         |                                                              |

## Module 1

**Done:** Sanctum cookie login for the web app, token login for API clients, `X-Tenant-ID`
resolution (404 for another tenant), tenant-scoping trait that fails without a tenant,
login and API rate limits, safe 404 responses, demo seeder.

**Demo accounts** (`php artisan db:seed`, password `password`):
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

## Open issues

- PHPStan on Windows also reports `env()` calls inside `config/`. This happened before module 1;
  the published `config/sanctum.php` adds three errors of its own there.
  Checking `app`, `bootstrap/app.php`, `database` and `routes` avoids them.
