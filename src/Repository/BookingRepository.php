<?php

namespace App\Repository;

use App\Entity\Booking;
use App\Entity\Car;
use DateTimeInterface;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\ORM\ORMException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Booking>
 *
 * @method null|Booking find($id, $lockMode = null, $lockVersion = null)
 * @method null|Booking findOneBy(array $criteria, array $orderBy = null)
 * @method Booking[]    findAll()
 * @method Booking[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class BookingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Booking::class);
    }

    /**
     * @throws ORMException
     * @throws OptimisticLockException
     */
    public function add(Booking $entity, bool $flush = true): void
    {
        $em = $this->getEntityManager();
        $em->persist($entity);
        if ($flush) {
            $em->flush();
        }
    }

    /**
     * @throws ORMException
     * @throws OptimisticLockException
     */
    public function remove(Booking $entity, bool $flush = true): void
    {
        $em = $this->getEntityManager();
        $em->remove($entity);
        if ($flush) {
            $em->flush();
        }
    }

    /**
     * @return Booking[]
     */
    public function findUpcomingByCar(Car $car, DateTimeInterface $from, int $limit): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.car = :car')
            ->andWhere('b.startDate >= :fromDate')
            ->setParameter('car', $car)
            ->setParameter('fromDate', $from)
            ->orderBy('b.startDate', \SortDirection::Ascending)
            ->addOrderBy('b.id', \SortDirection::Ascending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Booking[]
     */
    public function findOverlappingBookings(Car $car, DateTimeInterface $startDate, DateTimeInterface $endDate, ?Booking $exclude = null): array
    {
        $qb = $this->createQueryBuilder('b')
            ->andWhere('b.car = :car')
            ->andWhere('b.startDate < :endDate')
            ->andWhere('b.endDate > :startDate')
            ->setParameter('car', $car)
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->orderBy('b.startDate', \SortDirection::Ascending)
            ->addOrderBy('b.id', \SortDirection::Ascending);

        if ($exclude?->getId() !== null) {
            $qb
                ->andWhere('b.id != :excludeId')
                ->setParameter('excludeId', $exclude->getId());
        }

        return $qb->getQuery()->getResult();
    }
}
