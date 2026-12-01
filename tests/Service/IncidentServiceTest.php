<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Enum\CopyStatus;
use App\Enum\FineType;
use App\Enum\IncidentType;
use App\Enum\LoanStatus;
use App\Enum\PhysicalState;
use App\Enum\ReservationStatus;
use App\Enum\TransferStatus;
use App\Exception\IncidentRefusedException;
use App\Service\IncidentService;
use App\Service\ReservationService;
use App\Service\TransferService;

final class IncidentServiceTest extends ServiceTestCase
{
    private IncidentService $incidents;

    protected function setUp(): void
    {
        parent::setUp();
        $this->incidents = $this->service(IncidentService::class);
    }

    public function testLossOfALentCopyChargesTheReplacementPrice(): void
    {
        $copy = $this->copy($this->edition(), 'TAL', priceCents: 18000);
        $member = $this->member();
        $loan = $this->loan($member, $copy);

        $incident = $this->incidents->declareLost($copy, 'L\'adhérent a perdu le livre dans le bus.');

        self::assertSame(IncidentType::Lost, $incident->getType());
        self::assertSame($loan, $incident->getLoan());
        self::assertSame(LoanStatus::Lost, $loan->getStatus());
        self::assertSame(CopyStatus::Lost, $copy->getStatus());
        self::assertSame(FineType::Lost, $incident->getFine()->getType());
        self::assertSame(18000, $incident->getFine()->getAmountCents());
        self::assertSame($member, $incident->getFine()->getMember());
        self::assertEquals(new \DateTimeImmutable(self::TODAY.' 10:00:00'), $incident->getDeclaredAt());
    }

    public function testLossOnTheShelfChargesNobody(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');

        $incident = $this->incidents->declareLost($copy, 'Introuvable lors de l\'inventaire.');

        self::assertNull($incident->getLoan());
        self::assertNull($incident->getFine());
        self::assertSame(CopyStatus::Lost, $copy->getStatus());
    }

    public function testLossIsRefusedForACopyAlreadyLost(): void
    {
        $copy = $this->copy($this->edition(), 'TAL', CopyStatus::Lost);

        $this->expectException(IncidentRefusedException::class);
        $this->expectExceptionMessage('est déjà perdu');
        $this->incidents->declareLost($copy, 'Doublon.');
    }

    public function testLossIsRefusedWithoutDescription(): void
    {
        $this->expectException(IncidentRefusedException::class);
        $this->expectExceptionMessage('Décrivez l\'incident');
        $this->incidents->declareLost($this->copy($this->edition()), '  ');
    }

    public function testLossOfACopyTravellingForAReservationPutsItBackInTheQueue(): void
    {
        $edition = $this->edition();
        $copy = $this->copy($edition, 'DAK');
        $reservation = $this->service(ReservationService::class)->reserve($this->member(), $edition, $this->site('TAL'));
        self::assertSame(ReservationStatus::InTransit, $reservation->getStatus());

        $this->incidents->declareLost($copy, 'Perdu pendant le transfert.');

        self::assertSame(ReservationStatus::Pending, $reservation->getStatus());
        self::assertNull($reservation->getCopy());
        self::assertSame(0, $this->countRows(
            'SELECT COUNT(t.id) FROM App\Entity\Transfer t WHERE t.copy = :copy AND t.status <> :cancelled',
            ['copy' => $copy, 'cancelled' => TransferStatus::Cancelled],
        ));
    }

    public function testDamageWithFineIsChargedToTheBorrower(): void
    {
        $copy = $this->copy($this->edition(), 'TAL', priceCents: 15000);
        $member = $this->member();
        $this->loan($member, $copy);

        $incident = $this->incidents->declareDamage($copy, 'Pages arrachées.', 4000);

        self::assertSame(PhysicalState::Damaged, $copy->getPhysicalState());
        self::assertSame(CopyStatus::OnLoan, $copy->getStatus(), 'a damaged copy stays in circulation');
        self::assertSame(FineType::Damaged, $incident->getFine()->getType());
        self::assertSame(4000, $incident->getFine()->getAmountCents());
        self::assertSame($member, $incident->getFine()->getMember());
    }

    public function testDamageWithoutFineIsOnlyTraced(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');

        $incident = $this->incidents->declareDamage($copy, 'Couverture déchirée, constatée en rayon.');

        self::assertNull($incident->getFine());
        self::assertSame(PhysicalState::Damaged, $copy->getPhysicalState());
    }

    public function testDamageFineIsRefusedWhenNobodyBorrowsTheCopy(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');

        $this->expectException(IncidentRefusedException::class);
        $this->expectExceptionMessage('pas d\'emprunteur à facturer');
        $this->incidents->declareDamage($copy, 'Tache.', 1000);
    }

    public function testDamageFineCannotExceedTheReplacementPrice(): void
    {
        $copy = $this->copy($this->edition(), 'TAL', priceCents: 5000);
        $this->loan($this->member(), $copy);

        try {
            $this->incidents->declareDamage($copy, 'Détrempé.', 6000);
            self::fail('A fine above the replacement price must be refused.');
        } catch (IncidentRefusedException $e) {
            self::assertStringContainsString('dépasse le prix de remplacement (50,00 MAD)', $e->getMessage());
        }
        self::assertSame(PhysicalState::Good, $copy->getPhysicalState(), 'nothing changed');
        self::assertSame(0, $this->countRows('SELECT COUNT(i.id) FROM App\Entity\CopyIncident i WHERE i.copy = :copy', ['copy' => $copy]));
    }

    public function testLossCancelsTheOpenTransferOfTheCopy(): void
    {
        $copy = $this->copy($this->edition(), 'TAL');
        $transfer = $this->service(TransferService::class)->request($copy, $this->site('DAK'));
        $this->incidents->declareLost($copy, 'Perdu avant expédition.');

        self::assertSame(TransferStatus::Cancelled, $transfer->getStatus());
    }
}
