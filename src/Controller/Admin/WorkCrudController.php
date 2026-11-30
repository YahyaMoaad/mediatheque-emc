<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Work;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\LanguageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\LanguageFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\NumericFilter;

final class WorkCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Work::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Œuvre')
            ->setEntityLabelInPlural('Œuvres')
            ->setSearchFields(['title', 'originalTitle', 'contributions.contributor.lastName'])
            ->setDefaultSort(['title' => 'ASC']);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(LanguageFilter::new('originalLanguage', 'Langue originale'))
            ->add(NumericFilter::new('firstPublishedYear', 'Année de parution'));
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('title', 'Titre');
        yield TextField::new('originalTitle', 'Titre original')->hideOnIndex();
        yield LanguageField::new('originalLanguage', 'Langue originale');
        yield IntegerField::new('firstPublishedYear', 'Première parution')->setThousandsSeparator('');
        yield AssociationField::new('contributions', 'Contributions')->onlyOnIndex();
        yield AssociationField::new('editions', 'Éditions')->onlyOnIndex();
        yield TextareaField::new('summary', 'Résumé')->hideOnIndex();
    }
}
