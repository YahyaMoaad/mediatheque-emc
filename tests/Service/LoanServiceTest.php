<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\LoanRenewal;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Enum\CopyStatus;
use App\Enum\FineType;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use App\Exception\LoanRefusedException;
use App\Service\CopyAllocator;
use App\Service\LoanService;

final class LoanServiceTest extends ServiceTestCase
{
    private LoanService $loans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loans = $this->service(LoanService::class);
    }

    // --- checkout ---------------------------------------------------------------------------------------------

    public function testCheckoutSetsTheDueDateFromThePlan(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');

        $loan = $this->loans->checkout($this->member('STANDARD'), $copy, $this->site('TAL'));

        self::assertSame(LoanStatus::Ongoing, $loan->getStatus());
        self::assertEquals($this->day('+21 days'), $loan->getDueOn());
        self::assertEquals(new \DateTimeImmutable(self::TODAY.' 10:00:00'), $loan->getLoanedAt());
        self::assertSame(CopyStatus::OnLoan, $copy->getStatus());
    }

    public function testCheckoutIsRefusedWithoutActiveSubscription(): void
    {
        $this->expectRefusal('pas d\'abonnement actif');
        $this->loans->checkout($this->member(subscribed: false), $this->copy($this->edition()), $this->site('TAL'));
    }

    public function testCheckoutIsAllowedJustBelowTheUnpaidFinesThreshold(): void
    {
        $member = $this->member();
        $this->unpaidFine($member, 4999);

        $loan = $this->loans->checkout($member, $this->copy($this->edition()), $this->site('TAL'));

        self::assertSame(LoanStatus::Ongoing, $loan->getStatus());
    }

    public function testCheckoutIsRefusedFromFiftyDirhamsOfUnpaidFines(): void
    {
        $member = $this->member();
        $this->unpaidFine($member, 3000);
        $this->unpaidFine($member, 2000);

        $this->expectRefusal('50,00 MAD de pénalités impayées');
        $this->loans->checkout($member, $this->copy($this->edition()), $this->site('TAL'));
    }

    public function testCheckoutIgnoresPaidAndWaivedFines(): void
    {
        $member = $this->member();
        $this->unpaidFine($member, 6000)->setPaidAt($this->day('-1 day'));
        $this->unpaidFine($member, 6000)->setWaivedAt($this->day('-1 day'));
        $this->em->flush();

        $loan = $this->loans->checkout($member, $this->copy($this->edition()), $this->site('TAL'));

        self::assertSame(LoanStatus::Ongoing, $loan->getStatus());
    }

    public function testCheckoutIsRefusedBeyondThePlanQuota(): void
    {
        $member = $this->member('JEUNE'); // maxLoans = 4
        for ($i = 0; $i < 4; ++$i) {
            $this->loans->checkout($member, $this->copy($this->edition()), $this->site('TAL'));
        }

        $this->expectRefusal('quota atteint (4 prêts en cours sur 4');
        $this->loans->checkout($member, $this->copy($this->edition()), $this->site('TAL'));
    }

    public function testCheckoutIsRefusedForACopyAlreadyLent(): void
    {
        $copy = $this->copy($this->edition());
        $this->loans->checkout($this->member(), $copy, $this->site('TAL'));

        $this->expectRefusal('non disponible (En prêt)');
        $this->loans->checkout($this->member(), $copy, $this->site('TAL'));
    }

    public function testCheckoutIsRefusedAtASiteWhereTheCopyIsNot(): void
    {
        $this->expectRefusal('se trouve à Médiathèque Talborjt, pas à Médiathèque Dakhla');
        $this->loans->checkout($this->member(), $this->copy($this->edition(), 'TAL'), $this->site('DAK'));
    }

    public function testCheckoutOfAHeldCopyFulfilsTheMembersReservation(): void
    {
        [$copy, $reservation] = $this->heldCopy();

        $loan = $this->loans->checkout($reservation->getMember(), $copy, $this->site('TAL'));

        self::assertSame(LoanStatus::Ongoing, $loan->getStatus());
        self::assertSame(ReservationStatus::Fulfilled, $reservation->getStatus());
    }

    public function testCheckoutOfACopyHeldForSomeoneElseIsRefused(): void
    {
        [$copy] = $this->heldCopy();

        $this->expectRefusal('mis de côté pour un autre adhérent');
        $this->loans->checkout($this->member(), $copy, $this->site('TAL'));
    }

    // --- return -----------------------------------------------------------------------------------------------

    public function testReturnOnTimePutsTheCopyBackOnTheShelfWithoutFine(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');
        $loan = $this->loans->checkout($this->member(), $copy, $this->site('TAL'));

        $outcome = $this->loans->return($loan, $this->site('DAK'));

        self::assertSame(LoanStatus::Returned, $loan->getStatus());
        self::assertSame('DAK', $loan->getReturnSite()->getCode());
        self::assertNull($outcome->fine);
        self::assertNull($outcome->reservation);
        self::assertSame(CopyStatus::Available, $copy->getStatus());
        self::assertSame('DAK', $copy->getCurrentSite()->getCode(), 'the copy stays where it was returned');
    }

    public function testLateReturnChargesTheDailyFine(): void
    {
        $loan = $this->loans->checkout($this->member('STANDARD'), $this->copy($this->edition()), $this->site('TAL'));

        self::mockTime($this->day('+25 days')->setTime(16, 0)); // due on +21 → 4 days late
        $outcome = $this->loans->return($loan, $this->site('TAL'));

        self::assertSame(FineType::Late, $outcome->fine->getType());
        self::assertSame(4 * 200, $outcome->fine->getAmountCents());
        self::assertSame($loan, $outcome->fine->getLoan());
    }

    public function testLateFineIsCappedByThePlan(): void
    {
        $loan = $this->loan($this->member('STANDARD'), $this->copy($this->edition()), '-90 days', '-60 days');

        $outcome = $this->loans->return($loan, $this->site('TAL'));

        self::assertSame(3000, $outcome->fine->getAmountCents(), '60 days × 2 MAD capped at 30 MAD');
    }

    public function testPlanWithoutFinesChargesNothingWhenLate(): void
    {
        $loan = $this->loan($this->member('JEUNE'), $this->copy($this->edition()), '-40 days', '-19 days');

        self::assertNull($this->loans->return($loan, $this->site('TAL'))->fine);
    }

    public function testReturnIsRefusedTwice(): void
    {
        $loan = $this->loans->checkout($this->member(), $this->copy($this->edition()), $this->site('TAL'));
        $this->loans->return($loan, $this->site('TAL'));

        $this->expectRefusal('Ce prêt n\'est pas en cours (Rendu)');
        $this->loans->return($loan, $this->site('TAL'));
    }

    public function testReturnedCopyIsHeldForTheFirstMemberWaiting(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');
        $loan = $this->loans->checkout($this->member(), $copy, $this->site('TAL'));
        $first = $this->pendingReservation($this->member(), $copy->getEdition(), 'TAL', '-2 days');
        $this->pendingReservation($this->member(), $copy->getEdition(), 'TAL', '-1 day');

        $outcome = $this->loans->return($loan, $this->site('TAL'));

        self::assertSame($first, $outcome->reservation);
        self::assertSame(ReservationStatus::Ready, $first->getStatus());
        self::assertSame(CopyStatus::OnHold, $copy->getStatus());
    }

    public function testReturnedCopyTravelsToTheFirstMembersPickupSite(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');
        $loan = $this->loans->checkout($this->member(), $copy, $this->site('TAL'));
        $first = $this->pendingReservation($this->member(), $copy->getEdition(), 'DAK');

        $this->loans->return($loan, $this->site('TAL'));

        self::assertSame(ReservationStatus::InTransit, $first->getStatus());
        self::assertSame(CopyStatus::InTransit, $copy->getStatus());
    }

    // --- renewal ----------------------------------------------------------------------------------------------

    public function testRenewalAddsTheLoanDurationToTheCurrentDueDate(): void
    {
        $loan = $this->loan($this->member('STANDARD'), $this->copy($this->edition()), '-10 days', '+11 days');

        $this->loans->renew($loan);

        self::assertEquals($this->day('+32 days'), $loan->getDueOn(), 'due date + 21 days, not today + 21');
        self::assertSame(1, $loan->getRenewalCount());
        $renewal = $this->em->getRepository(LoanRenewal::class)->findOneBy(['loan' => $loan]);
        self::assertEquals($this->day('+11 days'), $renewal->getPreviousDueOn());
    }

    public function testRenewalIsRefusedWhenOverdue(): void
    {
        $loan = $this->loan($this->member(), $this->copy($this->edition()), '-30 days', '-2 days');

        $this->expectRefusal('en retard de 2 jour(s)');
        $this->loans->renew($loan);
    }

    public function testRenewalIsAllowedOnTheDueDate(): void
    {
        $loan = $this->loan($this->member(), $this->copy($this->edition()), '-21 days', 'today');

        self::assertSame(1, $this->loans->renew($loan)->getRenewalCount());
    }

    public function testRenewalIsRefusedBeyondThePlanMaximum(): void
    {
        $loan = $this->loan($this->member('STANDARD'), $this->copy($this->edition())); // maxRenewals = 1
        $this->loans->renew($loan);

        $this->expectRefusal('nombre maximal de prolongations atteint (1)');
        $this->loans->renew($loan);
    }

    public function testRenewalIsRefusedWhenSomeoneWaitsForTheEdition(): void
    {
        $copy = $this->copy($this->edition());
        $loan = $this->loan($this->member(), $copy);
        $this->pendingReservation($this->member(), $copy->getEdition());

        $this->expectRefusal('1 réservation(s) en attente');
        $this->loans->renew($loan);
    }

    private function expectRefusal(string $message): void
    {
        $this->expectException(LoanRefusedException::class);
        $this->expectExceptionMessage($message);
    }

    /** @return array{Copy, Reservation} a copy held at TAL for a member */
    private function heldCopy(?Member $member = null): array
    {
        $edition = $this->edition();
        $copy = $this->copy($edition, 'TAL', CopyStatus::OnLoan);
        $reservation = $this->pendingReservation($member ?? $this->member(), $edition, 'TAL');
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        $this->service(CopyAllocator::class)->allocate($copy, $this->site('TAL'));
        $this->em->flush();
        $connection->commit();

        return [$copy, $reservation];
    }
}
