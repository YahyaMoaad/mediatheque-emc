<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Edition;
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
}
