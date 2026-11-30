<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Contribution;
use App\Enum\ContributionRole;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;

final class ContributionCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Contribution::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Contribution')
            ->setEntityLabelInPlural('Contributions')
            ->setSearchFields(['contributor.lastName', 'work.title', 'edition.title'])
            ->setHelp('new', 'Rattachez la contribution à une œuvre (auteur, réalisateur…) OU à une édition (traducteur, préfacier…), pas aux deux.');
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('role', 'Rôle')->setChoices(ContributionRole::cases()));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('contributor', 'Contributeur')->autocomplete();
        yield ChoiceField::new('role', 'Rôle');
        yield AssociationField::new('work', 'Œuvre')->autocomplete();
        yield AssociationField::new('edition', 'Édition')->autocomplete();
        yield IntegerField::new('position', 'Ordre');
    }
}
