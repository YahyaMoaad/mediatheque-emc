<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Copy;
use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\Site;
use App\Entity\User;
use App\Entity\Work;
use App\Enum\CopyStatus;
use App\Enum\LoanStatus;
use App\Enum\ReservationStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Member area: access rules, and renew / reserve / cancel through the services from the member's pages.
 * Each test builds the rows it needs (on a fresh edition) next to the demo member's data; DAMA rolls back.
 */
final class MemberAreaControllerTest extends WebTestCase
{
    private const MEMBER_EMAIL = 'adherent@mediatheque.test';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private static int $sequence = 0;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    public function testAnonymousIsRedirectedToLogin(): void
    {
        $this->client->request('GET', '/espace');

        self::assertResponseRedirects('http://localhost/login');
    }

    public function testLibrarianWithoutMemberRecordIsForbidden(): void
    {
        $this->loginAs('biblio@mediatheque.test');
        $this->client->request('GET', '/espace');

        self::assertResponseStatusCodeSame(403);
    }

    public function testMemberSeesLoansReservationsAndFines(): void
    {
        $member = $this->demoMember();
        $ongoing = $this->em->getRepository(Loan::class)->findBy(['member' => $member, 'status' => LoanStatus::Ongoing]);
        $overdue = array_filter($ongoing, static fn (Loan $l): bool => $l->isOverdue());
        $active = $this->em->getRepository(Reservation::class)->findBy(['member' => $member, 'status' => ReservationStatus::active()]);

        $this->loginAs(self::MEMBER_EMAIL);
        $crawler = $this->client->request('GET', '/espace');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Bonjour '.$member->getFirstName());
        self::assertCount(\count($ongoing), $crawler->filter('#loans tbody tr'));
        self::assertCount(\count($overdue), $crawler->filter('#loans .badge.text-bg-danger'));
        self::assertGreaterThan(0, \count($overdue), 'the demo member has an overdue loan');
        self::assertCount(\count($active), $crawler->filter('#reservations tbody tr'));
        self::assertSelectorExists('#fines');
        self::assertSelectorExists('nav a[href="/espace"]');
    }

    public function testHistoryListsPastLoans(): void
    {
        $past = $this->em->getRepository(Loan::class)->count(['member' => $this->demoMember(), 'status' => [LoanStatus::Returned, LoanStatus::Lost]]);

        $this->loginAs(self::MEMBER_EMAIL);
        $crawler = $this->client->request('GET', '/espace/historique');

        self::assertResponseIsSuccessful();
        self::assertCount(min(20, $past), $crawler->filter('#history tbody tr'));
    }

    public function testQueuePositionIsShown(): void
    {
        $member = $this->demoMember();
        $edition = $this->edition(CopyStatus::OnLoan);
        $other = $this->em->getRepository(Member::class)->findOneBy(['cardNumber' => 'A000002']);
        $this->reservation($other, $edition, '-2 days');
        $mine = $this->reservation($member, $edition, '-1 day');

        $this->loginAs(self::MEMBER_EMAIL);
        $this->client->request('GET', '/espace');

        self::assertSelectorTextContains(sprintf('tr[data-reservation="%d"] .queue-position', $mine->getId()), 'Position dans la file : 2');
    }

    public function testReserveFromTheEditionPage(): void
    {
        $edition = $this->edition(CopyStatus::OnLoan);

        $this->loginAs(self::MEMBER_EMAIL);
        $crawler = $this->client->request('GET', '/catalogue/edition/'.$edition->getId());
        $this->client->submit($crawler->selectButton('Réserver')->form(['pickupSite' => $this->site('TAL')->getId()]));

        self::assertResponseRedirects('/espace');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.alert-success', 'Réservation');
        $reservation = $this->em->getRepository(Reservation::class)->findOneBy(['member' => $this->demoMember(), 'edition' => $edition]);
        self::assertNotNull($reservation);
        self::assertSame(ReservationStatus::Pending, $reservation->getStatus());
        self::assertSelectorTextContains(sprintf('tr[data-reservation="%d"]', $reservation->getId()), 'Position dans la file : 1');
    }

    public function testReservationRefusedByTheRulesShowsTheReason(): void
    {
        $edition = $this->edition(CopyStatus::Available, 'TAL');

        $this->loginAs(self::MEMBER_EMAIL);
        $crawler = $this->client->request('GET', '/catalogue/edition/'.$edition->getId());
        $this->client->submit($crawler->selectButton('Réserver')->form(['pickupSite' => $this->site('TAL')->getId()]));

        self::assertResponseRedirects('/catalogue/edition/'.$edition->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.alert-danger', 'disponible en rayon');
        self::assertSame(0, $this->em->getRepository(Reservation::class)->count(['edition' => $edition]));
    }

    public function testCancelReservation(): void
    {
        $reservation = $this->reservation($this->demoMember(), $this->edition(CopyStatus::OnLoan), '-1 day');

        $this->loginAs(self::MEMBER_EMAIL);
        $crawler = $this->client->request('GET', '/espace');
        $this->client->submit($crawler->filter(sprintf('tr[data-reservation="%d"]', $reservation->getId()))->selectButton('Annuler')->form());

        self::assertResponseRedirects('/espace');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.alert-success', 'annulée');
        $this->em->clear();
        self::assertSame(ReservationStatus::Cancelled, $this->em->find(Reservation::class, $reservation->getId())->getStatus());
    }

    public function testRenewLoan(): void
    {
        $loan = $this->loan($this->demoMember(), '+5 days');
        $previousDueOn = $loan->getDueOn();

        $this->loginAs(self::MEMBER_EMAIL);
        $crawler = $this->client->request('GET', '/espace');
        $this->client->submit($crawler->filter(sprintf('tr[data-loan="%d"]', $loan->getId()))->selectButton('Prolonger')->form());

        self::assertResponseRedirects('/espace');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.flash.alert-success', 'prolongé');
        $this->em->clear();
        $loan = $this->em->find(Loan::class, $loan->getId());
        self::assertSame(1, $loan->getRenewalCount());
        self::assertGreaterThan($previousDueOn, $loan->getDueOn());
    }

    public function testRenewOverdueLoanIsRefused(): void
    {
        $loan = $this->loan($this->demoMember(), '-3 days');

        $this->loginAs(self::MEMBER_EMAIL);
        $crawler = $this->client->request('GET', '/espace');
        $this->client->submit($crawler->filter(sprintf('tr[data-loan="%d"]', $loan->getId()))->selectButton('Prolonger')->form());
        $this->client->followRedirect();

        self::assertSelectorTextContains('.flash.alert-danger', 'en retard');
        $this->em->clear();
        self::assertSame(0, $this->em->find(Loan::class, $loan->getId())->getRenewalCount());
    }

    public function testCannotActOnAnotherMembersLoanOrReservation(): void
    {
        $other = $this->em->getRepository(Member::class)->findOneBy(['cardNumber' => 'A000002']);
        $loan = $this->loan($other, '+5 days');
        $reservation = $this->reservation($other, $this->edition(CopyStatus::OnLoan), '-1 day');

        $this->loginAs(self::MEMBER_EMAIL);
        $this->client->request('POST', sprintf('/espace/pret/%d/prolonger', $loan->getId()));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', sprintf('/espace/reservation/%d/annuler', $reservation->getId()));
        self::assertResponseStatusCodeSame(403);
    }

    public function testInvalidCsrfTokenIsRefused(): void
    {
        $loan = $this->loan($this->demoMember(), '+5 days');

        $this->loginAs(self::MEMBER_EMAIL);
        $this->client->request('POST', sprintf('/espace/pret/%d/prolonger', $loan->getId()), ['_token' => 'invalide']);

        self::assertResponseStatusCodeSame(403);
        $this->em->clear();
        self::assertSame(0, $this->em->find(Loan::class, $loan->getId())->getRenewalCount());
    }

    private function loginAs(string $email): void
    {
        $this->client->loginUser($this->em->getRepository(User::class)->findOneBy(['email' => $email]));
    }

    private function demoMember(): Member
    {
        return $this->em->getRepository(User::class)->findOneBy(['email' => self::MEMBER_EMAIL])->getMember();
    }

    private function site(string $code): Site
    {
        return $this->em->getRepository(Site::class)->findOneBy(['code' => $code]);
    }

    /** A fresh edition with one copy in the given status, nobody waiting for it. */
    private function edition(CopyStatus $status, string $site = 'DAK'): Edition
    {
        $title = 'Œuvre de test web '.++self::$sequence;
        $work = (new Work())->setTitle($title);
        $edition = (new Edition())->setWork($work)->setTitle($title);
        $copy = (new Copy())
            ->setEdition($edition)
            ->setHomeSite($this->site($site))
            ->setCurrentSite($this->site($site))
            ->setBarcode(sprintf('WEB%07d', self::$sequence))
            ->setShelfMark('TEST')
            ->setStatus($status)
            ->setAcquiredOn(new \DateTimeImmutable('-1 year'));
        $this->em->persist($work);
        $this->em->persist($edition);
        $this->em->persist($copy);
        $this->em->flush();

        return $edition;
    }

    /** An ongoing loan of a fresh copy, due on the given day. */
    private function loan(Member $member, string $dueOn): Loan
    {
        $copy = $this->em->getRepository(Copy::class)->findOneBy(['edition' => $this->edition(CopyStatus::OnLoan)]);
        $loan = (new Loan())
            ->setCopy($copy)
            ->setMember($member)
            ->setCheckoutSite($copy->getCurrentSite())
            ->setLoanedAt(new \DateTimeImmutable('-10 days'))
            ->setDueOn(new \DateTimeImmutable('today '.$dueOn))
            ->setStatus(LoanStatus::Ongoing);
        $this->em->persist($loan);
        $this->em->flush();

        return $loan;
    }

    private function reservation(Member $member, Edition $edition, string $createdAt): Reservation
    {
        $reservation = (new Reservation())
            ->setMember($member)
            ->setEdition($edition)
            ->setPickupSite($this->site('TAL'))
            ->setCreatedAt(new \DateTimeImmutable($createdAt))
            ->setStatus(ReservationStatus::Pending);
        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }
}
