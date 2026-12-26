# Upstream sync — 2026-12-15

Fork `jphein/car-coop` against upstream `haukepauke/car-coop`. Read on 2026-12-15 at 08:46 PST from a fresh clone. Read-only:
nothing was opened upstream from this triage.

**Who upstreams:** the luna-carcoop lane owns every upstream PR from this fork (Sen 08:44). Nothing goes upstream twice.
This triage only lists candidates and sends the list to that lane.

## Where the fork stands

| Line | Head | Against upstream |
|---|---|---|
| `main` | 75fa340 (2026-12-04, "make the application PHP8.5 ready") | Identical to upstream's commit at that point; **0 fork-only commits**; upstream is **9 ahead** |
| `ubox0/v1.1.0` (deployed line) | ab6c2e0 (2026-12-13) | 3 fork-only commits on 75fa340 |
| `feat/techporch-brand` | 529d052 (2026-12-13) | The brand work before its squash into `ubox0/v1.1.0` (#1), plus two xreview rounds |
| `fix/docker-prod-importmap-install` | 67bcd75 (2026-12-15) | The branch behind upstream PR 102 |

Upstream tags: `v.1.2.0` (f16b260, 2026-12-15, "new minimum requirement: PHP8.4") is the newest; `v.1.1.0` comes before it.

## The fork's own commits on the deployed line, and where each one goes

| Fork commit | What | Generic? | Status |
|---|---|---|---|
| aef8543 `fix(docker): install importmap vendor assets in the prod image` | `Dockerfile.prod` runs `importmap:install` | yes | **Upstream PR 102**, opened 12-15 by luna. Drop it from the fork once that PR merges |
| 623d57f `fix(security): apply UserChecker to the API firewall` | `security.yaml` API firewall gets `user_checker`; `tests/Api/AuthTest.php` | yes | **Already upstream** as fb3347f ("Fix mismatch in API and web access rules"): `upstream/main`'s `^/api` firewall has `user_checker: App\Security\UserChecker`. Drop the code at the next rebase. fb3347f adds no test; the fork's `tests/Api/AuthTest.php` case is candidate 3 |
| ab6c2e0 `feat: TechPorch Car Share brand layer and the 'auto' theme (#1)` | brand CSS, fonts, icons, footer credit, e-mail logo; `BRAND_NAME` / `APP_SOURCE_URL` env; theme `auto` | partly; see below | fork-only for now |

### Inside ab6c2e0: what is brand and what could be generic

- **Brand-only; keep in the fork:** `assets/styles/techporch*.css`, `assets/techporch-charts.js`, the fonts (OFL), `templates/_brand_*.twig`,
  `public/images/email-logo.png`, `scripts/gen-techporch-overrides.py`, and the `brand_name != 'Car Coop'` switches in `base.html.twig`.
- **Candidate 1: a theme `auto` that follows the device's light/dark setting.** The change adds `auto` to `User::THEMES` and makes it the default for
  new users, through migration `Version20261213000000` (`theme_preference` DEFAULT 'auto'); existing users keep their choice. It also adds a form
  choice and a translation key. Upstream has no `auto` theme (`git grep "'auto'" upstream/main -- src templates`: nothing). But the fork's
  version leans on the brand layer: `CarChartService` maps `auto` to `light` and leaves recolouring to `techporch-charts.js`. An upstream PR would
  need upstream's own theme CSS to honour `prefers-color-scheme` and the charts to recolour without the brand script. So it is a rework, not a
  cherry-pick.
- **Candidate 2: `BRAND_NAME` and `APP_SOURCE_URL` as env-driven twig globals.** A white-label name and a link to the running source, which helps
  any AGPL deployment. The parameters default to 'Car Coop' and '' so an unset deployment is unchanged. Small, but upstream may not want white-labelling;
  ask in an issue first.

## Upstream since the fork point (9 commits) the deployed line lacks

| Upstream | What | Effect on the fork |
|---|---|---|
| 627c9e9 | Fix security issues affecting users and groups | **security; pull in** |
| fb3347f | Fix mismatch in API and web access rules; improved account handling | supersedes fork 623d57f |
| b3bff4b | Ensure no car is without admin after version update | data fix at upgrade |
| ea82a05 | Dependency updates | |
| 02aa6f2, f559db0 | Merges of upstream PRs 100 and 101 | |
| f16b260 | New minimum requirement: PHP 8.4 (tag `v.1.2.0`) | check the prod image's PHP before rebasing |
| a2d339b, bcb4b33 | dependabot: @playwright/test, actions/setup-node | |

**Recommendation:** rebase the deployed line onto `v.1.2.0`. Keep only the brand layer: aef8543 stays until PR 102 merges, and 623d57f is dropped
in favour of fb3347f. Pick up 627c9e9 in the same move. The rebase belongs to the lane that deploys carcoop.realm.watch (ubox0 built
`ubox0/v1.1.0`); it needs the deploy checklist, so it is out of scope for this doc.

## Candidate list sent to the upstreaming lane

1. Theme `auto` (follow the device's light/dark setting): a rework without the brand script, as above.
2. `BRAND_NAME` / `APP_SOURCE_URL` env globals: open an issue first.
3. The fork's API test from 623d57f (`tests/Api/AuthTest.php`, +23 lines): a regression test for upstream's own fb3347f, test-only.

Already handled, so not on the list: PR 102 (importmap), fb3347f (UserChecker), and luna's planned US dates/money locale option.

## Ledger: fork commit to upstream PR (updated 2026-12-15, standing rule: within a week)

Upstream is `haukepauke/car-coop`; all PRs come from JP's account. Everything goes through GitHub, security fixes included (maintainers' word, 2026-12-15).

| Fork change | Kind | Upstream | Status (2026-12-26) |
|---|---|---|---|
| 7299a3e locale option (`APP_FORMAT_LOCALE`) | feature | PR 103 | **merged** 12-26 (v.1.4.0) |
| 4bc38f3 expense total uses the car's currency | fix | PR 104 | **merged** |
| login throttling, `6d5ebdc` symfony/rate-limiter | security hardening | PR 106 | **merged** |
| mail-route rate limit (sign-up, resend, reset) | security hardening | PR 107 | **merged** 12-26 with the maintainer's review fixes |
| blackout dates | feature | PR 109, proposal issue 108 | **merged** 12-26 with the review fixes |
| 623d57f API login test for `UserChecker` | test only | PR 110 | **merged** |
| year-end upcoming-bookings list (fork PR 24) | fix | none | closed: upstream fixed it itself (144c9d7) |
| owner approval of bookings (fork PR 28) | feature | issue 108 comment 12-26 (offered, no reply) | fork only; PR upstream if the maintainer wants it |
| only a car's admins may edit the car | security | PR 118 | open |
| leihbase dark mode | feature (other project) | leihbase/leihbase PR 98 | open |
| `TRUSTED_PROXIES` config | hosted-deploy config | not upstreamed: ask first (no upstream consumer) | none |
| terms/privacy, seed command, `APP_REGISTRATION_OPEN`, `APP_BOOKINGS_ENABLED`, 551a195 and the other brand commits | TechPorch/hosted-instance | not upstreamed by design (brand) or ask first (switches, seed) | none |
| footer strip (#13) | TechPorch brand CSS | not upstreamed (brand) | n/a |

Recheck open upstream items (108, 118, leihbase 98) when the maintainer next answers; the fork is synced to upstream v.1.4.0 (fork PR 29).
