<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\CopyIncident;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\FineType;
use App\Enum\IncidentType;
use App\Enum\LoanStatus;
use App\Enum\PhysicalState;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Exception\IncidentRefusedException;
use App\Util\Money;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;

/**
 * Losses and damage, declared by a librarian. Each one is traced as a CopyIncident.
 */
final class IncidentService
{
    use TransactionalTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * The copy is LOST. If it was on loan, the loan is LOST too and the borrower owes the replacement price.
     * A reservation that was waiting for this very copy goes back to PENDING, keeping its place in the queue.
     */
    public function declareLost(Copy $copy, string $description): CopyIncident
    {
        return $this->transactional(function () use ($copy, $description): CopyIncident {
            $loan = $this->lockCopyAndLoan($copy);

            $incident = $this->newIncident($copy, IncidentType::Lost, $description, $loan);
            if (null !== $loan) {
                $loan->setStatus(LoanStatus::Lost);
                if ($copy->getReplacementPriceCents() > 0) {
                    $incident->setFine($this->newFine($loan, FineType::Lost, $copy->getReplacementPriceCents()));
                }
            }

            $reservation = $this->reservationWaitingFor($copy);
            if (null !== $reservation) {
                $reservation->setStatus(ReservationStatus::Pending)->setCopy(null)->setReadyAt(null)->setHoldUntil(null);
            }
            foreach ($this->openTransfers($copy) as $transfer) {
                $transfer->setStatus(TransferStatus::Cancelled);
            }
            $copy->setStatus(CopyStatus::Lost);

            return $incident;
        });
    }

    /**
     * The copy is DAMAGED (it may still be lent). A fine may be charged to the current borrower:
     * its amount is set by the librarian and cannot exceed the replacement price.
     */
    public function declareDamage(Copy $copy, string $description, ?int $fineCents = null): CopyIncident
    {
        return $this->transactional(function () use ($copy, $description, $fineCents): CopyIncident {
            $loan = $this->lockCopyAndLoan($copy);
            $charged = null !== $fineCents && $fineCents > 0;
            if ($charged && null === $loan) {
                throw new IncidentRefusedException('Pénalité impossible : l\'exemplaire n\'est pas en prêt, il n\'y a pas d\'emprunteur à facturer.');
            }
            if ($charged && $fineCents > $copy->getReplacementPriceCents()) {
                throw new IncidentRefusedException(sprintf('Le montant de la pénalité dépasse le prix de remplacement (%s).', Money::format($copy->getReplacementPriceCents())));
            }

            $incident = $this->newIncident($copy, IncidentType::Damaged, $description, $loan);
            if ($charged) {
                $incident->setFine($this->newFine($loan, FineType::Damaged, $fineCents));
            }
            $copy->setPhysicalState(PhysicalState::Damaged);

            return $incident;
        });
    }

    /**
     * Locks member (if on loan) → copy → loan, then checks the copy is still in the collection.
     *
     * @return Loan|null the ongoing loan of the copy
     */
    private function lockCopyAndLoan(Copy $copy): ?Loan
    {
        $loan = $this->ongoingLoan($copy);
        if (null !== $loan) {
            $this->lock($loan->getMember());
        }
        $this->lock($copy);
        if (null !== $loan) {
            $this->em->refresh($loan, LockMode::PESSIMISTIC_WRITE);
            $loan = LoanStatus::Ongoing === $loan->getStatus() ? $loan : null;
        }

        if (\in_array($copy->getStatus(), [CopyStatus::Lost, CopyStatus::Withdrawn], true)) {
            throw new IncidentRefusedException(sprintf('L\'exemplaire %s est déjà %s.', $copy->getBarcode(), mb_strtolower($copy->getStatus()->label())));
        }

        return $loan;
    }

    private function newIncident(Copy $copy, IncidentType $type, string $description, ?Loan $loan): CopyIncident
    {
        if ('' === trim($description)) {
            throw new IncidentRefusedException('Décrivez l\'incident (circonstances, état constaté).');
        }

        $incident = (new CopyIncident())
            ->setCopy($copy)
            ->setLoan($loan)
            ->setType($type)
            ->setDescription(trim($description))
            ->setDeclaredAt($this->clock->now());
        $this->em->persist($incident);

        return $incident;
    }

    private function newFine(Loan $loan, FineType $type, int $amountCents): Fine
    {
        $fine = (new Fine())
            ->setMember($loan->getMember())
            ->setLoan($loan)
            ->setType($type)
            ->setAmountCents($amountCents)
            ->setCreatedAt($this->clock->now());
        $this->em->persist($fine);

        return $fine;
    }

    private function ongoingLoan(Copy $copy): ?Loan
    {
        return $this->em->createQuery('SELECT l FROM App\Entity\Loan l WHERE l.copy = :copy AND l.status = :ongoing')
            ->setParameter('copy', $copy)
            ->setParameter('ongoing', LoanStatus::Ongoing)
            ->getOneOrNullResult();
    }

    private function reservationWaitingFor(Copy $copy): ?Reservation
    {
        return $this->em->createQuery('SELECT r FROM App\Entity\Reservation r WHERE r.copy = :copy AND r.status IN (:waiting)')
            ->setParameter('copy', $copy)
            ->setParameter('waiting', [ReservationStatus::InTransit, ReservationStatus::Ready])
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
    }

    /** @return list<Transfer> */
    private function openTransfers(Copy $copy): array
    {
        return $this->em->createQuery('SELECT t FROM App\Entity\Transfer t WHERE t.copy = :copy AND t.status IN (:open)')
            ->setParameter('copy', $copy)
            ->setParameter('open', [TransferStatus::Requested, TransferStatus::InTransit])
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getResult();
    }
}
