<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Exception\ReservationRefusedException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * One FIFO queue per edition. A reservation is PENDING until a copy is assigned to it, IN_TRANSIT while that copy
 * travels to the pickup site, READY while it is held there, then FULFILLED (borrowed), CANCELLED or EXPIRED.
 */
final class ReservationService
{
    use TransactionalTrait;

    private const ACTIVE = [ReservationStatus::Pending, ReservationStatus::InTransit, ReservationStatus::Ready];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CopyAllocator $allocator,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Joins the queue of the edition. When a copy is on the shelf only at the other site, it is assigned at once
     * and sent to the pickup site.
     */
    public function reserve(Member $member, Edition $edition, Site $pickupSite): Reservation
    {
        return $this->transactional(function () use ($member, $edition, $pickupSite): Reservation {
            $this->lock($member);
            $today = $this->clock->now()->setTime(0, 0);

            $plan = $member->getActiveSubscription($today)?->getPlan()
                ?? throw new ReservationRefusedException('Réservation impossible : l\'adhérent n\'a pas d\'abonnement actif.');
            if ($this->countActiveReservations($member, $edition) > 0) {
                throw new ReservationRefusedException('L\'adhérent a déjà une réservation en cours pour cette édition.');
            }
            if ($this->isBorrowing($member, $edition)) {
                throw new ReservationRefusedException('L\'adhérent a déjà cette édition en prêt.');
            }
            if ($this->countActiveReservations($member) >= $plan->getMaxReservations()) {
                throw new ReservationRefusedException(sprintf('Quota de réservations atteint (%d pour la formule %s).', $plan->getMaxReservations(), $plan->getName()));
            }

            $circulating = $this->circulatingCopies($edition);
            if ([] === $circulating) {
                throw new ReservationRefusedException('Aucun exemplaire de cette édition n\'est empruntable (tous perdus ou retirés).');
            }
            foreach ($circulating as $copy) {
                if (CopyStatus::Available === $copy->getStatus() && $copy->getCurrentSite()->getId() === $pickupSite->getId()) {
                    throw new ReservationRefusedException(sprintf('Un exemplaire est disponible en rayon à %s (%s) : il suffit de l\'emprunter.', $pickupSite->getName(), $copy->getBarcode()));
                }
            }

            $reservation = (new Reservation())
                ->setMember($member)
                ->setEdition($edition)
                ->setPickupSite($pickupSite)
                ->setCreatedAt($this->clock->now())
                ->setStatus(ReservationStatus::Pending);
            $this->em->persist($reservation);

            // Available only at the other site: take it now, under lock (someone may borrow it meanwhile).
            foreach ($circulating as $copy) {
                if (CopyStatus::Available !== $copy->getStatus()) {
                    continue;
                }
                $this->lock($copy);
                if (CopyStatus::Available === $copy->getStatus() && $copy->getCurrentSite()->getId() !== $pickupSite->getId()) {
                    $reservation->setCopy($copy)->setStatus(ReservationStatus::InTransit);
                    $this->allocator->requestTransfer($copy, $pickupSite, TransferReason::Reservation, $reservation);
                    break;
                }
            }

            return $reservation;
        });
    }

    /** A held copy is given to the next member in the queue; a copy in transit is reallocated when received. */
    public function cancel(Reservation $reservation): void
    {
        $this->transactional(function () use ($reservation): void {
            $this->lockReservation($reservation);
            if (!\in_array($reservation->getStatus(), self::ACTIVE, true)) {
                throw new ReservationRefusedException(sprintf('Cette réservation n\'est plus active (%s).', $reservation->getStatus()->label()));
            }

            $wasReady = ReservationStatus::Ready === $reservation->getStatus();
            $reservation->setStatus(ReservationStatus::Cancelled);
            if ($wasReady) {
                $this->allocator->allocate($reservation->getCopy(), $reservation->getCopy()->getCurrentSite());
            }
        });
    }

    /**
     * Holds whose holdUntil has passed: EXPIRED, and the copy goes to the next member or back on the shelf.
     * One transaction per reservation, so a long run never blocks the desk.
     *
     * @return int number of expired reservations
     */
    public function expireHolds(): int
    {
        $today = $this->clock->now()->setTime(0, 0);
        $overdue = $this->em->createQuery(
            'SELECT r FROM App\Entity\Reservation r WHERE r.status = :ready AND r.holdUntil < :today ORDER BY r.holdUntil ASC, r.id ASC'
        )
            ->setParameter('ready', ReservationStatus::Ready)
            ->setParameter('today', $today, 'date_immutable')
            ->getResult();

        $expired = 0;
        foreach ($overdue as $reservation) {
            $expired += $this->transactional(function () use ($reservation, $today): int {
                $this->lockReservation($reservation);
                if (ReservationStatus::Ready !== $reservation->getStatus() || $reservation->getHoldUntil() >= $today) {
                    return 0; // picked up or cancelled meanwhile
                }

                $reservation->setStatus(ReservationStatus::Expired);
                $this->allocator->allocate($reservation->getCopy(), $reservation->getCopy()->getCurrentSite());

                return 1;
            });
        }

        return $expired;
    }

    /** Lock order: member → assigned copy → the reservation itself (then the queue, in allocate()). */
    private function lockReservation(Reservation $reservation): void
    {
        $this->lock($reservation->getMember());
        if (null !== $reservation->getCopy()) {
            $this->lock($reservation->getCopy());
        }
        $this->em->refresh($reservation, LockMode::PESSIMISTIC_WRITE);
    }

    private function countActiveReservations(Member $member, ?Edition $edition = null): int
    {
        $query = $this->em->createQueryBuilder()
            ->select('COUNT(r.id)')
            ->from(Reservation::class, 'r')
            ->where('r.member = :member AND r.status IN (:active)')
            ->setParameter('member', $member)
            ->setParameter('active', self::ACTIVE);
        if (null !== $edition) {
            $query->andWhere('r.edition = :edition')->setParameter('edition', $edition);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }

    private function isBorrowing(Member $member, Edition $edition): bool
    {
        return (int) $this->em->createQuery(
            'SELECT COUNT(l.id) FROM App\Entity\Loan l JOIN l.copy c WHERE l.member = :member AND l.status = :ongoing AND c.edition = :edition'
        )
            ->setParameter('member', $member)
            ->setParameter('ongoing', LoanStatus::Ongoing)
            ->setParameter('edition', $edition)
            ->getSingleScalarResult() > 0;
    }

    /** @return list<Copy> copies that can still be lent (not lost nor withdrawn) */
    private function circulatingCopies(Edition $edition): array
    {
        return $this->em->createQuery(
            'SELECT c FROM App\Entity\Copy c WHERE c.edition = :edition AND c.status NOT IN (:gone) ORDER BY c.id ASC'
        )
            ->setParameter('edition', $edition)
            ->setParameter('gone', [CopyStatus::Lost, CopyStatus::Withdrawn])
            ->getResult();
    }
}
