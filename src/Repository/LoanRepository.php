<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Enum\LoanStatus;
use App\Pagination\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Loan>
 */
class LoanRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Loan::class);
    }

    /** Earliest due date among the ongoing loans of an edition (« retour prévu le… »). */
    public function nextDueOn(Edition $edition): ?\DateTimeImmutable
    {
        $dueOn = $this->getEntityManager()->createQuery(
            'SELECT MIN(l.dueOn) FROM App\Entity\Loan l JOIN l.copy c WHERE c.edition = :edition AND l.status = :ongoing'
        )
            ->setParameter('edition', $edition)
            ->setParameter('ongoing', LoanStatus::Ongoing->value)
            ->getSingleScalarResult();

        return null === $dueOn ? null : new \DateTimeImmutable($dueOn);
    }

    /**
     * Ongoing loans of a member, soonest due first, with their copy and edition.
     *
     * @return list<Loan>
     */
    public function findOngoingFor(Member $member): array
    {
        return $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 's')
            ->join('l.copy', 'c')
            ->join('c.edition', 'e')
            ->join('l.checkoutSite', 's')
            ->where('l.member = :member AND l.status = :ongoing')
            ->setParameter('member', $member)
            ->setParameter('ongoing', LoanStatus::Ongoing->value)
            ->orderBy('l.dueOn', 'ASC')
            ->addOrderBy('l.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Past loans of a member (returned or lost), most recent first.
     *
     * @return Page<Loan>
     */
    public function historyFor(Member $member, int $page, int $perPage = 20): Page
    {
        $qb = $this->createQueryBuilder('l')
            ->addSelect('c', 'e')
            ->join('l.copy', 'c')
            ->join('c.edition', 'e')
            ->where('l.member = :member AND l.status <> :ongoing')
            ->setParameter('member', $member)
            ->setParameter('ongoing', LoanStatus::Ongoing->value)
            ->orderBy('l.loanedAt', 'DESC')
            ->addOrderBy('l.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)
            ->setMaxResults($perPage);
        $paginator = new Paginator($qb, fetchJoinCollection: false);

        return new Page(iterator_to_array($paginator, false), $page, $perPage, \count($paginator));
    }
}
