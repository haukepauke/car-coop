# Public deployment (TechPorch Car Share, cars.techporch.org)

Fork-side notes for the hosted instance. Image: `Dockerfile.prod`. Stack: `docker-compose.prod.yml` (app, messenger worker, MariaDB 10.4). Migrations run on start (`docker-entrypoint.sh`). The first JWT keypair is generated on first start into `config/jwt/` (keep that directory on a volume, or the API tokens reset on every redeploy).

## Environment

Required (secrets come from the vault, never argv or git; compose reads them from an env file with mode 0600):

| Variable | Notes |
|---|---|
| `APP_SECRET` | `openssl rand -hex 16` |
| `JWT_PASSPHRASE` | `openssl rand -hex 32` |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | strong, random |
| `APP_HOMEPAGE_URL` | `https://cars.techporch.org` |
| `MAILER_DSN`, `MAILER_FROM_EMAIL` | SMTP (SES); `null://null` disables mail, but then nobody can verify an address and nobody can sign in |

Branding and locale (not secret):

| Variable | Value |
|---|---|
| `BRAND_NAME` | `TechPorch Car Share` (any value other than `Car Coop` turns on the brand layer, the footer links to Terms and Privacy, and the registration checkbox that names them) |
| `APP_SOURCE_URL` | `https://github.com/jphein/car-coop` (GPL source link in the footer) |
| `APP_FORMAT_LOCALE` | `en_US` (m/d/Y dates, `$1,234.56`) |
| `SUPERADMIN` | the operator's e-mail address (see below; compose passes it through) |
| `APP_REGISTRATION_OPEN` | `1`: open sign-up (anyone may register; the e-mail must be verified before sign-in). `0` closes it to invite-only: SUPERADMIN addresses may still register and invitations still work. The TechPorch deployment runs it open: JP chose open sign-up on 2026-12-15 |
| `APP_BOOKINGS_ENABLED` | default `1` (on). `0` hides the booking calendar and makes its routes, API and CalDAV answer 404. The TechPorch deployment runs it ON: JP chose full features on 2026-12-15 |
| `TRUSTED_PROXIES` | the reverse proxy's own address(es) and **nothing else**: never `0.0.0.0/0`, never a whole private range such as `10.0.0.0/8`. A listed address may set `X-Forwarded-For`; if the list is too wide any client can forge the header and walk past the per-IP sign-up and login limits. Unset (default) trusts no proxy, so every visitor shares the proxy's IP bucket |
| `TRUSTED_HOSTS` | `^cars\.techporch\.org$`: ONE regex for the Host the app answers to. A request with any other Host gets 400 before a page or e-mail is built; without it, absolute links in pages and e-mails take whatever Host the request carried. Several hosts by alternation, e.g. `^(cars\|www)\.techporch\.org$`. Single backslashes: the env file holds the raw regex, and a doubled `\\.` matches no real host, so every page answers 400. Unset (default) accepts every Host |
| `CORS_ALLOW_ORIGIN` | leave the default unless a mobile app needs it |

## First admin: no password is shipped

There is no default account, fixture or password anywhere (checked: migrations, entrypoint, compose, `.env*`). The first admin registers through the normal form with the address listed in `SUPERADMIN`, verifies the e-mail and is promoted to super admin on first login. Everyone else registers the same way. Super admins can delete inactive users and cars.

## The three cars (by hand, once)

After the owner has registered and verified:

    docker compose exec app php bin/console app:cars:seed deploy/seed/techporch-cars.json --owner=<owner e-mail> --dry-run
    docker compose exec app php bin/console app:cars:seed deploy/seed/techporch-cars.json --owner=<owner e-mail>

Idempotent: a car the owner already has (same name) is skipped. Creates 2013 white Nissan Leaf S, 2018 black Nissan Leaf SV, and "F-150 Lightning (not here yet)" (the name says so; the app has no "unavailable" flag, and nobody else is a member of that car until the owner invites them). Never part of the image start-up.

## Standing rule: every fork fix goes upstream within a week

Any change made here that is not TechPorch-specific gets its pull request on `haukepauke/car-coop` within seven days of merging here: one logical change per PR, no TechPorch branding, opened from JP's GitHub account. Security fixes too: the maintainers want them as normal GitHub PRs (a GitHub security advisory is fine if a fix exposes a live hole). Record each in `docs/UPSTREAM-SYNC-<date>.md` (fork commit, upstream PR number or "TechPorch-only, because ..."). The `fork-drift` check lists this fork weekly; the luna-carcoop lane owns the upstreaming.

## Readiness checklist (2026-12-15)

| Item | State |
|---|---|
| Terms of use and privacy pages (`/terms`, `/privacy`), linked from the footer and the registration checkbox | done, **draft**: each page says "not legal advice"; CORP counsel review pending (legal memo case D, questions 3 and 5) |
| No default or shipped password | verified by grep and by the bootstrap flow above |
| Login rate limiting (web and API: 5 attempts per 15 minutes) | done, tested (perturbation red) |
| E-mail verification before sign-in | upstream, enforced by `UserChecker` on web and API |
| 2FA | **no**, the app has none; not built |
| Group isolation (one car = one group; every `/admin` route scoped to the active car, plus ownership checks) | upstream scenario tests cover it (`AdminRouteScope`, `MembershipAuthorization`, `RecordAuthorization`); not independently re-tested with two live groups |
| Open sign-up | **on** (JP 2026-12-15). Anti-spam today: e-mail verification before sign-in, a hidden honeypot field, a 3-second minimum form time, login throttling. **Not there:** a rate limit on the register, resend-verification and password-reset routes (each sends mail), and no CAPTCHA. Planned: per-IP limiter on those three routes |
| Seed of the three cars | command + data file, tested |
| Booking, payments, insurance | the app has a booking calendar and a cost ledger; the legal memo v1 assumed listings and who-owes-whom only, but JP chose full features on 2026-12-15, so the calendar is ON and the memo needs a calendar section before the public launch. The switch above hides it again if that must wait |
