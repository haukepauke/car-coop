<?php

namespace App\Repository;

use App\Entity\Car;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\ORM\ORMException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Car>
 *
 * @method null|Car find($id, $lockMode = null, $lockVersion = null)
 * @method null|Car findOneBy(array $criteria, array $orderBy = null)
 * @method Car[]    findAll()
 * @method Car[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class CarRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Car::class);
    }

    /** @return list<array{id: int, name: string}> */
    public function boardChoices(): array
    {
        return $this->createQueryBuilder('car')
            ->select('car.id, car.name')
            ->orderBy('car.name', \SortDirection::Ascending)
            ->addOrderBy('car.id', \SortDirection::Ascending)
            ->getQuery()->getArrayResult();
    }

    /**
     * @throws ORMException
     * @throws OptimisticLockException
     */
    public function add(Car $entity, bool $flush = true): void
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
    public function remove(Car $entity, bool $flush = true): void
    {
        $em = $this->getEntityManager();
        $em->remove($entity);
        if ($flush) {
            $em->flush();
        }
    }

    // /**
    //  * @return Car[] Returns an array of Car objects
    //  */
    public function findAllForUser($user)
    {
        return $this->createQueryBuilder('car')
            ->join('car.userTypes', 'ut')
            ->join('ut.users', 'u')
            ->andWhere('ut.active = true')
            ->andWhere('u = :user')
            ->setParameter('user', $user)
            ->orderBy('car.id', \SortDirection::Ascending)
            ->getQuery()
            ->getResult()
        ;
    }

    /*
    public function findOneBySomeFieldu($value): ?Car
    {
        return $this->createQueryBuilder('c')
            ->andWhere('c.exampleField = :val')
            ->setParameter('val', $value)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
    */
}
