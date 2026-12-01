<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Edition;
use App\Entity\Loan;
use App\Entity\Member;
use App\Entity\Reservation;
use App\Entity\User;
use App\Enum\ReservationStatus;
use App\Exception\BusinessRuleException;
use App\Pagination\Page;
use App\Repository\FineRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use App\Security\Voter\MemberCirculationVoter;
use App\Service\LoanService;
use App\Service\ReservationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Member area: what the logged-in member has borrowed, reserved and owes. Renewals, reservations and
 * cancellations go through LoanService / ReservationService; this controller only checks ownership and CSRF.
 */
#[Route('/espace')]
#[IsGranted(User::ROLE_MEMBER)]
final class MemberAreaController extends AbstractController
{
    public function __construct(private readonly ClockInterface $clock)
    {
    }

    #[Route('', name: 'member_home', methods: ['GET'])]
    public function index(LoanRepository $loans, ReservationRepository $reservations, FineRepository $fines): Response
    {
        $member = $this->member();
        $today = $this->clock->now()->setTime(0, 0);

        return $this->render('member/index.html.twig', [
            'member' => $member,
            'today' => $today,
            'subscription' => $member->getActiveSubscription($today),
            'loans' => $loans->findOngoingFor($member),
            'reservations' => $reservations->findActiveWithPositionFor($member),
            'fines' => $fines->findFor($member),
            'unpaidCents' => $fines->unpaidTotalFor($member),
        ]);
    }

    #[Route('/historique', name: 'member_history', methods: ['GET'])]
    public function history(Request $request, LoanRepository $loans): Response
    {
        return $this->render('member/history.html.twig', [
            'history' => $loans->historyFor($this->member(), Page::normalize($request->query->get('page', 1))),
        ]);
    }

    #[Route('/pret/{id<\d+>}/prolonger', name: 'member_loan_renew', methods: ['POST'])]
    public function renew(Loan $loan, Request $request, LoanService $loanService): RedirectResponse
    {
        $this->denyAccessUnlessGranted(MemberCirculationVoter::RENEW, $loan);
        $this->checkCsrf('member-renew-'.$loan->getId(), $request);

        $this->attempt(function () use ($loan, $loanService): string {
            $loanService->renew($loan);

            return sprintf('Prêt de « %s » prolongé jusqu\'au %s.', $loan->getCopy()->getEdition()->getTitle(), $loan->getDueOn()->format('d/m/Y'));
        });

        return $this->redirectToRoute('member_home');
    }

    #[Route('/reservation/{id<\d+>}/annuler', name: 'member_reservation_cancel', methods: ['POST'])]
    public function cancel(Reservation $reservation, Request $request, ReservationService $reservationService): RedirectResponse
    {
        $this->denyAccessUnlessGranted(MemberCirculationVoter::CANCEL, $reservation);
        $this->checkCsrf('member-cancel-'.$reservation->getId(), $request);

        $this->attempt(function () use ($reservation, $reservationService): string {
            $reservationService->cancel($reservation);

            return sprintf('Réservation de « %s » annulée.', $reservation->getEdition()->getTitle());
        });

        return $this->redirectToRoute('member_home');
    }

    #[Route('/reserver/{id<\d+>}', name: 'member_reserve', methods: ['POST'])]
    public function reserve(Edition $edition, Request $request, SiteRepository $sites, ReservationService $reservationService): RedirectResponse
    {
        $member = $this->member();
        $this->checkCsrf('member-reserve-'.$edition->getId(), $request);
        $site = $sites->find($request->request->getInt('pickupSite'));
        if (null === $site) {
            $this->addFlash('danger', 'Choisissez un site de retrait.');

            return $this->redirectToRoute('catalogue_edition', ['id' => $edition->getId()]);
        }

        $done = $this->attempt(function () use ($member, $edition, $site, $reservationService): string {
            $reservation = $reservationService->reserve($member, $edition, $site);

            return ReservationStatus::InTransit === $reservation->getStatus()
                ? sprintf('Réservation enregistrée : un exemplaire de « %s » est envoyé à %s. Suivez son arrivée dans votre espace.', $edition->getTitle(), $site->getName())
                : sprintf('Réservation de « %s » enregistrée : vous êtes dans la file d\'attente, retrait à %s.', $edition->getTitle(), $site->getName());
        });

        return $done
            ? $this->redirectToRoute('member_home')
            : $this->redirectToRoute('catalogue_edition', ['id' => $edition->getId()]);
    }

    /** The member record of the logged-in account (a ROLE_MEMBER account without one has nothing to show). */
    private function member(): Member
    {
        $user = $this->getUser();

        return ($user instanceof User ? $user->getMember() : null)
            ?? throw $this->createNotFoundException('Aucune fiche adhérent n\'est liée à ce compte.');
    }

    private function checkCsrf(string $id, Request $request): void
    {
        if (!$this->isCsrfTokenValid($id, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide : rechargez la page et recommencez.');
        }
    }

    /**
     * Runs a business operation: its success message, or the reason of the refusal, becomes a flash message.
     *
     * @param callable(): string $operation
     */
    private function attempt(callable $operation): bool
    {
        try {
            $this->addFlash('success', $operation());

            return true;
        } catch (BusinessRuleException $e) {
            $this->addFlash('danger', $e->getMessage());

            return false;
        }
    }
}
