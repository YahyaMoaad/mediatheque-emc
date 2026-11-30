<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Reservation;
use App\Enum\ReservationStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class ReservationCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Reservation::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Réservation')
            ->setEntityLabelInPlural('Réservations')
            ->setSearchFields(['edition.title', 'member.lastName', 'member.cardNumber'])
            // FIFO: queue order of each edition = creation date.
            ->setDefaultSort(['edition' => 'ASC', 'createdAt' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(ReservationStatus::cases()))
            ->add(EntityFilter::new('edition', 'Édition'))
            ->add(EntityFilter::new('member', 'Adhérent'))
            ->add(EntityFilter::new('pickupSite', 'Site de retrait'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield AssociationField::new('member', 'Adhérent')->autocomplete();
        yield AssociationField::new('pickupSite', 'Site de retrait');
        yield DateTimeField::new('createdAt', 'Demandée le');
        yield ChoiceField::new('status', 'Statut')->renderAsBadges([
            ReservationStatus::Pending->value => 'secondary',
            ReservationStatus::InTransit->value => 'primary',
            ReservationStatus::Ready->value => 'warning',
            ReservationStatus::Fulfilled->value => 'success',
            ReservationStatus::Cancelled->value => 'dark',
            ReservationStatus::Expired->value => 'danger',
        ]);
        yield AssociationField::new('copy', 'Exemplaire attribué')->autocomplete();
        yield DateTimeField::new('readyAt', 'Disponible depuis')->hideOnIndex();
        yield DateField::new('holdUntil', 'Mis de côté jusqu\'au');
    }
}
