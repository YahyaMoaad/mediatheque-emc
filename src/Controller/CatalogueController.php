<?php

declare(strict_types=1);

namespace App\Controller;

use App\Catalogue\CatalogueQuery;
use App\Entity\Edition;
use App\Enum\MediaType;
use App\Repository\ContributionRepository;
use App\Repository\CopyRepository;
use App\Repository\EditionRepository;
use App\Repository\LoanRepository;
use App\Repository\ReservationRepository;
use App\Repository\SiteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Public catalogue: open to everyone, read-only.
 */
#[Route('/catalogue')]
final class CatalogueController extends AbstractController
{
    #[Route('', name: 'catalogue_search', methods: ['GET'])]
    public function search(
        Request $request,
        EditionRepository $editions,
        ContributionRepository $contributions,
        CopyRepository $copies,
        SiteRepository $sites,
    ): Response {
        $query = CatalogueQuery::fromRequest($request);
        $results = $editions->search($query);

        $workIds = array_values(array_unique(array_map(static fn (Edition $e): int => $e->getWork()->getId(), $results->items)));
        $editionIds = array_map(static fn (Edition $e): int => $e->getId(), $results->items);

        return $this->render('catalogue/search.html.twig', [
            'query' => $query,
            'results' => $results,
            'names' => $contributions->namesByWork($workIds),
            'available' => $copies->countAvailableByEdition($editionIds),
            'mediaTypes' => MediaType::cases(),
            'sites' => $sites->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/edition/{id<\d+>}', name: 'catalogue_edition', methods: ['GET'])]
    public function edition(
        Edition $edition,
        EditionRepository $editions,
        CopyRepository $copies,
        LoanRepository $loans,
        ReservationRepository $reservations,
        SiteRepository $sites,
    ): Response {
        $availability = $copies->availabilityBySite($edition);

        return $this->render('catalogue/edition.html.twig', [
            'edition' => $edition,
            'work' => $edition->getWork(),
            'otherEditions' => $editions->findOtherEditions($edition),
            'availability' => $availability,
            'availableTotal' => array_sum(array_column($availability, 'available')),
            'copiesTotal' => array_sum(array_column($availability, 'total')),
            'nextDueOn' => $loans->nextDueOn($edition),
            'queueLength' => $reservations->countPending($edition),
            'sites' => $sites->findBy([], ['name' => 'ASC']),
        ]);
    }
}
