<?php

namespace App\Repository;

use App\Entity\Invitation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\ORM\ORMException;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invitation>
 *
 * @method null|Invitation find($id, $lockMode = null, $lockVersion = null)
 * @method null|Invitation findOneBy(array $criteria, array $orderBy = null)
 * @method Invitation[]    findAll()
 * @method Invitation[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class InvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invitation::class);
    }

    /**
     * @throws ORMException
     * @throws OptimisticLockException
     */
    public function add(Invitation $entity, bool $flush = true): void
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
    public function remove(Invitation $entity, bool $flush = true): void
    {
        $em = $this->getEntityManager();
        $em->remove($entity);
        if ($flush) {
            $em->flush();
        }
    }

    public function findByCar($car)
    {
        return $this->createQueryBuilder('i')
            ->join('i.userType', 'ut')
            ->andWhere('ut.car = :val')
            ->andWhere('i.status = :status')
            ->setParameter('val', $car)
            ->setParameter('status', 'new')
            ->orderBy('i.id', 'ASC')
            ->setMaxResults(100)
            ->getQuery()
            ->getResult()
        ;
    }

    public function hasPendingForEmailAndCar(string $email, $car): bool
    {
        return (int) $this->createQueryBuilder('i')
            ->select('COUNT(i.id)')
            ->join('i.userType', 'ut')
            ->andWhere('i.email = :email')
            ->andWhere('ut.car = :car')
            ->andWhere('i.status = :status')
            ->setParameter('email', $email)
            ->setParameter('car', $car)
            ->setParameter('status', 'new')
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function findOneByHash($hash)
    {
        return $this->createQueryBuilder('i')
            ->andWhere('i.hash = :val')
            ->andWhere('i.status = :status')
            ->andWhere('i.createdAt > :since')
            ->setParameter('val', $hash)
            ->setParameter('status', 'new')
            ->setParameter('since', new \DateTimeImmutable('-' . Invitation::VALID_FOR))
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
}
