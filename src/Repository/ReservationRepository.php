<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /** Length of the waiting queue of an edition (reservations not yet given a copy). */
    public function countPending(Edition $edition): int
    {
        return (int) $this->getEntityManager()->createQuery(
            'SELECT COUNT(r.id) FROM App\Entity\Reservation r WHERE r.edition = :edition AND r.status = :pending'
        )
            ->setParameter('edition', $edition)
            ->setParameter('pending', ReservationStatus::Pending->value)
            ->getSingleScalarResult();
    }

    /**
     * Active reservations of a member, with their position in the queue of their edition (PENDING only: 1 = next
     * served). The position is computed (FIFO on createdAt, then id), never stored.
     *
     * @return list<array{reservation: Reservation, position: int|null}>
     */
    public function findActiveWithPositionFor(Member $member): array
    {
        $rows = $this->getEntityManager()->createQuery(
            'SELECT r, e, s,
                    (SELECT COUNT(q.id) FROM App\Entity\Reservation q
                     WHERE q.edition = r.edition AND q.status = :pending
                       AND (q.createdAt < r.createdAt OR (q.createdAt = r.createdAt AND q.id < r.id))) AS ahead
             FROM App\Entity\Reservation r
             JOIN r.edition e
             JOIN r.pickupSite s
             WHERE r.member = :member AND r.status IN (:active)
             ORDER BY r.createdAt ASC, r.id ASC'
        )
            ->setParameter('member', $member)
            ->setParameter('pending', ReservationStatus::Pending->value)
            ->setParameter('active', array_map(static fn (ReservationStatus $s): string => $s->value, ReservationStatus::active()))
            ->getResult();

        return array_map(static fn (array $row): array => [
            'reservation' => $row[0],
            'position' => ReservationStatus::Pending === $row[0]->getStatus() ? (int) $row['ahead'] + 1 : null,
        ], $rows);
    }
}
