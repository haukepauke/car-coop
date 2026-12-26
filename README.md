# Car Coop

Share your car (or van, truck, motorcycle, etc.) with other people and keep track of the costs.

The app implements a cost-sharing model based on real-world experience running a shared van for several years.

Every user pays per distance driven. Expenses such as fuel, regular servicing, taxes, and insurance are subtracted from each user's outstanding balance. When a shared expense arises, like f.e. a repair job, users ideally organize the payment so that balances are kept even. If that is not always possible, direct money transfers between users can be recorded to bring everyone back to the same level.

The app can assist you with finding the right rate per kilometer/mile after you've used it for a while, creating enough trips and expenses for the app to work with.

**Minimum PHP version:** 8.4. The Docker images use PHP 8.5. Manual installations can use PHP 8.4 or newer. CI tests PHP 8.4 and 8.5.

## About this fork

This is `jphein/car-coop`, a fork of [haukepauke/car-coop](https://github.com/haukepauke/car-coop) that runs the TechPorch car-share deployment. Everything TechPorch-specific (brand layer, legal pages) stays here.

**Upstream rule:** every fix made in this fork gets its upstream pull request on `haukepauke/car-coop` within one week, one logical change per PR, with no TechPorch branding. The maintainers asked for everything, security fixes included, to come as normal GitHub pull requests (a GitHub security advisory is also fine if a fix exposes a live hole). The weekly `fork-drift` check and `docs/UPSTREAM-SYNC-*.md` track what is still fork-only.

## Features

* **📅 Calendar** — book the vehicle and see when other users have upcoming reservations
* **🚗 Expenses & trips** — track fuel costs, service bills, and cash transfers between users
* **👥 User groups** — assign users to groups with different per-kilometre/per-mile rates (e.g. "Crew" for regular members and "Guests" for occasional drivers)
* **📊 Statistics** — view overall usage and cost statistics for the vehicle
* **📍 Parking location** — share the current parking spot with other users, including a map view
* **💬 Message board** — post updates and notes about the vehicle for all members to see
* **📖 Handbook** — create a one-page handbook for the vehicle with all the information that might be useful for usage
* **🔄 Calendar sync** — sync bookings with any CalDAV-compatible calendar app (DAVx⁵, Apple Calendar, Thunderbird …) — see [docs/caldav.md](docs/caldav.md)
* **🧩 REST API** — control the application programmatically, e.g. from a smartphone app
* **🌍 Available languages** - english, german, french, spanish, dutch and polish 

## Example Website

The software is running at [car-coop.net](https://car-coop.net). You can try it out or use it there by [creating a free account](https://app.car-coop.net/en/register). Bug reports are very welcome.

## Android ~~and iOS~~ App 

Currently there is an Android and iOS app in development (using [flutter](https://flutter.dev/)). Release of the Android App on Google Play Store and fdroid is planned. Check out the [github project](https://github.com/haukepauke/car-coop-app). Developing open source for iOS and the apple store however is a pain and involves yearly fees which i am currently not willing to pay.

---

## Production Deployment with Docker

The easiest way to run Car Coop in production is with Docker. PHP, Apache, and MariaDB all run in containers, and database migrations are applied automatically on startup.

### Prerequisites

- [Docker](https://docs.docker.com/get-docker/) 24+
- [Docker Compose](https://docs.docker.com/compose/install/) v2

### 1. Get the code

```bash
git clone <repository-url> car-coop
cd car-coop
```

### 2. Configure the environment

```bash
cp .env.example .env
```

Open `.env` and set at minimum:

| Variable | Description |
|---|---|
| `APP_SECRET` | Random 32-character string — generate with `openssl rand -hex 16` |
| `JWT_PASSPHRASE` | Passphrase for the JWT key pair — generate with `openssl rand -hex 32` |
| `DB_PASSWORD` | Strong password for the application database user |
| `DB_ROOT_PASSWORD` | Strong password for the MariaDB root account |
| `HTTP_PORT` | Host port to expose (default: `80`) |
| `MAILER_DSN` | SMTP connection string, or `null://null` to disable outgoing email. Add `?local_domain=car-coop.net` to use a proper SMTP hostname |
| `MAILER_FROM_EMAIL` | Sender address for emails sent by the application |
| `APP_HOMEPAGE_URL` | Public URL of your instance |

Optional variables:

| Variable | Description |
|---|---|
| `DB_NAME` | Custom database name |
| `DB_USER` | Custom database user name |
| `MAILER_FROM_NAME` | Sender display name for emails sent by the application |
| `SENTRY_DSN` | Sentry DSN for error monitoring |
| `CORS_ALLOW_ORIGIN` | Allowed origin pattern for cross-origin API clients; defaults to localhost only |
| `SUPERADMIN` | Comma-separated list of server administrators. Each authorization check requires an active account with a verified address matching a configured entry exactly. Reload the application after changing the environment. |

### 3. Build and start

```bash
docker compose -f docker-compose.prod.yml up -d --build
```

This will:
1. Build the application image and install PHP dependencies
2. Start MariaDB and wait until it is healthy
3. Run pending database migrations and compile frontend assets
4. Start Apache on the configured port
5. Start the Symfony Messenger worker for background job processing

### 4. Open the app

Navigate to `http://<your-server>` (or `http://localhost` if running locally).
Register a user and create a car. The creator joins the Crew group, which has administrator rights for that car. Everyone invited to Crew gets the same rights. Create a separate group with Admin unchecked for ordinary members.

Only car administrators can manage groups, move or remove members, and invite people to admin groups. Other members can invite people to ordinary groups. Removing someone from a car preserves their account, other memberships and accounting history.

### Superadmin activity overview

Server administrators can open **Superadmin** to filter cars and accounts by recent use (up to 30 days, 31–90 days, over 90 days, or no record). It should help to identify abondaned accounts. For privacy reasons, the superadmin can only see if there has been activity on a car account but not what kind of activity.

### Superadmin announcements

Under **Post an announcement**, choose specific vehicle boards or all boards on the server. You can search by vehicle name or ID. Below the message editor, **Send also using e-mail** is checked by default. Clear it to post to the chosen boards without sending email.

With email enabled, each active member of the selected vehicles receives one email, even if they belong to multiple selected vehicles. Server-wide announcements with email enabled reach every active user. Both options include users who have turned off routine event emails.

### Behind a reverse proxy

If TLS is terminated by a proxy in front of the app, set `TRUSTED_PROXIES` in `.env` to the proxy's own address (several addresses comma-separated, or `REMOTE_ADDR`). Without it every visitor appears to come from the proxy: the login throttling (5 attempts / 15 min) and the sign-up, resend-verification and password-reset mail limits (3 per address and purpose, 20 per client IP, per hour) then count all users as one client, and the app sees `http` instead of `https`.

List **only** the proxy's address(es). Never `0.0.0.0/0` or a whole private range: any client could then forge `X-Forwarded-For` and walk past both limits. The app container's port must not be published or otherwise reachable except through the proxy, for the same reason. Unset means "trust nobody", which is right for direct access.

The mail limits count attempts, including password-reset requests for which the reset bundle itself sends no mail (it already allows one reset token per account and hour). Counters are serialised with a filesystem lock, which fits the single app container of this compose file; behind several app containers use a shared lock store.

### Updating to a new version

```bash
git pull
docker compose -f docker-compose.prod.yml up -d --build
```

The app applies pending migrations automatically at startup. Compose waits for Apache to start before launching the Messenger worker.

### Persistent data

| What | Where |
|---|---|
| Database | `db_data` Docker named volume |
| Uploaded photos and files | `uploads` Docker named volume |

Back up uploaded files:

```bash
docker run --rm \
  -v car-coop_uploads:/data \
  -v $(pwd):/backup \
  alpine tar czf /backup/uploads-backup.tar.gz -C /data .
```

Back up the database:

```bash
docker compose -f docker-compose.prod.yml exec db \
  sh -c 'mysqldump -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' \
  > backup.sql
```

### Stopping

```bash
# Stop without removing data
docker compose -f docker-compose.prod.yml down

# Stop and remove all data (irreversible)
docker compose -f docker-compose.prod.yml down -v
```

---

## Manual Production Deployment (without Docker)

To run the app on a VM with a web server of your choice, use PHP 8.4 or newer for the web server, CLI, and Messenger worker. PHP 8.5 is recommended. Install the PHP extensions required by Composer, plus the image and database extensions used by the app (`gd`, `intl`, `pdo_mysql`, and `imagick`).

```bash
deploy/manual-deploy.sh
```

The script runs the standard production steps:

1. `composer install --no-dev --optimize-autoloader`
2. `php bin/console cache:clear --no-warmup`
3. `php bin/console lexik:jwt:generate-keypair --skip-if-exists`
4. `php bin/console doctrine:migrations:migrate --allow-no-migration`
5. `php bin/console cache:warmup`
6. `php bin/console asset-map:compile`

Useful options:

```bash
# Restart the Supervisor-managed messenger worker after deploy
deploy/manual-deploy.sh --restart-worker

# Ask workers to stop before deploying, then restart them after
deploy/manual-deploy.sh --stop-workers-first --restart-worker
```

These steps should also be run after pulling updated code.

### Keeping the worker process running with Supervisor

The Symfony Messenger component handles background jobs asynchronously and requires a persistent worker process. Use [Supervisor](http://supervisord.org) to manage it — an example configuration is provided in `deploy/supervisor/`.

After [installing Supervisor](http://supervisord.org/installing.html), copy the config file to `/etc/supervisor/conf.d/`, update the project path, and set its PHP binary path to your installed CLI version (8.4 or newer). The example uses PHP 8.5. Then run:

```bash
supervisorctl reread
supervisorctl update
supervisorctl start car-coop-messenger
```

After a code update, restart the worker so it picks up the new code:

```bash
supervisorctl restart car-coop-messenger
```

---

## Development

Start the Docker containers from the project root:

```bash
docker compose up -d
```

Open a shell inside the application container for Symfony console commands:

```bash
docker exec -it car-coop-www-1 bash
```

Then run the initial setup:

```bash
composer install
php bin/console doctrine:migrations:migrate
php bin/console lexik:jwt:generate-keypair --skip-if-exists
```

The development site is available at http://localhost:8080/en/register.

### Local configuration

The `.env` file is committed to the repository and contains only placeholder values for secrets. Override any value locally by creating a `.env.local` file in the project root — it is ignored by Git and takes precedence over `.env`.

At minimum you should set:

```dotenv
# .env.local
JWT_PASSPHRASE=<your-jwt-passphrase>   # must match the passphrase used when generating the JWT key pair
APP_SECRET=<random-32-char-string>     # generate with: openssl rand -hex 16
```

Any other variable from `.env` can be overridden the same way (e.g. `DATABASE_URL`, `MAILER_DSN`, `SENTRY_DSN`).

### Preparing a release

Before tagging a release, set `app.release` in `config/services.yaml` to the new tag. The superadmin page uses this value because the production image excludes Git metadata.

### Dependency security checks

Composer dependencies are checked with:

```bash
composer audit --locked
```

JavaScript dependencies are checked with:

```bash
npm audit --package-lock-only
```

Both audits run in GitHub Actions on pushes and pull requests. Dependabot is configured for Composer, npm, and GitHub Actions updates.
