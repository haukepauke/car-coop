# Car Coop v.1.6.0 — Calendar blackouts, car icons and Symfony 7.4 LTS

Apps can now show when a car is unavailable and display the same vehicle icon you chose on the web. The car overview is easier to scan on a phone, invitation links expire after a year and Car Coop moves to Symfony 7.4 LTS.

## 📅 Blackout dates and car icons in the API

- Open a car with `GET /api/cars/{id}` to see its `calendarBlackouts`. Each period includes a start date, an end date and an optional reason. Dates use `YYYY-MM-DD` and include the last day. A one-day blackout has the same start and end date.
- Blackout details appear only on the individual car. The car list stays compact.
- Both the car list and the individual car now expose the selected vehicle icon as `avatar`. If you uploaded a photo, apps can use `profilePicturePath` instead. **Your existing pictures stay in place.**

## 📱 A clearer car overview

On smaller screens, the car summary shows the licence plate, mileage and fuel type when available. The full breakdown, including annual spending and costs per kilometre or mile, remains available on larger screens. The Paper theme also uses a darker navigation title for better contrast.

## 🔑 Invitations and message permissions

**Invitation links expire one year after you send or resend them.** This also applies to existing invitations. Older links can no longer open registration or join a car. Expired invitations disappear from the pending list, so you can invite the same address again. Both invitation emails explain the time limit in all six languages.

Former members can no longer delete their old messages through the API. Deleting a message now requires current membership of the car.

## 🛠️ Framework, dependencies and tests

Car Coop moves from Symfony 6.4 to **Symfony 7.4 LTS** and from API Platform 4.3 to **4.4.13**. The update also includes security fixes in CommonMark, EmailValidator, Masterminds HTML5 and Nette Utils.

Regression tests cover invitation expiry, former members’ permissions, car icons, blackout dates, CalDAV and the MariaDB worker configuration. The handbook photo test now recognises relative and absolute links to the same image.

On PHP 8.5, all 377 tests passed with MariaDB 10.4. SQLite passed 376 and skipped the MariaDB-specific collation check. All 11 Chromium tests passed, including accessibility checks across all four themes.

## ⬆️ Upgrading from v.1.5.0

**No new database migrations or required environment variables.** PHP 8.4 remains the minimum. The Docker image uses PHP 8.5.

### Before updating

1. Back up the database, environment configuration and uploaded files,
   including attachments under `var/uploads`. Keep the previous image or
   application artifact and its configuration for rollback.
2. Check pending jobs and let the existing workers finish processing them.
   Plan to deploy the web app and workers together. Preserve any externally
   managed JWT keys. If your deployment regenerates keys when containers
   are recreated, existing access tokens may require a refresh or a new login.
3. For custom MariaDB deployments, remove a bare `?serverVersion=10.4`
   override from both database URLs. The supplied production Compose file
   already does this. A bare version makes Doctrine select MySQL locking
   syntax that can stop Messenger on MariaDB 10.4.

### Get the release

From a clean deployment checkout, fetch the tag and switch to the release. If you maintain a fork, merge the tag into your deployment branch and review the result before deploying.

```sh
git fetch origin tag v.1.6.0
git switch --detach v.1.6.0
```

### Production Docker installations

Rebuild the web app and Messenger together in your existing Compose project. Keep the same environment and volumes. Startup checks migrations and prepares assets.

```sh
docker compose -f docker-compose.prod.yml up -d --build --wait
docker compose -f docker-compose.prod.yml exec -T app php bin/console doctrine:migrations:up-to-date
docker compose -f docker-compose.prod.yml exec -T app php bin/console messenger:stats
docker compose -f docker-compose.prod.yml logs --tail=30 messenger
```

### Manual installations

For installations using Supervisor, run the deployment script from the project root.

```sh
deploy/manual-deploy.sh --stop-workers-first --restart-worker
```

The script installs the locked dependencies, refreshes the cache and assets, runs pending migrations and restarts the worker. If you manage workers another way, stop them before running `deploy/manual-deploy.sh` and start them again afterwards.

### Verify and roll back

Sign in, open an existing car, and confirm the calendar, expenses and balances.
Create a test booking and check that its board notification appears once,
the async queue drains and the failed queue does not grow. Verify token refresh
if you use an API client. Test outbound email with a designated test mailbox.

If a check fails, pause writes and workers. Restore the previous web and worker
artifacts together with their previous configuration. Keep existing data volumes
and review pending jobs before resuming processing. Upgrading from v.1.5.0
requires no schema reversal. A rollback also restores the earlier invitation
expiry behavior and older dependencies, so review outstanding invitations
before reopening access.

Thanks to @jphein for closing the message deletion loophole in [#119](https://github.com/haukepauke/car-coop/pull/119) and adding invitation expiry in [#120](https://github.com/haukepauke/car-coop/pull/120), along with regression tests for both.

[Full changelog from v.1.5.0 to v.1.6.0](https://github.com/haukepauke/car-coop/compare/v.1.5.0...v.1.6.0)
