<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Response;

#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
final class DashboardController extends AbstractDashboardController
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function index(): Response
    {
        $count = fn (string $sql): int => (int) $this->db->fetchOne($sql);

        return $this->render('admin/dashboard.html.twig', [
            'stats' => [
                ['Exemplaires', $count('SELECT COUNT(*) FROM copy'), null],
                ['Prêts en cours', $count("SELECT COUNT(*) FROM loan WHERE status = 'ONGOING'"), null],
                ['Prêts en retard', $count("SELECT COUNT(*) FROM loan WHERE status = 'ONGOING' AND due_on < CURDATE()"), 'danger'],
                ['Réservations en attente', $count("SELECT COUNT(*) FROM reservation WHERE status = 'PENDING'"), null],
                ['Documents à retirer', $count("SELECT COUNT(*) FROM reservation WHERE status = 'READY'"), null],
                ['Transferts en cours', $count("SELECT COUNT(*) FROM transfer WHERE status IN ('REQUESTED', 'IN_TRANSIT')"), null],
                ['Adhérents actifs', $count('SELECT COUNT(DISTINCT member_id) FROM subscription WHERE CURDATE() BETWEEN starts_on AND ends_on'), null],
                ['Pénalités impayées (MAD)', intdiv($count('SELECT COALESCE(SUM(amount_cents), 0) FROM fine WHERE paid_at IS NULL AND waived_at IS NULL'), 100), 'danger'],
            ],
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
        yield MenuItem::linkToRoute('Site public', 'fa fa-house', 'app_home');

        yield MenuItem::section('Catalogue');
        yield MenuItem::linkTo(WorkCrudController::class, 'Œuvres', 'fa fa-book');
        yield MenuItem::linkTo(EditionCrudController::class, 'Éditions', 'fa fa-book-open');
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
}
