# Symfony 7.4 migration

## Phase 1 baseline

The starting point is `884f89c` with Symfony 6.4.53 and API Platform 4.3.23.
On PHP 8.5.14 with SQLite, the unit, API and scenario suites ran 169, 89 and
115 tests respectively. One scenario requires MySQL or MariaDB collation.
The unit suite reported 49 PHPUnit notices. These counts predate the new
CalDAV regression test.

The application now uses PHP attributes for routing and serializer groups,
native return types for the affected interfaces, and Doctrine ORM 3.8 sort
directions. The Doctrine minimum matches the existing lock file. No installed
package version changed. The test router listed the same 129 routes before
and after these changes.

## Recheck deprecations

Run in a disposable checkout with test JWT keys and a dedicated test database.
The test bootstrap recreates the schema. The following commands include
deprecations normally suppressed by libraries and keep the PHPUnit configuration
next to the original so its relative paths resolve.

```bash
(
    set -e
    config=$(mktemp ./phpunit-deprecations-XXXXXX.xml)
    trap 'rm -f "$config"' EXIT
    sed 's/<source>/<source ignoreSuppressionOfDeprecations="true" ignoreSuppressionOfPhpDeprecations="true">/' phpunit.xml.dist > "$config"
    APP_ENV=test php bin/console cache:clear
    for suite in Unit Api Scenario; do
        php bin/phpunit -c "$config" --testsuite "$suite" --display-deprecations --display-phpunit-deprecations
    done
)
```

Also review the debug container deprecation log in the test cache directory.

## Phase 2 upgrade

The lock now contains Symfony FrameworkBundle 7.4.27 and API Platform 4.4.13.
Composer resolved them together because API Platform 4.4.13 requires Symfony
Asset 7.4 or 8.x. This addresses [GHSA-gmjj-x67f-pwrf](https://github.com/api-platform/core/security/advisories/GHSA-gmjj-x67f-pwrf)
and [GHSA-f4fw-x2vr-6r6w](https://github.com/api-platform/core/security/advisories/GHSA-f4fw-x2vr-6r6w).
The updated lock passed `composer audit --locked` on 2026-12-28.

Install with `composer install` using the committed lock file. The migration
keeps the existing PHP 8.4 minimum. It preserves the previous property info
constructor extraction setting, uses PHP routing resources for the development
tools and updates the security interfaces and validator options. Existing
custom Flex configuration was retained. No database migration was introduced.

### Validation

- PHP 8.4.22 and 8.5.14 with SQLite each passed 169 unit, 89 API and 115
  scenario tests. One database-specific scenario was skipped on each runtime.
  The 49 PHPUnit notices are unchanged.
- The full test router JSON matched the 6.4 baseline across 129 routes.
  Production cache warmup, container linting, 69 Twig files, 33 YAML files
  and compilation of 171 assets passed.
- The deprecation check still reports Doctrine ordering inside API Platform
  and Request::get() inside the calendar bundle. Before a future API Platform
  major upgrade, replace the seven ApiFilter declarations with QueryParameter
  filters and test both car IDs and IRIs. The existing filters remain in place
  for this release to preserve client behavior.
- Chromium passed 9 of 11 Playwright tests against an isolated production
  build with SQLite. Both failures also reproduced on `884f89c`. Paper theme
  navigation has insufficient text contrast, and the handbook modal test
  compares an absolute URL with the relative URL of the same image.

## Phase 3 integration results

The migration branch includes the Paper navbar and handbook test fixes
from `main` (`d20d79b`). The production image built with Symfony 7.4.27,
PHP 8.5.14 and API Platform 4.4.13. The dependency audit was repeated after
updating CommonMark from 2.11.5 to 2.12.0 for
[GHSA-5gh6-chcf-gvwv](https://github.com/thephpleague/commonmark/security/advisories/GHSA-5gh6-chcf-gvwv).
Composer and npm reported no known vulnerabilities on 2026-12-28.

| Check | Result |
| --- | --- |
| PHP 8.4.22 and SQLite | 170 unit, 89 API and 115 scenario tests passed. One collation test skipped. |
| PHP 8.5 and MariaDB 10.4.34 | 170 unit, 89 API and 116 scenario tests passed, including the collation check. |
| Chromium on Apache | All 11 Playwright tests passed on both the upgrade and the fresh installation. |
| Database migrations | All 53 applied on a fresh install. No pending migrations on the database populated with Symfony 6.4. |
| API | Login, token refresh, account data, ID and IRI car filters, booking creation and retrieval passed. |
| Messenger | Two bookings produced two board messages. Both the async and failed queues ended empty. |

The unit totals include the production database configuration regression test,
which was added after the initial suite runs. The 49 PHPUnit notices remain.

### Production configuration

Deploy the updated Compose configuration for **both** the web and worker
services. Remove the bare `?serverVersion=10.4` override from custom MariaDB
URLs too. Doctrine interprets that value as MySQL and generates a
`SKIP LOCKED` query that MariaDB 10.4 rejects. With automatic detection the
worker processed the pending event and the migration status check passed.
The database image and existing storage are unchanged.

To verify a deployment, run these checks against its Compose project.

```bash
docker compose -f docker-compose.prod.yml exec -T app php bin/console doctrine:migrations:up-to-date
docker compose -f docker-compose.prod.yml exec -T app php bin/console messenger:stats
docker compose -f docker-compose.prod.yml logs --tail=30 messenger
```

### Remaining observations

- The first authenticated request to `/api/me` returned 401 once. Subsequent
  login and refresh flows, repeated reads and the post-restart check passed.
  The cause was not reproduced.
- Doctrine validated the entity mappings. Full schema validation still reports
  46 SQL differences. The SQL was identical on Symfony 6.4.53 and 7.4.27
  against the same database. No generated schema changes were applied.
- The mail transport was disabled in the disposable stack. The worker check
  verified the database side effect of the booking event. External email
  delivery was outside this test.

## Phase 4 release plan

The proposed tag is `v.1.6.0`. See the [release notes and deployment guide](releases/v.1.6.0.md).
The PHP minimum, API endpoints and database schema remain unchanged.

1. Open a release PR with the tested lock files. Keep the scope fixed during
   the review window. Share the exact candidate commit with downstream
   maintainers and offer a prepared merge against their current base.
2. Allow 48 hours for staging feedback. Use a disposable database or a
   sanitized backup. Confirm login and token refresh, existing bookings,
   a new booking notification and attachment access. Test a real mail
   transport with a designated mailbox if the installation sends mail.
3. Require passing upstream CI and resolve reproducible upgrade regressions.
   Keep unrelated fixes separate. Use a merge commit to preserve the
   candidate's ancestry. Tag the reviewed upstream merge only after checking
   that the tested candidate is its ancestor and the release content matches.
4. Refresh each prepared downstream branch with the exact release tag.
   Verify the lock files are unchanged, run the downstream checks and offer
   one PR per fork. Use a merge commit or fast-forward there too so Git
   remembers which upstream changes were integrated. Each operator can
   schedule deployment independently.

If the candidate changes, retest the affected paths and update the handoff
before tagging. Continue taking fixes on the current upstream branch.
Review any necessary 6.4 backport individually.
