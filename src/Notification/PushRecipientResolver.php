<?php

namespace App\Notification;

use App\Entity\PushPreference;
use App\Entity\PushSubscription;
use App\Message\Event\PushEvent;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

final readonly class PushRecipientResolver
{
    public function __construct(private EntityManagerInterface $em) {}

    /** @return \Generator<array{PushSubscription, string}> */
    public function devices(PushEvent $event, NotificationType $type): \Generator
    {
        if (!$event->memberIds) {
            return;
        }

        $members = array_fill_keys($event->memberIds, true);
        $ids = $this->em->createQueryBuilder()
            ->select('s.installationId')
            ->from(PushSubscription::class, 's')
            ->where('s.enabled = true AND IDENTITY(s.user) IN (:members)')
            ->setParameter('members', $event->memberIds)
            ->getQuery()->getSingleColumnResult();

        // Recheck the current owner, membership and preferences immediately before each send.
        $query = $this->em->createQueryBuilder()
            ->select('s', 'u', 'c.name AS carName')
            ->from(PushSubscription::class, 's')
            ->join('s.user', 'u')
            ->join('u.userTypes', 'g')
            ->join('g.car', 'c')
            ->leftJoin(PushPreference::class, 'p', 'WITH', 'p.user = u AND p.type = :type')
            ->where('s.installationId = :id AND s.enabled = true')
            ->andWhere('u.deactivated = false AND u.isVerified = true')
            ->andWhere('g.active = true AND c.id = :car')
            ->andWhere('p.enabled IS NULL OR p.enabled = true')
            ->andWhere('u.id <> :actor OR p.includeOwn = true')
            ->setParameter('type', $type->value)
            ->setParameter('actor', $event->actorId ?? 0)
            ->setParameter('car', $event->scopeCarId)
            ->setMaxResults(1);
        if ($event->groupId !== null) {
            $query->andWhere('g.id = :groupId')->setParameter('groupId', $event->groupId);
        }

        foreach ($ids as $id) {
            $row = $query->setParameter('id', $id)->getQuery()
                ->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
            if ($row && isset($members[$row[0]->user->getId()])) {
                yield [$row[0], $row['carName']];
            }
        }
    }
}
