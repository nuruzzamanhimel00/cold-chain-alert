# Cold-Chain Alert Engine

Multi-tenant temperature monitoring. Companies (tenants) register sensors, sensors send readings,
and when a reading breaks a tenant's rule the system sends a signed webhook to that tenant's URL.

Laravel 13 (PHP 8.3), MySQL 8, Laravel Queues (database driver), Sanctum, and a small React
dashboard (Inertia, TypeScript) that uses the same JSON API as any other client.

- [Setup](#setup): [install](#install), [run](#run), [configure `.env`](#configure-env),
  [first walkthrough](#first-walkthrough), [commands](#command-reference),
  [troubleshooting](#troubleshooting)
- [Using the API](#using-the-api)
- [Architecture](#architecture)
- [Multi-tenancy](#multi-tenancy)
- [Alert states](#alert-states)
- [Webhooks and retries](#webhooks-and-retries)
- [Alert emails](#alert-emails)
- [Security](#security)
- [Performance](#performance)
- [Design decisions and trade-offs](#design-decisions-and-trade-offs)

## Setup

### Requirements

| Tool     | Version                                                                                       |
| -------- | --------------------------------------------------------------------------------------------- |
| PHP      | 8.3+ with `pdo_mysql`, `pdo_sqlite` (tests), `mbstring`, `curl`, `openssl`, `fileinfo`, `zip` |
| Composer | 2                                                                                             |
| Node.js  | 22.18+ or 24.11+, with npm                                                                    |
| MySQL    | 8, running before you install or start the app                                                |

Check them with `php -v`, `php -m`, `composer --version`, `node -v` and `mysql --version`.

### Install

Do this once, from a terminal (on Windows: Laragon's terminal, Git Bash or PowerShell).

1. Get the code and create `.env`. In Windows `cmd`, use `copy` instead of `cp`.

    ```bash
    git clone <repository-url> cold-chain-alert
    cd cold-chain-alert
    cp .env.example .env
    ```

2. Edit `.env`: set `DB_USERNAME`, `DB_PASSWORD` and `APP_URL` (see
   [Configure `.env`](#configure-env)). Laragon's default MySQL user is `root` with an empty
   password, which `.env.example` already has.

3. Install dependencies, create the app key, run the migrations and build the frontend. This creates
   the `cold_chain_alert` database if it does not exist and the database user may create it.

    ```bash
    composer setup
    ```

4. Add the demo companies, users, sensors and rules (does nothing in production).

    ```bash
    php artisan db:seed
    ```

> Run `composer setup` only for a new install. It creates a new `APP_KEY` every time, and webhook
> secrets and mail passwords saved with the old key can then no longer be read. To update an
> existing install, see [Updating](#updating).

### Run

Start MySQL, then start everything with one command:

```bash
php artisan dev
```

It runs these processes until you press `Ctrl+C` (`php artisan dev:list` shows them):

| Process            | Command it runs                            | Job                                        |
| ------------------ | ------------------------------------------ | ------------------------------------------ |
| `server`           | `php artisan serve`                        | Web app and API on <http://localhost:8000> |
| `vite`             | `npm run dev`                              | Frontend assets with hot reload            |
| `queue`            | queue worker for `readings,default`        | Stores readings, evaluates rules           |
| `webhooks-1`, `-2` | queue workers for `webhooks`               | Send webhooks                              |
| `mail-1`, `-2`     | queue workers for `mail`, `mail-reminders` | Send alert emails                          |
| `scheduler`        | `php artisan schedule:work`                | Webhook retries and offline detection      |

Open <http://localhost:8000> and sign in with a [demo account](#demo-accounts).

**With Laragon** (or Valet), the site is also available on its local domain, such as
<http://cold-chain-alert.test>. Set `APP_URL` to that address. `php artisan dev` still works: open
the local domain instead of port 8000.

**Without `php artisan dev`** (for example behind Nginx or Laragon with a built frontend), run
`npm run build` after each frontend change and keep the background processes running yourself, each
in its own terminal. Nothing is processed without them.

```bash
php artisan queue:work --queue=readings,default      # stores readings, evaluates rules
php artisan queue:work --queue=webhooks              # sends webhooks; run two or more
php artisan queue:work --queue=mail,mail-reminders   # sends alert emails
php artisan schedule:work                            # webhook retries and offline detection
```

Add `php artisan serve` if no web server serves the app. `queue:work` and `schedule:work` keep the
code and settings they started with: restart them after changing code or `.env`.

### Configure `.env`

`.env.example` works for local development once the database settings are right. The settings you
are most likely to change:

| Setting                      | Default                        | Meaning                                                                                              |
| ---------------------------- | ------------------------------ | ---------------------------------------------------------------------------------------------------- |
| `APP_ENV`                    | `local`                        | `production` on a server. The two `*_ALLOW_PRIVATE_*` settings work only with `local`                |
| `APP_DEBUG`                  | `false`                        | `true` shows stack traces in errors. Never in production                                             |
| `APP_URL`                    | `http://cold-chain-alert.test` | The address you open, such as `http://localhost:8000`. Links in emails use it                        |
| `APP_KEY`                    | empty                          | Filled by `composer setup` (or `php artisan key:generate`). Encrypts secrets: keep it and back it up |
| `DB_HOST`, `DB_PORT`         | `127.0.0.1`, `3306`            | MySQL server                                                                                         |
| `DB_DATABASE`                | `cold_chain_alert`             | Database name                                                                                        |
| `DB_USERNAME`, `DB_PASSWORD` | `root`, empty                  | MySQL account                                                                                        |
| `QUEUE_CONNECTION`           | `database`                     | Keep a real queue; `sync` would do the background work inside the request                            |
| `READINGS_PER_MINUTE`        | `600`                          | Readings one company's sensors may send per minute                                                   |
| `WEBHOOK_BACKOFF_SECONDS`    | `30,60,120,240,480`            | Waits between webhook retries                                                                        |
| `WEBHOOK_ALLOW_PRIVATE_URLS` | `false`                        | `true` allows webhook URLs on localhost and private networks                                         |
| `MAIL_MAILER`                | `log`                          | `log` writes emails to `storage/logs`; `smtp` sends them using the `MAIL_*` settings                 |
| `MAIL_ALLOW_PRIVATE_HOSTS`   | `false`                        | `true` allows a company's own mail server to be on localhost, on any port and without TLS            |
| `SANCTUM_STATEFUL_DOMAINS`   | not set                        | Only if the pages are served from another host than the API; setting it replaces the default list    |

After changing `.env`, restart `php artisan dev` (or the workers and the scheduler). If you have
cached the configuration, run `php artisan config:clear` first.

To send real email from the application's mail server:

```ini
MAIL_MAILER=smtp
MAIL_SCHEME=null                 # null for port 587 (STARTTLS), smtps for port 465
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=your-user
MAIL_PASSWORD=your-password
MAIL_FROM_ADDRESS="alerts@example.com"
```

A company can instead set its own server on the Settings page; see [Alert emails](#alert-emails).

### Demo accounts

`php artisan db:seed` creates these accounts. **The password for every account is `12345678`.**

| Company       | Role  | Email                 | Password   |
| ------------- | ----- | --------------------- | ---------- |
| Demo Pharmacy | Owner | `owner@pharmacy.test` | `12345678` |
| Demo Pharmacy | Staff | `staff@pharmacy.test` | `12345678` |
| Demo Foods    | Owner | `owner@foods.test`    | `12345678` |
| Demo Foods    | Staff | `staff@foods.test`    | `12345678` |

To create the accounts again, or to reset their password and role, run
`php artisan db:seed --class=UserSeeder`. These accounts are for development only and are not seeded
in production.

Each demo company also has one sensor with one alert rule:

| Company       | Sensor       | Rule             |
| ------------- | ------------ | ---------------- |
| Demo Pharmacy | `fridge-01`  | > 8 for 10 min   |
| Demo Foods    | `freezer-01` | > -15 for 10 min |

Sensors need an API key: sign in as an owner and press **API key** on the Sensors page (or call
`POST /api/tenant/sensor-api-key`). It is shown once.

### Using the dashboard

| Page               | Access | What you do there                                                         |
| ------------------ | ------ | ------------------------------------------------------------------------- |
| Sensors            | both   | Status and readings; owners add and edit sensors, rules and the API key   |
| Alerts             | both   | Alert history, filtered by date, sensor and state                         |
| Webhook deliveries | both   | Status and log of every webhook; owners can re-send                       |
| Webhook endpoints  | owner  | Where webhooks go, which events, and the secret                           |
| Users              | owner  | Owner and staff accounts                                                  |
| Settings           | owner  | Company name, contact email, time zone, mail server and alert email rules |

### First walkthrough

From an empty install to an alert, in a few minutes. Keep `php artisan dev` running.

1. Sign in as `owner@pharmacy.test` with the password `12345678`.
2. Optional: start the [local webhook receiver](#receiving-webhooks-locally) and add its endpoint,
   so you can see the webhooks arrive. Only events that happen afterwards are sent to it.
3. On **Sensors**, press **API key**, then **Generate new key**, and copy it.
4. Press **Rules** on `fridge-01`, edit the rule, set **For how many minutes** to `0` and save, so
   it alerts immediately.
5. Send a reading above the limit of 8. Git Bash, macOS or Linux:

    ```bash
    curl -X POST http://localhost:8000/api/readings -H "Accept: application/json" \
      -H "X-API-Key: PASTE_THE_KEY" -H "Content-Type: application/json" \
      -d '{"sensor_id":"fridge-01","value":9.2}'
    ```

    PowerShell:

    ```powershell
    Invoke-RestMethod -Method Post -Uri "http://localhost:8000/api/readings" `
      -Headers @{ "X-API-Key" = "PASTE_THE_KEY"; "Accept" = "application/json" } `
      -ContentType "application/json" -Body '{"sensor_id":"fridge-01","value":9.2}'
    ```

6. After a few seconds, open or reload **Alerts**: it shows an `ALERTING` entry. **Webhook
   deliveries** shows `alert.triggered` (if you added an endpoint) and the email appears in
   `storage/logs/laravel.log` (with `MAIL_MAILER=log`).
7. Send the same request with a value of `4`. The alert becomes `RESOLVED`.

If you send nothing for the sensor's **Offline after** time, it shows as offline and a
`sensor.offline` event follows. This also happens to demo sensors that never sent a reading.

### Receiving webhooks locally

Local and private addresses are blocked by default. To test against your own machine, set this in
`.env` (it only works with `APP_ENV=local`) and restart the processes:

```ini
WEBHOOK_ALLOW_PRIVATE_URLS=true
WEBHOOK_BACKOFF_SECONDS=10,20,40,80,160   # optional: see retries quickly
```

Save this as `receiver.php` anywhere outside `public/`:

```php
<?php

$secret = 'my-test-secret-123456';
$body = file_get_contents('php://input');
$valid = hash_equals(hash_hmac('sha256', $body, $secret), $_SERVER['HTTP_X_SIGNATURE'] ?? '');

file_put_contents('php://stderr', ($valid ? 'signature OK ' : 'signature BAD ').$body.PHP_EOL);
http_response_code($valid ? 200 : 401);
```

In the folder with that file, run this in its own terminal and leave it open:

```bash
php -S 127.0.0.1:9099 receiver.php
```

Then add the endpoint `http://127.0.0.1:9099/hook` with that secret on the Webhook endpoints page.
Each webhook is printed in the terminal. Stop the receiver to watch retries in the delivery log.

| Delivery status | Meaning                                                                     |
| --------------- | --------------------------------------------------------------------------- |
| Pending         | Not delivered yet: waiting for its turn, being sent, or waiting for a retry |
| Delivered       | The endpoint answered with a 2xx status                                     |
| Failed          | Every attempt failed (6 by default), or the endpoint was deleted            |

### Command reference

| Command                                  | What it does                                             |
| ---------------------------------------- | -------------------------------------------------------- |
| `php artisan dev`                        | Starts all development processes                         |
| `php artisan dev:list`                   | Lists those processes                                    |
| `php artisan serve`                      | Starts only the web server                               |
| `npm run dev`                            | Starts only Vite                                         |
| `npm run build`                          | Builds the frontend for use without Vite                 |
| `php artisan migrate`                    | Applies new database migrations                          |
| `php artisan migrate:status`             | Shows which migrations have run                          |
| `php artisan db:seed`                    | Adds missing demo data and resets the demo passwords     |
| `php artisan db:seed --class=UserSeeder` | Only creates or resets the demo accounts                 |
| `php artisan migrate:fresh --seed`       | **Deletes all data** and starts again with the demo data |
| `php artisan schedule:list`              | Lists the scheduled tasks                                |
| `php artisan webhooks:dispatch`          | Queues the webhook deliveries that are due, once         |
| `php artisan sensors:detect-offline`     | Looks for offline sensors, once                          |
| `php artisan queue:failed`               | Lists jobs that failed                                   |
| `php artisan queue:retry all`            | Queues the failed jobs again                             |
| `php artisan queue:restart`              | Tells running workers to stop after their current job    |
| `php artisan config:clear`               | Removes cached configuration                             |
| `php artisan test`                       | Runs the tests                                           |
| `composer ci:check`                      | Runs every check (see [Tests](#tests))                   |
| `composer lint`                          | Formats the PHP code                                     |
| `npm run check:fix`                      | Formats and fixes the frontend files                     |

### Updating

For an existing install, after pulling new code:

```bash
composer install
npm install
php artisan migrate
npm run build
```

Then restart `php artisan dev`, or the workers and the scheduler.

### Troubleshooting

| Problem                                            | What to do                                                                                         |
| -------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| `Connection refused` or `SQLSTATE[HY000] [2002]`   | Start MySQL; check `DB_HOST` and `DB_PORT`                                                         |
| `Access denied for user`                           | Check `DB_USERNAME` and `DB_PASSWORD`                                                              |
| `No application encryption key`                    | `APP_KEY` is empty: run `php artisan key:generate`                                                 |
| `Unable to locate file in Vite manifest`           | Run `npm run dev` or `npm run build`                                                               |
| Vite or the build fails to start                   | Check `node -v` against [Requirements](#requirements)                                              |
| Blank page after Vite was stopped                  | Delete `public/hot`, then run `npm run build` or `npm run dev`                                     |
| Port 8000 is busy                                  | `php artisan serve` takes the next free port; use the address printed in the terminal              |
| Reading returns 202, but nothing changes           | The `readings,default` worker is not running                                                       |
| Reading returns 401                                | The sensor API key is wrong or was replaced                                                        |
| `This sensor ID is not registered.`                | Use a sensor ID of the company that owns the API key                                               |
| 429 Too Many Requests                              | A rate limit was reached; wait a minute (see [Security](#security))                                |
| Deliveries stay Pending                            | Run the `webhooks` worker and the scheduler, or wait for the next retry time                       |
| `No response: the connection failed or timed out.` | The receiving server is not running or took more than 5 seconds                                    |
| A localhost webhook URL is refused                 | Set `APP_ENV=local` and `WEBHOOK_ALLOW_PRIVATE_URLS=true`, then restart                            |
| No offline events                                  | The scheduler is not running                                                                       |
| No alert emails                                    | Run the mail worker; check the recipients on the Settings page; with `log`, look in `storage/logs` |

Errors are written to `storage/logs/laravel.log`.

### Tests

```bash
php artisan test        # SQLite in memory, no database server needed
composer ci:check       # frontend lint and types, Pint, PHPStan and the tests
```

### In production

Set `APP_ENV=production`, `APP_DEBUG=false`, serve over HTTPS with `SESSION_SECURE_COOKIE=true`,
keep the workers running under a process manager, and run the scheduler from cron
(`* * * * * php artisan schedule:run`). Keep a real queue driver: with `QUEUE_CONNECTION=sync`,
readings, webhooks and emails would be processed inside the request. Set `MAIL_*` to a real mail
server for companies that have none of their own. Back up `APP_KEY`; webhook secrets and mail
passwords are encrypted with it. Monitor the workers and the `failed_jobs` table
(`php artisan queue:retry all`).

## Using the API

Import [`postman_collection.json`](postman_collection.json) into Postman. Run **Login as owner**
first; the following requests reuse the token and the IDs. The webhook requests expect the local
receiver above. The collection variable `base_url` is `http://localhost:8000`; change it if you use
another address, as also in the examples below.

| Client    | Headers                                                     |
| --------- | ----------------------------------------------------------- |
| Dashboard | `Authorization: Bearer <token>`, `X-Tenant-ID: <tenant id>` |
| Sensor    | `X-API-Key: <sensor API key>`                               |

Send `Accept: application/json` with every request. The web app uses a Sanctum session cookie
instead of a token.

```bash
# 1. Sign in. The response holds the token and data.tenant_id.
curl -X POST http://localhost:8000/api/login -H "Accept: application/json" \
  -d email=owner@pharmacy.test -d password=12345678

# 2. Create the sensor API key.
curl -X POST http://localhost:8000/api/tenant/sensor-api-key -H "Accept: application/json" \
  -H "Authorization: Bearer $TOKEN" -H "X-Tenant-ID: $TENANT"

# 3. Send a reading. Without a timestamp it gets the time the API received it.
#    A device that sends one must not be more than 5 minutes ahead.
curl -X POST http://localhost:8000/api/readings -H "Accept: application/json" \
  -H "X-API-Key: $SENSOR_KEY" -H "Content-Type: application/json" \
  -d '{"sensor_id":"fridge-01","value":9.2}'

# 4. Read the alert history.
curl "http://localhost:8000/api/alerts?state=ALERTING&sensor_id=fridge-01" \
  -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" -H "X-Tenant-ID: $TENANT"
```

### Endpoints

`{sensor}`, `{rule}`, `{user}`, `{endpoint}` and `{delivery}` are the numeric `id` from the API.
The `sensor_id` in readings and filters is the device ID, such as `fridge-01`.

| Method and path                                             | Access | Purpose / body                                                           |
| ----------------------------------------------------------- | ------ | ------------------------------------------------------------------------ |
| `POST /api/login`                                           | public | `email`, `password`                                                      |
| `POST /api/logout`, `GET /api/me`                           | both   |                                                                          |
| `POST /api/readings`                                        | sensor | `sensor_id`, `value`, optional `timestamp` (ISO 8601). Returns 202       |
| `GET /api/sensors`                                          | both   | Sensor status: latest reading and `online` / `offline`                   |
| `GET /api/sensors/{sensor}`                                 | both   |                                                                          |
| `POST /api/sensors`, `PUT`, `DELETE .../{sensor}`           | owner  | `sensor_id`, `name`, `location`, `unit`, `offline_after_minutes`         |
| `GET /api/sensors/{sensor}/readings`                        | both   | Newest first                                                             |
| `GET`, `POST /api/sensors/{sensor}/rules`                   | owner  | `operator` (`>` or `<`), `threshold`, `duration_minutes`                 |
| `PUT`, `DELETE /api/rules/{rule}`                           | owner  |                                                                          |
| `GET /api/alerts`                                           | both   | Filters `from`, `to`, `sensor_id`, `state` (`ALERTING`, `RESOLVED`)      |
| `GET`, `POST /api/webhook-endpoints`                        | owner  | `url`, `events[]`, `is_active`, `secret` (optional, min. 16 characters)  |
| `GET`, `PUT`, `DELETE .../{endpoint}`                       | owner  |                                                                          |
| `GET /api/webhook-deliveries`                               | both   | Filters `endpoint_id`, `status` (`pending`, `delivered`, `failed`)       |
| `POST /api/webhook-deliveries/{delivery}/resend`            | owner  | Returns 202                                                              |
| `POST /api/tenant/sensor-api-key`                           | owner  | Replaces the key                                                         |
| `GET`, `POST /api/users`, `GET`, `PUT`, `DELETE .../{user}` | owner  | `name`, `email`, `role` (`owner`, `staff`), `password`                   |
| `GET`, `PUT /api/settings/general`                          | owner  | `company_name`, `contact_email`, `timezone`                              |
| `GET`, `PUT /api/settings/mail`                             | owner  | `smtp_*`, `from_address`, `from_name`; see [Alert emails](#alert-emails) |
| `POST /api/settings/mail/test`                              | owner  | Sends a test email to the signed in owner; 3 a minute                    |
| `GET`, `PUT /api/settings/alert-emails`                     | owner  | `recipients`, `repeat_interval_minutes`                                  |

`from` and `to` filter on the time an alert started. A `to` date without a time includes that
whole day. Dates and times without an offset are in the company's time zone, which is
`Asia/Dhaka` until the company chooses another.

The settings belong to one company; an empty value uses the default. The company name is shown in
place of the tenant's name. The time zone (default `Asia/Dhaka`) is used for the times on the pages
and in alert emails.

For owners, `GET /api/sensors` also lists each sensor's `alert_rules` with `seconds_until_alert`:
how long until a further breaking reading raises the alert, or `null` when none is pending. The
Sensors page counts it down and reloads every 5 seconds. The countdown does not raise an alert
itself; a reading does.

### Responses

- One record: `{"data": {...}}`. Lists: `{"data": [...], "links": {...}, "meta": {...}}`, 15 per
  page, `?page=2`. Readings and the delivery log have no total count.
- Errors: `{"message": "..."}`, plus `"errors": {"field": [...]}` for validation.
- Status codes: 200, 201, 202, 204, 400 (no `X-Tenant-ID`), 401, 403 (role not allowed), 404
  (unknown, or another tenant's), 409 (cannot re-send now), 422, 429.
- All times are UTC, ISO 8601.

## Architecture

```mermaid
flowchart TD
    Sensor -->|X-API-Key| Ingest[POST /api/readings]
    Ingest -->|validate, queue, 202| RQ[[readings queue]]
    RQ --> Process[ProcessReading]
    Scheduler -->|every minute| Offline[Offline detection]
    Process --> TX
    Offline --> TX
    TX["One transaction, sensor row locked:<br/>reading, rule evaluation, alert, delivery rows"]
    TX -->|after commit| WQ[[webhooks queue]]
    Scheduler -->|every 10 s: retries and lost jobs| WQ
    WQ --> Send[SendWebhook]
    Send -->|signed POST, 5 s timeout| Receiver[Tenant's URL]
    Dashboard[React dashboard / API client] -->|X-Tenant-ID| API[Dashboard API]
```

A request passes through: route (authentication, tenant and Policy middleware) → Form Request
(validation) → controller → service (business logic and transactions) → model. API Resources shape
every response. Controllers hold no authorization or business logic.

| Directory                 | Contents                                                         |
| ------------------------- | ---------------------------------------------------------------- |
| `app/Services`            | `AlertEvaluator`, `ReadingService`, the webhook services, ...    |
| `app/Policies`            | Owner and Staff rules                                            |
| `app/Http`                | Controllers, Form Requests, Resources, tenant and key middleware |
| `app/Jobs`, `app/Console` | `ProcessReading`, `SendWebhook`, the two scheduled commands      |
| `app/Models/Concerns`     | `BelongsToTenant`                                                |
| `resources/js`            | React pages; they load all data from `/api`                      |

### Roles

| Action                                                   | Owner | Staff |
| -------------------------------------------------------- | ----- | ----- |
| Manage sensors, alert rules, webhook endpoints and users | yes   | no    |
| View sensors, readings, alerts and delivery logs         | yes   | yes   |
| Re-send a webhook delivery                               | yes   | no    |

Policies are attached to routes with `->can()`. An owner cannot delete their own account or change
their own role, and a company always keeps one owner.

## Multi-tenancy

One database; every tenant-owned table has a `tenant_id`.

**Which tenant?**

- Dashboard: the `X-Tenant-ID` header must equal the signed-in user's tenant. Anything else is
  404 (a missing header is 400).
- Sensors: the tenant that owns the SHA-256 hash of `X-API-Key`.
- Background work: Laravel's hidden `Context` is saved in each job and restored by the worker.

**How isolation is enforced**

| Level          | Mechanism                                                                                                                            |
| -------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| Queries        | The `BelongsToTenant` global scope. With no tenant set, a query throws instead of returning everything                               |
| Writes         | `tenant_id` is filled from the current tenant and cannot be mass assigned from a request                                             |
| URLs           | The tenant is resolved before route model binding, so another tenant's ID is a plain 404                                             |
| Authorization  | Policies also compare tenants and answer "not found"                                                                                 |
| Validation     | `unique` and `exists` rules bypass model scopes, so they filter by tenant explicitly                                                 |
| Users          | `User` has no global scope (sign-in needs to find it), so user queries and route binding filter explicitly                           |
| Queued jobs    | Jobs carry record IDs and the tenant context, and query again inside that tenant                                                     |
| Scheduled jobs | Each of the two schedulers makes one cross-tenant query that only finds work (IDs), then handles every item inside `Tenant::runAs()` |

`tests/Feature/ApiAccessTest.php` lists every dashboard route with its permission and checks each
one for guests, both roles, a foreign tenant header and foreign records. A new route fails the test
until it is added.

## Alert states

A rule is a condition on one sensor: `value > threshold` or `value < threshold` for
`duration_minutes` (0 means immediately).

```
OK ──(broken for the full duration)──▶ ALERTING ──(a reading within the limit)──▶ RESOLVED
                                          ▲                                          │
                                          └────────(broken for the full duration)────┘
```

- An **episode** is an unbroken run of readings that break the rule. It alerts once, at the first
  reading at least `duration_minutes` after the episode's first reading.
- The alert resolves at the first reading back within the limit (a value equal to the threshold is
  within it).
- Webhooks are sent only on these two changes; further bad readings change nothing.
- Each alert stores `started_at`, `triggered_at`, `ended_at`, `trigger_value` and the condition as
  it was then.

**Duplicates.** `(sensor_id, recorded_at)` is unique, and storing a reading, evaluating it and
recording the webhooks happen in one transaction. A repeated reading or a retried job changes
nothing; the first value wins.

**Timestamps.** `timestamp` is ISO 8601 with a time zone, such as `2026-11-26T19:05:00Z`. When it
is left out, the API dates the reading when the request arrives. Devices should send it: without
it, a request repeated after a lost response is stored as a second reading, and a reading sent late
is treated as new. Either way, only the first reading of a sensor in the same second is kept.

**Out-of-order readings.** Rules are evaluated by the readings' timestamps. Arrival order does not
decide where episodes start and end:

- a late reading can move an alert's start or end;
- it can reveal an episode that is already over, which is stored as resolved (both events are sent);
- it can split an episode in two.

A raised alert is **never withdrawn**: the receiver has already been told. If a late reading shows
the episode was shorter than it looked, the alert stays with its original trigger.

**Concurrency.** The sensor row is locked while a reading is processed, so readings of one sensor
are handled one at a time even with many workers. A unique key on `(alert_rule_id, started_at)` is
the last guard against duplicate alerts.

**Rule changes.** Changing a rule's condition ends its open alert (sending `alert.resolved` with a
null value), and only later readings count for the new condition. Deleting a rule or sensor ends
its open alert and keeps the history. A new rule is first evaluated when the next reading arrives.

**Offline sensors.** Every minute, sensors whose newest reading is older than
`offline_after_minutes` get one `sensor.offline` event. The outage ends only when a reading brings
the sensor online again; after that, a new silence is reported again. A sensor that never reported
is counted from the time it was added.

## Webhooks and retries

Events: `alert.triggered`, `alert.resolved`, `sensor.offline`. An endpoint receives the events it
subscribes to.

```json
{
    "id": "evt_01KB3W8Q2M5T6Y7Z8A9B0C1D2E",
    "type": "alert.triggered",
    "created_at": "2026-11-26T19:15:02Z",
    "tenant_id": 1,
    "data": {
        "sensor_id": "fridge-01",
        "rule_id": 4,
        "alert_id": 12,
        "value": 9.4,
        "operator": ">",
        "threshold": 8,
        "duration_minutes": 10,
        "occurred_at": "2026-11-26T19:15:00Z"
    }
}
```

`sensor.offline` carries `sensor_id`, `offline_after_minutes`, `last_reading_at` (null if it never
reported) and `occurred_at`.

| Header        | Value                                                      |
| ------------- | ---------------------------------------------------------- |
| `X-Signature` | Hex HMAC-SHA256 of the raw body with the endpoint's secret |
| `X-Event-Id`  | The event `id`; the same on every attempt                  |
| `X-Timestamp` | Unix time of this attempt                                  |

**Delivery**

1. A delivery row is written **in the same transaction** as the state change, so an alert cannot be
   saved without its webhooks (an outbox).
2. After the commit, the endpoint's next due delivery is put on the `webhooks` queue. Only one
   delivery per endpoint is queued or being sent at a time.
3. The job claims the delivery with a one-time token, sends it with a 5 second timeout and logs the
   attempt: status, response code, error and next retry time.
4. A 2xx response marks it `delivered`. Anything else (including redirects and timeouts) schedules
   a retry after **30, 60, 120, 240 and 480 seconds**. After 6 attempts it is `failed`.
5. Every 10 seconds the scheduler queues due retries, and deliveries whose job was lost: a job
   holds a delivery only for a limited time.

An owner can **re-send** any delivery: it gets a new set of attempts and keeps its event ID. This
returns 409 while it is queued or being sent, or if the endpoint is inactive or deleted. An
inactive endpoint gets no new events, and its pending deliveries wait until it is switched on
again. Deleting an endpoint marks them failed and keeps the log.

**Slow endpoints.** Webhooks have their own queue, so they never delay readings, and a slow
endpoint can occupy only one worker, because its backlog stays in the database. Run at least two
webhook workers, and add more as the number of endpoints grows.

**Guarantees.** Delivery is _at least once_: if a worker dies after sending but before saving the
result, the event is sent again, so receivers should ignore an `X-Event-Id` they have handled. Order
is not guaranteed; `data.occurred_at` says when something happened.

## Alert emails

The users of a company are emailed about the state of its sensors' alerts:

| What happens                                            | Email                    |
| ------------------------------------------------------- | ------------------------ |
| An alert starts                                         | ALERTING                 |
| A further reading breaks the limit while it is open     | ALERTING again           |
| The alert ends, also because its rule or sensor changed | RESOLVED, once           |
| Readings within the limit while no alert is open        | none                     |
| A late reading reveals an alert that was already over   | none (webhooks are sent) |

Owners choose on the Settings page (or with `PUT /api/settings/alert-emails`) who receives them
(`all`, `owners`, `staff` or `none`; everyone by default) and the minimum time between the emails
about one open alert (`repeat_interval_minutes`). The default 0 sends one for every further bad
reading, which for a sensor that reports often is a lot of mail. A repeated email is only sent for
the sensor's newest reading, not older than 15 minutes, so readings sent in bulk after an outage do
not flood anyone.

**Mail server.** A company can set its own SMTP server (`smtp_host`, `smtp_port`,
`smtp_encryption` `tls` or `starttls`, `smtp_username`, `smtp_password`, `from_address`,
`from_name`). Without one, the application's `MAIL_*` mailer is used; with `MAIL_MAILER=log` the
emails are only written to `storage/logs`. For safety the server must be public, on port 25, 465,
587 or 2525, with TLS. To try a mail server on your own machine, set `MAIL_ALLOW_PRIVATE_HOSTS=true`
(with `APP_ENV=local`).

**Delivery.** Each email is a queued job per recipient, stored in the same transaction as the alert.
Opening and ending emails are tried 5 times with growing delays and go first; repeated ones are
tried once. Links in the emails use `APP_URL`.

## Security

- **Mail servers:** a company's SMTP host must resolve only to public addresses, checked when saved
  and before every email; the connection goes to the checked address and the certificate is verified
  against the host name. The password is encrypted, never returned, and must be entered again when the
  server or user name changes. Error messages do not repeat what the server said.
- **SSRF:** only `http`/`https`; every address the host resolves to must be public (loopback,
  private, link-local, multicast and IPv4-wrapping IPv6 ranges are refused). The URL is checked when
  saved and before every request, the connection is pinned to the checked addresses, and redirects
  and proxies are off. Response bodies are not stored.
- **Secrets:** webhook secrets are encrypted (they must be readable to sign) and returned only when
  the endpoint is created. The sensor API key is stored as a SHA-256 hash; a fast hash is enough
  for a long random key. Passwords are hashed with bcrypt.
- **Rate limits:** sign-in 5/min per email and IP; dashboard API 120/min per user; readings 600/min
  per tenant (`READINGS_PER_MINUTE`); invalid sensor keys 20/min per IP, without ever blocking a
  valid key.
- **Input:** Form Requests validate every write and filter; models list their fillable fields, and
  `tenant_id` and `role` are not among them.
- **Access:** API tokens expire after 7 days and are revoked on logout, password change and user
  deletion. API 404s do not name models.

## Performance

**Ingestion stays short:** look up the key, validate, queue, answer 202. Rules are never evaluated
in the request.

**Indexes on the main paths**

| Table                | Index                                                                                  | Used by                               |
| -------------------- | -------------------------------------------------------------------------------------- | ------------------------------------- |
| `tenants`            | unique `sensor_api_key_hash`                                                           | sensor authentication                 |
| `sensors`            | unique `(tenant_id, external_id)`                                                      | ingestion                             |
| `sensors`            | `(offline_since, offline_deadline_at)`                                                 | offline detection                     |
| `sensor_readings`    | unique `(sensor_id, recorded_at)`                                                      | duplicates, reading history           |
| `sensor_readings`    | `(sensor_id, recorded_at, value, tenant_id)`                                           | rule evaluation, from the index alone |
| `alerts`             | `(tenant_id, started_at)`, `(tenant_id, state, started_at)`, `(sensor_id, started_at)` | alert history and filters             |
| `alerts`             | unique `(alert_rule_id, started_at)`                                                   | the alert covering a time             |
| `webhook_deliveries` | `tenant_id`, `(tenant_id, status)`, `webhook_endpoint_id`                              | delivery log and filters              |
| `webhook_deliveries` | `(webhook_endpoint_id, status, next_retry_at)` and `(..., locked_until)`               | dispatching                           |

**Decisions**

- Rule evaluation never loads a history into memory. It reads single rows: the nearest good reading
  on each side, the episode's first reading and the first reading past the duration.
- The latest reading is copied onto the sensor, so the status list reads one table however many
  readings exist. The cost is one extra update per reading.
- `offline_deadline_at` is stored, so detection is an index range query instead of a calculation
  over every sensor.
- Lists eager load their relations (tests check that the query count does not grow with the rows)
  and are always paginated. Readings and the delivery log grow without limit, so they skip the
  `COUNT` query.
- Rule evaluation, dispatching and the filtered delivery log name their index (`forceIndex`),
  because MySQL can choose a much slower plan for them on large tables.

**Measured** on a development machine with MySQL 8:

| Case                                                   | Time             |
| ------------------------------------------------------ | ---------------- |
| Rule lookup, 200,000 readings per sensor               | ~890 ms → ~1 ms  |
| First page of a 200,000-reading history                | ~10 ms           |
| Slowest delivery log query, 200,000 deliveries         | ~360 ms → ~20 ms |
| Offline detection over 100,500 sensors, none newly due | ~30 ms           |

Next steps at larger scale would be Redis queues, readings partitioned by time with a retention
policy, and cursor pagination for the long lists.

## Design decisions and trade-offs

| Decision                                             | Trade-off                                                                                                            |
| ---------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------- |
| Shared database with `tenant_id`, no tenancy package | Small and explicit. A query that skips Eloquent must filter itself; the fail-closed scope and tests reduce that risk |
| One user belongs to one tenant; email is unique      | Simple sign-in. A refused email can hint that another company uses it, although the message does not say so          |
| Numeric IDs                                          | Foreign IDs return 404, but gaps between IDs hint at overall platform volume. Public ULIDs would avoid this          |
| Database queue and cache                             | No extra service to run. Redis would give more throughput and is a configuration change                              |
| Sensor ID checked before queueing                    | One more query, and the sensor learns immediately that its ID is wrong                                               |
| One sensor API key per tenant                        | As specified. Replacing it stops all of the tenant's sensors until they are updated                                  |
| Duration is checked when a reading arrives           | No timers. A gap without readings counts towards the duration; silence is covered by `sensor.offline`                |
| Raised alerts are never withdrawn                    | History matches what receivers were told, even if late data disagrees                                                |
| Offline detection runs once a minute                 | An event can be up to a minute late; a shorter silence is not reported. A stalled readings worker looks like outages |
| Outbox, at-least-once delivery                       | No lost events; receivers must ignore repeats                                                                        |
| One delivery in flight per endpoint                  | Protects other tenants; a slow endpoint's own backlog drains slowly                                                  |
| The signature covers the body only                   | As specified. `X-Timestamp` is not signed, so replay protection relies on the event ID                               |
| Soft delete for sensors, rules and endpoints         | History survives; a deleted sensor ID cannot be reused                                                               |
| Staff cannot see rules, endpoints or users           | The permission table gives Staff only sensors, readings, alerts and delivery logs                                    |

**Not included:** tenant sign-up (the seeder creates demo tenants; a real deployment needs a way to
provision them), Docker, a sensor simulator and a packaged mock receiver. Webhook host names must
be ASCII (use punycode for international names).
