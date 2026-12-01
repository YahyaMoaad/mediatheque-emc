<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Copy;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\LoanRenewal;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Enum\CopyStatus;
use App\Enum\FineType;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use App\Exception\LoanRefusedException;
use App\Util\Money;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Checkout, return and renewal, each in one transaction with the member and the copy locked (in that order).
 */
final class LoanService
{
    use TransactionalTrait;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CopyAllocator $allocator,
        private readonly ClockInterface $clock,
        #[Autowire(param: 'app.fine_block_threshold_cents')]
        private readonly int $fineBlockThresholdCents,
    ) {
    }

    public function checkout(Member $member, Copy $copy, Site $site): Loan
    {
        return $this->transactional(function () use ($member, $copy, $site): Loan {
            $this->lock($member);
            $this->lock($copy);
            $now = $this->clock->now();
            $today = $now->setTime(0, 0);

            $plan = $member->getActiveSubscription($today)?->getPlan()
                ?? throw new LoanRefusedException('Prêt refusé : l\'adhérent n\'a pas d\'abonnement actif.');
            $unpaid = $this->unpaidFinesCents($member);
            if ($unpaid >= $this->fineBlockThresholdCents) {
                throw new LoanRefusedException(sprintf('Prêt refusé : %s de pénalités impayées (blocage à partir de %s).', Money::format($unpaid), Money::format($this->fineBlockThresholdCents)));
            }
            $ongoing = $this->countOngoingLoans($member);
            if ($ongoing >= $plan->getMaxLoans()) {
                throw new LoanRefusedException(sprintf('Prêt refusé : quota atteint (%d prêts en cours sur %d pour la formule %s).', $ongoing, $plan->getMaxLoans(), $plan->getName()));
            }

            $reservation = $this->checkCopyCanBeLent($copy, $member, $site);

            $loan = (new Loan())
                ->setCopy($copy)
                ->setMember($member)
                ->setCheckoutSite($site)
                ->setLoanedAt($now)
                ->setDueOn($today->modify(sprintf('+%d days', $plan->getLoanDays())));
            $copy->setStatus(CopyStatus::OnLoan);
            $reservation?->setStatus(ReservationStatus::Fulfilled);
            $this->em->persist($loan);

            return $loan;
        });
    }

    /**
     * Ends the loan at $site, charges the late fine if any, then gives the copy to the first member waiting.
     */
    public function return(Loan $loan, Site $site): ReturnOutcome
    {
        return $this->transactional(function () use ($loan, $site): ReturnOutcome {
            $this->lock($loan->getMember());
            $copy = $loan->getCopy();
            $this->lock($copy);
            $this->em->refresh($loan, LockMode::PESSIMISTIC_WRITE);
            if (LoanStatus::Ongoing !== $loan->getStatus()) {
                throw new LoanRefusedException(sprintf('Ce prêt n\'est pas en cours (%s).', $loan->getStatus()->label()));
            }

            $now = $this->clock->now();
            $loan->setReturnedAt($now)->setReturnSite($site)->setStatus(LoanStatus::Returned);
            $fine = $this->lateFine($loan, $now->setTime(0, 0));
            $reservation = $this->allocator->allocate($copy, $site);

            return new ReturnOutcome($loan, $fine, $reservation);
        });
    }

    /** Adds loanDays to the current due date (not to today). */
    public function renew(Loan $loan): Loan
    {
        return $this->transactional(function () use ($loan): Loan {
            $member = $loan->getMember();
            $this->lock($member);
            $this->lock($loan->getCopy());
            $waiting = \count($this->allocator->lockPendingQueue($loan->getCopy()));
            $this->em->refresh($loan, LockMode::PESSIMISTIC_WRITE);
            $today = $this->clock->now()->setTime(0, 0);

            if (LoanStatus::Ongoing !== $loan->getStatus()) {
                throw new LoanRefusedException(sprintf('Ce prêt n\'est pas en cours (%s).', $loan->getStatus()->label()));
            }
            $plan = $member->getActiveSubscription($today)?->getPlan()
                ?? throw new LoanRefusedException('Prolongation refusée : l\'adhérent n\'a pas d\'abonnement actif.');
            if ($loan->isOverdue($today)) {
                throw new LoanRefusedException(sprintf('Prolongation refusée : le prêt est en retard de %d jour(s).', $loan->getDaysLate($today)));
            }
            if ($loan->getRenewalCount() >= $plan->getMaxRenewals()) {
                throw new LoanRefusedException(sprintf('Prolongation refusée : nombre maximal de prolongations atteint (%d).', $plan->getMaxRenewals()));
            }
            if ($waiting > 0) {
                throw new LoanRefusedException(sprintf('Prolongation refusée : %d réservation(s) en attente sur cette édition.', $waiting));
            }

            $previousDueOn = $loan->getDueOn();
            $renewal = new LoanRenewal($previousDueOn, $previousDueOn->modify(sprintf('+%d days', $plan->getLoanDays())), $this->clock->now());
            $loan->addRenewal($renewal)
                ->setDueOn($renewal->getNewDueOn())
                ->setRenewalCount($loan->getRenewalCount() + 1);
            $this->em->persist($renewal);

            return $loan;
        });
    }

    /** @return Reservation|null the READY reservation of $member the copy is held for */
    private function checkCopyCanBeLent(Copy $copy, Member $member, Site $site): ?Reservation
    {
        $status = $copy->getStatus();
        if (CopyStatus::Available !== $status && CopyStatus::OnHold !== $status) {
            throw new LoanRefusedException(sprintf('Exemplaire %s non disponible (%s).', $copy->getBarcode(), $status->label()));
        }
        if ($copy->getCurrentSite()->getId() !== $site->getId()) {
            throw new LoanRefusedException(sprintf('L\'exemplaire %s se trouve à %s, pas à %s.', $copy->getBarcode(), $copy->getCurrentSite()->getName(), $site->getName()));
        }
        if (CopyStatus::Available === $status) {
            return null;
        }

        $reservation = $this->em->createQuery(
            'SELECT r FROM App\Entity\Reservation r WHERE r.copy = :copy AND r.status = :ready'
        )
            ->setParameter('copy', $copy)
            ->setParameter('ready', ReservationStatus::Ready)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getOneOrNullResult();
        if ($reservation?->getMember() !== $member) {
            throw new LoanRefusedException(sprintf('L\'exemplaire %s est mis de côté pour un autre adhérent.', $copy->getBarcode()));
        }

        return $reservation;
    }

    /**
     * Days late × dailyFineCents, capped at fineCapCents, with the plan in force when the loan started
     * (the one that fixed the due date). No fine if that plan charges nothing.
     */
    private function lateFine(Loan $loan, \DateTimeImmutable $today): ?Fine
    {
        $daysLate = $loan->getDaysLate($today);
        $member = $loan->getMember();
        $plan = ($member->getActiveSubscription($loan->getLoanedAt()) ?? $member->getActiveSubscription($today))?->getPlan();
        if (0 === $daysLate || null === $plan) {
            return null;
        }

        $amount = min($daysLate * $plan->getDailyFineCents(), $plan->getFineCapCents());
        if ($amount <= 0) {
            return null;
        }

        $fine = (new Fine())
            ->setMember($member)
            ->setLoan($loan)
            ->setType(FineType::Late)
            ->setAmountCents($amount)
            ->setCreatedAt($this->clock->now());
        $this->em->persist($fine);

        return $fine;
    }

    private function unpaidFinesCents(Member $member): int
    {
        return (int) $this->em->createQuery(
            'SELECT COALESCE(SUM(f.amountCents), 0) FROM App\Entity\Fine f WHERE f.member = :member AND f.paidAt IS NULL AND f.waivedAt IS NULL'
        )->setParameter('member', $member)->getSingleScalarResult();
    }

    private function countOngoingLoans(Member $member): int
    {
        return (int) $this->em->createQuery(
            'SELECT COUNT(l.id) FROM App\Entity\Loan l WHERE l.member = :member AND l.status = :ongoing'
        )->setParameter('member', $member)->setParameter('ongoing', LoanStatus::Ongoing)->getSingleScalarResult();
    }
}
