<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Fine;
use App\Entity\Member;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Fine>
 */
class FineRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Fine::class);
    }

    /**
     * Fines of a member: unpaid first, then the most recent.
     *
     * @return list<Fine>
     */
    public function findFor(Member $member): array
    {
        return $this->createQueryBuilder('f')
            ->addSelect('l', 'c', 'e', 'CASE WHEN f.paidAt IS NULL AND f.waivedAt IS NULL THEN 0 ELSE 1 END AS HIDDEN settled')
            ->leftJoin('f.loan', 'l')
            ->leftJoin('l.copy', 'c')
            ->leftJoin('c.edition', 'e')
            ->where('f.member = :member')
            ->setParameter('member', $member)
            ->addOrderBy('settled', 'ASC')
            ->addOrderBy('f.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /** Total of the fines neither paid nor waived, in cents. */
    public function unpaidTotalFor(Member $member): int
    {
        return (int) $this->getEntityManager()->createQuery(
            'SELECT COALESCE(SUM(f.amountCents), 0) FROM App\Entity\Fine f WHERE f.member = :member AND f.paidAt IS NULL AND f.waivedAt IS NULL'
        )
            ->setParameter('member', $member)
            ->getSingleScalarResult();
    }
}
