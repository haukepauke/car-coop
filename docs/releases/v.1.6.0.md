# Car Coop v.1.6.0 — Symfony 7.4 LTS

**Upgrading from v.1.5.0**

Car Coop moves to Symfony 7.4 LTS and API Platform 4.4.13. PHP 8.4 remains
the minimum. The Docker image uses PHP 8.5. This release adds no database
migrations or required environment variables.

## What changes for users

- Pending invitations expire one year after creation or the last resend.
  Existing links older than a year stop working when you upgrade. Send a new
  invitation if access is still needed.
- Deleting a message through the API now requires current car membership.
- The mobile car summary shows the license plate, mileage and fuel type when
  available. The full summary remains available on larger screens.
- The Paper theme uses a darker navigation title for better contrast.

## Before updating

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

## Update

Use the release tag in your existing checkout after preserving local configuration.
Fork operators should deploy their reviewed merge of the tag on their own branch.

For Docker, run the following in the existing Compose project with the same
environment and volumes. The entrypoint runs migrations and prepares assets.

```bash
docker compose -f docker-compose.prod.yml up -d --build --wait
docker compose -f docker-compose.prod.yml exec -T app php bin/console doctrine:migrations:up-to-date
docker compose -f docker-compose.prod.yml exec -T app php bin/console messenger:stats
docker compose -f docker-compose.prod.yml logs --tail=30 messenger
```

For manual installations with Supervisor, run
`deploy/manual-deploy.sh --stop-workers-first --restart-worker`.
Keep the shipped Composer lock file. The script installs dependencies, refreshes
the cache and assets, runs any pending migrations and restarts the worker.

## Verify and roll back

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
