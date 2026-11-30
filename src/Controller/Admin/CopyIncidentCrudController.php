<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\CopyIncident;
use App\Enum\IncidentType;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

final class CopyIncidentCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return CopyIncident::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Perte ou dégradation')
            ->setEntityLabelInPlural('Pertes et dégradations')
            ->setSearchFields(['copy.barcode', 'description'])
            ->setDefaultSort(['declaredAt' => 'DESC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('type', 'Type')->setChoices(IncidentType::cases()));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield ChoiceField::new('type', 'Type')->renderAsBadges([IncidentType::Lost->value => 'danger', IncidentType::Damaged->value => 'warning']);
        yield AssociationField::new('copy', 'Exemplaire')->autocomplete();
        yield AssociationField::new('loan', 'Prêt')->autocomplete()->hideOnIndex();
        yield AssociationField::new('fine', 'Pénalité')->hideOnIndex();
        yield TextareaField::new('description', 'Description');
        yield DateTimeField::new('declaredAt', 'Déclaré le');
    }
}
