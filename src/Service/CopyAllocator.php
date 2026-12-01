<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Where a free copy goes next: to the first member waiting for its edition (FIFO), else back on the shelf.
 *
 * Shared by the loan, reservation, transfer and incident services. Its methods never open a transaction:
 * the caller runs them inside its own, after locking the member and the copy (see TransactionalTrait).
 */
final class CopyAllocator
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        #[Autowire(param: 'app.hold_days')]
        private readonly int $holdDays,
    ) {
    }

    /**
     * The copy is free at $site (returned, received, or released by an expired or cancelled hold).
     * The first PENDING reservation of the edition gets it: held here if it is its pickup site, otherwise sent there.
     *
     * @return Reservation|null the reservation served, null if the copy went back on the shelf
     */
    public function allocate(Copy $copy, Site $site): ?Reservation
    {
        $copy->setCurrentSite($site);

        $next = $this->lockPendingQueue($copy)[0] ?? null;
        if (null === $next) {
            $copy->setStatus(CopyStatus::Available);

            return null;
        }

        if ($next->getPickupSite()?->getId() === $site->getId()) {
            $this->hold($next, $copy);
        } else {
            $next->setCopy($copy)->setStatus(ReservationStatus::InTransit);
            $this->requestTransfer($copy, $next->getPickupSite(), TransferReason::Reservation, $next);
        }

        return $next;
    }

    /** The copy is at the pickup site: it waits for the member until holdUntil (calendar days). */
    public function hold(Reservation $reservation, Copy $copy): void
    {
        $now = $this->clock->now();
        $reservation
            ->setCopy($copy)
            ->setStatus(ReservationStatus::Ready)
            ->setReadyAt($now)
            ->setHoldUntil($now->setTime(0, 0)->modify(sprintf('+%d days', $this->holdDays)));
        $copy->setStatus(CopyStatus::OnHold);
    }

    public function requestTransfer(Copy $copy, Site $to, TransferReason $reason, ?Reservation $reservation = null): Transfer
    {
        $transfer = (new Transfer())
            ->setCopy($copy)
            ->setFromSite($copy->getCurrentSite())
            ->setToSite($to)
            ->setReason($reason)
            ->setReservation($reservation)
            ->setStatus(TransferStatus::Requested)
            ->setRequestedAt($this->clock->now());
        $copy->setStatus(CopyStatus::InTransit);
        $this->em->persist($transfer);

        return $transfer;
    }

    /**
     * PENDING reservations of the copy's edition, in queue order, locked (FOR UPDATE) and reloaded.
     *
     * @return list<Reservation>
     */
    public function lockPendingQueue(Copy $copy): array
    {
        return $this->em->createQuery(
            'SELECT r FROM App\Entity\Reservation r
             WHERE r.edition = :edition AND r.status = :pending
             ORDER BY r.createdAt ASC, r.id ASC'
        )
            ->setParameter('edition', $copy->getEdition())
            ->setParameter('pending', ReservationStatus::Pending)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();
    }
}
