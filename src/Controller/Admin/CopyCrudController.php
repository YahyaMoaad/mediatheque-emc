<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Copy;
use App\Enum\CopyStatus;
use App\Enum\PhysicalState;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

final class CopyCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Copy::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Exemplaire')
            ->setEntityLabelInPlural('Exemplaires')
            ->setSearchFields(['barcode', 'shelfMark', 'edition.title', 'edition.isbn13'])
            ->setDefaultSort(['barcode' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('status', 'Statut')->setChoices(CopyStatus::cases()))
            ->add(ChoiceFilter::new('physicalState', 'État')->setChoices(PhysicalState::cases()))
            ->add(EntityFilter::new('homeSite', 'Site de rattachement'))
            ->add(EntityFilter::new('currentSite', 'Localisation'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('barcode', 'Code-barres');
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield TextField::new('shelfMark', 'Cote');
        yield ChoiceField::new('status', 'Statut')->renderAsBadges([
            CopyStatus::Available->value => 'success',
            CopyStatus::OnLoan->value => 'info',
            CopyStatus::OnHold->value => 'warning',
            CopyStatus::InTransit->value => 'primary',
            CopyStatus::Lost->value => 'danger',
            CopyStatus::Withdrawn->value => 'secondary',
        ]);
        yield ChoiceField::new('physicalState', 'État')->renderAsBadges([
            PhysicalState::Good->value => 'success',
            PhysicalState::Worn->value => 'warning',
            PhysicalState::Damaged->value => 'danger',
        ]);
        yield AssociationField::new('homeSite', 'Site de rattachement');
        yield AssociationField::new('currentSite', 'Localisation');
        yield MoneyField::new('replacementPriceCents', 'Prix de remplacement')->setCurrency('MAD')->setStoredAsCents()->hideOnIndex();
        yield DateField::new('acquiredOn', 'Acquis le')->hideOnIndex();
    }
}
