<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Contribution;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Contribution>
 */
class ContributionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Contribution::class);
    }

    /**
     * Names credited on each work (authors, directors…), in display order. One query for a whole result page.
     *
     * @param list<int> $workIds
     *
     * @return array<int, list<string>> work id => contributor names
     */
    public function namesByWork(array $workIds): array
    {
        if ([] === $workIds) {
            return [];
        }

        /** @var list<Contribution> $contributions */
        $contributions = $this->createQueryBuilder('c')
            ->addSelect('k')
            ->join('c.contributor', 'k')
            ->where('c.work IN (:ids)')
            ->setParameter('ids', $workIds)
            ->orderBy('c.position', 'ASC')
            ->addOrderBy('c.id', 'ASC')
            ->getQuery()
            ->getResult();

        $names = [];
        foreach ($contributions as $contribution) {
            $name = $contribution->getContributor()->getFullName();
            $workId = $contribution->getWork()->getId();
            if (!\in_array($name, $names[$workId] ?? [], true)) {
                $names[$workId][] = $name;
            }
        }

        return $names;
    }
}
