<?php

namespace App\EventSubscriber;

use App\Entity\Booking;
use App\Entity\Car;
use App\Entity\CarHandbook;
use App\Entity\Expense;
use App\Entity\Message;
use App\Entity\Payment;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\UserType;
use App\Enum\CarActivity;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

#[AsDoctrineListener(event: Events::onFlush)]
final class ActivityTracker
{
    public function __construct(
        private readonly RequestStack $requests,
        private readonly Security $security,
        private readonly Connection $connection,
    ) {}

    // Include the change in the same transaction, across forms, API Platform and CalDAV.
    public function onFlush(OnFlushEventArgs $event): void
    {
        $request = $this->requests->getMainRequest();
        if (!$request || !in_array($request->getMethod(), ['POST', 'PUT', 'PATCH'], true)) {
            return;
        }

        $em = $event->getObjectManager();
        $unit = $em->getUnitOfWork();
        $changes = [];
        // When splitting a trip, the newly created trip takes precedence over the edited one.
        foreach ([...$unit->getScheduledEntityUpdates(), ...$unit->getScheduledEntityInsertions()] as $entity) {
            $new = $unit->isScheduledForInsert($entity);
            $type = match (true) {
                $entity instanceof Trip => $new ? CarActivity::TripCreated : CarActivity::TripUpdated,
                $entity instanceof Expense => $new ? CarActivity::ExpenseCreated : CarActivity::ExpenseUpdated,
                $entity instanceof Booking => $new ? CarActivity::BookingCreated : CarActivity::BookingUpdated,
                $entity instanceof Payment && $new => CarActivity::PaymentCreated,
                $entity instanceof Message && $new && $entity->getAuthor() && !$entity->isBroadcast() => CarActivity::MessagePosted,
                $entity instanceof CarHandbook => CarActivity::HandbookUpdated,
                $entity instanceof UserType && !$new => CarActivity::SettingsUpdated,
                // Mileage also changes automatically when a trip is saved or deleted.
                $entity instanceof Car && $request->attributes->get('_route') === 'app_car_edit' => CarActivity::SettingsUpdated,
                default => null,
            };
            if (!$type) {
                continue;
            }
            $car = $entity instanceof Car ? $entity : $entity->getCar();
            if ($car && !$unit->isScheduledForDelete($car)) {
                $changes[spl_object_id($car)] = [$car, $type];
            }
        }

        foreach ($changes as [$car, $type]) {
            $car->recordActivity($type);
            $unit->recomputeSingleEntityChangeSet($em->getClassMetadata(Car::class), $car);
        }
    }

    #[AsEventListener]
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        if (!$event->isMainRequest() || (!$response->isSuccessful() && !$response->isRedirect())) {
            return;
        }

        // API reads can be polling, and refreshes can run without any user interaction.
        $path = $request->getPathInfo();
        $web = str_starts_with($path, '/admin/') || $path === '/superadmin'
            || in_array($request->attributes->get('_route'), ['app_login', 'app_invite_accept', 'app_register_invited'], true);
        $apiWrite = str_starts_with($path, '/api/') && !$request->isMethodSafe()
            && !in_array($path, ['/api/token/refresh', '/api/logout'], true);
        if ((!$web && !$apiWrite) || $request->isMethod('HEAD') || $request->isMethod('OPTIONS')) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof User || !$user->isActive() || !$user->isVerified() || $user->wasActiveToday()) {
            return;
        }

        // A conditional update avoids flushing unrelated form changes or writing twice on concurrent requests.
        $today = date('Y-m-d');
        $this->connection->executeStatement(
            'UPDATE user SET last_active_date = ? WHERE id = ? AND deactivated = 0 AND (last_active_date IS NULL OR last_active_date < ?)',
            [$today, $user->getId(), $today],
        );
    }
}
