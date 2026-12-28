<?php

namespace App\Repository;

use App\Entity\Invitation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\ORM\ORMException;
use Doctrine\ORM\QueryBuilder;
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

    /**
     * Invitations still waiting for an answer: status 'new' and created (or resent) within Invitation::VALID_FOR.
     * An older one keeps status 'new' but is no longer pending: its link is dead and it does not block a new one.
     */
    private function pending(string $alias = 'i'): QueryBuilder
    {
        return $this->createQueryBuilder($alias)
            ->andWhere($alias . '.status = :status')
            ->andWhere($alias . '.createdAt > :since')
            ->setParameter('status', 'new')
            ->setParameter('since', new \DateTimeImmutable('-' . Invitation::VALID_FOR));
    }

    public function findByCar($car)
    {
        return $this->pending()
            ->join('i.userType', 'ut')
            ->andWhere('ut.car = :val')
            ->setParameter('val', $car)
            ->orderBy('i.id', \SortDirection::Ascending)
            ->setMaxResults(100)
            ->getQuery()
            ->getResult()
        ;
    }

    public function hasPendingForEmailAndCar(string $email, $car): bool
    {
        return (int) $this->pending()
            ->select('COUNT(i.id)')
            ->join('i.userType', 'ut')
            ->andWhere('i.email = :email')
            ->andWhere('ut.car = :car')
            ->setParameter('email', $email)
            ->setParameter('car', $car)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function findOneByHash($hash)
    {
        return $this->pending()
            ->andWhere('i.hash = :val')
            ->setParameter('val', $hash)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }
}
