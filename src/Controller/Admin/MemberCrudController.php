<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Member;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TelephoneField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class MemberCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Member::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Adhérent')
            ->setEntityLabelInPlural('Adhérents')
            ->setSearchFields(['cardNumber', 'lastName', 'firstName', 'email', 'phone'])
            ->setDefaultSort(['lastName' => 'ASC', 'firstName' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('homeSite', 'Site principal'))
            ->add(DateTimeFilter::new('registeredAt', 'Inscrit le'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('cardNumber', 'N° de carte');
        yield TextField::new('lastName', 'Nom');
        yield TextField::new('firstName', 'Prénom');
        yield AssociationField::new('homeSite', 'Site principal');
        yield TextField::new('activeSubscription.plan.name', 'Formule active')->onlyOnIndex();
        yield EmailField::new('email', 'Email');
        yield TelephoneField::new('phone', 'Téléphone')->hideOnIndex();
        yield TextField::new('address', 'Adresse')->hideOnIndex();
        yield DateField::new('birthDate', 'Date de naissance')->hideOnIndex()->setHelp('Facultative : à ne saisir que si nécessaire (formule Jeune).');
        yield DateTimeField::new('registeredAt', 'Inscrit le')->hideOnIndex();
        yield AssociationField::new('subscriptions', 'Abonnements')->onlyOnDetail();
    }
}
