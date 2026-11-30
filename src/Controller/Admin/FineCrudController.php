<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Fine;
use App\Enum\FineType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NullFilter;

final class FineCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Fine::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Pénalité')
            ->setEntityLabelInPlural('Pénalités')
            ->setSearchFields(['member.lastName', 'member.cardNumber'])
            ->setDefaultSort(['createdAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('type', 'Type')->setChoices(FineType::cases()))
            ->add(NullFilter::new('paidAt', 'Paiement')->setChoiceLabels('Impayée', 'Payée'))
            ->add(NullFilter::new('waivedAt', 'Remise')->setChoiceLabels('Non remise', 'Remise'))
            ->add(EntityFilter::new('member', 'Adhérent'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('member', 'Adhérent')->autocomplete();
        yield ChoiceField::new('type', 'Type')->renderAsBadges([
            FineType::Late->value => 'warning',
            FineType::Lost->value => 'danger',
            FineType::Damaged->value => 'danger',
        ]);
        yield MoneyField::new('amountCents', 'Montant')->setCurrency('MAD')->setStoredAsCents();
        yield AssociationField::new('loan', 'Prêt')->autocomplete()->hideOnIndex();
        yield DateTimeField::new('createdAt', 'Créée le');
        yield DateTimeField::new('paidAt', 'Payée le');
        yield DateTimeField::new('waivedAt', 'Remise le');
    }
}
