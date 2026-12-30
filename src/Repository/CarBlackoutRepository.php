<?php

namespace App\Repository;

use App\Entity\Car;
use App\Entity\CarBlackout;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CarBlackout>
 */
class CarBlackoutRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CarBlackout::class);
    }

    /**
     * Blackouts of the car that overlap the given period (a blackout ends at 23:59:59 of its last day, so a booking starting in that last second still overlaps; a booking ending exactly when a blackout starts does not).
     *
     * @return CarBlackout[]
     */
    public function findOverlapping(Car $car, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.car = :car')
            ->andWhere('b.startDate < :end')
            ->andWhere('b.endDate >= :start')
            ->setParameter('car', $car)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('b.startDate', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return CarBlackout[]
     */
    public function findByCar(Car $car): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.car = :car')
            ->setParameter('car', $car)
            ->orderBy('b.startDate', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Blackouts that end today or later, for the settings page.
     *
     * @return CarBlackout[]
     */
    public function findCurrentAndUpcoming(Car $car): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.car = :car')
            ->andWhere('b.endDate >= :today')
            ->setParameter('car', $car)
            ->setParameter('today', new \DateTimeImmutable('today'))
            ->orderBy('b.startDate', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }
}
