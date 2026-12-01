<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Copy;
use App\Entity\CopyIncident;
use App\Entity\Edition;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\LoanRenewal;
use App\Entity\Member;
use App\Entity\MembershipPlan;
use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\FineType;
use App\Enum\IncidentType;
use App\Enum\LoanStatus;
use App\Enum\PhysicalState;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use Faker\Factory;
use Faker\Generator;

/**
 * Loans, renewals, reservations, fines, one transfer and incidents.
 *
 * Consistency is built in: each copy gets a non-overlapping timeline of past loans,
 * possibly ending with one ongoing loan; copy statuses always match the last event;
 * plan quotas (maxLoans, maxReservations) and active subscriptions are respected;
 * unpaid fines stay under the 50 MAD blocking threshold except for one blocked member.
 */
class CirculationFixtures extends Fixture implements DependentFixtureInterface
{
    private const ONGOING_TARGET = 120;
    private const QUEUED_EDITIONS = 8;
    private const HOLD_DAYS = 7;
    /** Generic members keep their unpaid fines below this (blocking threshold is 5000). */
    private const UNPAID_SOFT_CAP = 3000;

    private Generator $faker;
    private ObjectManager $manager;
    private \DateTimeImmutable $today;

    /** @var list<Member> */
    private array $members = [];
    private Member $demo;
    private ?Member $blocked = null;

    /** @var array<int, int> ongoing loans by member object id */
    private array $ongoing = [];
    /** @var array<int, int> active reservations by member object id */
    private array $reservations = [];
    /** @var array<int, true> edition object ids having at least one reservation */
    private array $reservedEditions = [];
    /** @var array<int, int> unpaid fines (cents) by member object id */
    private array $unpaid = [];
    /** @var array<string, true> "editionId|memberId" pairs currently on loan */
    private array $borrowedEditions = [];
    /** @var array<int, \DateTimeImmutable> last return date by copy object id */
    private array $lastReturn = [];
    /** @var array<int, Loan> last returned loan by copy object id */
    private array $lastLoan = [];
    /** @var array<int, \DateTimeImmutable> latest ongoing loan start by edition object id */
    private array $latestLoanStart = [];

    public function getDependencies(): array
    {
        return [CatalogueFixtures::class, MemberFixtures::class];
    }

    public function load(ObjectManager $manager): void
    {
        $this->faker = Factory::create('fr_FR');
        $this->faker->seed(2028);
        $this->manager = $manager;
        $this->today = new \DateTimeImmutable('today');
        $this->members = $manager->getRepository(Member::class)->findBy([], ['id' => 'ASC']);
        $this->demo = $this->getReference(MemberFixtures::DEMO_MEMBER, Member::class);

        /** @var list<Copy> $copies */
        $copies = $manager->getRepository(Copy::class)->findBy([], ['id' => 'ASC']);

        $lostCopy = $this->createLostCopy($copies);
        $copies = array_values(array_filter($copies, fn (Copy $c) => $c !== $lostCopy));
        $newArrivals = $this->createNewArrivals($copies, $lostCopy);
        $copies = array_values(array_filter($copies, fn (Copy $c) => !\in_array($c, $newArrivals, true)));

        foreach ($copies as $copy) {
            $this->createPastLoans($copy);
        }

        $this->createOngoingLoans($copies);
        $this->createDemoLoans($copies);
        $this->createDamagedCopy($copies);
        $this->createQueues($copies);
        $this->createReadyReservations($copies, 2);
        $this->createTransferInProgress($copies);

        $manager->flush();
    }

    /**
     * A lost copy: loan LOST, copy LOST, incident, unpaid fine = replacement price.
     * Its borrower becomes the demo "blocked" member (unpaid fines >= 50 MAD).
     *
     * @param list<Copy> $copies
     */
    private function createLostCopy(array $copies): Copy
    {
        $copy = $this->faker->randomElement(array_filter($copies, fn (Copy $c) => $c->getReplacementPriceCents() >= 8000));
        $candidates = array_filter($this->members, fn (Member $m) => $m !== $this->demo && null !== $this->activePlan($m, $this->today->modify('-80 days')) && null !== $this->activePlan($m));
        $this->blocked = $this->faker->randomElement($candidates);
        $plan = $this->activePlan($this->blocked, $this->today->modify('-80 days'));

        $start = $this->today->modify('-80 days');
        $loan = $this->loan($copy, $this->blocked, $start, $start->modify(sprintf('+%d days', $plan->getLoanDays())));
        $loan->setStatus(LoanStatus::Lost);
        $copy->setStatus(CopyStatus::Lost);

        $declaredAt = $this->today->modify('-20 days 10:30');
        $fine = $this->fine($this->blocked, $loan, FineType::Lost, $copy->getReplacementPriceCents(), $declaredAt);
        $incident = (new CopyIncident())
            ->setCopy($copy)
            ->setLoan($loan)
            ->setFine($fine)
            ->setType(IncidentType::Lost)
            ->setDescription('Document déclaré perdu par l\'adhérent au guichet.')
            ->setDeclaredAt($declaredAt);
        $this->manager->persist($incident);

        return $copy;
    }

    /**
     * Recent acquisitions never lent yet (every 20th edition): they feed the « jamais empruntés » statistics.
     * Chosen without Faker so that the selection does not depend on the random sequence.
     *
     * @param list<Copy> $copies
     *
     * @return list<Copy> the copies of these editions, kept out of every loan and reservation
     */
    private function createNewArrivals(array $copies, Copy $lostCopy): array
    {
        $editions = [];
        foreach ($copies as $copy) {
            $editions[$copy->getEdition()->getId()] = $copy->getEdition();
        }
        ksort($editions);
        $chosen = [];
        foreach (array_values($editions) as $i => $edition) {
            if (0 === $i % 20 && $edition !== $lostCopy->getEdition()) {
                $chosen[] = $edition;
            }
        }

        $arrivals = array_values(array_filter($copies, static fn (Copy $c) => \in_array($c->getEdition(), $chosen, true)));
        foreach ($arrivals as $i => $copy) {
            $copy->setAcquiredOn($this->today->modify(sprintf('-%d days', 10 + 7 * $i % 60)));
        }

        return $arrivals;
    }

    /** Non-overlapping returned loans over the last 12 months. */
    private function createPastLoans(Copy $copy): void
    {
        $cursor = $this->today->modify(sprintf('-%d days', $this->faker->numberBetween(330, 365)));

        while (true) {
            $start = $cursor->modify(sprintf('+%d days', $this->faker->numberBetween(5, 90)));
            if ($start->modify('+80 days') >= $this->today) {
                break; // leaves room for the return before today
            }

            $member = $this->pickMember(fn (Member $m) => null !== $this->activePlan($m, $start));
            if (null === $member) {
                $cursor = $start;
                continue;
            }
            $plan = $this->activePlan($member, $start);

            $due = $start->modify(sprintf('+%d days', $plan->getLoanDays()));
            $loan = $this->loan($copy, $member, $start, $due);

            if ($plan->getMaxRenewals() > 0 && $this->faker->boolean(10)) {
                $newDue = $due->modify(sprintf('+%d days', $plan->getLoanDays()));
                $loan->addRenewal(new LoanRenewal($due, $newDue, $due->modify(sprintf('-%d days 18:00', $this->faker->numberBetween(1, 5)))));
                $loan->setRenewalCount(1)->setDueOn($newDue);
                $this->manager->persist($loan->getRenewals()->last());
                $due = $newDue;
            }

            $late = $this->faker->boolean(15);
            $returned = $late
                ? $due->modify(sprintf('+%d days', $this->faker->numberBetween(1, 20)))
                : $start->modify(sprintf('+%d days', $this->faker->numberBetween(3, (int) $start->diff($due)->days)));
            $returned = $returned->setTime($this->faker->numberBetween(9, 18), $this->faker->numberBetween(0, 59));
            $loan->setStatus(LoanStatus::Returned)->setReturnedAt($returned)->setReturnSite($copy->getHomeSite());

            if ($late) {
                $amount = min($loan->getDaysLate() * $plan->getDailyFineCents(), $plan->getFineCapCents());
                if ($amount > 0) {
                    $fine = $this->fine($member, $loan, FineType::Late, $amount, $returned);
                    $mustPay = $member === $this->demo || ($this->unpaid[spl_object_id($member)] ?? 0) + $amount >= self::UNPAID_SOFT_CAP;
                    if ($mustPay || $this->faker->boolean(80)) {
                        $fine->setPaidAt(min($this->today, $returned->modify(sprintf('+%d days', $this->faker->numberBetween(0, 10)))));
                    } else {
                        $this->unpaid[spl_object_id($member)] = ($this->unpaid[spl_object_id($member)] ?? 0) + $amount;
                    }
                }
            }

            $this->lastReturn[spl_object_id($copy)] = $returned;
            $this->lastLoan[spl_object_id($copy)] = $loan;
            $cursor = $returned;
        }
    }

    /**
     * ~120 ongoing loans, ~15% overdue, respecting maxLoans and active subscriptions.
     *
     * @param list<Copy> $copies
     */
    private function createOngoingLoans(array $copies): void
    {
        $count = 0;
        foreach ($this->faker->shuffle($copies) as $copy) {
            if ($count >= self::ONGOING_TARGET) {
                break;
            }
            if (CopyStatus::Available !== $copy->getStatus() || !$this->faker->boolean(25)) {
                continue;
            }

            $overdue = $this->faker->boolean(15);
            $member = $this->pickMember(fn (Member $m) => $this->canBorrow($m, $copy->getEdition()));
            if (null === $member) {
                continue;
            }
            $plan = $this->activePlan($member);
            $daysAgo = $overdue
                ? $plan->getLoanDays() + $this->faker->numberBetween(1, 20)
                : $this->faker->numberBetween(0, $plan->getLoanDays() - 1);
            $start = $this->today->modify(sprintf('-%d days', $daysAgo));

            if (!$this->isFreeSince($copy, $start) || null === $this->activePlan($member, $start)) {
                continue;
            }

            $this->startLoan($copy, $member, $start, $plan);
            ++$count;
        }
    }

    /**
     * The demo member gets exactly 2 ongoing loans, one of them overdue.
     *
     * @param list<Copy> $copies
     */
    private function createDemoLoans(array $copies): void
    {
        $plan = $this->activePlan($this->demo);
        foreach ([30, 5] as $daysAgo) {
            $start = $this->today->modify(sprintf('-%d days', $daysAgo));
            foreach ($copies as $copy) {
                // Real works only (fictitious ones carry a generated summary), in good condition.
                $isRealWork = null === $copy->getEdition()->getWork()->getSummary();
                if ($isRealWork
                    && CopyStatus::Available === $copy->getStatus()
                    && PhysicalState::Good === $copy->getPhysicalState()
                    && $this->isFreeSince($copy, $start)
                    && $this->canBorrow($this->demo, $copy->getEdition(), ignoreDemo: true)
                ) {
                    $this->startLoan($copy, $this->demo, $start, $plan);
                    break;
                }
            }
        }
    }

    /**
     * A damaged copy noticed at its last return: stays AVAILABLE, incident + paid fine.
     *
     * @param list<Copy> $copies
     */
    private function createDamagedCopy(array $copies): void
    {
        $candidates = array_filter($copies, fn (Copy $c) => CopyStatus::Available === $c->getStatus() && isset($this->lastLoan[spl_object_id($c)]));
        $copy = $this->faker->randomElement($candidates);
        $loan = $this->lastLoan[spl_object_id($copy)];
        $declaredAt = $loan->getReturnedAt();

        $copy->setPhysicalState(PhysicalState::Damaged);
        $fine = $this->fine($loan->getMember(), $loan, FineType::Damaged, 5000, $declaredAt)
            ->setPaidAt(min($this->today, $declaredAt->modify('+2 days')));
        $incident = (new CopyIncident())
            ->setCopy($copy)
            ->setLoan($loan)
            ->setFine($fine)
            ->setType(IncidentType::Damaged)
            ->setDescription('Pages tachées et couverture déchirée constatées au retour.')
            ->setDeclaredAt($declaredAt);
        $this->manager->persist($incident);
    }

    /**
     * FIFO queues of 2-3 PENDING reservations on editions whose copies are all on loan.
     *
     * @param list<Copy> $copies
     */
    private function createQueues(array $copies): void
    {
        $editions = [];
        foreach ($this->copiesByEdition($copies) as [$edition, $editionCopies]) {
            $allOnLoan = array_reduce($editionCopies, fn (bool $carry, Copy $c) => $carry && CopyStatus::OnLoan === $c->getStatus(), true);
            if ($allOnLoan) {
                $editions[] = $edition;
            }
        }

        $demoQueued = false;
        foreach (array_slice($this->faker->shuffle($editions), 0, self::QUEUED_EDITIONS) as $edition) {
            $queue = [];
            if (!$demoQueued && $this->canReserve($this->demo, $edition, ignoreDemo: true)) {
                $queue[] = $this->demo;
                $demoQueued = true;
            }
            $size = $this->faker->numberBetween(2, 3);
            while (count($queue) < $size) {
                $member = $this->pickMember(fn (Member $m) => !in_array($m, $queue, true) && $this->canReserve($m, $edition));
                if (null === $member) {
                    break;
                }
                $queue[] = $member;
            }
            $this->faker->shuffle($queue);

            // Creation dates between the latest checkout of the edition and now, in queue order.
            $from = $this->latestLoanStart[spl_object_id($edition)] ?? $this->today->modify('-10 days');
            $span = max(1, (int) $from->diff($this->today)->days);
            $offsets = array_map(fn () => $this->faker->numberBetween(0, $span * 24 - 1), $queue);
            sort($offsets);

            foreach ($queue as $i => $member) {
                $reservation = (new Reservation())
                    ->setMember($member)
                    ->setEdition($edition)
                    ->setPickupSite($member->getHomeSite())
                    ->setCreatedAt($from->modify(sprintf('+%d hours', $offsets[$i])));
                $this->reserve($reservation);
            }
        }
    }

    /**
     * READY reservations: the returned copy is held at the pickup site for 7 days.
     *
     * @param list<Copy> $copies
     */
    private function createReadyReservations(array $copies, int $count): void
    {
        foreach ($this->faker->shuffle($copies) as $copy) {
            if ($count <= 0) {
                break;
            }
            if (CopyStatus::Available !== $copy->getStatus() || PhysicalState::Damaged === $copy->getPhysicalState() || isset($this->reservedEditions[spl_object_id($copy->getEdition())])) {
                continue;
            }
            $member = $this->pickMember(fn (Member $m) => $this->canReserve($m, $copy->getEdition()));
            if (null === $member) {
                continue;
            }

            $earliest = ($this->lastReturn[spl_object_id($copy)] ?? $this->today->modify('-30 days'))->modify('+1 day')->setTime(10, 0);
            $readyAt = max($earliest, $this->today->modify(sprintf('-%d days 10:00', $this->faker->numberBetween(1, 5))));
            $reservation = (new Reservation())
                ->setMember($member)
                ->setEdition($copy->getEdition())
                ->setPickupSite($copy->getCurrentSite())
                ->setCopy($copy)
                ->setStatus(ReservationStatus::Ready)
                ->setCreatedAt($readyAt->modify(sprintf('-%d days', $this->faker->numberBetween(5, 20))))
                ->setReadyAt($readyAt)
                ->setHoldUntil($readyAt->setTime(0, 0)->modify(sprintf('+%d days', self::HOLD_DAYS)));
            $this->reserve($reservation);

            $copy->setStatus(CopyStatus::OnHold);
            --$count;
        }
    }

    /**
     * A reservation for an edition only available at the other site: copy in transit.
     *
     * @param list<Copy> $copies
     */
    private function createTransferInProgress(array $copies): void
    {
        foreach ($this->faker->shuffle($this->copiesByEdition($copies)) as [$edition, $editionCopies]) {
            if (isset($this->reservedEditions[spl_object_id($edition)])) {
                continue;
            }
            $sites = array_unique(array_map(fn (Copy $c) => $c->getCurrentSite()->getCode(), $editionCopies));
            $available = array_values(array_filter($editionCopies, fn (Copy $c) => CopyStatus::Available === $c->getStatus() && PhysicalState::Damaged !== $c->getPhysicalState()));
            if (1 !== count($sites) || [] === $available) {
                continue;
            }
            $copy = $available[0];
            $member = $this->pickMember(fn (Member $m) => $m->getHomeSite() !== $copy->getCurrentSite() && $this->canReserve($m, $edition));
            if (null === $member) {
                continue;
            }

            $requestedAt = $this->today->modify('-2 days 11:15');
            $reservation = (new Reservation())
                ->setMember($member)
                ->setEdition($edition)
                ->setPickupSite($member->getHomeSite())
                ->setCopy($copy)
                ->setStatus(ReservationStatus::InTransit)
                ->setCreatedAt($this->today->modify('-2 days 10:40'));
            $transfer = (new Transfer())
                ->setCopy($copy)
                ->setFromSite($copy->getCurrentSite())
                ->setToSite($member->getHomeSite())
                ->setReservation($reservation)
                ->setReason(TransferReason::Reservation)
                ->setStatus(TransferStatus::InTransit)
                ->setRequestedAt($requestedAt)
                ->setShippedAt($this->today->modify('-1 day 09:00'));
            $this->reserve($reservation);
            $this->manager->persist($transfer);

            // currentSite stays the departure site until the transfer is received.
            $copy->setStatus(CopyStatus::InTransit);

            return;
        }
    }

    // ----------------------------------------------------------------- helpers

    private function loan(Copy $copy, Member $member, \DateTimeImmutable $start, \DateTimeImmutable $due): Loan
    {
        $loan = (new Loan())
            ->setCopy($copy)
            ->setMember($member)
            ->setCheckoutSite($copy->getCurrentSite())
            ->setLoanedAt($start->setTime($this->faker->numberBetween(9, 18), $this->faker->numberBetween(0, 59)))
            ->setDueOn($due);
        $this->manager->persist($loan);

        return $loan;
    }

    private function startLoan(Copy $copy, Member $member, \DateTimeImmutable $start, MembershipPlan $plan): void
    {
        $due = $start->modify(sprintf('+%d days', $plan->getLoanDays()));
        $loan = $this->loan($copy, $member, $start, $due);

        // Some loans not yet overdue were renewed once.
        if ($due >= $this->today && $plan->getMaxRenewals() > 0 && $this->faker->boolean(10)) {
            $newDue = $due->modify(sprintf('+%d days', $plan->getLoanDays()));
            $renewal = new LoanRenewal($due, $newDue, min($this->today, $due->modify('-2 days'))->setTime(17, 30));
            $loan->addRenewal($renewal)->setRenewalCount(1)->setDueOn($newDue);
            $this->manager->persist($renewal);
        }

        $copy->setStatus(CopyStatus::OnLoan);
        $this->ongoing[spl_object_id($member)] = ($this->ongoing[spl_object_id($member)] ?? 0) + 1;
        $this->borrowedEditions[spl_object_id($copy->getEdition()).'|'.spl_object_id($member)] = true;
        $editionId = spl_object_id($copy->getEdition());
        if (!isset($this->latestLoanStart[$editionId]) || $this->latestLoanStart[$editionId] < $start) {
            $this->latestLoanStart[$editionId] = $start;
        }
    }

    private function fine(Member $member, Loan $loan, FineType $type, int $amount, \DateTimeImmutable $createdAt): Fine
    {
        $fine = (new Fine())
            ->setMember($member)
            ->setLoan($loan)
            ->setType($type)
            ->setAmountCents($amount)
            ->setCreatedAt($createdAt);
        $this->manager->persist($fine);

        return $fine;
    }

    private function activePlan(Member $member, ?\DateTimeImmutable $on = null): ?MembershipPlan
    {
        return $member->getActiveSubscription($on ?? $this->today)?->getPlan();
    }

    /** Generic member (not demo, not blocked) allowed to borrow this edition today. */
    private function canBorrow(Member $member, Edition $edition, bool $ignoreDemo = false): bool
    {
        $plan = $this->activePlan($member);
        $id = spl_object_id($member);

        return null !== $plan
            && ($ignoreDemo || $member !== $this->demo)
            && $member !== $this->blocked
            && ($this->ongoing[$id] ?? 0) < $plan->getMaxLoans()
            && ($this->unpaid[$id] ?? 0) < 5000
            && !isset($this->borrowedEditions[spl_object_id($edition).'|'.$id]);
    }

    /** Member allowed to reserve this edition today (quota, no loan of it, not blocked). */
    private function canReserve(Member $member, Edition $edition, bool $ignoreDemo = false): bool
    {
        $plan = $this->activePlan($member);
        $id = spl_object_id($member);

        return null !== $plan
            && ($ignoreDemo || $member !== $this->demo)
            && $member !== $this->blocked
            && ($this->reservations[$id] ?? 0) < $plan->getMaxReservations()
            && !isset($this->borrowedEditions[spl_object_id($edition).'|'.$id]);
    }

    /** True when the copy has not been returned after $start (no overlap with past loans). */
    private function isFreeSince(Copy $copy, \DateTimeImmutable $start): bool
    {
        $lastReturn = $this->lastReturn[spl_object_id($copy)] ?? null;

        return null === $lastReturn || $lastReturn < $start;
    }

    private function pickMember(callable $filter): ?Member
    {
        $candidates = array_values(array_filter($this->members, $filter));

        return [] === $candidates ? null : $this->faker->randomElement($candidates);
    }

    /**
     * @param list<Copy> $copies
     *
     * @return list<array{0: Edition, 1: list<Copy>}>
     */
    private function copiesByEdition(array $copies): array
    {
        $groups = [];
        foreach ($copies as $copy) {
            $id = spl_object_id($copy->getEdition());
            $groups[$id] ??= [$copy->getEdition(), []];
            $groups[$id][1][] = $copy;
        }

        return array_values($groups);
    }

    private function reserve(Reservation $reservation): void
    {
        $this->manager->persist($reservation);
        $memberId = spl_object_id($reservation->getMember());
        $this->reservations[$memberId] = ($this->reservations[$memberId] ?? 0) + 1;
        $this->reservedEditions[spl_object_id($reservation->getEdition())] = true;
    }
}
