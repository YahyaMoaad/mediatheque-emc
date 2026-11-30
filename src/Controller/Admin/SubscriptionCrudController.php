<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Subscription;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class SubscriptionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Subscription::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Abonnement')
            ->setEntityLabelInPlural('Abonnements')
            ->setSearchFields(['member.lastName', 'member.cardNumber'])
            ->setDefaultSort(['endsOn' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('plan', 'Formule'))
            ->add(DateTimeFilter::new('startsOn', 'Début'))
            ->add(DateTimeFilter::new('endsOn', 'Fin'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('member', 'Adhérent')->autocomplete();
        yield AssociationField::new('plan', 'Formule');
        yield DateField::new('startsOn', 'Début');
        yield DateField::new('endsOn', 'Fin');
        yield MoneyField::new('paidCents', 'Montant payé')->setCurrency('MAD')->setStoredAsCents();
    }
}
