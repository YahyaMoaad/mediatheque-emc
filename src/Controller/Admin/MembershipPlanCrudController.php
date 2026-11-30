<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\MembershipPlan;
use App\Entity\User;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Plans hold the lending rules: administrators only.
 */
final class MembershipPlanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return MembershipPlan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Formule')
            ->setEntityLabelInPlural('Formules')
            ->setEntityPermission(User::ROLE_ADMIN);
    }

    public function configureActions(Actions $actions): Actions
    {
        return AdminOnly::restrict($actions);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('code', 'Code');
        yield TextField::new('name', 'Nom');
        yield IntegerField::new('maxLoans', 'Prêts simultanés');
        yield IntegerField::new('loanDays', 'Durée de prêt (jours)');
        yield IntegerField::new('maxRenewals', 'Prolongations');
        yield IntegerField::new('maxReservations', 'Réservations');
        yield MoneyField::new('annualFeeCents', 'Tarif annuel')->setCurrency('MAD')->setStoredAsCents();
        yield MoneyField::new('dailyFineCents', 'Pénalité / jour')->setCurrency('MAD')->setStoredAsCents();
        yield MoneyField::new('fineCapCents', 'Plafond par prêt')->setCurrency('MAD')->setStoredAsCents();
        yield BooleanField::new('active', 'Active')->renderAsSwitch(false);
    }
}
