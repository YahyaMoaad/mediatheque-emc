<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Copy;
use App\Entity\Reservation;
use App\Entity\Transfer;
use App\Enum\CopyStatus;
use App\Enum\ReservationStatus;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Exception\TransferException;
use App\Service\CopyAllocator;
use App\Service\TransferService;

final class TransferServiceTest extends ServiceTestCase
{
    private TransferService $transfers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->transfers = $this->service(TransferService::class);
    }

    public function testRequestSendsAnAvailableCopyToTheOtherSite(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');

        $transfer = $this->transfers->request($copy, $this->site('DAK'));

        self::assertSame(TransferStatus::Requested, $transfer->getStatus());
        self::assertSame(TransferReason::Rebalancing, $transfer->getReason());
        self::assertSame('TAL', $transfer->getFromSite()->getCode());
        self::assertSame(CopyStatus::InTransit, $copy->getStatus());
        self::assertEquals(new \DateTimeImmutable(self::TODAY.' 10:00:00'), $transfer->getRequestedAt());
    }

    public function testRequestIsRefusedForACopyNotOnTheShelf(): void
    {
        $copy = $this->copy($this->edition(), 'TAL', CopyStatus::OnLoan);

        $this->expectException(TransferException::class);
        $this->expectExceptionMessage('Seul un exemplaire disponible en rayon peut être transféré');
        $this->transfers->request($copy, $this->site('DAK'));
    }

    public function testRequestIsRefusedToTheSiteWhereTheCopyAlreadyIs(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');

        $this->expectException(TransferException::class);
        $this->expectExceptionMessage('L\'exemplaire se trouve déjà à');
        $this->transfers->request($copy, $this->site('TAL'));
    }

    public function testShipMarksTheTransferInTransit(): void
    {
        $transfer = $this->transfers->request($this->copy($this->edition(), 'TAL'), $this->site('DAK'));

        $this->transfers->ship($transfer);

        self::assertSame(TransferStatus::InTransit, $transfer->getStatus());
        self::assertNotNull($transfer->getShippedAt());
    }

    public function testShipIsRefusedTwice(): void
    {
        $transfer = $this->transfers->request($this->copy($this->edition(), 'TAL'), $this->site('DAK'));
        $this->transfers->ship($transfer);

        $this->expectException(TransferException::class);
        $this->expectExceptionMessage('Seul un transfert demandé peut être expédié');
        $this->transfers->ship($transfer);
    }

    public function testReceiveIsRefusedBeforeShipping(): void
    {
        $transfer = $this->transfers->request($this->copy($this->edition(), 'TAL'), $this->site('DAK'));

        $this->expectException(TransferException::class);
        $this->expectExceptionMessage('Seul un transfert expédié peut être réceptionné');
        $this->transfers->receive($transfer);
    }

    public function testReceivePutsTheCopyOnHoldForTheReservation(): void
    {
        [$copy, $reservation, $transfer] = $this->copyTravellingForAReservation();
        $this->transfers->ship($transfer);

        $heldFor = $this->transfers->receive($transfer);

        self::assertSame($reservation, $heldFor);
        self::assertSame(TransferStatus::Received, $transfer->getStatus());
        self::assertSame('DAK', $copy->getCurrentSite()->getCode());
        self::assertSame(CopyStatus::OnHold, $copy->getStatus());
        self::assertSame(ReservationStatus::Ready, $reservation->getStatus());
        self::assertEquals($this->day('+7 days'), $reservation->getHoldUntil());
    }

    public function testReceiveGivesTheCopyToTheQueueWhenItsReservationWasCancelled(): void
    {
        [$copy, $reservation, $transfer] = $this->copyTravellingForAReservation();
        $this->transfers->ship($transfer);
        $reservation->setStatus(ReservationStatus::Cancelled);
        $next = $this->pendingReservation($this->member(), $copy->getEdition(), 'DAK');

        $heldFor = $this->transfers->receive($transfer);

        self::assertSame($next, $heldFor);
        self::assertSame(ReservationStatus::Ready, $next->getStatus());
        self::assertSame(CopyStatus::OnHold, $copy->getStatus());
    }

    public function testReceiveWithoutReservationPutsTheCopyBackOnTheShelf(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');
        $transfer = $this->transfers->request($copy, $this->site('DAK'));
        $this->transfers->ship($transfer);

        self::assertNull($this->transfers->receive($transfer));
        self::assertSame(CopyStatus::Available, $copy->getStatus());
        self::assertSame('DAK', $copy->getCurrentSite()->getCode());
    }

    /** @return array{Copy, Reservation, Transfer} */
    private function copyTravellingForAReservation(): array
    {
        $copy = $this->copy($this->edition(), 'TAL');
        $reservation = $this->pendingReservation($this->member(), $copy->getEdition(), 'DAK');
        $reservation->setCopy($copy)->setStatus(ReservationStatus::InTransit);
        $transfer = $this->service(CopyAllocator::class)->requestTransfer($copy, $this->site('DAK'), TransferReason::Reservation, $reservation);
        $this->em->flush();

        return [$copy, $reservation, $transfer];
    }
}
