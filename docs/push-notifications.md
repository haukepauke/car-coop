# Push notifications

Phase 1 provides event routing, subscription and preference storage, localized
payloads and per-installation delivery claims. The test container uses a recording
transport. Production workers discard push events until a provider implements
`PushTransportInterface`. No client registration endpoints are exposed yet.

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
- Providers must set the outgoing TTL to `PushPayload::TTL` (zero) and disable
  internal retries. Clients must discard expired payloads and deduplicate by
  event ID. Payload timestamps are Unix seconds. Reauthorize navigation on tap.
  Verify offline behavior with each provider before enabling real delivery.
- Before accepting registrations, protect endpoint credentials at rest,
  validate outbound destinations, and implement authenticated rotation and
  revocation for logout and account changes.

## Adding an event

1. Extend `PushEvent` and pass the car, actor ID and optional affected group
   to its constructor. Capture any additional target IDs as scalars.
2. Add the type, event mapping and target to `NotificationType`. Translate
   the type key in each `translations/push.*.yaml` catalogue.
3. Route the event to `push` in Messenger. For shared events, also route to
   `async` and restrict other handlers with `fromTransport: 'async'`.
4. Extend `tests/Scenario/PushNotificationScenarioTest.php` with recipient
   and routing cases. Run it against a disposable test database.
