<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Exception\ReservationRefusedException;
use App\Service\CopyAllocator;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ReservationServiceTest extends ServiceTestCase
{
    private ReservationService $reservations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reservations = $this->service(ReservationService::class);
    }

    public function testReservationWaitsInTheQueueWhenEveryCopyIsOut(): void
    {
        $edition = $this->edition();
        $this->copy($edition, 'TAL', CopyStatus::OnLoan);

        $reservation = $this->reservations->reserve($this->member(), $edition, $this->site('TAL'));

        self::assertSame(ReservationStatus::Pending, $reservation->getStatus());
        self::assertNull($reservation->getCopy());
        self::assertEquals(new \DateTimeImmutable(self::TODAY.' 10:00:00'), $reservation->getCreatedAt());
    }

    public function testReservationIsRefusedWithoutActiveSubscription(): void
    {
        $edition = $this->edition();
        $this->copy($edition, 'TAL', CopyStatus::OnLoan);

        $this->expectRefusal('pas d\'abonnement actif');
        $this->reservations->reserve($this->member(subscribed: false), $edition, $this->site('TAL'));
    }

    public function testReservationIsRefusedTwiceForTheSameEdition(): void
    {
        $edition = $this->edition();
        $this->copy($edition, 'TAL', CopyStatus::OnLoan);
        $member = $this->member();
        $this->reservations->reserve($member, $edition, $this->site('TAL'));

        $this->expectRefusal('déjà une réservation en cours pour cette édition');
        $this->reservations->reserve($member, $edition, $this->site('DAK'));
    }

    public function testReservationIsRefusedForAnEditionAlreadyBorrowed(): void
    {
        $edition = $this->edition();
        $member = $this->member();
        $this->loan($member, $this->copy($edition, 'TAL'));

        $this->expectRefusal('déjà cette édition en prêt');
        $this->reservations->reserve($member, $edition, $this->site('TAL'));
    }

    public function testReservationIsRefusedBeyondThePlanQuota(): void
    {
        $member = $this->member('JEUNE'); // maxReservations = 2
        foreach ([1, 2] as $i) {
            $edition = $this->edition();
            $this->copy($edition, 'TAL', CopyStatus::OnLoan);
            $this->reservations->reserve($member, $edition, $this->site('TAL'));
        }
        $third = $this->edition();
        $this->copy($third, 'TAL', CopyStatus::OnLoan);

        $this->expectRefusal('Quota de réservations atteint (2');
        $this->reservations->reserve($member, $third, $this->site('TAL'));
    }

    public function testReservationIsRefusedWhenACopyIsOnTheShelfAtThePickupSite(): void
    {
        $edition = $this->edition();
        $this->copy($edition, 'TAL');

        $this->expectRefusal('Un exemplaire est disponible en rayon');
        $this->reservations->reserve($this->member(), $edition, $this->site('TAL'));
    }

    public function testReservationIsRefusedWhenNoCopyCanEverBeLent(): void
    {
        $edition = $this->edition();
        $this->copy($edition, 'TAL', CopyStatus::Lost);

        $this->expectRefusal('Aucun exemplaire de cette édition n\'est empruntable');
        $this->reservations->reserve($this->member(), $edition, $this->site('TAL'));
    }

    public function testCopyAvailableOnlyAtTheOtherSiteIsSentToThePickupSite(): void
    {
        $edition = $this->edition();
        $copy = $this->copy($edition, 'DAK');

        $reservation = $this->reservations->reserve($this->member(), $edition, $this->site('TAL'));

        self::assertSame(ReservationStatus::InTransit, $reservation->getStatus());
        self::assertSame($copy, $reservation->getCopy());
        self::assertSame(CopyStatus::InTransit, $copy->getStatus());
        $transfer = $this->em->getRepository(Transfer::class)->findOneBy(['reservation' => $reservation]);
        self::assertSame(TransferStatus::Requested, $transfer->getStatus());
        self::assertSame(TransferReason::Reservation, $transfer->getReason());
        self::assertSame('DAK', $transfer->getFromSite()->getCode());
        self::assertSame('TAL', $transfer->getToSite()->getCode());
    }

    public function testFreedCopyGoesToTheOldestPendingReservation(): void
    {
        $edition = $this->edition();
        $copy = $this->copy($edition, 'TAL', CopyStatus::OnLoan);
        $second = $this->pendingReservation($this->member(), $edition, 'TAL', '-1 day');
        $first = $this->pendingReservation($this->member(), $edition, 'TAL', '-3 days');

        $served = $this->allocate($copy, 'TAL');

        self::assertSame($first, $served);
        self::assertSame(ReservationStatus::Ready, $first->getStatus());
        self::assertSame(ReservationStatus::Pending, $second->getStatus());
        self::assertSame(CopyStatus::OnHold, $copy->getStatus());
        self::assertEquals($this->day('+7 days'), $first->getHoldUntil());
    }

    public function testFreedCopyTravelsWhenTheFirstMemberPicksUpAtTheOtherSite(): void
    {
        $edition = $this->edition();
        $copy = $this->copy($edition, 'TAL', CopyStatus::OnLoan);
        $first = $this->pendingReservation($this->member(), $edition, 'DAK', '-3 days');
        $this->pendingReservation($this->member(), $edition, 'TAL', '-1 day');

        $served = $this->allocate($copy, 'TAL');

        self::assertSame($first, $served, 'FIFO wins over the pickup site');
        self::assertSame(ReservationStatus::InTransit, $first->getStatus());
        self::assertSame(CopyStatus::InTransit, $copy->getStatus());
    }

    public function testFreedCopyGoesBackOnTheShelfWhenNobodyWaits(): void
    {
        $copy = $this->copy($this->edition(), 'TAL', CopyStatus::OnLoan);

        self::assertNull($this->allocate($copy, 'DAK'));
        self::assertSame(CopyStatus::Available, $copy->getStatus());
        self::assertSame('DAK', $copy->getCurrentSite()->getCode());
    }

    public function testCancelPendingReservation(): void
    {
        $edition = $this->edition();
        $this->copy($edition, 'TAL', CopyStatus::OnLoan);
        $reservation = $this->reservations->reserve($this->member(), $edition, $this->site('TAL'));

        $this->reservations->cancel($reservation);

        self::assertSame(ReservationStatus::Cancelled, $reservation->getStatus());
    }

    public function testCancelIsRefusedForAnInactiveReservation(): void
    {
        $edition = $this->edition();
        $this->copy($edition, 'TAL', CopyStatus::OnLoan);
        $reservation = $this->reservations->reserve($this->member(), $edition, $this->site('TAL'));
        $this->reservations->cancel($reservation);

        $this->expectRefusal('Cette réservation n\'est plus active');
        $this->reservations->cancel($reservation);
    }

    public function testCancellingAHoldGivesTheCopyToTheNextMember(): void
    {
        [$copy, $held] = $this->heldCopy();
        $next = $this->pendingReservation($this->member(), $copy->getEdition(), 'TAL');

        $this->reservations->cancel($held);

        self::assertSame(ReservationStatus::Cancelled, $held->getStatus());
        self::assertSame(ReservationStatus::Ready, $next->getStatus());
        self::assertSame($copy, $next->getCopy());
        self::assertSame(CopyStatus::OnHold, $copy->getStatus());
    }

    public function testHoldExpiresAfterSevenDaysAndTheCopyGoesToTheNextMember(): void
    {
        [$copy, $held] = $this->heldCopy(); // held on TODAY, until TODAY + 7
        $next = $this->pendingReservation($this->member(), $copy->getEdition(), 'TAL');

        self::mockTime($this->day('+7 days')->setTime(9, 0));
        $this->reservations->expireHolds();
        self::assertSame(ReservationStatus::Ready, $held->getStatus(), 'still held on the last day');

        self::mockTime($this->day('+8 days')->setTime(9, 0));
        $this->reservations->expireHolds();
        self::assertSame(ReservationStatus::Expired, $held->getStatus());
        self::assertSame(ReservationStatus::Ready, $next->getStatus());
        self::assertEquals($this->day('+15 days'), $next->getHoldUntil());
    }

    public function testExpiredHoldWithNobodyWaitingPutsTheCopyBackOnTheShelf(): void
    {
        [$copy, $held] = $this->heldCopy();

        self::mockTime($this->day('+8 days')->setTime(9, 0));
        $this->reservations->expireHolds();

        self::assertSame(ReservationStatus::Expired, $held->getStatus());
        self::assertSame(CopyStatus::Available, $copy->getStatus());
    }

    public function testExpireCommandReportsTheNumberOfExpiredHolds(): void
    {
        $this->heldCopy();
        self::mockTime($this->day('+8 days')->setTime(9, 0));
        $expected = $this->countRows(
            'SELECT COUNT(r.id) FROM App\Entity\Reservation r WHERE r.status = :ready AND r.holdUntil < :day',
            ['ready' => ReservationStatus::Ready, 'day' => $this->day('+8 days')->format('Y-m-d')],
        ); // ours + the demo holds ending within the week

        $tester = new CommandTester((new Application(self::$kernel))->find('app:reservations:expire'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString($expected.' réservation(s) expirée(s) au 09/12/2026', $tester->getDisplay());
        self::assertSame(0, $this->countRows(
            'SELECT COUNT(r.id) FROM App\Entity\Reservation r WHERE r.status = :ready AND r.holdUntil < :day',
            ['ready' => ReservationStatus::Ready, 'day' => $this->day('+8 days')->format('Y-m-d')],
        ));
    }

    private function expectRefusal(string $message): void
    {
        $this->expectException(ReservationRefusedException::class);
        $this->expectExceptionMessage($message);
    }

    /** CopyAllocator::allocate() runs inside the caller's transaction, as in the services. */
    private function allocate(Copy $copy, string $site): ?Reservation
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        $served = $this->service(CopyAllocator::class)->allocate($copy, $this->site($site));
        $this->em->flush();
        $connection->commit();

        return $served;
    }

    /** @return array{Copy, Reservation} a copy held at TAL since TODAY */
    private function heldCopy(?Member $member = null): array
    {
        $edition = $this->edition();
        $copy = $this->copy($edition, 'TAL', CopyStatus::OnLoan);
        $reservation = $this->pendingReservation($member ?? $this->member(), $edition, 'TAL', '-5 days');
        $this->allocate($copy, 'TAL');

        return [$copy, $reservation];
    }
}
