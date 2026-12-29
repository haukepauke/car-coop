# Push notifications

Web Push is optional. With server keys configured, open **Edit profile → Push
notifications**, give the browser a recognizable name and select **Enable
notifications**. Approve the browser prompt. Repeat on each browser that should
receive alerts. The event and own-action preferences apply across browsers.
The car name and a short localized description may appear on the lock screen.
Message text, booking titles and invitation addresses stay out of the payload.

Use **Update this browser** to rename it or register its current endpoint again
after a subscription changes. **Disconnect** removes a browser remotely or
locally. Logging out removes the current browser from the account. Signing in
as another user with the same installation cookie also revokes the previous
registration. If cookies are cleared, disconnect the old entry from the device
list. No push permission is requested on page load.

## Server setup

1. Serve Car Coop over HTTPS with the service worker at `/push-worker.js`.
   Use localhost for development. Install Composer dependencies and ensure the
   web and worker PHP runtimes have Sodium, OpenSSL, cURL and mbstring.
2. Run `php bin/console app:push:generate-keys` once in a private terminal.
   Store the complete `WEB_PUSH_KEYS=...` line in the server's private
   environment or secret store. Use the same value for both the web process
   and the Messenger worker. The production Compose file reads it from the
   Compose environment. Set `MAILER_FROM_EMAIL` to a monitored contact address.
3. Keep the generated value private and backed up. It includes the VAPID
   private key and the key used to encrypt endpoints and authentication secrets
   at rest. Replacing it requires browsers to register again. Leave it empty to
   disable Web Push. Recreate Compose services after changing the environment.
4. Allow outbound HTTPS to the browser providers listed in
   `WebPushTransport::acceptsEndpoint()` (Google, Mozilla, Apple and Windows).
   Custom push servers require an explicit policy change. Redirects are
   disabled and the HTTP client blocks private network destinations.

## Deployment

Apply the Doctrine migration and restart the Messenger workers. The Compose and
Supervisor examples consume both queues. Update existing Supervisor commands to
include `push`, or run a separate worker for it.

```sh
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console messenger:consume async push
```

The push queue uses the default Doctrine connection. The existing email and
system board handlers consume only the async copy. User posts go exclusively
to push. Invitation creation and resend retain their existing dispatch point
after the invitation mailer returns. A crash between sending mail and dispatch
can lose that notification.

Schedule `php bin/console app:push:prune` daily once delivery is enabled. It
removes claims older than seven days. Keep the freshness window shorter than
this retention period.

## Delivery rules

- Every occurrence carries a random 128-bit ID, creation time, actor, car and
  member IDs. Group price changes capture only the affected group's members.
- At delivery, each enabled installation must still belong to an active,
  verified member of the relevant car and group. An enabled subscription
  represents opt-in. Per-type preferences default to enabled with own actions
  excluded. Email preferences remain independent.
- The worker rejects events aged 60 seconds or more (`app.push_max_age`).
  The database primary key permits one claim per event, type, user and
  installation. Run the handler without an enclosing database transaction so
  the claim commits before sending. A crash after claiming may lose a push.
- The push queue has zero retries. A timeout is recorded as unknown. An invalid
  endpoint disables only the matching subscription. Provider acceptance does
  not establish display on the device.
- The sender sets TTL to zero. The service worker checks expiration in Unix
  seconds and records event IDs in IndexedDB to suppress duplicates. A browser
  that is offline when the provider attempts delivery should miss that push.
  This depends on provider behavior and accurate device clocks.
- Clicking an alert rechecks active membership and selects the car. Booking
  events open the calendar, posts open the board, and invitations and price
  changes open the members and groups page. Missing membership falls back to
  the car overview.

## Testing

The Symfony test environment uses a recording transport. The Web Push scenario
tests exercise the real encryption and signing code with a mock HTTP receiver.
`npx playwright test tests/Playwright/push.spec.js` exercises the service worker
in Chromium. Configure keys on the disposable Playwright server for the
registration test. Both browser tests simulate provider interactions.

For a live check, connect two browsers with the same account. From a different
member account, post a message and verify one alert per connected browser.
Take one browser offline, post again and reconnect it. Confirm the earlier
alert does not appear and the next new post arrives. Repeat for each supported
browser and check that clicking opens the correct car.

## Adding an event

1. Extend `PushEvent` and pass the car, actor ID and optional affected group
   to its constructor. Capture any additional target IDs as scalars.
2. Add the type, event mapping and target to `NotificationType`. Translate
   the type key in each `translations/push.*.yaml` catalogue.
3. Route the event to `push` in Messenger. For shared events, also route to
   `async` and restrict other handlers with `fromTransport: 'async'`.
4. Extend `tests/Scenario/PushNotificationScenarioTest.php` with recipient
   and routing cases. Run it against a disposable test database.
