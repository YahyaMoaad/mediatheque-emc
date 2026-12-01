<?php

declare(strict_types=1);

namespace App\Repository;

use App\Catalogue\CatalogueQuery;
use App\Entity\Edition;
use App\Enum\CopyStatus;
use App\Pagination\Page;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Edition>
 */
class EditionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Edition::class);
    }

    /**
     * Public catalogue search. A text that looks like an ISBN is matched on the ISBN (prefix); otherwise every word
     * must appear in the edition title, the work title or original title, or the name of a contributor credited on
     * the work or on the edition. Lost and withdrawn copies do not count for the site filter.
     *
     * @return Page<Edition>
     */
    public function search(CatalogueQuery $query, int $perPage = 20): Page
    {
        $qb = $this->createQueryBuilder('e')
            ->addSelect('w', 'p')
            ->join('e.work', 'w')
            ->leftJoin('e.publisher', 'p')
            ->orderBy('e.title', 'ASC')
            ->addOrderBy('e.publishedYear', 'DESC')
            ->addOrderBy('e.id', 'ASC');

        if (null !== $isbn = $query->isbn()) {
            $qb->andWhere('e.isbn13 LIKE :isbn')->setParameter('isbn', $isbn.'%');
        } else {
            foreach ($query->words() as $i => $word) {
                $qb->andWhere(sprintf(
                    'e.title LIKE :w%1$d OR w.title LIKE :w%1$d OR w.originalTitle LIKE :w%1$d OR EXISTS (
                        SELECT 1 FROM App\Entity\Contribution c%1$d JOIN c%1$d.contributor k%1$d
                        WHERE (c%1$d.work = w OR c%1$d.edition = e)
                          AND (k%1$d.lastName LIKE :w%1$d OR k%1$d.firstName LIKE :w%1$d)
                    )',
                    $i,
                ))->setParameter('w'.$i, '%'.addcslashes($word, '%_\\').'%');
            }
        }

        if (null !== $query->type) {
            $qb->andWhere('e.mediaType = :type')->setParameter('type', $query->type);
        }
        if (null !== $query->siteId) {
            $qb->andWhere('EXISTS (SELECT 1 FROM App\Entity\Copy sc WHERE sc.edition = e AND sc.currentSite = :site AND sc.status NOT IN (:gone))')
                ->setParameter('site', $query->siteId)
                ->setParameter('gone', [CopyStatus::Lost->value, CopyStatus::Withdrawn->value]);
        }

        $qb->setFirstResult(($query->page - 1) * $perPage)->setMaxResults($perPage);
        $paginator = new Paginator($qb, fetchJoinCollection: false);

        return new Page(iterator_to_array($paginator, false), $query->page, $perPage, \count($paginator));
    }

    /**
     * The other editions of the same work.
     *
     * @return list<Edition>
     */
    public function findOtherEditions(Edition $edition): array
    {
        return $this->createQueryBuilder('e')
            ->addSelect('p')
            ->leftJoin('e.publisher', 'p')
            ->where('e.work = :work AND e <> :edition')
            ->setParameter('work', $edition->getWork())
            ->setParameter('edition', $edition)
            ->orderBy('e.publishedYear', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
