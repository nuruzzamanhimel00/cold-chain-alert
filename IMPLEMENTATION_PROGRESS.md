# Implementation Progress

| #   | Module                                            | Status          | Commit                                                       |
| --- | ------------------------------------------------- | --------------- | ------------------------------------------------------------ |
| 1   | Authentication & tenant foundation                | Completed       | `feat(auth): implement authentication and tenant foundation` |
| 2   | Users & role-based access control                 | Completed       | `feat(users): implement user management with roles`          |
| 3   | Sensors & sensor API key                          | Awaiting review | Not committed yet                                            |
| 4   | Reading ingestion & sensor status                 | Pending         |                                                              |
| 5   | Alert rules, alert engine & alert history         | Pending         |                                                              |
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

## Open issues

- PHPStan on Windows also reports `env()` calls inside `config/`. This happened before module 1;
  the published `config/sanctum.php` adds three errors of its own there.
  Checking `app`, `bootstrap/app.php`, `database` and `routes` avoids them.
