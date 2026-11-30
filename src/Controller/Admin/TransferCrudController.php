<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Transfer;
use App\Enum\TransferReason;
use App\Enum\TransferStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class TransferCrudController extends AbstractCrudController
{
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
