<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Enum\CopyStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Copy>
 */
class CopyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Copy::class);
    }

    /**
     * Where the copies of an edition are, per site (every site is listed, even without copies).
     * Lost and withdrawn copies are not counted.
     *
     * @return list<array{siteId: int, siteName: string, total: int, available: int, onLoan: int}>
     */
    public function availabilityBySite(Edition $edition): array
    {
        $rows = $this->getEntityManager()->createQuery(
            'SELECT s.id AS siteId, s.name AS siteName,
                    COUNT(c.id) AS total,
                    COALESCE(SUM(CASE WHEN c.status = :available THEN 1 ELSE 0 END), 0) AS available,
                    COALESCE(SUM(CASE WHEN c.status = :onLoan THEN 1 ELSE 0 END), 0) AS onLoan
             FROM App\Entity\Site s
             LEFT JOIN App\Entity\Copy c WITH c.currentSite = s AND c.edition = :edition AND c.status NOT IN (:gone)
             GROUP BY s.id, s.name
             ORDER BY s.name ASC'
        )
            ->setParameter('edition', $edition)
            ->setParameter('available', CopyStatus::Available->value)
            ->setParameter('onLoan', CopyStatus::OnLoan->value)
            ->setParameter('gone', [CopyStatus::Lost->value, CopyStatus::Withdrawn->value])
            ->getArrayResult();

        return array_map(static fn (array $r): array => [
            'siteId' => (int) $r['siteId'],
            'siteName' => $r['siteName'],
            'total' => (int) $r['total'],
            'available' => (int) $r['available'],
            'onLoan' => (int) $r['onLoan'],
        ], $rows);
    }

    /**
     * Number of copies on the shelf (any site) for each edition.
     *
     * @param list<int> $editionIds
     *
     * @return array<int, int> edition id => available copies
     */
    public function countAvailableByEdition(array $editionIds): array
    {
        if ([] === $editionIds) {
            return [];
        }

        $rows = $this->getEntityManager()->createQuery(
            'SELECT IDENTITY(c.edition) AS editionId, COUNT(c.id) AS available
             FROM App\Entity\Copy c
             WHERE c.edition IN (:ids) AND c.status = :available
             GROUP BY c.edition'
        )
            ->setParameter('ids', $editionIds)
            ->setParameter('available', CopyStatus::Available->value)
            ->getArrayResult();

        return array_column(array_map(static fn (array $r): array => [(int) $r['editionId'], (int) $r['available']], $rows), 1, 0);
    }
}
