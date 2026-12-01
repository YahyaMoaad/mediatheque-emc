<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use App\Pagination\Page;
use App\Repository\ContributionRepository;
use App\Service\StatisticsService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly StatisticsService $statistics,
        private readonly ContributionRepository $contributions,
        private readonly ClockInterface $clock,
    ) {
    }

    public function index(): Response
    {
        return $this->render('admin/dashboard.html.twig', [
            'stats' => $this->statistics->dashboardCounters(),
        ]);
    }

    /**
     * Turnover over a chosen period (the last 12 months by default), top 10 works, editions never borrowed.
     */
    #[AdminRoute(path: '/statistiques', name: 'statistics')]
    public function statistics(Request $request): Response
    {
        $today = $this->clock->now()->setTime(0, 0);
        $to = $this->date($request->query->getString('to')) ?? $today;
        $from = $this->date($request->query->getString('from')) ?? $to->modify('-12 months +1 day');
        if ($from > $to) {
            $this->addFlash('warning', 'La date de début était postérieure à la date de fin : les deux dates ont été inversées.');
            [$from, $to] = [$to, $from];
        }

        $top = $this->statistics->topWorks($from, $to);

        return $this->render('admin/statistics.html.twig', [
            'from' => $from,
            'to' => $to,
            'counters' => $this->statistics->dashboardCounters(),
            'turnover' => $this->statistics->turnover($from, $to),
            'top' => $top,
            'names' => $this->contributions->namesByWork(array_column($top, 'workId')),
            'never' => $this->statistics->neverBorrowed(Page::normalize($request->query->get('page', 1))),
        ]);
    }

    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle('Médiathèques — Back-office')
            ->setLocales(['fr']);
    }

    public function configureCrud(): Crud
    {
        return Crud::new()
            ->setDateFormat('dd/MM/yyyy')
            ->setDateTimeFormat('dd/MM/yyyy HH:mm')
            ->setPaginatorPageSize(30);
    }

    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard('Tableau de bord', 'fa fa-gauge');
        yield MenuItem::linkToRoute('Statistiques', 'fa fa-chart-column', 'admin_statistics');
        yield MenuItem::linkToRoute('Site public', 'fa fa-house', 'app_home');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(WorkCrudController::class, 'Œuvres', 'fa fa-book');
        yield MenuItem::linkTo(EditionCrudController::class, 'Éditions', 'fa fa-book-open');
        yield MenuItem::linkToRoute('Import Open Library', 'fa fa-cloud-arrow-down', 'admin_edition_import_isbn');
        yield MenuItem::linkTo(ContributorCrudController::class, 'Contributeurs', 'fa fa-pen-nib');
        yield MenuItem::linkTo(ContributionCrudController::class, 'Contributions', 'fa fa-link');
        yield MenuItem::linkTo(PublisherCrudController::class, 'Éditeurs', 'fa fa-building');

        yield MenuItem::section('Exemplaires et réseau');
        yield MenuItem::linkTo(CopyCrudController::class, 'Exemplaires', 'fa fa-barcode');
        yield MenuItem::linkTo(TransferCrudController::class, 'Transferts', 'fa fa-truck');
        yield MenuItem::linkTo(CopyIncidentCrudController::class, 'Pertes et dégradations', 'fa fa-triangle-exclamation');
        yield MenuItem::linkTo(SiteCrudController::class, 'Sites', 'fa fa-location-dot');

        yield MenuItem::section('Circulation');
        yield MenuItem::linkTo(LoanCrudController::class, 'Prêts', 'fa fa-right-left');
        yield MenuItem::linkTo(ReservationCrudController::class, 'Réservations', 'fa fa-list-ol');
        yield MenuItem::linkTo(FineCrudController::class, 'Pénalités', 'fa fa-coins');

        yield MenuItem::section('Adhérents');
        yield MenuItem::linkTo(MemberCrudController::class, 'Adhérents', 'fa fa-id-card');
        yield MenuItem::linkTo(SubscriptionCrudController::class, 'Abonnements', 'fa fa-calendar-check');

        yield MenuItem::section('Administration')->setPermission(User::ROLE_ADMIN);
        yield MenuItem::linkTo(MembershipPlanCrudController::class, 'Formules', 'fa fa-tags')->setPermission(User::ROLE_ADMIN);
        yield MenuItem::linkTo(UserCrudController::class, 'Utilisateurs', 'fa fa-user-shield')->setPermission(User::ROLE_ADMIN);
    }

    /** A Y-m-d date from the query string, or null when absent or invalid. */
    private function date(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
