<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Fine;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\MembershipPlan;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\Subscription;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\FineType;
use App\Enum\ReservationStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

/**
 * Base of the business service tests: Â« today Â» is frozen (MockClock) and each test builds the few rows it needs,
 * on top of the demo sites and plans. DAMA rolls everything back after each test.
 */
abstract class ServiceTestCase extends KernelTestCase
{
    use ClockSensitiveTrait;

    protected const TODAY = '2026-12-01';

    protected EntityManagerInterface $em;
    private static int $sequence = 0;

    protected function setUp(): void
    {
        self::bootKernel();
        self::mockTime(self::TODAY.' 10:00:00');
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $class): object
    {
        return self::getContainer()->get($class);
    }

    /** A date relative to the frozen today, e.g. day('-3 days'). */
    protected function day(string $modifier = 'today'): \DateTimeImmutable
    {
        return (new \DateTimeImmutable(self::TODAY))->modify($modifier);
    }

    protected function site(string $code): Site
    {
        return $this->em->getRepository(Site::class)->findOneBy(['code' => $code]);
    }

    protected function plan(string $code = 'STANDARD'): MembershipPlan
    {
        return $this->em->getRepository(MembershipPlan::class)->findOneBy(['code' => $code]);
    }

    /** A member with a subscription covering today (or none). */
    protected function member(string $planCode = 'STANDARD', bool $subscribed = true, string $homeSite = 'TAL'): Member
    {
        $member = (new Member())
            ->setHomeSite($this->site($homeSite))
            ->setCardNumber(sprintf('T%08d', ++self::$sequence))
            ->setFirstName('Test')
            ->setLastName('AdhÃ©rent '.self::$sequence)
            ->setAddress('1 rue des Tests, Agadir');
        $this->em->persist($member);

        if ($subscribed) {
            $subscription = (new Subscription())
                ->setPlan($this->plan($planCode))
                ->setStartsOn($this->day('-1 month'))
                ->setEndsOn($this->day('+11 months'));
            $member->addSubscription($subscription);
            $this->em->persist($subscription);
        }
        $this->em->flush();

        return $member;
    }

    protected function edition(): Edition
    {
        $title = 'Å’uvre de test '.++self::$sequence;
        $work = (new Work())->setTitle($title);
        $edition = (new Edition())->setWork($work)->setTitle($title);
        $this->em->persist($work);
        $this->em->persist($edition);
        $this->em->flush();

        return $edition;
    }

    protected function copy(Edition $edition, string $site = 'TAL', CopyStatus $status = CopyStatus::Available, int $priceCents = 15000): Copy
    {
        $copy = (new Copy())
            ->setEdition($edition)
            ->setHomeSite($this->site($site))
            ->setCurrentSite($this->site($site))
            ->setBarcode(sprintf('TEST%08d', ++self::$sequence))
            ->setShelfMark('TEST')
            ->setStatus($status)
            ->setReplacementPriceCents($priceCents);
        $this->em->persist($copy);
        $this->em->flush();

        return $copy;
    }

    /** An ongoing loan created directly (no rules), e.g. to set up an overdue loan. */
    protected function loan(Member $member, Copy $copy, string $loanedOn = '-10 days', string $dueOn = '+11 days'): Loan
    {
        $loan = (new Loan())
            ->setMember($member)
            ->setCopy($copy)
            ->setCheckoutSite($copy->getCurrentSite())
            ->setLoanedAt($this->day($loanedOn)->setTime(10, 0))
            ->setDueOn($this->day($dueOn));
        $copy->setStatus(CopyStatus::OnLoan);
        $this->em->persist($loan);
        $this->em->flush();

        return $loan;
    }

    /** A PENDING reservation created directly, at a given place in the queue. */
    protected function pendingReservation(Member $member, Edition $edition, string $pickupSite = 'TAL', string $createdOn = '-1 day'): Reservation
    {
        $reservation = (new Reservation())
            ->setMember($member)
            ->setEdition($edition)
            ->setPickupSite($this->site($pickupSite))
            ->setCreatedAt($this->day($createdOn)->setTime(9, 0))
            ->setStatus(ReservationStatus::Pending);
        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }

    protected function unpaidFine(Member $member, int $amountCents): Fine
    {
        $fine = (new Fine())->setMember($member)->setType(FineType::Lost)->setAmountCents($amountCents);
        $this->em->persist($fine);
        $this->em->flush();

        return $fine;
    }

    /** Result of a DQL COUNT query. */
    protected function countRows(string $dql, array $parameters = []): int
    {
        return (int) $this->em->createQuery($dql)->setParameters($parameters)->getSingleScalarResult();
    }
}
