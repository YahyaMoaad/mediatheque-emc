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
use App\Exception\TransferException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Movement of copies between the two sites: REQUESTED → IN_TRANSIT (shipped) → RECEIVED.
 */
final class TransferService
{
    use TransactionalTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CopyAllocator $allocator,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Send a copy on the shelf to the other site (rebalancing, return to its owning site). */
    public function request(Copy $copy, Site $to, TransferReason $reason = TransferReason::Rebalancing): Transfer
    {
        return $this->transactional(function () use ($copy, $to, $reason): Transfer {
            $this->lock($copy);
            if (CopyStatus::Available !== $copy->getStatus()) {
                throw new TransferException(sprintf('Seul un exemplaire disponible en rayon peut être transféré (statut actuel : %s).', $copy->getStatus()->label()));
            }
            if ($copy->getCurrentSite()?->getId() === $to->getId()) {
                throw new TransferException(sprintf('L\'exemplaire se trouve déjà à %s.', $to->getName()));
            }

            return $this->allocator->requestTransfer($copy, $to, $reason);
        });
    }

    public function ship(Transfer $transfer): void
    {
        $this->transactional(function () use ($transfer): void {
            $this->lock($transfer->getCopy());
            $this->em->refresh($transfer, LockMode::PESSIMISTIC_WRITE);
            if (TransferStatus::Requested !== $transfer->getStatus()) {
                throw new TransferException(sprintf('Seul un transfert demandé peut être expédié (statut actuel : %s).', $transfer->getStatus()->label()));
            }

            $transfer->setStatus(TransferStatus::InTransit)->setShippedAt($this->clock->now());
        });
    }

    /**
     * The copy arrives at the destination. If it travelled for a reservation still waiting for it, it is held
     * for that member; otherwise (reservation cancelled meanwhile, rebalancing) it goes through the queue.
     *
     * @return Reservation|null the reservation the copy is now held for
     */
    public function receive(Transfer $transfer): ?Reservation
    {
        return $this->transactional(function () use ($transfer): ?Reservation {
            $reservation = $transfer->getReservation();
            if (null !== $reservation) {
                $this->lock($reservation->getMember());
            }
            $copy = $transfer->getCopy();
            $this->lock($copy);
            $this->em->refresh($transfer, LockMode::PESSIMISTIC_WRITE);
            if (TransferStatus::InTransit !== $transfer->getStatus()) {
                throw new TransferException(sprintf('Seul un transfert expédié peut être réceptionné (statut actuel : %s).', $transfer->getStatus()->label()));
            }

            $transfer->setStatus(TransferStatus::Received)->setReceivedAt($this->clock->now());
            $copy->setCurrentSite($transfer->getToSite());

            if (null !== $reservation) {
                $this->em->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
                if (ReservationStatus::InTransit === $reservation->getStatus() && $reservation->getCopy() === $copy) {
                    $this->allocator->hold($reservation, $copy);

                    return $reservation;
                }
            }

            return $this->allocator->allocate($copy, $transfer->getToSite());
        });
    }
}
