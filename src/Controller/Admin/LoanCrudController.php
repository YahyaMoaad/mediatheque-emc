<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Loan;
use App\Enum\LoanStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\DateTimeFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class LoanCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Loan::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Prêt')
            ->setEntityLabelInPlural('Prêts')
            ->setSearchFields(['copy.barcode', 'copy.edition.title', 'member.lastName', 'member.firstName', 'member.cardNumber'])
            // LOST, then ONGOING (most overdue first), then RETURNED.
            ->setDefaultSort(['status' => 'ASC', 'dueOn' => 'ASC'])
            ->setHelp('index', 'Au niveau 1, la saisie ne vérifie pas encore les règles de prêt (quotas, abonnement, pénalités).');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(LoanStatus::cases()))
            ->add(DateTimeFilter::new('dueOn', 'Échéance'))
            ->add(EntityFilter::new('member', 'Adhérent'))
            ->add(EntityFilter::new('checkoutSite', 'Site de prêt'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('copy', 'Exemplaire')->autocomplete();
        yield TextField::new('copy.edition.title', 'Titre')->onlyOnIndex();
        yield AssociationField::new('member', 'Adhérent')->autocomplete();
        yield AssociationField::new('checkoutSite', 'Site de prêt')->hideOnIndex();
        yield DateTimeField::new('loanedAt', 'Prêté le');
        yield DateField::new('dueOn', 'Échéance');
        yield IntegerField::new('daysLate', 'Jours de retard')->onlyOnIndex()
            ->formatValue(static fn (int $days, Loan $loan) => LoanStatus::Ongoing === $loan->getStatus() && $days > 0 ? $days : '—');
        yield IntegerField::new('renewalCount', 'Prolongations')->hideOnIndex();
        yield ChoiceField::new('status', 'Statut')->renderAsBadges([
            LoanStatus::Ongoing->value => 'info',
            LoanStatus::Returned->value => 'success',
            LoanStatus::Lost->value => 'danger',
        ]);
        yield DateTimeField::new('returnedAt', 'Rendu le')->hideOnIndex();
        yield AssociationField::new('returnSite', 'Site de retour')->hideOnIndex();
        yield AssociationField::new('renewals', 'Historique des prolongations')->onlyOnDetail();
    }
}
