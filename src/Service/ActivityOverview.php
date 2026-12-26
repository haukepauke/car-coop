<?php

namespace App\Service;

use App\Entity\Car;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class ActivityOverview
{
    public const PERIODS = ['recent', 'quiet', 'dormant', 'unknown'];

    public function __construct(private readonly EntityManagerInterface $em) {}

    /** Only return fields safe to display. Hidden dates must not leak via sorting either. */
    public function rows(bool $users, string $filter, string $sort): array
    {
        $query = $users
            ? 'SELECT u.name, u.lastActiveDate AS activityDate FROM '.User::class.' u WHERE u.deactivated = false'
            : 'SELECT c.name, c.lastActivityDate AS activityDate, c.lastActivityType AS activityType,
                      COUNT(DISTINCT u.id) AS members
               FROM '.Car::class.' c
               LEFT JOIN c.userTypes g WITH g.active = true
               LEFT JOIN g.users u WITH u.deactivated = false AND u.isVerified = true
               GROUP BY c.id, c.name, c.lastActivityDate, c.lastActivityType';

        $today = new \DateTimeImmutable('today');
        $rows = [];
        foreach ($this->em->createQuery($query)->getResult() as $item) {
            $date = $item['activityDate'];
            $period = self::period($date, $today);
            if ($filter !== 'all' && $filter !== $period) {
                continue;
            }

            $detailed = !$users && $item['members'] >= 3 && $date !== null;
            $rows[] = [
                'name' => $item['name'],
                'period' => $period,
                'date' => $detailed ? $date : null,
                'type' => $detailed ? $item['activityType']?->value : null,
            ];
        }

        usort($rows, static function (array $a, array $b) use ($sort): int {
            if ($sort !== 'name') {
                $rank = array_search($a['period'], self::PERIODS, true) <=> array_search($b['period'], self::PERIODS, true);
                if ($rank && ($a['period'] === 'unknown' || $b['period'] === 'unknown')) {
                    return $rank;
                }
                $order = $rank ?: ($b['date'] <=> $a['date']);
                if ($order) {
                    return $sort === 'oldest' ? -$order : $order;
                }
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return $rows;
    }

    public static function period(?\DateTimeImmutable $date, \DateTimeImmutable $today): string
    {
        if (!$date) {
            return 'unknown';
        }
        $days = $today->diff($date)->days;

        return match (true) {
            $days <= 30 => 'recent',
            $days <= 90 => 'quiet',
            default => 'dormant',
        };
    }
}
