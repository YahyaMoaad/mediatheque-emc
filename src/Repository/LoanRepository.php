<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Loan;
use App\Enum\LoanStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
}
