<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Transfer;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use App\Service\TransferService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Transfers are created by the services (reservation at the other site, rebalancing from a copy) and only
 * move forward here: ship, then receive.
 */
final class TransferCrudController extends AbstractCrudController
{
    use CirculationActionsTrait;

    public function configureActions(Actions $actions): Actions
    {
        $requested = static fn (Transfer $transfer): bool => TransferStatus::Requested === $transfer->getStatus();
        $inTransit = static fn (Transfer $transfer): bool => TransferStatus::InTransit === $transfer->getStatus();

        foreach ([Crud::PAGE_INDEX, Crud::PAGE_DETAIL] as $page) {
            $actions
                ->add($page, $this->postAction('ship', 'Expédier', 'fa fa-truck-fast', 'admin_transfer_ship', $requested))
                ->add($page, $this->postAction('receive', 'Réceptionner', 'fa fa-box-open', 'admin_transfer_receive', $inTransit)->asSuccessAction());
        }

        return $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);
    }

    #[AdminRoute('/{id}/ship', 'ship', options: ['methods' => ['POST']])]
    public function ship(Transfer $transfer, Request $request, TransferService $transfers): Response
    {
        $this->denyUnlessCsrfTokenValid($request);
        $this->attempt(static function () use ($transfer, $transfers): string {
            $transfers->ship($transfer);

            return sprintf('Exemplaire %s expédié vers %s.', $transfer->getCopy()->getBarcode(), $transfer->getToSite()->getName());
        });

        return $this->redirectToRoute('admin_transfer_index');
    }

    #[AdminRoute('/{id}/receive', 'receive', options: ['methods' => ['POST']])]
    public function receive(Transfer $transfer, Request $request, TransferService $transfers): Response
    {
        $this->denyUnlessCsrfTokenValid($request);
        $this->attempt(static function () use ($transfer, $transfers): string {
            $reservation = $transfers->receive($transfer);
            $message = sprintf('Exemplaire %s reçu à %s.', $transfer->getCopy()->getBarcode(), $transfer->getToSite()->getName());

            return $message.match (true) {
                null === $reservation => ' Remis en rayon.',
                null === $reservation->getHoldUntil() => sprintf(' À renvoyer à %s pour %s (nouveau transfert créé).', $reservation->getPickupSite()->getName(), $reservation->getMember()->getFullName()),
                default => sprintf(' À mettre de côté pour %s jusqu\'au %s.', $reservation->getMember()->getFullName(), $reservation->getHoldUntil()->format('d/m/Y')),
            };
        });

        return $this->redirectToRoute('admin_transfer_index');
    }

    public static function getEntityFqcn(): string
    {
        return Transfer::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Transfert')
            ->setEntityLabelInPlural('Transferts')
            ->setSearchFields(['copy.barcode', 'copy.edition.title'])
            ->setDefaultSort(['requestedAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(TransferStatus::cases()))
            ->add(ChoiceFilter::new('reason', 'Motif')->setChoices(TransferReason::cases()))
            ->add(EntityFilter::new('fromSite', 'Départ'))
            ->add(EntityFilter::new('toSite', 'Arrivée'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('copy', 'Exemplaire')->autocomplete();
        yield AssociationField::new('fromSite', 'Départ');
        yield AssociationField::new('toSite', 'Arrivée');
        yield ChoiceField::new('reason', 'Motif');
        yield ChoiceField::new('status', 'Statut')->renderAsBadges([
            TransferStatus::Requested->value => 'secondary',
            TransferStatus::InTransit->value => 'primary',
            TransferStatus::Received->value => 'success',
            TransferStatus::Cancelled->value => 'dark',
        ]);
        yield AssociationField::new('reservation', 'Réservation')->hideOnIndex();
        yield DateTimeField::new('requestedAt', 'Demandé le');
        yield DateTimeField::new('shippedAt', 'Expédié le')->hideOnIndex();
        yield DateTimeField::new('receivedAt', 'Reçu le');
    }
}
